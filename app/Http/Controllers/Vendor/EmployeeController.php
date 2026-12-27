<?php

namespace App\Http\Controllers\Vendor;

use App\CentralLogics\Helpers;
use App\Http\Controllers\Controller;
use App\Models\EmployeeRole;
use App\Models\VendorEmployee;
use App\Services\SheetDownload;
use App\Services\StoreTeamService;
use App\Support\AppClock;
use App\Support\StoreOwned;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

/** RD-6: who works in the store. The same people, roles and limits as in the app (StoreTeamService). */
class EmployeeController extends Controller
{
    public function list(Request $request)
    {
        $store = Helpers::get_store_data();
        StoreTeamService::ensureStarters($store);
        $me = auth('vendor_employee')->user();
        $roles = EmployeeRole::where('store_id', $store->id)->orderBy('id')->get();
        $search = $this->search($request);

        return view('vendor-views.store.team', [
            'store' => $store,
            'owner' => $store->vendor,
            'me' => $me,
            'members' => $this->members($search)->paginate(50)->withQueryString(),
            'total' => VendorEmployee::where('store_id', $store->id)->count(),
            'roles' => $roles,
            // An employee gives only what they have, and changes only people with no more than that.
            'mine' => $roles->filter(fn ($role) => StoreTeamService::mayGive($me, StoreTeamService::modulesOf($role))),
            'search' => $search,
        ]);
    }

    private function search(Request $request): string
    {
        return trim((string) (is_string($request->query('search')) ? $request->query('search') : ''));
    }

    private function members(string $search)
    {
        return VendorEmployee::where('store_id', Helpers::get_store_id())->with('role')->when($search !== '', fn ($query) => $query->where(function ($query) use ($search) {
            foreach (preg_split('/\s+/u', $search) as $word) {
                foreach (['f_name', 'l_name', 'phone', 'email'] as $column) {
                    $query->orWhere($column, 'like', '%' . addcslashes($word, '%_\\') . '%');
                }
            }
        }))->orderBy('id');
    }

    public function store(Request $request): JsonResponse
    {
        $member = new VendorEmployee;
        $member->vendor_id = Helpers::get_vendor_id();
        $member->store_id = Helpers::get_store_id();
        $member->password = bcrypt(Str::random(32));

        return $this->save($request, $member);
    }

    public function update(Request $request, $id): JsonResponse
    {
        return $this->save($request, $this->member($id));
    }

    private function save(Request $request, VendorEmployee $member): JsonResponse
    {
        $id = $member->id ?? 'NULL';
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|min:2|max:100',
            'phone' => ['required', 'regex:/^[0-9\s\-\+\(\)]*$/', 'min:8', 'max:20'],
            'role_id' => 'required|integer',
            'email' => "nullable|email|max:100|unique:vendor_employees,email,$id",
            'password' => ['nullable', 'string', 'max:72', self::password()],
            'image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',
        ], ['name.*' => __('panel.team_wrong_name'), 'phone.*' => __('panel.shop_wrong_phone'), 'role_id.*' => __('panel.team_wrong_role'), 'email.unique' => __('panel.team_wrong_email_taken'), 'email.*' => __('panel.team_wrong_email'),
            'password' => __('panel.password_wrong'), 'password.*' => __('panel.password_wrong'), 'image.*' => __('panel.picture_wrong')]);
        if ($validator->fails()) {
            return $this->wrong($validator->errors()->has('password') ? 'password_wrong' : $validator->errors()->first(), !$validator->errors()->has('password'));
        }
        $role = EmployeeRole::withoutGlobalScope('translate')->where('store_id', $member->store_id)->find($request->input('role_id'));
        if (!$role) {
            return $this->wrong('team_wrong_role');
        }
        if (!StoreTeamService::mayGive(auth('vendor_employee')->user(), StoreTeamService::modulesOf($role))) {
            return $this->wrong(translate('messages.team_more_than_you'), true);
        }
        // A number that did not change stays as it was written, also when it is an old one twice.
        $phone = StoreTeamService::phone($request->input('phone'));
        if (!$member->exists || $phone !== StoreTeamService::phone((string) $member->phone)) {
            if (StoreTeamService::phoneTaken($phone, $member->id)) {
                return $this->wrong(translate('messages.team_phone_taken'), true);
            }
            $member->phone = $phone;
        }
        $password = (string) $request->input('password');
        if ($password !== '' && !$request->input('email')) {
            return $this->wrong('team_wrong_both');
        }

        [$member->f_name, $member->l_name] = StoreTeamService::splitName($request->input('name'));
        $member->employee_role_id = $role->id;
        $member->email = $request->input('email') ?: StoreTeamService::placeholderEmail($member->phone);
        if ($password !== '') {
            $member->password = bcrypt($password);
            // Whoever is signed in with the old password has to sign in again.
            $member->remember_token = $member->login_remember_token = null;
        }
        if ($request->hasFile('image')) {
            $member->image = $member->exists ? Helpers::update('vendor/', $member->image, 'png', $request->file('image')) : Helpers::upload('vendor/', 'png', $request->file('image'));
        }
        $new = !$member->exists;
        $member->save();

        return response()->json(['message' => __($new ? 'panel.team_added' : 'panel.team_saved', ['name' => "\u{2068}$member->f_name\u{2069}"])]);
    }

    public static function password(): Password
    {
        return Password::min(8)->mixedCase()->letters()->numbers()->symbols()->uncompromised();
    }

    /** Off: signed out of the app and the dashboard at once, and no way back in. */
    public function status(Request $request, $id): JsonResponse
    {
        $on = (int) $request->validate(['status' => 'required|boolean'])['status'];
        $member = $this->member($id);
        $member->status = $on;
        $member->save();
        if (!$on) {
            StoreTeamService::signOut($member);
        }

        return response()->json(['message' => __($on ? 'panel.team_access_on' : 'panel.team_access_off', ['name' => "\u{2068}$member->f_name\u{2069}"])]);
    }

    public function delete($id): JsonResponse
    {
        $member = $this->member($id);
        StoreTeamService::signOut($member);
        $member->delete();

        return response()->json(['message' => __('panel.team_removed', ['name' => "\u{2068}$member->f_name\u{2069}"])]);
    }

    /** Someone of this store; never yourself, and nobody who may do more than you. */
    private function member($id): VendorEmployee
    {
        $member = StoreOwned::inPanel(VendorEmployee::query(), $id);
        $me = auth('vendor_employee')->user();
        abort_if($me && ($me->id === $member->id || !StoreTeamService::mayGive($me, StoreTeamService::modulesOf($member->role))), 403, translate('messages.team_more_than_you'));

        return $member;
    }

    public function export(Request $request)
    {
        $titles = [__('panel.team_name'), __('panel.phone'), __('panel.team_email'), __('panel.team_role'), __('panel.team_state'), __('panel.team_since')];
        $rows = (function () use ($request) {
            foreach ($this->members($this->search($request))->lazy(200) as $member) {
                yield [trim("$member->f_name $member->l_name"), (string) $member->phone, self::email($member), (string) $member->role?->name, __('panel.team_is_' . StoreTeamService::status($member)),
                    $member->created_at ? Carbon::parse($member->created_at)->timezone(AppClock::timezone())->format('Y-m-d') : ''];
            }
        })();

        return SheetDownload::make($request->query('type') === 'csv' ? 'Team.csv' : 'Team.xlsx', $titles, $rows);
    }

    /** The address they sign in to the dashboard with; none for people added by phone only. */
    public static function email(VendorEmployee $member): string
    {
        return str_ends_with((string) $member->email, '@staff.waddyapp.com') ? '' : (string) $member->email;
    }

    private function wrong(string $words, bool $ready = false): JsonResponse
    {
        return response()->json(['message' => $ready ? $words : __("panel.$words")], 422);
    }
}

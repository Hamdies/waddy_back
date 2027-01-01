<?php

namespace App\Http\Controllers\Admin;

use App\CentralLogics\Helpers;
use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\AdminRole;
use App\Models\Zone;
use App\Services\AdminPanel\OrderBoard;
use App\Services\AdminPanel\People;
use App\Services\AdminPanel\Scope;
use App\Services\AdminPanel\TeamDesk;
use App\Services\SheetDownload;
use App\Services\StoreProfile;
use App\Support\SignedIn;
use App\Support\AdminAccess;
use App\Support\AppClock;
use App\Support\StoreWords;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/** Waddy's own team (AD-6): the people, their roles, and everybody's own account. */
class TeamDeskController extends Controller
{
    // ------------------------------------------------------------------ people

    public function index(Request $request)
    {
        $with = self::asked($request);
        $roles = TeamDesk::roles();

        return view('admin-views.team.people', [
            'with' => $with, 'rows' => TeamDesk::filtered($with)->paginate(TeamDesk::PER_PAGE)->withQueryString(), 'total' => TeamDesk::people()->count(),
            'roles' => $roles, 'mine' => self::given($roles), 'zones' => self::zones(), 'tied' => Scope::adminZone(), 'add' => $request->boolean('add'),
            'address' => route('login', [Helpers::get_login_url('admin_employee_login_url') ?: 'admin-employee']),
        ]);
    }

    public function file(Request $request)
    {
        $heads = array_map(fn ($word) => __($word), ['admin.col_number', 'panel.team_name', 'panel.phone', 'panel.email', 'panel.team_role', 'admin.col_zone', 'panel.team_since']);
        $rows = (function () use ($request) {
            foreach (TeamDesk::filtered(self::asked($request))->get() as $person) {
                yield [$person->id, OrderBoard::name($person), (string) $person->phone, $person->email, self::role($person), self::zone($person), $person->created_at?->toDateString()];
            }
        })();

        return SheetDownload::make('team-' . AppClock::now()->toDateString() . ($request->query('as') === 'csv' ? '.csv' : '.xlsx'), $heads, $rows);
    }

    public static function role(Admin $person): string
    {
        return (int) $person->role_id === TeamDesk::OWNER ? __('panel.team_owner') : ($person->role?->name ?? __('panel.team_no_role'));
    }

    public static function zone(Admin $person): string
    {
        return $person->zone_id ? (string) ($person->zones?->display_name ?: $person->zones?->name) : __('admin.team_every_zone');
    }

    public function add(Request $request): JsonResponse
    {
        return $this->said($request, $person = new Admin()) ?? self::done(__('panel.team_added', ['name' => OrderBoard::name($person)]));
    }

    public function save(Request $request, $person): JsonResponse
    {
        $person = self::person($person);

        return $this->said($request, $person) ?? self::done(__('panel.team_saved', ['name' => OrderBoard::name($person)]));
    }

    public function out($person): JsonResponse
    {
        TeamDesk::signOut($person = self::person($person));

        return self::done(__('admin.team_out_done', ['name' => OrderBoard::name($person)]));
    }

    public function drop($person): JsonResponse
    {
        TeamDesk::drop($person = self::person($person));

        return self::done(__('panel.team_removed', ['name' => OrderBoard::name($person)]));
    }

    /** Somebody the signed-in person may change. */
    private static function person($id): Admin
    {
        $person = TeamDesk::people()->findOrFail((int) $id);
        abort_unless(TeamDesk::mayChange($person), 403, __('admin.team_above'));

        return $person;
    }

    /** Checks and saves; the answer when something is wrong. */
    private function said(Request $request, Admin $person): ?JsonResponse
    {
        $request->merge(['phone' => People::phone($request->input('phone')), 'zone_id' => Scope::adminZone() ?? ($request->input('zone_id') ?: null)]);
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:100', 'image' => StoreProfile::PICTURE,
            'phone' => [...StoreProfile::PHONE, Rule::unique('admins', 'phone')->ignore($person->id)], 'email' => ['required', 'email', 'max:100', Rule::unique('admins', 'email')->ignore($person->id)],
            'role_id' => ['required', Rule::in(self::given(TeamDesk::roles())->pluck('id'))], 'zone_id' => ['nullable', Rule::in(self::zones()->pluck('id'))],
            'password' => [$person->exists ? 'nullable' : 'required', 'string', 'max:72', 'not_regex:/\s/', self::strong()],
        ], self::words() + ['name.*' => __('panel.team_wrong_name'), 'role_id.*' => __('panel.team_wrong_role'), 'zone_id.*' => __('admin.rd_wrong_zone')]);
        if ($validator->fails()) {
            return self::wrong($validator->errors()->first(), $validator->errors()->keys()[0]);
        }
        TeamDesk::save($person, collect($validator->validated())->except('image')->all(), $request->file('image'));

        return null;
    }

    private static function strong(): Password
    {
        return Password::min(8)->mixedCase()->letters()->numbers()->symbols()->uncompromised();
    }

    private static function words(): array
    {
        return ['phone.unique' => __('admin.team_wrong_phone_taken'), 'phone.*' => __('panel.shop_wrong_phone'), 'email.unique' => __('panel.team_wrong_email_taken'), 'email.*' => __('panel.team_wrong_email'),
            'password.*' => __('panel.password_wrong'), 'password' => __('panel.password_wrong'), 'image.*' => __('panel.picture_wrong')];
    }

    /** The roles the signed-in person may give. */
    private static function given(Collection $roles): Collection
    {
        return $roles->filter(fn ($role) => AdminAccess::mayGiveRights(TeamDesk::words($role)))->values();
    }

    private static function zones(): Collection
    {
        return Zone::when(Scope::adminZone(), fn ($q, $zone) => $q->where('id', $zone))->orderBy('name')->get(['id', 'name', 'display_name']);
    }

    /** @return array{typed: string, role: ?int, zone: ?int} */
    private static function asked(Request $request): array
    {
        $number = fn (string $key) => is_string($request->query($key)) && preg_match('/^\d{1,9}$/', $request->query($key)) ? (int) $request->query($key) : null;

        return ['typed' => is_string($request->query('q')) ? trim(mb_substr($request->query('q'), 0, 80)) : '', 'role' => $number('role'), 'zone' => $number('zone')];
    }

    // ------------------------------------------------------------------- roles

    public function roles()
    {
        $people = Admin::withoutGlobalScopes()->get(['id', 'f_name', 'l_name', 'role_id'])->groupBy('role_id')->map(fn ($all) => $all->map(fn ($person) => OrderBoard::name($person)));

        return view('admin-views.team.roles', ['roles' => TeamDesk::roles(), 'people' => $people, 'may' => TeamDesk::mayMakeRoles()]);
    }

    public function addRole(Request $request): JsonResponse
    {
        abort_unless(TeamDesk::mayMakeRoles(), 403, __('admin.role_zone'));

        return $this->saidRole($request, $role = new AdminRole()) ?? self::done(__('panel.role_made', ['name' => $role->getRawOriginal('name')]), 'admin.team.roles');
    }

    public function saveRole(Request $request, $role): JsonResponse
    {
        return $this->saidRole($request, $role = self::one($role)) ?? self::done(__('panel.role_saved', ['name' => $role->getRawOriginal('name')]), 'admin.team.roles');
    }

    public function dropRole($role): JsonResponse
    {
        $role = self::one($role);

        return TeamDesk::dropRole($role) ? self::done(__('panel.role_deleted', ['name' => $role->getRawOriginal('name')]), 'admin.team.roles') : self::wrong(__('admin.role_used'));
    }

    private static function one($id): AdminRole
    {
        $role = AdminRole::findOrFail((int) $id);
        abort_unless(TeamDesk::mayChangeRole($role), 403, __($role->id === (int) auth('admin')->user()->role_id ? 'panel.role_own' : 'panel.role_above'));

        return $role;
    }

    private function saidRole(Request $request, AdminRole $role): ?JsonResponse
    {
        $names = array_map(fn ($name) => is_string($name) ? trim($name) : '', ['en' => $request->input('name_en'), 'ar' => $request->input('name_ar')]);
        foreach (array_filter($names) as $language => $name) {
            if (mb_strlen($name) < 2 || mb_strlen($name) > 60) {
                return self::wrong(__('panel.role_wrong_name'), "name_$language");
            }
            if (TeamDesk::taken($name, $role->id)) {
                return self::wrong(__('panel.role_wrong_taken'), "name_$language");
            }
        }
        if (!array_filter($names)) {
            return self::wrong(__('panel.role_wrong_name'), 'name_' . (app()->getLocale() === 'ar' ? 'ar' : 'en'));
        }
        $words = TeamDesk::wordsFor(array_filter((array) $request->input('parts'), 'is_string'), TeamDesk::words($role));
        if (!TeamDesk::boxes($words)) {
            return self::wrong(__('panel.role_wrong_none'));
        }
        TeamDesk::saveRole($role, $names, $words);

        return null;
    }

    // ------------------------------------------------------------- own account

    public function me()
    {
        return view('admin-views.team.me', ['me' => auth('admin')->user()]);
    }

    /** The email is what they sign in with and where a new password is sent, so changing it asks for the password. */
    public function saveMe(Request $request): JsonResponse
    {
        $me = Admin::findOrFail(auth('admin')->id());
        $request->merge(['phone' => People::phone($request->input('phone'))]);
        $validator = Validator::make($request->all(), [
            'f_name' => 'required|string|max:100', 'l_name' => 'nullable|string|max:100', 'image' => StoreProfile::PICTURE,
            'phone' => [...StoreProfile::PHONE, Rule::unique('admins', 'phone')->ignore($me->id)], 'email' => ['required', 'email', 'max:100', Rule::unique('admins', 'email')->ignore($me->id)],
        ], self::words() + ['f_name.*' => __('panel.team_wrong_name'), 'l_name.*' => __('panel.team_wrong_name')]);
        if ($validator->fails()) {
            return self::wrong($validator->errors()->first(), $validator->errors()->keys()[0]);
        }
        if ($request->input('email') !== $me->email && !self::knows($request, $me)) {
            return self::wrong(__('admin.me_wrong_email_now'), 'current');
        }
        TeamDesk::save($me, collect($validator->validated())->except('image')->all(), $request->file('image'));

        return self::done(__('panel.set_saved'), 'admin.settings');
    }

    /** Every other device is signed out; this one stays. */
    public function savePassword(Request $request): JsonResponse
    {
        $me = Admin::findOrFail(auth('admin')->id());
        if (!self::knows($request, $me)) {
            return self::wrong(__('admin.me_wrong_now'), 'current');
        }
        $validator = Validator::make($request->all(), ['password' => ['required', 'string', 'max:72', self::strong()], 'confirm_password' => 'required|same:password'],
            ['confirm_password.*' => __('panel.password_wrong_twice')] + self::words());
        if ($validator->fails()) {
            return self::wrong($validator->errors()->first(), $validator->errors()->keys()[0]);
        }
        $me->forceFill(['password' => bcrypt($request->input('password')), 'remember_token' => null, 'login_remember_token' => $token = Str::random(60)])->save();
        // The old cookie went with the old password: this device gets a new one.
        auth('admin')->login($me, $request->cookies->has(auth('admin')->getRecallerName()));
        SignedIn::mark('admin', $token);

        return self::done(__('panel.password_saved'), 'admin.settings');
    }

    private static function knows(Request $request, Admin $me): bool
    {
        return is_string($request->input('current')) && Hash::check($request->input('current'), (string) $me->password);
    }

    // ----------------------------------------------------------------- answers

    private static function done(string $message, string $to = 'admin.team.index'): JsonResponse
    {
        return response()->json(['message' => $message, 'to' => route($to)]);
    }

    private static function wrong(string $message, ?string $field = null): JsonResponse
    {
        return response()->json(['message' => $message, 'field' => $field], 422);
    }
}

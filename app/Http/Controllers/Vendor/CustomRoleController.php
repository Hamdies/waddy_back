<?php

namespace App\Http\Controllers\Vendor;

use App\CentralLogics\Helpers;
use App\Http\Controllers\Controller;
use App\Models\EmployeeRole;
use App\Models\Store;
use App\Models\VendorEmployee;
use App\Services\StoreTeamService;
use App\Support\StoreOwned;
use App\Support\VendorMenu;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** RD-6: what each role may open: the app's seven permissions, and under each the single pages. */
class CustomRoleController extends Controller
{
    public function create()
    {
        $store = Helpers::get_store_data();
        StoreTeamService::ensureStarters($store);

        return view('vendor-views.store.roles', [
            'store' => $store,
            'me' => auth('vendor_employee')->user(),
            'roles' => EmployeeRole::withoutGlobalScope('translate')->where('store_id', $store->id)->orderBy('id')->get(),
            'members' => VendorEmployee::where('store_id', $store->id)->get(['id', 'f_name', 'l_name', 'employee_role_id'])->groupBy('employee_role_id'),
            'parts' => self::parts($store),
        ]);
    }

    /** The pages this store has: permission => page => module keys. */
    public static function parts(Store $store): array
    {
        $type = $store->module?->module_type;
        $without = array_keys(array_filter([
            'pos' => !$store->pos_system,
            'addons' => !config("module.$type.add_on"),
            'reviews' => !$store->reviews_section,
            'riders' => !$store->self_delivery_system,
            'plan' => !VendorMenu::hasPlans($store),
        ]));

        return array_filter(array_map(fn ($pages) => array_diff_key($pages, array_flip($without)), StoreTeamService::PARTS));
    }

    public function store(Request $request): JsonResponse
    {
        $role = new EmployeeRole;
        $role->store_id = Helpers::get_store_id();

        return $this->save($request, $role);
    }

    public function update(Request $request, $id): JsonResponse
    {
        return $this->save($request, $this->role($id));
    }

    private function save(Request $request, EmployeeRole $role): JsonResponse
    {
        $parts = array_merge(...array_values(self::parts(Helpers::get_store_data())));
        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'min:2', 'max:60', Rule::unique('employee_roles')->where('store_id', $role->store_id)->ignore($role->id)],
            'parts' => 'required|array|min:1',
            'parts.*' => 'in:' . implode(',', array_keys($parts)),
        ], ['name.unique' => __('panel.role_wrong_taken'), 'name.*' => __('panel.role_wrong_name'), 'parts.*' => __('panel.role_wrong_none'), 'parts.*.*' => __('panel.role_wrong_none')]);
        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()->first()], 422);
        }

        // Pages the store does not have are not on the form: what the role had of them stays.
        $kept = array_diff(StoreTeamService::modulesOf($role), ...array_values($parts));
        $modules = array_values(array_unique([...$kept, ...array_merge(...array_values(array_intersect_key($parts, array_flip($request->input('parts'))))), ...StoreTeamService::ALWAYS]));
        if (!StoreTeamService::mayGive(auth('vendor_employee')->user(), $modules)) {
            return response()->json(['message' => translate('messages.team_more_than_you')], 422);
        }
        $name = trim($request->input('name'));
        // Older roles have a name per language; a new name replaces them all, as in the app.
        if ($role->exists && $name !== $role->name) {
            $role->translations()->delete();
        }
        $new = !$role->exists;
        $role->name = $name;
        $role->modules = json_encode($modules);
        $role->status = 1;
        $role->save();

        return response()->json(['message' => __($new ? 'panel.role_made' : 'panel.role_saved', ['name' => "\u{2068}$name\u{2069}"])]);
    }

    /** Only a role of the store's own making with nobody in it. */
    public function delete($id): JsonResponse
    {
        $role = $this->role($id);
        if ($role->system_key || VendorEmployee::where('employee_role_id', $role->id)->exists()) {
            return response()->json(['message' => translate('messages.team_role_in_use')], 422);
        }
        $role->translations()->delete();
        $role->delete();

        return response()->json(['message' => __('panel.role_deleted', ['name' => "\u{2068}$role->name\u{2069}"])]);
    }

    /** A role of this store; not your own, and none that may do more than you. */
    private function role($id): EmployeeRole
    {
        $role = StoreOwned::inPanel(EmployeeRole::withoutGlobalScope('translate'), $id);
        $me = auth('vendor_employee')->user();
        abort_if($me && $me->employee_role_id == $role->id, 403, translate('messages.team_own_role'));
        abort_unless(StoreTeamService::mayGive($me, StoreTeamService::modulesOf($role)), 403, translate('messages.team_more_than_you'));

        return $role;
    }

    /** A starter role in the reader's language; every other role by the name the store gave it. */
    public static function name(EmployeeRole $role): string
    {
        return in_array($role->system_key, ['manager', 'cashier', 'kitchen', 'picker'], true) && strcasecmp((string) $role->getRawOriginal('name'), $role->system_key) === 0
            ? __("panel.role_name_$role->system_key") : (string) $role->name;
    }
}

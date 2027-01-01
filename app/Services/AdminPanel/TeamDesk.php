<?php

namespace App\Services\AdminPanel;

use App\CentralLogics\Helpers;
use App\Models\Admin;
use App\Models\AdminRole;
use App\Support\AdminAccess;
use App\Support\StoreWords;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/** The people who run Waddy, and their roles (AD-6). A role keeps rights words; the form shows them as boxes named after the menu. */
class TeamDesk
{
    public const PER_PAGE = 50;

    /** The one role that may do everything. Nobody is given it here, and nobody with it is changed here. */
    public const OWNER = 1;

    /** Part of the menu => box => the rights words the box stands for. Every page asks for one of these words (AdminAccess, `module:`). */
    public const AREAS = [
        'orders' => ['orders' => ['order'], 'cashier' => ['pos']],
        'stores' => ['stores' => ['store'], 'plans' => ['subscription']],
        'products' => ['products' => ['item'], 'categories' => ['category'], 'units' => ['unit'], 'options' => ['attribute'], 'addons' => ['addon']],
        'people' => ['customers' => ['customer_management'], 'riders' => ['deliveryman']],
        'grow' => ['coupons' => ['coupon'], 'cashback' => ['cashback'], 'banners' => ['banner'], 'campaigns' => ['campaign'], 'ads' => ['advertisement'], 'push' => ['notification'], 'community' => ['community'], 'spots' => ['spots']],
        'money' => ['payouts' => ['withdraw_list'], 'payouts_auto' => ['disbursement', 'account'], 'rider_pay' => ['provide_dm_earning'], 'cash' => ['collect_cash'], 'reports' => ['report']],
        'settings' => ['settings' => ['settings'], 'zones' => ['zone'], 'kinds' => ['module'], 'team' => ['employee'], 'roles' => ['custom_role']],
    ];

    /** Boxes to think twice about. */
    public const STRONG = ['payouts', 'payouts_auto', 'settings', 'team', 'roles'];

    // ------------------------------------------------------------------ people

    /** Who the signed-in person may see: a person of one zone sees the people of that zone. */
    public static function people(): Builder
    {
        return Admin::query()->with(['role', 'zones'])->when(Scope::adminZone(), fn ($query, $zone) => $query->where('admins.zone_id', $zone));
    }

    /** @param  array{typed: string, role: ?int, zone: ?int}  $with */
    public static function filtered(array $with): Builder
    {
        return self::people()
            ->when($with['role'], fn ($query, $role) => $query->where('admins.role_id', $role))
            ->when($with['zone'], fn ($query, $zone) => $query->where('admins.zone_id', $zone))
            ->when($with['typed'] !== '', fn ($query) => People::named($query, $with['typed'], 'admins'))
            ->orderByRaw('case when admins.role_id = 1 then 0 else 1 end')->orderBy('admins.f_name')->orderBy('admins.id');
    }

    /** Not themselves, no owner, and nobody who may do more than they do. */
    public static function mayChange(Admin $person): bool
    {
        return $person->id !== auth('admin')->id() && (int) $person->role_id !== self::OWNER && AdminAccess::mayGiveRights(self::words($person->role));
    }

    /**
     * @param  array{name?: string, f_name?: string, l_name?: ?string, phone: string, email: string, role_id?: int, zone_id?: ?int, password?: ?string}  $said
     */
    public static function save(Admin $person, array $said, ?UploadedFile $photo): void
    {
        $password = $said['password'] ?? null;
        if (isset($said['name'])) {
            [$said['f_name'], $said['l_name']] = array_pad(preg_split('/\s+/u', trim($said['name']), 2), 2, null);
        }
        $person->forceFill(collect($said)->except(['name', 'password'])->all());
        if ($photo) {
            $person->image = Helpers::upload('admin/', 'png', $photo);
            $old = $person->getRawOriginal('image');
        } elseif (!$person->exists) {
            $person->image = 'def.png';
        }
        if ($password) {
            $person->password = bcrypt($password);
            self::forget($person);
        } elseif (!$person->exists) {
            $person->is_logged_in = 0;
        }
        $person->save();
        self::dropPhoto($old ?? null);
    }

    public static function photo(Admin $person): ?string
    {
        return in_array((string) $person->getRawOriginal('image'), ['', 'def.png'], true) ? null : $person->image_full_url;
    }

    /** Signs somebody out on every device: AdminMiddleware asks for these at their next click. */
    public static function signOut(Admin $person): void
    {
        self::forget($person);
        $person->save();
    }

    private static function forget(Admin $person): void
    {
        $person->forceFill(['remember_token' => null, 'login_remember_token' => null, 'is_logged_in' => 0]);
    }

    /** Without an account the next click leads to the sign-in page. Their open chats wait for somebody else. */
    public static function drop(Admin $person): void
    {
        DB::transaction(function () use ($person) {
            DB::table('conversations')->where('assignee_admin_id', $person->id)->update(['assignee_admin_id' => null]);
            DB::table('storages')->where('data_type', Admin::class)->where('data_id', (string) $person->id)->delete();
            $person->delete();
        });
        self::dropPhoto($person->getRawOriginal('image'));
    }

    private static function dropPhoto(?string $photo): void
    {
        if (!in_array((string) $photo, ['', 'def.png'], true)) {
            Helpers::check_and_delete('admin/', $photo);
        }
    }

    // ------------------------------------------------------------------- roles

    /** Every role but the owner's. */
    public static function roles(): Collection
    {
        return AdminRole::where('id', '!=', self::OWNER)->orderBy('id')->get();
    }

    /** @return list<string> */
    public static function words(?AdminRole $role): array
    {
        return array_values((array) json_decode($role?->modules ?? '[]', true));
    }

    /** The boxes that are ticked for these rights. @return list<string> */
    public static function boxes(array $words): array
    {
        return array_keys(array_filter(array_merge(...array_values(self::AREAS)), fn ($own) => (bool) array_intersect($own, $words)));
    }

    /**
     * What a role may open, short: "Orders" when the whole part is open, else "Money: Reports, Cash".
     *
     * @return list<string>
     */
    public static function summary(array $words): array
    {
        $open = self::boxes($words);
        $lines = [];
        foreach (self::AREAS as $area => $boxes) {
            $some = array_values(array_intersect(array_keys($boxes), $open));
            if ($some) {
                $lines[] = __("admin.$area") . (count($some) < count($boxes) ? ': ' . implode(__('admin.role_and'), array_map(fn ($box) => __("admin.may_$box"), $some)) : '');
            }
        }

        return $lines;
    }

    /** The boxes as ticked become words. What the form does not show, or the signed-in person may not give, stays as it was. */
    public static function wordsFor(array $ticked, array $before = []): array
    {
        $words = array_diff($before, ...array_values(array_merge(...array_values(self::AREAS))));
        foreach (array_merge(...array_values(self::AREAS)) as $box => $own) {
            $words = array_merge($words, AdminAccess::mayGiveRights($own) ? (in_array($box, $ticked, true) ? $own : []) : array_intersect($own, $before));
        }

        return array_values(array_unique($words));
    }

    /** A role counts for people in every zone, so a person of one zone does not change it. */
    public static function mayMakeRoles(): bool
    {
        return Scope::adminZone() === null;
    }

    public static function mayChangeRole(AdminRole $role): bool
    {
        return self::mayMakeRoles() && $role->id !== self::OWNER && $role->id !== (int) auth('admin')->user()->role_id && AdminAccess::mayGiveRights(self::words($role));
    }

    /** Is the name used by another role, in either language? */
    public static function taken(string $name, ?int $but): bool
    {
        $name = mb_strtolower(trim($name));

        return AdminRole::withoutGlobalScopes()->when($but, fn ($query) => $query->where('id', '!=', $but))->get()
            ->contains(fn ($role) => in_array($name, array_map(fn ($each) => mb_strtolower(trim($each)), [(string) $role->getRawOriginal('name'), ...array_values(StoreWords::written($role, 'name'))]), true));
    }

    public static function saveRole(AdminRole $role, array $names, array $words): void
    {
        DB::transaction(function () use ($role, $names, $words) {
            $role->forceFill(['name' => $names['en'] ?: $names['ar'], 'modules' => json_encode($words)]);
            $role->exists || $role->status = 1;
            $role->save(); // it needs a number before its translations
            StoreWords::write($role, 'name', $names);
            $role->save();
        });
    }

    public static function dropRole(AdminRole $role): bool
    {
        return DB::transaction(function () use ($role) {
            if (DB::table('admins')->where('role_id', $role->id)->lockForUpdate()->exists()) {
                return false;
            }
            DB::table('translations')->where('translationable_type', AdminRole::class)->where('translationable_id', $role->id)->delete();

            return (bool) $role->delete();
        });
    }
}

<?php

namespace App\Services;

use App\Http\Controllers\Vendor\EmployeeController;
use App\Mail\PasswordResetRequestMail;
use App\Models\Store;
use App\Models\Vendor;
use App\Models\VendorEmployee;
use App\Support\VendorLanguage;
use Illuminate\Auth\Recaller;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Signing in to the store dashboard. Owners and their team use the same page:
 * who someone is follows from the email or phone number. Someone who is both
 * comes in as the owner.
 */
class StoreSignIn
{
    private const LINK_MINUTES = 60;

    /** @return Collection<int, Vendor|VendorEmployee> owners first */
    public static function who(string $typed): Collection
    {
        $typed = trim($typed);
        if (str_contains($typed, '@')) {
            [$column, $values] = ['email', [$typed]];
        } else {
            // Numbers are stored however they were typed: +20…, 20… or 0….
            $phone = StoreTeamService::phone($typed);
            $digits = ltrim($phone, '+');
            if (strlen($digits) < 8) {
                return collect();
            }
            [$column, $values] = ['phone', array_merge([$phone, $digits], str_starts_with($digits, '20') ? ['0' . substr($digits, 2)] : [])];
        }

        return Vendor::whereIn($column, $values)->limit(5)->get()->toBase()
            ->concat(VendorEmployee::whereIn($column, $values)->limit(5)->get());
    }

    /** @return Collection<int, Vendor|VendorEmployee> those with this password */
    public static function withPassword(string $typed, string $password): Collection
    {
        $who = self::who($typed);
        if ($who->isEmpty()) {
            Hash::check($password, '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi'); // takes as long as for a known address
        }

        return $who->filter(fn ($one) => $one->password && Hash::check($password, $one->password))->values();
    }

    /**
     * Lets the first of these people in who may come in.
     *
     * @param  Collection<int, Vendor|VendorEmployee>  $who
     * @return array{url?: string, error?: string} error is a word of panel.php
     */
    public static function enter(Collection $who, bool $remember): array
    {
        $errors = [];
        foreach ($who as $person) {
            $error = self::refuses($person);
            if (!$error) {
                return ['url' => self::open($person, $remember)];
            }
            $errors[] = $error;
        }

        return ['error' => $errors[0] ?? 'sign_wrong'];
    }

    private static function refuses(Vendor|VendorEmployee $person): ?string
    {
        $store = self::store($person);
        if (!$store || ($store->module?->module_type === 'rental' && !addon_published_status('Rental'))) {
            return 'sign_no_store';
        }
        if ($person instanceof Vendor) {
            // Without a plan the next page is the payment.
            return $store->store_business_model !== 'none' && !$person->status ? 'sign_no_account' : null;
        }

        return match (true) {
            in_array($store->store_business_model, ['none', 'unsubscribed'], true) || !$store->status => 'sign_no_open',
            isset($person->status) && !$person->status => 'sign_no_person',
            default => null,
        };
    }

    private static function open(Vendor|VendorEmployee $person, bool $remember): string
    {
        $store = self::store($person);
        if ($person instanceof Vendor && $store->store_business_model === 'none') {
            session(['store_without_plan' => $store->id]);

            return route('vendor.sign-in.plan');
        }

        $guard = $person instanceof Vendor ? 'vendor' : 'vendor_employee';
        if ($guard === 'vendor_employee') {
            $person->is_logged_in = 1;
        }
        $person->login_remember_token ??= Str::random(60);
        $person->save();
        Auth::guard($guard)->login($person, $remember);
        session(['login_remember_token' => $person->login_remember_token]);
        VendorLanguage::keep();

        $before = (string) session()->pull('url.intended');
        if (str_starts_with($before, url('/vendor-panel/'))) {
            return $before;
        }

        return route($store->module?->module_type === 'rental' ? 'vendor.providerDashboard' : 'vendor.dashboard');
    }

    /**
     * "Stay signed in": the browser came back after its session ended. Not
     * when the password was changed since.
     */
    public static function returned(string $guard): void
    {
        $auth = Auth::guard($guard);
        if (!$auth->viaRemember() || session()->has('login_remember_token')) {
            return;
        }
        $person = $auth->user();
        $cookie = new Recaller((string) request()->cookies->get($auth->getRecallerName()));
        if (hash_equals((string) $person->getAuthPassword(), (string) $cookie->hash())) {
            session(['login_remember_token' => $person->login_remember_token]);
        }
    }

    /** Sends a link for a new password, if a store or its team has this address. False when no mail can go out. */
    public static function sendLink(string $email): bool
    {
        if (!config('mail.status')) {
            return false;
        }
        $person = str_contains($email, '@') ? self::who($email)->first() : null;
        if (!$person || ($person instanceof VendorEmployee && EmployeeController::email($person) === '')) {
            return true;
        }
        $token = Str::random(60);
        $mine = ['email' => $person->email, 'created_by' => $person instanceof Vendor ? 'vendor' : 'vendor_employee'];
        DB::table('password_resets')->where($mine)->delete();
        DB::table('password_resets')->insert($mine + ['token' => $token, 'created_at' => now()]);

        return (bool) rescue(function () use ($person, $token) {
            Mail::to($person->email)->send(new PasswordResetRequestMail(route('change-password', ['token' => $token]), $person->f_name));

            return true;
        }, false);
    }

    /** Whose link this is, while it can be used. */
    public static function ofLink(string $token): Vendor|VendorEmployee|null
    {
        $row = $token === '' ? null : DB::table('password_resets')->where('token', $token)->whereIn('created_by', ['vendor', 'vendor_employee'])->first();
        if (!$row || !$row->email || Carbon::parse($row->created_at)->diffInMinutes(now()) >= self::LINK_MINUTES) {
            return null;
        }

        return ($row->created_by === 'vendor' ? Vendor::query() : VendorEmployee::query())->where('email', $row->email)->first();
    }

    /** The new password ends every other sign-in, in the dashboard and the app. */
    public static function newPassword(Vendor|VendorEmployee $person, string $password): void
    {
        $person->password = bcrypt($password);
        $person->login_remember_token = Str::random(60);
        $person->remember_token = Str::random(60);
        $person->auth_token = null;
        $person->save();
        DB::table('password_resets')->where(['email' => $person->email, 'created_by' => $person instanceof Vendor ? 'vendor' : 'vendor_employee'])->delete();
    }

    private static function store(Vendor|VendorEmployee $person): ?Store
    {
        return Store::withoutGlobalScopes()->where($person instanceof Vendor ? 'vendor_id' : 'id', $person instanceof Vendor ? $person->id : $person->store_id)->orderBy('id')->first();
    }
}

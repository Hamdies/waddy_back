<?php

namespace App\Support;

use App\CentralLogics\Helpers;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Recaller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;

/**
 * Staying signed in to the admin and the store dashboard.
 *
 * A browser that chose to stay comes back by its cookie after the session
 * ended (Laravel's "remember me"). Every sign-in also keeps the person's
 * login_remember_token in the session, one for each guard; changing that token
 * ends all sign-ins, as a new password does.
 */
class SignedIn
{
    private const GUARDS = ['admin', 'vendor', 'vendor_employee'];
    private const DOOR = 'admin_door';

    public static function mark(string $guard, ?string $token): void
    {
        session(["signed_in_$guard" => $token]);
    }

    /** False after the password changed or somebody signed this person out everywhere. */
    public static function holds(string $guard): bool
    {
        // Sessions from before each guard had its own key.
        $kept = session()->has("signed_in_$guard") ? session("signed_in_$guard") : session('login_remember_token');

        return $kept === Auth::guard($guard)->user()->login_remember_token;
    }

    /** Listens to every sign-in. One by the cookie counts while the password is still the same, and starts the cookie's time anew. */
    public static function returned(Login $event): void
    {
        $auth = in_array($event->guard, self::GUARDS, true) ? Auth::guard($event->guard) : null;
        if (!$auth?->viaRemember()) {
            return;
        }
        $name = $auth->getRecallerName();
        $cookie = (string) request()->cookies->get($name);
        if (!hash_equals((string) $event->user->getAuthPassword(), (string) (new Recaller($cookie))->hash())) {
            self::mark($event->guard, '');

            return;
        }
        self::mark($event->guard, $event->user->login_remember_token);
        Cookie::queue($name, $cookie, config("auth.guards.{$event->guard}.remember", 60 * 24 * 400));
    }

    /** Ends this sign-in only: not the person's other devices, and not the other dashboard in this browser. */
    public static function out(string $guard): void
    {
        Auth::guard($guard)->logoutCurrentDevice();
        session()->forget("signed_in_$guard");
        $others = array_filter(self::GUARDS, fn ($one) => $one !== $guard && session()->has(Auth::guard($one)->getName()));
        $others ? session()->regenerate(true) : session()->invalidate();
        session()->regenerateToken();
    }

    // -------------------------------------------------- the admin's language

    /** The session forgets it, so a cookie keeps it too. */
    public static function keepLanguage(): void
    {
        Cookie::queue('admin_language', session('local') . ' ' . session('site_direction'), 60 * 24 * 400);
    }

    public static function restoreLanguage(): void
    {
        if (!session()->has('local') && preg_match('/^([a-z]{2}(?:[-_]\w{2,4})?) (ltr|rtl)$/i', (string) request()->cookie('admin_language'), $was)) {
            session(['local' => $was[1], 'site_direction' => $was[2]]);
        }
    }

    // ------------------------------------------------ the admin's sign-in page

    /** The address of that page is a secret: only a browser that has used it is led back to it. */
    public static function keepDoor(string $role): void
    {
        Cookie::queue(self::DOOR, $role === 'admin' ? 'admin_login_url' : 'admin_employee_login_url', 60 * 24 * 400);
    }

    public static function door(Request $request): ?string
    {
        $door = $request->cookie(self::DOOR);
        if (!in_array($door, ['admin_login_url', 'admin_employee_login_url'], true)) {
            return null;
        }
        // A page somebody opened, not one that a page asks for by itself.
        if ($request->isMethod('GET') && !$request->ajax() && !$request->expectsJson() && $request->header('Sec-Fetch-Dest', 'document') === 'document') {
            session(['url.intended' => $request->fullUrl()]);
        }

        return route('login', [Helpers::get_login_url($door)]);
    }

    /** Where they were before the sign-in ended. */
    public static function wanted(): ?string
    {
        $before = (string) session()->pull('url.intended');

        return str_starts_with($before, url('/admin') . '/') ? $before : null;
    }
}

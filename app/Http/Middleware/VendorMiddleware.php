<?php

namespace App\Http\Middleware;

use App\CentralLogics\Helpers;
use App\Services\StoreSignIn;
use App\Support\VendorLanguage;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class VendorMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure  $next
     * @return mixed
     */
    public function handle(Request $request, Closure $next)
    {
        foreach (['vendor', 'vendor_employee'] as $guard) {
            if (!Auth::guard($guard)->check()) {
                continue;
            }
            $me = Auth::guard($guard)->user();
            if ($guard === 'vendor' && !$me->status) {
                return $this->out($guard, 'sign_no_account');
            }
            // Access switched off on the team page counts here too, not only in the app.
            if ($guard === 'vendor_employee' && (isset($me->status) && !$me->status)) {
                return $this->out($guard, 'sign_no_person');
            }
            if ($guard === 'vendor_employee' && !$me->store?->status) {
                return $this->out($guard, 'sign_no_open');
            }
            StoreSignIn::returned($guard);
            // Changed with the password, which ends every other sign-in.
            if (session('login_remember_token') !== $me->login_remember_token || ($guard === 'vendor_employee' && $me->is_logged_in == 0)) {
                return $this->out($guard, 'sign_ended');
            }

            return $next($request);
        }

        // Only a browser a store has used before is shown where to sign in.
        return VendorLanguage::known() ? redirect()->guest($this->door())->with('panel_said', __('panel.sign_ended')) : redirect()->route('home');
    }

    private function out(string $guard, string $words)
    {
        $words = __("panel.$words");
        VendorLanguage::keep();
        Auth::guard($guard)->logout();
        session()->invalidate();
        session()->regenerateToken();

        return redirect($this->door())->with('panel_said', $words);
    }

    private function door(): string
    {
        return route('login', [Helpers::get_login_url('store_login_url')]);
    }
}

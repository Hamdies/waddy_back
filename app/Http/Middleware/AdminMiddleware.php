<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Support\AdminAccess;
use App\Support\SignedIn;
use Brian2694\Toastr\Facades\Toastr;


class AdminMiddleware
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
        $me = Auth::guard('admin')->user();
        if ($me && ($me->is_logged_in == 0 || !SignedIn::holds('admin'))) {
            SignedIn::out('admin');
        }

        if (Auth::guard('admin')->check()) {
            $route = $request->route();
            if (!AdminAccess::allows($route)) {
                return $this->refuse($request, translate('messages.access_denied'));
            }
            if (AdminAccess::changes($route) && !AdminAccess::isOwnClick($request)) {
                return $this->refuse($request, translate('messages.use_the_button_on_the_page'));
            }
            return $next($request);
        }
        if ($request->expectsJson()) {
            return response()->json(['message' => __('panel.sign_ended')], 401);
        }
        $door = SignedIn::door($request);

        return $door ? redirect($door)->withErrors([__('panel.sign_ended')]) : redirect()->route('home');
    }

    /** Nothing happened: say so, on the page they came from or on the dashboard. */
    private function refuse(Request $request, string $message)
    {
        if ($request->expectsJson() || $request->ajax()) {
            return response()->json(['message' => $message, 'errors' => [['code' => 'denied', 'message' => $message]]], 403);
        }
        Toastr::error($message);
        $from = (string) $request->headers->get('referer');
        $ours = parse_url($from, PHP_URL_HOST) === $request->getHost() && $from !== $request->fullUrl();

        return $ours ? redirect()->to($from) : redirect()->route('admin.dashboard');
    }
}

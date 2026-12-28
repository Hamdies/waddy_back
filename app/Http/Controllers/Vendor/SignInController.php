<?php

namespace App\Http\Controllers\Vendor;

use App\CentralLogics\Helpers;
use App\Http\Controllers\Controller;
use App\Models\BusinessSetting;
use App\Models\Store;
use App\Services\StoreSignIn;
use App\Services\StoreTeamService;
use App\Support\VendorLanguage;
use App\Traits\PhoneOtp;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;

/** The store dashboard's sign-in: a password, a code to the phone, and a new password (RD-9). */
class SignInController extends Controller
{
    use PhoneOtp;

    public function show(Request $request)
    {
        if (auth('vendor')->check() || auth('vendor_employee')->check()) {
            return to_route('vendor.dashboard');
        }
        $this->speak($request);

        return view('vendor-views.auth.sign-in', $this->page());
    }

    /** From the link in the mail. */
    public function newPassword(string $token, Request $request)
    {
        $this->speak($request);
        $person = StoreSignIn::ofLink($token);
        if (!$person) {
            return to_route('login', [Helpers::get_login_url('store_login_url')])->with('sign_step', 'forgot')->with('panel_said', __('panel.sign_link_old'));
        }

        return view('vendor-views.auth.new-password', $this->page() + ['token' => $token, 'email' => $person->email]);
    }

    public function password(Request $request): JsonResponse
    {
        [$typed, $password] = [trim((string) $request->input('who')), (string) $request->input('password')];
        if ($typed === '' || $password === '') {
            return $this->wrong('sign_empty');
        }
        // A whole store often shares one address on the internet, so mostly the account counts.
        $limits = ['store-sign-in:' . sha1(mb_strtolower($typed)) . $request->ip() => 5, 'store-sign-in:' . $request->ip() => 30];
        if ($wait = $this->mustWait($limits)) {
            return $wait;
        }
        $who = StoreSignIn::withPassword($typed, $password);
        if ($who->isEmpty()) {
            foreach (array_keys($limits) as $key) {
                RateLimiter::hit($key, 120);
            }

            return $this->wrong('sign_wrong');
        }
        RateLimiter::clear(array_key_first($limits));

        return $this->enter($who, $request);
    }

    public function sendCode(Request $request): JsonResponse
    {
        $limits = ['store-code:' . $request->ip() => 10];
        if ($wait = $this->mustWait($limits)) {
            return $wait;
        }
        RateLimiter::hit(array_key_first($limits), 600);
        $phone = $this->phone($request);
        if (!$phone || StoreSignIn::who($phone)->isEmpty()) {
            return $this->wrong('sign_no_phone');
        }
        $answer = $this->send_phone_otp($phone, $request->input('channel') === 'sms' ? 'sms' : null);
        if ($answer->getStatusCode() !== 200) {
            return $this->told($answer);
        }

        return response()->json(['message' => __($answer->getData()->otp_channel === 'whatsapp' ? 'panel.sign_sent_whatsapp' : 'panel.sign_sent_sms', ['phone' => "\u{2066}$phone\u{2069}"]), 'wait' => $answer->getData()->resend_in]);
    }

    public function code(Request $request): JsonResponse
    {
        $phone = $this->phone($request);
        $limits = ["store-code-try:$phone" => 10, 'store-code-try:' . $request->ip() => 30];
        if ($wait = $this->mustWait($limits)) {
            return $wait;
        }
        foreach (array_keys($limits) as $key) {
            RateLimiter::hit($key, 600);
        }
        $code = (string) $request->input('code');
        $who = $phone ? StoreSignIn::who($phone) : collect();
        if ($who->isEmpty() || !preg_match('/^\d{6}$/', $code) || !DB::table('phone_verifications')->where('phone', $phone)->exists()) {
            return $this->wrong('sign_code_wrong');
        }
        if ($error = $this->check_phone_otp($phone, $code)) {
            return $this->told($error);
        }
        DB::table('phone_verifications')->where('phone', $phone)->delete();

        return $this->enter($who, $request);
    }

    /** The answer does not say whether a store has this address. */
    public function forgot(Request $request): JsonResponse
    {
        $email = trim((string) $request->input('email'));
        if (Validator::make(['email' => $email], ['email' => 'required|email|max:190'])->fails()) {
            return $this->wrong('sign_email_wrong');
        }
        $limits = ['store-link:' . sha1(mb_strtolower($email)) => 3, 'store-link:' . $request->ip() => 10];
        if ($wait = $this->mustWait($limits)) {
            return $wait;
        }
        foreach (array_keys($limits) as $key) {
            RateLimiter::hit($key, 900);
        }

        return StoreSignIn::sendLink($email) ? response()->json(['message' => __('panel.sign_link_sent', ['email' => "\u{2068}$email\u{2069}"])]) : $this->wrong('sign_no_mail');
    }

    public function saveNewPassword(Request $request): JsonResponse
    {
        $person = StoreSignIn::ofLink((string) $request->input('token'));
        if (!$person) {
            return $this->wrong('sign_link_old');
        }
        if (Validator::make($request->all(), ['password' => ['required', 'string', 'max:72', EmployeeController::password()]])->fails()) {
            return $this->wrong('password_wrong');
        }
        StoreSignIn::newPassword($person, (string) $request->input('password'));
        session()->flash('panel_said', __('panel.password_saved'));

        return $this->enter(collect([$person]), $request);
    }

    /** An owner whose store has no plan yet chooses and pays one first. */
    public function plan()
    {
        $store = Store::withoutGlobalScopes()->find(session('store_without_plan'));
        if (!$store) {
            return to_route('login', [Helpers::get_login_url('store_login_url')]);
        }

        return view('vendor-views.auth.register-subscription-payment', [
            'package_id' => $store->package_id, 'store_id' => $store->id, 'payment_methods' => Helpers::getActivePaymentGateways(),
            'free_trial_settings' => BusinessSetting::whereIn('key', ['subscription_free_trial_days', 'subscription_free_trial_type', 'subscription_free_trial_status'])->pluck('value', 'key'),
        ]);
    }

    private function enter($who, Request $request): JsonResponse
    {
        $result = StoreSignIn::enter($who, $request->boolean('stay'));

        return isset($result['url']) ? response()->json($result) : $this->wrong($result['error']);
    }

    private function speak(Request $request): void
    {
        VendorLanguage::restore();
        if ($request->filled('lang')) {
            VendorLanguage::choose((string) $request->query('lang'));
        }
        $all = VendorLanguage::all();
        $code = session('vendor_local') ?? array_key_first(array_filter($all, fn ($direction, $code) => $code === app()->getLocale(), ARRAY_FILTER_USE_BOTH)) ?? 'en';
        // The pages behind the sign-in, and its own questions, then speak the same language.
        session(['vendor_local' => $code, 'vendor_site_direction' => $all[$code] ?? 'ltr']);
        app()->setLocale($code);
    }

    private function page(): array
    {
        $settings = BusinessSetting::whereIn('key', ['phone', 'toggle_store_registration'])->pluck('value', 'key');

        return [
            'direction' => session('vendor_site_direction', 'ltr'),
            'languages' => array_diff(array_keys(VendorLanguage::all()), [app()->getLocale()]),
            'support' => strlen(preg_replace('/\D/', '', (string) ($settings['phone'] ?? ''))) > 6 ? $settings['phone'] : null,
            'canJoin' => (string) ($settings['toggle_store_registration'] ?? '0') === '1',
        ];
    }

    private function phone(Request $request): ?string
    {
        $phone = StoreTeamService::phone((string) $request->input('phone'));

        return preg_match('/^\+?\d{8,15}$/', $phone) ? $phone : null;
    }

    private function mustWait(array $limits): ?JsonResponse
    {
        foreach ($limits as $key => $most) {
            if (RateLimiter::tooManyAttempts($key, $most)) {
                return response()->json(['message' => __('panel.sign_wait', ['min' => max(1, (int) ceil(RateLimiter::availableIn($key) / 60))])], 429);
            }
        }

        return null;
    }

    /** The code sender's own answers, in the dashboard's words. */
    private function told(JsonResponse $answer): JsonResponse
    {
        $error = $answer->getData()->errors[0] ?? null;

        return match ($error?->code) {
            'otp_block_time', 'otp_temp_blocked' => $this->wrong('sign_code_blocked'),
            'otp_expired' => $this->wrong('sign_code_old'),
            default => $answer->getStatusCode() === 404 ? $this->wrong('sign_code_wrong') : response()->json(['message' => $error->message ?? __('panel.failed')], 422),
        };
    }

    private function wrong(string $words): JsonResponse
    {
        return response()->json(['message' => __("panel.$words"), 'why' => $words], 422);
    }
}

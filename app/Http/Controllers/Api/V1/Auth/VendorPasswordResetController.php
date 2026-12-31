<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\CentralLogics\Helpers;
use App\Http\Controllers\Controller;
use Carbon\CarbonInterval;
use App\Models\Vendor;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class VendorPasswordResetController extends Controller
{
    private const OWNER = 'vendor_app';
    private const MAX_WRONG = 5;
    private const BLOCK_MINUTES = 10;
    private const VALID_MINUTES = 15;

    public function reset_password_request(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'email' => 'required',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::error_processor($validator)], 403);
        }

        $vendor = Vendor::Where(['email' => $request['email']])->first();

        if (isset($vendor)) {
            if ($blocked = $this->blocked($vendor->email)) {
                return $blocked;
            }
            $token = random_int(100000, 999999);
            $last = $this->codes($vendor->email)->first();
            // Wrong tries carry over to the new code, so asking for codes
            // again and again does not buy more guesses.
            $carry = $last && !$last->temp_block_time && Carbon::parse($last->created_at)->gt(now()->subMinutes(self::BLOCK_MINUTES));
            DB::table('password_resets')->updateOrInsert(
                ['email' => $vendor->email, 'created_by' => self::OWNER],
                [
                    'token' => $token,
                    'created_at' => now(),
                    'otp_hit_count' => $carry ? $last->otp_hit_count : 0,
                    'is_temp_blocked' => 0,
                    'temp_block_time' => null,
                ]
            );
            try {
                $sent = (bool) config('mail.status');
                if ($sent) {
                    Mail::to($vendor['email'])->send(new \App\Mail\PasswordResetMail($token));
                }
            } catch (\Throwable $e) {
                report($e);
                $sent = false;
            }
            return $sent
                ? response()->json(['message' => 'Email sent successfully.'], 200)
                : response()->json(['errors' => [
                    ['code' => 'mail', 'message' => translate('messages.reset_mail_not_sent')]
                ]], 405);
        }
        return response()->json(['errors' => [
            ['code' => 'not-found', 'message' => 'Email not found!']
        ]], 404);
    }

    public function verify_token(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'email' => 'required|exists:vendors,email',
            'reset_token'=> 'required'
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::error_processor($validator)], 403);
        }

        return $this->refuse($request) ?? response()->json(['message' => translate('OTP found, you can proceed')], 200);
    }

    public function reset_password_submit(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'email' => 'required|exists:vendors,email',
            'reset_token'=> 'required',
            'password' => ['required', Password::min(8)->mixedCase()->letters()->numbers()->symbols()->uncompromised()],
            'confirm_password'=> 'required|same:password',
        ],

        [
            'password.required' => translate('The password is required'),
            'password.min_length' => translate('The password must be at least :min characters long'),
            'password.mixed' => translate('The password must contain both uppercase and lowercase letters'),
            'password.letters' => translate('The password must contain letters'),
            'password.numbers' => translate('The password must contain numbers'),
            'password.symbols' => translate('The password must contain symbols'),
            'password.uncompromised' => translate('The password is compromised. Please choose a different one'),
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::error_processor($validator)], 403);
        }
        if ($refused = $this->refuse($request)) {
            return $refused;
        }
        $email = Vendor::where('email', $request['email'])->value('email');
        // Logs out every phone: login no longer rotates the token.
        DB::table('vendors')->where('email', $email)->update([
            'password' => bcrypt($request['password']),
            'auth_token' => null,
        ]);
        $this->codes($email)->delete();
        return response()->json(['message' => translate('Password changed successfully.')], 200);
    }

    /** The code of this store login, apart from customer, admin and dashboard resets with the same email. */
    private function codes(string $email): Builder
    {
        return DB::table('password_resets')->where(['email' => $email, 'created_by' => self::OWNER]);
    }

    /**
     * Null when the code is right, else the answer to send. Both steps count
     * wrong codes on the code itself: request limits go by address and by
     * fields the caller fills in, so they do not stop guessing.
     */
    private function refuse(Request $request): ?JsonResponse
    {
        $email = Vendor::where('email', $request['email'])->value('email');
        if ($blocked = $this->blocked($email)) {
            return $blocked;
        }
        $invalid = response()->json(['errors' => [
            ['code' => 'reset_token', 'message' => translate('messages.invalid_otp')]
        ]], 400);

        $row = $this->codes($email)->first();
        if (!$row || Carbon::parse($row->created_at)->lt(now()->subMinutes(self::VALID_MINUTES))) {
            return $invalid;
        }
        // Counted before looking at the code, in one statement, so many
        // requests at the same moment do not get extra guesses.
        if (!$this->codes($email)->where('otp_hit_count', '<', self::MAX_WRONG)->increment('otp_hit_count')) {
            return $invalid;
        }
        $code = $request['reset_token'];
        if (is_scalar($code) && hash_equals((string) $row->token, (string) $code)) {
            $this->codes($email)->where('otp_hit_count', '>', 0)->decrement('otp_hit_count');
            return null;
        }
        // The last wrong one also ends the code: after the wait a new one is needed.
        $ended = $this->codes($email)->where('otp_hit_count', '>=', self::MAX_WRONG)
            ->update(['token' => Str::random(60), 'is_temp_blocked' => 1, 'temp_block_time' => now()]);
        return $ended ? $this->tooMany() : $invalid;
    }

    private function blocked(string $email): ?JsonResponse
    {
        $since = $this->codes($email)->value('temp_block_time');
        $until = $since ? Carbon::parse($since)->addMinutes(self::BLOCK_MINUTES) : null;
        if (!$until || $until->isPast()) {
            return null;
        }
        $wait = CarbonInterval::seconds((int) ceil(abs(now()->diffInSeconds($until))))->cascade()->forHumans();
        return response()->json(['errors' => [
            ['code' => 'otp_block_time', 'message' => translate('messages.please_try_again_after_') . $wait]
        ]], 405);
    }

    private function tooMany(): JsonResponse
    {
        return response()->json(['errors' => [
            ['code' => 'otp_temp_blocked', 'message' => translate('messages.Too_many_attemps')]
        ]], 405);
    }
}

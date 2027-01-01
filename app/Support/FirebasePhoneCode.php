<?php

namespace App\Support;

use App\Models\BusinessSetting;
use App\Services\AdminPanel\People;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * The one place a Firebase SMS code is checked. Google only says that *a* code
 * was right; whose phone it was is in its answer, and has to be the phone the
 * caller is asking about. Without that, anyone could verify their own number
 * and be signed in as somebody else (AU-01).
 */
class FirebasePhoneCode
{
    private const URL = 'https://identitytoolkit.googleapis.com/v1/accounts:signInWithPhoneNumber?key=';

    /** Null when this code proves this phone; otherwise what to tell the caller. */
    public static function problem(?string $session, ?string $phone, ?string $code): ?string
    {
        $key = BusinessSetting::where('key', 'firebase_web_api_key')->first()?->value ?? '';

        try {
            $answer = Http::timeout(15)->post(self::URL . $key, [
                'sessionInfo' => $session,
                'phoneNumber' => $phone,
                'code' => $code,
            ]);
        } catch (ConnectionException) {
            return translate('messages.failed_to_verify_otp');
        }

        if ($error = $answer->json('error')) {
            return $error['message'] ?? translate('messages.failed_to_verify_otp');
        }

        // Google always answers in full (+2010…); only what the app typed is tidied.
        $verified = $answer->successful() ? $answer->json('phoneNumber') : null;
        if (!is_string($verified) || $verified === '' || $verified !== People::phone($phone)) {
            if ($verified) {
                Log::warning('Firebase code belongs to another phone', ['ip' => request()->ip(), 'path' => request()->path()]);
            }

            return translate('messages.failed_to_verify_otp');
        }

        return null;
    }
}

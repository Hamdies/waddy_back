<?php

namespace App\Services;

use App\Models\BusinessSetting;
use Illuminate\Support\Facades\File;

/** The small file with which a browser gets notifications while no page is open. It holds the web keys, so it is written when they change. */
class FirebaseWorker
{
    public static function write(): void
    {
        $keys = json_decode((string) BusinessSetting::withoutGlobalScopes()->where('key', 'fcm_credentials')->value('value'), true) ?: [];
        $config = json_encode(collect(['apiKey', 'authDomain', 'projectId', 'storageBucket', 'messagingSenderId', 'appId', 'measurementId'])->mapWithKeys(fn ($part) => [$part => (string) ($keys[$part] ?? '')]), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        try {
            File::put(base_path('firebase-messaging-sw.js'), <<<JS
                importScripts('https://www.gstatic.com/firebasejs/8.3.2/firebase-app.js');
                importScripts('https://www.gstatic.com/firebasejs/8.3.2/firebase-messaging.js');

                firebase.initializeApp($config);

                const messaging = firebase.messaging();
                messaging.setBackgroundMessageHandler(function (payload) {
                    return self.registration.showNotification(payload.data.title, {
                        body: payload.data.body ? payload.data.body : '',
                        icon: payload.data.icon ? payload.data.icon : ''
                    });
                });
                JS);
        } catch (\Throwable $error) {
            report($error); // the keys are saved; browsers keep the old file
        }
    }
}

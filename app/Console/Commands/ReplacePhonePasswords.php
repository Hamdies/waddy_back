<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/** AU-02: some accounts were created with their own phone number as the password. */
class ReplacePhonePasswords extends Command
{
    protected $signature = 'security:replace-phone-passwords {--fix : Replace them; without this it only counts}';

    protected $description = 'Find customers whose password is their phone number, and give them a random one';

    public function handle(): int
    {
        $found = 0;

        User::withoutGlobalScopes()->select(['id', 'phone', 'password'])->whereNotNull('phone')->whereNotNull('password')
            ->chunkById(200, function ($users) use (&$found) {
                foreach ($users as $user) {
                    // Another kind of hash makes Hash::check throw; password_verify just says no.
                    if (!password_verify((string) $user->phone, (string) $user->password)) {
                        continue;
                    }
                    $found++;
                    if ($this->option('fix')) {
                        DB::table('users')->where('id', $user->id)->where('password', $user->password)
                            ->update(['password' => Hash::make(Str::random(32))]);
                    }
                }
            });

        $this->info($this->option('fix') ? "Replaced: $found" : "Found: $found. Run again with --fix to replace them.");

        return self::SUCCESS;
    }
}

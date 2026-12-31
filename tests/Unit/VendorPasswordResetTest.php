<?php

namespace Tests\Unit;

use App\Mail\PasswordResetMail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;

/** "Forgot password" in the store app: a six-digit code must not be guessable. */
class VendorPasswordResetTest extends VendorApiTestCase
{
    private const NEW_PASSWORD = 'Str0ng!Pass-77';
    private const EMAIL = 'v1@x.test';

    protected function setUp(): void
    {
        parent::setUp();
        Schema::table('vendors', fn ($t) => $t->string('password')->nullable());
        DB::table('vendors')->update(['password' => Hash::make('old')]);
        Schema::create('password_resets', function ($t) {
            $t->string('email')->nullable(); $t->string('phone')->nullable(); $t->string('token');
            $t->string('created_by')->nullable()->default('user'); $t->integer('otp_hit_count')->default(0);
            $t->boolean('is_blocked')->default(0); $t->boolean('is_temp_blocked')->default(0);
            $t->timestamp('temp_block_time')->nullable(); $t->timestamp('created_at')->nullable();
        });
        Mail::fake();
        Http::fake(); // The "leaked passwords" check.
        config(['mail.status' => true]);
        // Only the limit on the code itself is on trial here.
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
    }

    private function ask(string $email = self::EMAIL)
    {
        return $this->postJson('/api/v1/auth/vendor/forgot-password', ['email' => $email]);
    }

    private function check(mixed $code, string $email = self::EMAIL)
    {
        return $this->postJson('/api/v1/auth/vendor/verify-token', ['email' => $email, 'reset_token' => $code]);
    }

    private function change(mixed $code, string $email = self::EMAIL)
    {
        return $this->putJson('/api/v1/auth/vendor/reset-password', [
            'email' => $email, 'reset_token' => $code, 'password' => self::NEW_PASSWORD, 'confirm_password' => self::NEW_PASSWORD,
        ]);
    }

    private function code(string $email = self::EMAIL): string
    {
        return DB::table('password_resets')->where(['email' => $email, 'created_by' => 'vendor_app'])->value('token');
    }

    private function hasNewPassword(int $id): bool
    {
        return Hash::check(self::NEW_PASSWORD, DB::table('vendors')->where('id', $id)->value('password'));
    }

    public function test_the_right_code_changes_the_password_once_and_signs_phones_out(): void
    {
        $this->ask()->assertOk();
        Mail::assertSent(PasswordResetMail::class);
        $code = $this->code();
        $this->check($code)->assertOk();
        $this->check((int) $code)->assertOk();
        $this->change($code)->assertOk();

        $this->assertTrue($this->hasNewPassword(1));
        $this->assertNull(DB::table('vendors')->where('id', 1)->value('auth_token'));
        $this->assertFalse($this->hasNewPassword(2));
        $this->change($code)->assertStatus(400);
    }

    /** @dataProvider steps */
    public function test_five_wrong_codes_end_the_code(string $step): void
    {
        $this->ask();
        $code = $this->code();
        for ($i = 1; $i <= 4; $i++) {
            $this->$step('000000')->assertStatus(400);
        }
        $this->$step('000000')->assertStatus(405)->assertJsonPath('errors.0.code', 'otp_temp_blocked');

        $this->check($code)->assertStatus(405);
        $this->change($code)->assertStatus(405);
        $this->ask()->assertStatus(405);

        // After the wait the old code stays dead; a new one works.
        $this->travel(11)->minutes();
        $this->change($code)->assertStatus(400);
        $this->assertFalse($this->hasNewPassword(1));
        $this->ask()->assertOk();
        $this->change($this->code())->assertOk();
    }

    public static function steps(): array
    {
        return [['check'], ['change']];
    }

    public function test_wrong_tries_count_across_steps_and_new_codes(): void
    {
        $this->ask();
        $this->check('000000');
        $this->change('000000');
        $this->ask()->assertOk();
        $this->check('000000');
        $this->change('000000')->assertStatus(400);
        $this->check($this->code())->assertOk();
        $this->change('000000')->assertStatus(405);
    }

    public function test_checking_the_right_code_uses_up_no_tries(): void
    {
        $this->ask();
        for ($i = 0; $i < 12; $i++) {
            $this->check($this->code())->assertOk();
        }
        $this->change($this->code())->assertOk();
    }

    public function test_a_code_ends_after_fifteen_minutes(): void
    {
        $this->ask();
        $this->travel(14)->minutes();
        $this->check('000000'); // Must not make it last longer.
        $this->check($this->code())->assertOk();
        $this->travel(2)->minutes();
        $this->check($this->code())->assertStatus(400);
        $this->change($this->code())->assertStatus(400);
        $this->assertFalse($this->hasNewPassword(1));
    }

    public function test_only_the_stores_own_code_counts_and_other_resets_stay(): void
    {
        foreach (['user', 'admin', 'vendor'] as $by) {
            DB::table('password_resets')->insert(['email' => self::EMAIL, 'token' => "code-$by", 'created_by' => $by, 'created_at' => now()]);
        }
        $this->change('code-user')->assertStatus(400);
        $this->ask();
        $this->change('code-admin')->assertStatus(400);
        $this->ask('v2@x.test');
        $this->change($this->code('v2@x.test'))->assertStatus(400);
        $this->change($this->code())->assertOk();
        $this->assertSame(['code-admin', 'code-user', 'code-vendor'],
            DB::table('password_resets')->where('email', self::EMAIL)->orderBy('token')->pluck('token')->all());
    }

    public function test_it_says_so_when_the_email_did_not_go_out(): void
    {
        config(['mail.status' => false]);
        $this->ask()->assertStatus(405)->assertJsonPath('errors.0.code', 'mail');
        config(['mail.status' => true]);
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('no mail server'));
        $this->ask()->assertStatus(405)->assertJsonPath('errors.0.code', 'mail');
    }

    public function test_odd_input_is_refused(): void
    {
        $this->ask();
        $this->change(['x'])->assertStatus(400);
        $this->change(true)->assertStatus(400);
        $this->change('0', 'nobody@x.test')->assertStatus(403);
        $this->assertFalse($this->hasNewPassword(1));
    }

    public function test_every_step_has_the_strict_request_limit(): void
    {
        foreach (['forgot-password' => 'POST', 'verify-token' => 'POST', 'reset-password' => 'PUT'] as $path => $method) {
            $route = app('router')->getRoutes()->match(\Illuminate\Http\Request::create("/api/v1/auth/vendor/$path", $method));
            $this->assertContains('throttle:otp', $route->gatherMiddleware(), $path);
        }
    }
}

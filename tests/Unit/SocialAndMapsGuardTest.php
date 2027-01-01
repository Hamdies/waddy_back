<?php

namespace Tests\Unit;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Http\Request;
use Tests\TestCase;

/**
 * AU-12: a Google or Facebook token opens an account only when it was issued to
 * Waddy and social login is on. AU-13: the public map endpoints are limited.
 * Real routes, in-memory database, providers faked.
 */
class SocialAndMapsGuardTest extends TestCase
{
    private const OURS = '111-app.apps.googleusercontent.com';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => false],
            'cache.default' => 'array',
        ]);
        DB::purge('sqlite');
        DB::setDefaultConnection('sqlite');
        foreach ([
            'storages' => 'data_type data_id key value',
            'translations' => 'translationable_type translationable_id locale key value',
            'external_configurations' => 'key value',
            'business_settings' => 'key value',
            'users' => 'f_name l_name email phone password image status is_phone_verified is_email_verified is_from_pos login_medium ref_code ref_by cm_firebase_token temp_token social_id',
        ] as $name => $columns) {
            Schema::create($name, function ($t) use ($columns) {
                $t->id();
                foreach (explode(' ', $columns) as $column) {
                    $t->string($column)->nullable();
                }
                $t->timestamps();
            });
        }
        DB::table('users')->insert(['id' => 7, 'f_name' => 'V', 'email' => 'victim@example.com', 'phone' => '+201000000009', 'status' => 0, 'is_email_verified' => 1]);
        $this->settings([
            'social_login_status' => 1, 'google_login_status' => 1, 'facebook_login_status' => 1,
            'customer_verification' => 0, 'firebase_otp_verification' => 0,
            'social_login' => json_encode([
                ['login_medium' => 'google', 'client_id' => self::OURS, 'client_secret' => 's', 'status' => '1'],
                ['login_medium' => 'facebook', 'client_id' => '999', 'client_secret' => 's', 'status' => '1'],
            ]),
        ]);
    }

    private function settings(array $values): void
    {
        foreach ($values as $key => $value) {
            DB::table('business_settings')->updateOrInsert(['key' => $key], ['value' => (string) $value]);
        }
    }

    private function google(string $audience, $verified = 'true'): void
    {
        $who = ['sub' => '55', 'email' => 'victim@example.com', 'name' => 'V', 'email_verified' => $verified];
        Http::fake([
            '*/tokeninfo*' => Http::response($who + ['aud' => $audience]),
            '*/userinfo*' => Http::response($who),
            '*' => Http::response([], 500),
        ]);
    }

    private function facebook(string $app, string $user = '55'): void
    {
        Http::fake([
            'graph.facebook.com/debug_token*' => Http::response(['data' => ['is_valid' => true, 'app_id' => $app, 'user_id' => $user]]),
            'graph.facebook.com/*' => Http::response(['id' => '55', 'name' => 'V', 'email' => 'victim@example.com']),
        ]);
    }

    /** Neither answer needs Passport keys, and both come after the token was accepted. */
    private function assertOpens(string $medium, array $extra = []): void
    {
        // The account is blocked.
        $this->knock('login', $medium, $extra)->assertJsonPath('errors.0.code', 'auth-003');
        // The older door says "no account yet, register" to an email it doesn't know.
        DB::table('users')->where('id', 7)->update(['email' => null]);
        $this->knock('social-login', $medium, $extra)->assertOk()->assertExactJson(['token' => null, 'is_phone_verified' => 0]);
        DB::table('users')->where('id', 7)->update(['email' => 'victim@example.com']);
    }

    private function knock(string $door, string $medium, array $extra = [])
    {
        return $this->postJson('/api/v1/auth/' . $door, $extra + [
            'login_type' => 'social', 'medium' => $medium, 'token' => 't', 'unique_id' => '55',
            'email' => $door === 'social-register' ? 'new@example.com' : 'victim@example.com', 'phone' => '+201000000010',
        ]);
    }

    public static function doors(): array
    {
        return ['login' => ['login'], 'social-login' => ['social-login'], 'social-register' => ['social-register']];
    }

    /** @dataProvider doors */
    public function test_switched_off_means_off(string $door): void
    {
        $this->google(self::OURS);
        foreach (['social_login_status', 'google_login_status'] as $switch) {
            $this->settings([$switch => 0]);
            $this->knock($door, 'google')->assertStatus(403)->assertJsonPath('errors.0.code', 'login_type');
            $this->settings([$switch => 1]);
        }
        Http::assertNothingSent();
    }

    /** @dataProvider doors */
    public function test_a_token_issued_to_another_app_is_refused(string $door): void
    {
        $this->google('222-theirs.apps.googleusercontent.com');
        foreach ([['id_token' => true], ['access_token' => 1], []] as $kind) {
            $this->knock($door, 'google', $kind)->assertStatus(403)->assertJsonPath('error', 'wrong credential.');
        }
        $this->assertSame(1, DB::table('users')->count());
    }

    /** @dataProvider doors */
    public function test_another_facebook_app_is_refused(string $door): void
    {
        $this->facebook('123');
        $this->knock($door, 'facebook')->assertStatus(403)->assertJsonPath('error', 'wrong credential.');
    }

    public function test_someone_elses_facebook_token_is_refused(): void
    {
        $this->facebook('999', '56');
        $this->knock('social-login', 'facebook')->assertStatus(403)->assertJsonPath('error', 'wrong credential.');
    }

    public function test_an_unverified_google_email_is_refused(): void
    {
        $this->google(self::OURS, 'false');
        $this->knock('social-login', 'google')->assertStatus(403)->assertJsonPath('error', 'wrong credential.');
    }

    public function test_nothing_gets_in_before_the_client_id_is_saved(): void
    {
        $this->google(self::OURS);
        $this->settings(['social_login' => '[]']);
        $this->knock('social-login', 'google')->assertStatus(403)->assertJsonPath('error', 'wrong credential.');
    }

    public function test_our_own_tokens_still_work(): void
    {
        // Another client id of the same Google project: the iPhone app's.
        $this->google('111-ios.apps.googleusercontent.com');
        foreach ([['id_token' => true], ['access_token' => 1]] as $kind) {
            $this->assertOpens('google', $kind);
        }
    }

    public function test_our_own_facebook_token_still_works(): void
    {
        $this->facebook('999');
        $this->assertOpens('facebook');
    }

    public function test_a_different_email_than_the_tokens_is_refused(): void
    {
        $this->facebook('999');
        foreach (['login', 'social-login'] as $door) {
            $this->knock($door, 'facebook', ['email' => 'other@example.com'])->assertStatus(403)->assertJsonMissingPath('errors');
        }
    }

    public function test_every_map_endpoint_is_limited(): void
    {
        foreach (['place-api-autocomplete', 'distance-api', 'direction-api', 'place-api-details', 'geocode-api'] as $path) {
            $route = Route::getRoutes()->match(Request::create('/api/v1/config/' . $path));
            $this->assertContains('throttle:maps', $route->gatherMiddleware(), $path);
        }
        $limits = RateLimiter::limiter('maps')(Request::create('/', 'GET'));
        $this->assertSame([200, 5000], array_map(fn ($l) => $l->maxAttempts, $limits));
        $this->assertCount(2, array_unique(array_map(fn ($l) => $l->key, $limits)));
    }

    public function test_a_place_id_cannot_change_googles_address(): void
    {
        foreach (['../v1/places:searchText', 'abc/photos', 'abc?fields=*'] as $bad) {
            $this->getJson('/api/v1/config/place-api-details?placeid=' . urlencode($bad))->assertStatus(403);
        }
    }
}

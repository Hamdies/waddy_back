<?php

namespace Tests\Unit;

use App\Http\Controllers\Api\V1\Auth\CustomerAuthController;
use App\Models\Guest;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * App audit 2027-01, Phase 4 (AU-06, 07): what changes when the two switches for
 * older apps are turned on, and that the new app passes. In-memory database.
 */
class OldAppsRetiredTest extends TestCase
{
    private const PHONE = '+201000000001';

    private const TABLES = [
        'storages' => 'data_type data_id key value',
        'translations' => 'translationable_type translationable_id locale key value',
        'business_settings' => 'key value',
        'external_configurations' => 'key value',
        'users' => 'f_name l_name email phone password image status is_phone_verified is_email_verified is_from_pos login_medium ref_code ref_by cm_firebase_token temp_token social_id',
        'guests' => 'ip_address fcm_token token',
        'phone_verifications' => 'phone token otp_hit_count is_temp_blocked temp_block_time',
        'carts' => 'user_id is_guest module_id item_id item_type price quantity add_on_ids add_on_qtys variation preference',
        'items' => 'name price store_id module_id',
        'orders' => 'user_id is_guest order_status delivery_address',
        'order_tracking_logs' => 'order_id status sub_status lat lng heading speed',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => false],
            'cache.default' => 'array',
            'app.require_profile_token' => true,
            'guest.require_token' => true,
        ]);
        DB::purge('sqlite');
        DB::setDefaultConnection('sqlite');
        foreach (self::TABLES as $name => $columns) {
            Schema::create($name, function ($t) use ($columns) {
                $t->id();
                foreach (explode(' ', $columns) as $column) {
                    in_array($column, ['user_id', 'is_guest', 'status', 'is_phone_verified', 'is_from_pos'], true) ? $t->integer($column)->nullable() : $t->string($column)->nullable();
                }
                $t->timestamps();
            });
        }
        foreach (['firebase_web_api_key' => 'k', 'firebase_otp_verification' => 1, 'otp_login_status' => 1, 'manual_login_status' => 0, 'social_login_status' => 0, 'phone_verification_status' => 1] as $key => $value) {
            DB::table('business_settings')->insert(['key' => $key, 'value' => (string) $value]);
        }
        DB::table('guests')->insert([['id' => 7, 'token' => 'mine'], ['id' => 8, 'token' => 'theirs']]);
    }

    private function verifyPhone()
    {
        Http::fake(['identitytoolkit.googleapis.com/*' => Http::response(['phoneNumber' => self::PHONE, 'idToken' => 'x']), '*' => Http::response('')]);

        return $this->postJson('/api/v1/auth/firebase-verify-token', ['session_info' => 's', 'phone' => self::PHONE, 'otp' => '123456', 'login_type' => 'otp'])->assertOk();
    }

    /** Somebody new, and somebody who stopped before giving a name. */
    public static function accounts(): array
    {
        return ['new' => [false], 'without a name' => [true]];
    }

    /** @dataProvider accounts */
    public function test_a_name_needs_the_proof_from_the_phone_check(bool $exists): void
    {
        if ($exists) {
            DB::table('users')->insert(['id' => 1, 'phone' => self::PHONE, 'status' => 1, 'is_phone_verified' => 1, 'ref_code' => 'R', 'is_from_pos' => 0]);
        }
        $proof = $this->verifyPhone()->json('profile_token');
        $this->assertNotEmpty($proof);
        $save = ['name' => 'Mona Ali', 'phone' => self::PHONE, 'login_type' => 'otp'];

        foreach ([[], ['profile_token' => 'wrong']] as $sent) {
            $this->postJson('/api/v1/auth/update-info', $save + $sent)->assertStatus(403)->assertJsonPath('errors.0.code', 'profile_token_invalid');
        }
        $this->assertNull(User::first()->f_name);

        // The sign-in itself needs Passport keys; the proof is what is asked here.
        $matches = new \ReflectionMethod(CustomerAuthController::class, 'profile_token_matches');
        $this->assertTrue($matches->invoke(new CustomerAuthController(), $proof, User::first()));
    }

    public function test_a_guest_is_known_by_the_token_only(): void
    {
        $cart = fn (array $headers, int $id) => $this->withHeaders($headers)->getJson("/api/v1/customer/cart/list?guest_id=$id");
        $cart([], 7)->assertUnauthorized();
        $cart(['guest-token' => 'wrong'], 7)->assertUnauthorized();
        $this->assertNotSame(401, $cart(['guest-token' => 'mine'], 7)->status());
    }

    public function test_signing_in_takes_only_my_own_guest_cart(): void
    {
        DB::table('users')->insert(['id' => 1, 'phone' => self::PHONE, 'status' => 1]);
        $signIn = function (?string $token): int {
            DB::table('carts')->delete();
            DB::table('carts')->insert(['id' => 1, 'user_id' => 7, 'is_guest' => 1, 'item_id' => 1, 'item_type' => 'Item']);
            $request = new Request();
            $token === null || $request->headers->set('guest-token', $token);
            app()->instance('request', $request);
            (new \ReflectionMethod(CustomerAuthController::class, 'check_guest_cart'))->invoke(new CustomerAuthController(), User::find(1), 7);

            return (int) DB::table('carts')->value('user_id');
        };
        $this->assertSame(1, $signIn('mine'));
        $this->assertSame(7, $signIn('theirs'));
        $this->assertSame(7, $signIn(null));

        // Until the switch is on, older apps keep their cart, but a wrong token is refused.
        config(['guest.require_token' => false]);
        $this->assertSame(1, $signIn(null));
        $this->assertSame(7, $signIn('theirs'));
    }

    public function test_a_guests_order_is_not_followed_with_a_guessed_number(): void
    {
        DB::table('orders')->insert(['id' => 5, 'user_id' => 7, 'is_guest' => 1, 'order_status' => 'pending', 'delivery_address' => '{}']);
        foreach (['stream', 'tracking-history'] as $page) {
            $url = "/api/v1/orders/5/$page?guest_id=7";
            $this->getJson($url)->assertForbidden();
            $this->getJson($url, ['guest-token' => 'theirs'])->assertForbidden();
            $this->assertNotSame(403, $this->getJson($url, ['guest-token' => 'mine'])->status());
        }
    }

    public function test_the_update_button_always_has_somewhere_to_go(): void
    {
        $code = file_get_contents(app_path('Http/Controllers/Api/V1/ConfigController.php'));
        foreach (['android' => 'play.google.com', 'ios' => 'apps.apple.com'] as $phone => $store) {
            $this->assertStringContainsString($store, config("app.customer_store_links.$phone"));
            $this->assertStringContainsString("'app_url_$phone' => \$settings['app_url_$phone'] ?: config('app.customer_store_links.$phone')", $code);
        }
    }
}

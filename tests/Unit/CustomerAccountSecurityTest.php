<?php

namespace Tests\Unit;

use App\Models\User;
use App\Support\PaymentReturn;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Laravel\Passport\Passport;
use Tests\TestCase;

/**
 * App audit 2027-01, Phase 0 (AU-01…05, 09…11): nobody gets into, or reads, an
 * account that is not theirs. Real routes, in-memory database, Google faked.
 */
class CustomerAccountSecurityTest extends TestCase
{
    private const MINE = '+201000000001';
    private const THEIRS = '+201000000002';

    private const TABLES = [
        'storages' => 'data_type data_id key value',
        'translations' => 'translationable_type translationable_id locale key value',
        'business_settings' => 'key value',
        'external_configurations' => 'key value',
        'cache' => 'key value expiration',
        'users' => 'f_name l_name email phone password image status is_phone_verified is_email_verified is_from_pos login_medium ref_code ref_by cm_firebase_token birth_date wallet_balance loyalty_point temp_token social_id zone_id module_ids interest',
        'guests' => 'ip_address fcm_token token',
        'phone_verifications' => 'phone token otp_hit_count is_temp_blocked temp_block_time',
        'password_resets' => 'phone email token otp_hit_count is_temp_blocked temp_block_time created_by',
        'delivery_men' => 'f_name l_name email phone password status auth_token fcm_token image identity_image type',
        'vendors' => 'f_name email phone',
        'carts' => 'user_id is_guest module_id item_id item_type price quantity add_on_ids add_on_qtys variation preference',
        'items' => 'name price maximum_cart_quantity store_id module_id',
        'user_infos' => 'user_id vendor_id deliveryman_id admin_id f_name l_name phone email image',
        'conversations' => 'sender_id sender_type receiver_id receiver_type last_message_id last_message_time unread_message_count',
        'messages' => 'conversation_id sender_id message order_id reply_to_message_id file status is_seen read_at',
        'orders' => 'user_id is_guest store_id order_amount order_status delivery_address callback payment_method delivery_man_id partially_paid_amount',
        'order_details' => 'order_id',
        'oauth_access_tokens' => 'user_id client_id name scopes revoked expires_at',
    ];

    private const NUMBERS = ['status', 'is_phone_verified', 'is_email_verified', 'is_from_pos', 'user_id', 'is_guest', 'sender_id', 'receiver_id', 'conversation_id', 'quantity', 'item_id', 'otp_hit_count', 'is_temp_blocked', 'unread_message_count', 'is_seen'];

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => false],
            'cache.default' => 'array',
            'app.url' => 'https://waddy.test',
        ]);
        Storage::fake('public');
        DB::purge('sqlite');
        DB::setDefaultConnection('sqlite');
        foreach (self::TABLES as $name => $columns) {
            Schema::create($name, function ($t) use ($columns) {
                $t->id();
                foreach (explode(' ', $columns) as $column) {
                    in_array($column, self::NUMBERS, true) ? $t->integer($column)->nullable() : $t->string($column)->nullable();
                }
                $t->timestamps();
            });
        }
        Schema::table('users', fn ($t) => $t->integer('status')->default(1)->change());
        $this->settings(['firebase_web_api_key' => 'k', 'firebase_otp_verification' => 1, 'otp_login_status' => 1, 'manual_login_status' => 0, 'social_login_status' => 0, 'phone_verification_status' => 1, 'email_verification_status' => 0]);
        // No name yet, so a right sign-in answers with a profile token and needs no Passport keys.
        foreach ([1 => self::MINE, 2 => self::THEIRS] as $id => $phone) {
            DB::table('users')->insert(['id' => $id, 'phone' => $phone, 'password' => Hash::make('secret-pass'), 'status' => 1, 'is_phone_verified' => 1, 'is_email_verified' => 0, 'is_from_pos' => 0, 'ref_code' => "R$id", 'created_at' => now(), 'updated_at' => now()]);
            DB::table('user_infos')->insert(['id' => $id + 10, 'user_id' => $id, 'f_name' => "U$id"]);
        }
    }

    private function settings(array $values): void
    {
        foreach ($values as $key => $value) {
            DB::table('business_settings')->updateOrInsert(['key' => $key], ['value' => (string) $value]);
        }
    }

    /** Google says: the code is right, and it was sent to this phone. */
    private function googleVerified(?string $phone): void
    {
        Http::fake(['identitytoolkit.googleapis.com/*' => Http::response($phone ? ['phoneNumber' => $phone, 'idToken' => 'x'] : ['idToken' => 'x']), '*' => Http::response('')]);
    }

    private function me(int $id = 1): User
    {
        $user = User::find($id);
        Passport::actingAs($user);

        return $user;
    }

    /** address, method, input for a phone, and the table that would change. */
    public static function firebaseDoors(): array
    {
        $reset = fn (string $phone) => ['sessionInfo' => 's', 'phoneNumber' => $phone, 'code' => '123456', 'is_reset_token' => 1];

        return [
            'login' => ['POST', 'auth/firebase-verify-token', fn ($p) => ['session_info' => 's', 'phone' => $p, 'otp' => '123456', 'login_type' => 'otp']],
            'customer password' => ['PUT', 'auth/firebase-reset-password', $reset],
            'rider password' => ['POST', 'auth/delivery-man/firebase-verify-token', $reset],
        ];
    }

    /** @dataProvider firebaseDoors */
    public function test_a_code_for_my_phone_does_not_open_someone_elses_account(string $method, string $path, \Closure $input): void
    {
        DB::table('delivery_men')->insert(['id' => 1, 'phone' => self::THEIRS, 'status' => 1]);
        foreach ([self::MINE, null] as $verified) {
            $this->googleVerified($verified);
            $this->json($method, "/api/v1/$path", $input(self::THEIRS))->assertStatus(403)->assertJsonMissingPath('profile_token');
        }
        $this->assertSame(0, DB::table('password_resets')->count() + DB::table('phone_verifications')->count());
    }

    /** @dataProvider firebaseDoors */
    public function test_my_own_phone_still_works(string $method, string $path, \Closure $input): void
    {
        DB::table('delivery_men')->insert(['id' => 1, 'phone' => self::THEIRS, 'status' => 1]);
        $this->googleVerified(self::THEIRS);

        $this->json($method, "/api/v1/$path", $input(self::THEIRS))->assertOk();
    }

    public function test_the_ways_one_egyptian_number_is_written_are_the_same_phone(): void
    {
        $this->googleVerified(self::MINE);
        foreach (['+201000000001', '+2001000000001', '01000000001', '00201000000001'] as $typed) {
            $this->assertNull(\App\Support\FirebasePhoneCode::problem('s', $typed, '1'), $typed);
        }
        $this->assertNotNull(\App\Support\FirebasePhoneCode::problem('s', '01000000002', '1'));
    }

    public function test_google_refusing_or_not_answering_signs_nobody_in(): void
    {
        Http::fakeSequence('identitytoolkit.googleapis.com/*')->push(['error' => ['message' => 'INVALID_CODE']], 400)->push('', 500);
        $this->assertSame('INVALID_CODE', \App\Support\FirebasePhoneCode::problem('s', self::MINE, '1'));
        $this->assertNotNull(\App\Support\FirebasePhoneCode::problem('s', self::MINE, '1'));
    }

    public function test_a_login_type_that_is_off_is_refused(): void
    {
        $login = ['login_type' => 'manual', 'email_or_phone' => self::MINE, 'password' => 'secret-pass', 'field_type' => 'phone'];
        $this->postJson('/api/v1/auth/login', $login)->assertStatus(403)->assertJsonPath('errors.0.code', 'login_type');
        $this->postJson('/api/v1/auth/login', ['login_type' => 'social'])->assertStatus(403)->assertJsonPath('errors.0.code', 'login_type');

        $this->settings(['manual_login_status' => 1]);
        $this->postJson('/api/v1/auth/login', $login)->assertOk();
    }

    public function test_not_my_account_makes_one_with_a_password_nobody_knows(): void
    {
        DB::table('phone_verifications')->insert(['phone' => self::MINE, 'token' => '123456', 'created_at' => now(), 'updated_at' => now()]);
        $this->postJson('/api/v1/auth/login', ['login_type' => 'otp', 'phone' => self::MINE, 'otp' => '123456', 'verified' => 'no'])->assertOk();

        $new = DB::table('users')->where('phone', self::MINE)->first();
        $this->assertNotEquals(1, $new->id);
        $this->assertFalse(Hash::check(self::MINE, $new->password));
    }

    public function test_the_command_replaces_only_phone_passwords(): void
    {
        DB::table('users')->where('id', 1)->update(['password' => Hash::make(self::MINE)]);
        $passwords = fn () => DB::table('users')->orderBy('id')->pluck('password')->all();
        $before = $passwords();

        $this->artisan('security:replace-phone-passwords')->expectsOutputToContain('Found: 1')->assertSuccessful();
        $this->assertSame($before, $passwords());

        $this->artisan('security:replace-phone-passwords', ['--fix' => true])->expectsOutputToContain('Replaced: 1')->assertSuccessful();
        $this->assertFalse(Hash::check(self::MINE, $passwords()[0]));
        $this->assertSame($before[1], $passwords()[1]);
    }

    private function profile(array $input)
    {
        return $this->postJson('/api/v1/customer/update-profile', $input + ['name' => 'New Name', 'phone' => '+201000000009']);
    }

    public function test_a_new_phone_needs_its_own_code(): void
    {
        $this->me();
        $phone = fn () => DB::table('users')->where('id', 1)->value('phone');

        $this->profile([])->assertOk()->assertJsonPath('verification_on', 'phone');
        $this->profile(['otp' => '1'])->assertOk()->assertJsonPath('verification_on', 'phone');
        $this->profile(['otp' => '1', 'verification_on' => 'email'])->assertStatus(403);
        $code = ['otp' => '1', 'verification_on' => 'phone', 'verification_medium' => 'firebase', 'session_info' => 's'];
        $this->googleVerified(self::MINE);
        $this->profile($code)->assertStatus(403);
        $this->assertSame(self::MINE, $phone());
    }

    public function test_a_new_phone_with_its_own_code_is_saved(): void
    {
        $this->me();
        $this->googleVerified('+201000000009');
        $this->profile(['otp' => '1', 'verification_on' => 'phone', 'verification_medium' => 'firebase', 'session_info' => 's'])->assertOk();

        $this->assertDatabaseHas('users', ['id' => 1, 'phone' => '+201000000009', 'is_phone_verified' => 1]);
    }

    public function test_changing_the_password_leaves_phone_and_email_alone(): void
    {
        DB::table('users')->where('id', 1)->update(['email' => 'me@x.test']);
        $this->me();
        $this->profile(['button_type' => 'change_password', 'password' => 'Brand-new-1', 'email' => 'other@x.test'])->assertOk();

        $row = DB::table('users')->where('id', 1)->first();
        $this->assertSame([self::MINE, 'me@x.test'], [$row->phone, $row->email]);
        $this->assertTrue(Hash::check('Brand-new-1', $row->password));
    }

    public function test_with_phone_checks_off_a_new_phone_is_saved_as_not_verified(): void
    {
        $this->settings(['phone_verification_status' => 0]);
        $this->me();
        $this->profile([])->assertOk();

        $this->assertDatabaseHas('users', ['id' => 1, 'phone' => '+201000000009', 'is_phone_verified' => 0]);
    }

    private function seedCarts(): void
    {
        DB::table('items')->insert(['id' => 1, 'name' => 'I', 'price' => 5]);
        foreach ([1 => [7, 1], 2 => [7, 0], 3 => [8, 1]] as $id => [$owner, $guest]) {
            DB::table('carts')->insert(['id' => $id, 'user_id' => $owner, 'is_guest' => $guest, 'item_id' => 99, 'item_type' => 'Item', 'price' => 5, 'quantity' => 1]);
        }
        DB::table('guests')->insert([['id' => 7, 'token' => 'a'], ['id' => 8, 'token' => 'b']]);
    }

    public function test_someone_elses_cart_line_cannot_be_changed_or_removed(): void
    {
        $this->seedCarts();
        $lines = fn () => DB::table('carts')->whereIn('id', [1, 2])->get()->toArray();
        $before = $lines();
        foreach ([1, 2] as $id) {
            $this->withHeaders(['moduleId' => null])->postJson('/api/v1/customer/cart/update', ['guest_id' => 8, 'cart_id' => $id, 'price' => 1, 'quantity' => 9])->assertOk();
            $this->deleteJson('/api/v1/customer/cart/remove-item', ['guest_id' => 8, 'cart_id' => $id])->assertOk();
        }
        $this->assertEquals($before, $lines());

        $this->postJson('/api/v1/customer/cart/update', ['guest_id' => 8, 'cart_id' => 3, 'price' => 5, 'quantity' => 4])->assertOk();
        $this->assertDatabaseHas('carts', ['id' => 3, 'quantity' => 4, 'user_id' => 8, 'is_guest' => 1]);
        $this->deleteJson('/api/v1/customer/cart/remove-item', ['guest_id' => 8, 'cart_id' => 3])->assertOk();
        $this->assertDatabaseMissing('carts', ['id' => 3]);
    }

    public function test_signing_in_takes_the_guests_cart_and_not_the_customer_with_that_number(): void
    {
        $this->seedCarts();
        $controller = new \App\Http\Controllers\Api\V1\Auth\CustomerAuthController();
        (new \ReflectionMethod($controller, 'check_guest_cart'))->invoke($controller, User::find(1), 7);

        $this->assertDatabaseHas('carts', ['id' => 1, 'user_id' => 1, 'is_guest' => 0]);
        $this->assertDatabaseHas('carts', ['id' => 2, 'user_id' => 7, 'is_guest' => 0]);
    }

    public function test_an_account_made_while_ordering_takes_only_the_guests_cart(): void
    {
        $this->seedCarts();
        DB::table('carts')->whereIn('id', [1, 2])->update(['item_id' => 1]);
        DB::table('items')->update(['store_id' => 1]);
        // The next customer is number 3, and there is a guest 3 as well.
        DB::table('carts')->insert(['id' => 4, 'user_id' => 3, 'is_guest' => 1, 'item_id' => 2, 'item_type' => 'Item']);
        DB::table('items')->insert(['id' => 2, 'name' => 'J', 'store_id' => 2]);
        $ordering = new class { use \App\Traits\PlaceNewOrder; };
        (new \ReflectionMethod($ordering, 'createNewUser'))->invoke($ordering, new \Illuminate\Http\Request(['create_new_user' => 1, 'password' => 'Brand-new-1', 'contact_person_name' => 'N', 'contact_person_number' => '+201000000003', 'contact_person_email' => 'n@x.test', 'guest_id' => 7]));

        $this->assertDatabaseHas('carts', ['id' => 1, 'user_id' => 3, 'is_guest' => 0]);
        $this->assertDatabaseHas('carts', ['id' => 2, 'user_id' => 7, 'is_guest' => 0]);
        $this->assertDatabaseHas('carts', ['id' => 4, 'user_id' => 3, 'is_guest' => 1]);
    }

    private function seedChats(): void
    {
        foreach ([1 => 11, 2 => 12] as $id => $person) {
            DB::table('conversations')->insert(['id' => $id, 'sender_id' => $person, 'sender_type' => 'customer', 'receiver_id' => 0, 'receiver_type' => 'admin', 'unread_message_count' => 0]);
            DB::table('messages')->insert(['id' => $id, 'conversation_id' => $id, 'sender_id' => $person, 'message' => "secret-$id"]);
            DB::table('orders')->insert(['id' => $id, 'user_id' => $id, 'is_guest' => 0, 'store_id' => 1, 'order_amount' => 10, 'order_status' => 'delivered', 'delivery_address' => json_encode(['address' => "home-$id"])]);
        }
        DB::table('orders')->insert(['id' => 3, 'user_id' => 1, 'is_guest' => 1, 'store_id' => 1, 'order_amount' => 10, 'order_status' => 'delivered', 'delivery_address' => json_encode(['address' => 'home-guest'])]);
    }

    public function test_a_customer_reads_and_writes_only_their_own_chats(): void
    {
        $this->seedChats();
        $this->me();
        $this->assertStringNotContainsString('secret-2', $this->getJson('/api/v1/customer/message/details?conversation_id=2')->assertOk()->assertJsonPath('conversation', null)->getContent());
        foreach ([2, 99] as $id) {
            $this->postJson('/api/v1/customer/message/send', ['conversation_id' => $id, 'message' => 'hi', 'receiver_type' => 'admin'])->assertStatus(404);
        }
        $this->assertSame(1, DB::table('messages')->where('conversation_id', 2)->count());

        $this->getJson('/api/v1/customer/message/details?conversation_id=1')->assertOk()->assertJsonPath('messages.0.message', 'secret-1');
        $this->postJson('/api/v1/customer/message/send', ['conversation_id' => 1, 'message' => 'hi', 'receiver_type' => 'admin'])->assertOk();
        $this->assertSame(2, DB::table('messages')->where('conversation_id', 1)->count());
    }

    public function test_a_message_cannot_pull_in_someone_elses_order_or_message(): void
    {
        $this->seedChats();
        $this->me();
        foreach ([2, 3] as $order) {
            $body = $this->postJson('/api/v1/customer/message/send', ['receiver_type' => 'admin', 'message' => 'hi', 'order_id' => $order, 'reply_to_message_id' => 2])->assertOk()->getContent();
            $this->assertStringNotContainsString('home-', $body);
            $this->assertStringNotContainsString('secret-2', $body);
        }
        $body = $this->postJson('/api/v1/customer/message/send', ['receiver_type' => 'admin', 'message' => 'hi', 'order_id' => 1, 'reply_to_message_id' => 1])->assertOk()->getContent();
        $this->assertStringContainsString('home-1', $body);
        $this->assertDatabaseHas('messages', ['order_id' => 1, 'reply_to_message_id' => 1]);
    }

    public function test_paying_only_returns_to_our_own_site(): void
    {
        $this->assertSame('https://waddy.test/done?a=1', PaymentReturn::safe('https://waddy.test/done?a=1'));
        foreach (['https://evil.test/x', 'https://waddy.test.evil.test', 'https://waddy.test@evil.test', 'https://evil.test\\@waddy.test', '//evil.test', 'javascript:alert(1)', 'waddy.test', '', null, ['x']] as $bad) {
            $this->assertNull(PaymentReturn::safe($bad), json_encode($bad));
        }
    }

    public function test_the_return_address_of_someone_elses_order_cannot_be_set(): void
    {
        $this->seedChats();
        $this->get('/payment-mobile?order_id=2&customer_id=1&callback=' . urlencode('https://waddy.test/x'))->assertStatus(403);
        $this->assertNull(DB::table('orders')->where('id', 2)->value('callback'));
    }

    private function signedInOn(string $id, int $user): void
    {
        DB::table('oauth_access_tokens')->insert(['id' => $id, 'user_id' => $user, 'client_id' => 1, 'revoked' => 0]);
    }

    private function revoked(): array
    {
        return DB::table('oauth_access_tokens')->where('revoked', 1)->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    public function test_signing_out_ends_this_phones_session_only(): void
    {
        $this->signedInOn('1', 1);
        $this->signedInOn('2', 1);
        $this->signedInOn('3', 2);
        Passport::actingAs($this->me()->withAccessToken(\Laravel\Passport\Token::find(1)));
        // actingAs swaps in a pretend token; put the stored one back.
        auth('api')->user()->withAccessToken(\Laravel\Passport\Token::find(1));

        $this->postJson('api/v1/customer/logout')->assertOk();

        $this->assertSame([1], $this->revoked());
    }

    public function test_signing_out_needs_a_signed_in_customer(): void
    {
        $this->postJson('api/v1/customer/logout')->assertStatus(401);
    }

    public function test_a_reset_password_signs_out_every_phone_of_that_customer(): void
    {
        $this->signedInOn('1', 1);
        $this->signedInOn('2', 1);
        $this->signedInOn('3', 2);
        DB::table('password_resets')->insert(['phone' => self::MINE, 'token' => '123456', 'created_at' => now()]);

        $this->putJson('api/v1/auth/reset-password', ['reset_token' => '123456', 'phone' => self::MINE, 'verification_method' => 'phone', 'password' => 'new-secret', 'confirm_password' => 'new-secret'])->assertOk();

        $this->assertSame([1, 2], $this->revoked());
    }

    public function test_the_drivemond_doors_are_gone(): void
    {
        foreach (['configurations/store', 'auth/external-login', 'customer/external-update-data', 'customer/wallet/transfer-mart-from-drivemond'] as $path) {
            $this->postJson("/api/v1/$path", ['phone' => self::MINE])->assertStatus(404);
        }
    }
}

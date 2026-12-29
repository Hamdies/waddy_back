<?php

namespace Tests\Unit;

use App\Models\Order;
use App\Services\MetaConversionsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MetaPurchaseReportTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['cache.default' => 'array']);
        Cache::put('business_settings_all_data', collect());
        \Illuminate\Support\Facades\Config::set('meta_capi_conf', (object) ['value' => null]);
        config(['services.meta_capi' => [
            'enabled' => true, 'dataset_id' => '1', 'access_token' => 't', 'graph_version' => 'v21.0', 'currency' => 'EGP',
        ]]);
        Http::preventStrayRequests();
        Http::fake(['graph.facebook.com/*' => Http::response(['events_received' => 1])]);
    }

    private function order(string $method, string $status = 'unpaid', array $payments = []): Order
    {
        $order = (new Order())->forceFill([
            'id' => 77, 'user_id' => 5, 'order_status' => 'pending', 'order_amount' => 120,
            'payment_method' => $method, 'payment_status' => $status,
            'delivery_address' => json_encode(['contact_person_number' => '01000000000', 'contact_person_email' => 'a@b.co']),
        ]);
        return $order->setRelation('payments', collect($payments)->map(fn ($p) => (object) $p));
    }

    private function remember(Order $order, ?string $os = '17.5.1'): void
    {
        $request = Request::create('/');
        $request->headers->set('X-Client-Platform', 'ios');
        $request->headers->set('X-ATT', '1');
        if ($os) {
            $request->headers->set('X-OS-Version', $os);
        }
        MetaConversionsService::rememberContext($order, $request);
    }

    public function test_a_card_order_is_reported_only_when_paid_and_only_once(): void
    {
        $order = $this->order('digital_payment');
        $this->remember($order);

        MetaConversionsService::reportPurchase($order);
        Http::assertNothingSent();

        $order->payment_status = 'paid';
        MetaConversionsService::reportPurchase($order);
        MetaConversionsService::reportPurchase($order);

        Http::assertSentCount(1);
        Http::assertSent(function ($request) {
            $event = $request->data()['data'][0];
            return $event['event_id'] === 'purchase_77'
                && count($event['app_data']['extinfo']) === 16
                && $event['app_data']['extinfo'][0] === 'i2'
                && $event['app_data']['extinfo'][4] === '17.5.1'
                && $event['app_data']['advertiser_tracking_enabled'] === 1;
        });
    }

    public function test_a_cash_order_is_reported_at_once(): void
    {
        $order = $this->order('cash_on_delivery');
        $this->remember($order);
        MetaConversionsService::reportPurchase($order);
        Http::assertSentCount(1);
    }

    public function test_nothing_is_sent_without_a_valid_os_version(): void
    {
        foreach ([null, 'UP1A.231005.007'] as $os) {
            $order = $this->order('cash_on_delivery');
            $this->remember($order, $os);
            MetaConversionsService::reportPurchase($order);
        }
        Http::assertNothingSent();
    }

    public function test_wallet_plus_rest_waits_for_the_card_but_not_for_cash(): void
    {
        $wallet = ['payment_status' => 'paid', 'payment_method' => 'wallet'];
        $rest = fn ($method) => ['payment_status' => 'unpaid', 'payment_method' => $method];

        $this->assertFalse(MetaConversionsService::isRealPurchase($this->order('partial_payment', 'partially_paid', [$wallet, $rest('digital_payment')])));
        $this->assertTrue(MetaConversionsService::isRealPurchase($this->order('partial_payment', 'partially_paid', [$wallet, $rest('cash_on_delivery')])));
        $this->assertFalse(MetaConversionsService::isRealPurchase($this->order('offline_payment')));
    }
}

<?php

namespace App\Http\Controllers\Vendor;

use App\CentralLogics\Helpers;
use App\Http\Controllers\Controller;
use App\Library\Payer;
use App\Library\Payment as PaymentInfo;
use App\Library\Receiver;
use App\Mail\WithdrawRequestMail;
use App\Models\Admin;
use App\Models\BusinessSetting;
use App\Models\DisbursementWithdrawalMethod;
use App\Models\Store;
use App\Models\WithdrawalMethod;
use App\Models\WithdrawRequest;
use App\Services\StoreHome;
use App\Services\StoreMoney;
use App\Services\StoreOrderBoard;
use App\Support\StoreOwned;
use App\Traits\Payment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/** The Balance page (RD-4): what the store will receive, and asking for it. */
class WalletController extends Controller
{
    public function index(Request $request)
    {
        $store = Helpers::get_store_data();
        $can = fn (string $module) => (bool) Helpers::employee_module_permission_check($module);
        $kind = in_array($request->query('show'), ['withdrawal', 'payout', 'cash'], true) ? $request->query('show') : null;
        $money = StoreMoney::state($store->vendor);
        $accounts = DisbursementWithdrawalMethod::where('store_id', $store->id)->orderByDesc('is_default')->latest('id')->get();

        return view('vendor-views.money.balance', [
            'money' => $money,
            'accounts' => $accounts,
            'usable' => $accounts->whereIn('withdrawal_method_id', WithdrawalMethod::ofStatus(1)->pluck('id')),
            'gateways' => $money['pay'] ? self::gateways() : [],
            'history' => StoreMoney::history($store->vendor, $store->id, $kind),
            'kind' => $kind,
            'year' => $can('dashboard') ? (new StoreHome($store, $can))->year() : null,
            'canAccounts' => $can('wallet_method'),
            // Back from paying online.
            'paid' => ['success' => 'pay_done', 'fail' => 'pay_failed', 'cancel' => 'pay_failed'][$request->query('flag')] ?? null,
        ]);
    }

    public function w_request(Request $request): JsonResponse
    {
        $store = Helpers::get_store_data();
        $request->validate(['amount' => 'required|numeric', 'account' => 'required|integer']);
        $account = StoreOwned::inPanel(DisbursementWithdrawalMethod::class, $request->input('account'));
        $method = WithdrawalMethod::ofStatus(1)->find($account->withdrawal_method_id);
        if (!$method || StoreMoney::isAutomatic()) {
            return self::refuse($method ? 'withdraw_automatic' : 'withdraw_account_gone');
        }
        if ((float) $request->input('amount') < 0.01) {
            return self::refuse('withdraw_zero');
        }
        $id = StoreMoney::withdraw($store->vendor_id, (float) $request->input('amount'), $method->id, json_decode($account->method_fields, true) ?: []);
        if (!$id) {
            return self::refuse('withdraw_over');
        }
        $this->tellWaddy($id);

        return response()->json(['message' => __('panel.withdraw_sent', ['amount' => StoreOrderBoard::money(round((float) $request->input('amount'), 2))])]);
    }

    private function tellWaddy(int $id): void
    {
        try {
            if (config('mail.status') && Helpers::get_mail_status('withdraw_request_mail_status_admin') == '1' && Helpers::getNotificationStatusData('admin', 'withdraw_request', 'mail_status')) {
                Mail::to(Admin::where('role_id', 1)->first()['email'])->send(new WithdrawRequestMail('pending', WithdrawRequest::find($id)));
            }
        } catch (\Exception $e) {
            info($e->getMessage());
        }
    }

    public function close_request($id): JsonResponse
    {
        StoreMoney::takeBack(Helpers::get_vendor_id(), $id);

        return response()->json(['message' => __('panel.withdraw_taken_back')]);
    }

    public function make_wallet_adjustment(): JsonResponse
    {
        $settled = StoreMoney::settle(Helpers::get_vendor_id());

        return $settled > 0 ? response()->json(['message' => __('panel.settle_done', ['amount' => StoreOrderBoard::money($settled)])]) : self::refuse('settle_nothing');
    }

    /** Off to the payment page with all the cash the store holds. Coming back, collect_cash_success() has taken it off. */
    public function make_payment(Request $request)
    {
        $request->validate(['store_id' => 'required', 'payment_gateway' => 'required']);
        StoreOwned::abortUnlessOwnStore($request->store_id);
        $store = Store::findOrFail(Helpers::get_store_id());
        $money = StoreMoney::state($store->vendor);
        if (!$money['pay'] || !in_array($request->payment_gateway, array_column(self::gateways(), 'gateway'), true)) {
            return redirect()->route('vendor.wallet.index');
        }

        $logo = BusinessSetting::where('key', 'logo')->first();

        return redirect(Payment::generate_link(
            new Payer($store->name, $store->email, $store->phone, ''),
            new PaymentInfo(
                success_hook: 'collect_cash_success',
                failure_hook: 'collect_cash_fail',
                currency_code: Helpers::currency_code(),
                payment_method: $request->payment_gateway,
                payment_platform: 'web',
                payer_id: $store->vendor->id,
                receiver_id: '100',
                additional_data: [
                    'business_name' => BusinessSetting::where('key', 'business_name')->value('value'),
                    'business_logo' => Helpers::get_full_url('business', $logo?->value, $logo?->storage[0]?->value ?? 'public'),
                ],
                payment_amount: $money['held'],
                external_redirect_link: route('vendor.wallet.index'),
                attribute: 'store_collect_cash_payments',
                attribute_id: $store->vendor->id,
            ),
            new Receiver('Admin', 'example.png')
        ));
    }

    /** @return list<array{gateway: string, title: ?string, image: ?string}> */
    private static function gateways(): array
    {
        $published = config('get_payment_publish_status')[0]['is_published'] ?? 0;
        $values = (env('APP_ENV') == 'live' ? 'live' : 'test') . '_values';

        return DB::table('addon_settings')->where('is_active', 1)->where('settings_type', 'payment_config')
            ->when($published == 0, fn ($query) => $query->whereIn('key_name', ['noon']))->get()
            ->filter(fn ($row) => (json_decode($row->$values ?? '')?->status ?? 0) == 1)
            ->map(fn ($row) => ['gateway' => $row->key_name, 'title' => json_decode($row->additional_data ?? '')?->gateway_title ?? ucfirst($row->key_name), 'image' => json_decode($row->additional_data ?? '')?->gateway_image ?? null])
            ->values()->all();
    }

    private static function refuse(string $why): JsonResponse
    {
        return response()->json(['message' => __("panel.$why")], 422);
    }
}

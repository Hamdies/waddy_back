<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\OfflinePaymentMethod;
use App\Models\OfflinePayments;
use App\Services\AdminPanel\SettingsBook;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The accounts that customers send money to when they pay by transfer, and what they fill in afterwards (AD-8).
 * Whoever changes an account decides where the money goes, so that asks for the password and is written down.
 */
class TransferWaysController extends Controller
{
    /** Names the app sends with every transfer, or the order keeps itself: a question cannot use them. */
    private const TAKEN = ['order_id', 'method_id', 'method_name', 'customer_note', 'guest_id', '_method', '_token', 'user'];

    public function index()
    {
        return view('admin-views.setup.transfers', [
            'ways' => OfflinePaymentMethod::orderByDesc('status')->orderBy('id')->get(), 'open' => self::open(),
            'history' => SettingsBook::notes('transfer_way'),
        ]);
    }

    public function save(Request $request): JsonResponse
    {
        $way = $request->filled('id') ? OfflinePaymentMethod::findOrFail((int) $request->input('id')) : new OfflinePaymentMethod(['status' => 1]);
        $name = self::text($request->input('name'));
        if ($name === '' || mb_strlen($name) > 100) {
            return SetupController::wrong(__('admin.tw_wrong_name'), 'name');
        }
        if (OfflinePaymentMethod::where('method_name', $name)->when($way->id, fn ($q) => $q->where('id', '!=', $way->id))->exists()) {
            return SetupController::wrong(__('admin.method_same'), 'name');
        }
        $account = $ask = [];
        foreach (self::rows($request, 'account') as $row) {
            [$what, $value] = [self::text($row['name'] ?? null), self::text($row['value'] ?? null)];
            if ($what === '' && $value === '') {
                continue;
            }
            if ($what === '' || $value === '' || mb_strlen($what) > 60 || mb_strlen($value) > 200) {
                return SetupController::wrong(__('admin.tw_wrong_account'), 'account');
            }
            $account[] = ['input_name' => $what, 'input_data' => $value];
        }
        foreach (self::rows($request, 'ask') as $row) {
            $what = self::text($row['name'] ?? null);
            if ($what === '') {
                continue;
            }
            $key = self::key($what);
            if (mb_strlen($what) > 100 || $key === '' || isset($ask[$key])) {
                return SetupController::wrong(__('admin.tw_wrong_ask'), 'ask');
            }
            // The app shows the second one and sends the answer under the first.
            $ask[$key] = ['customer_input' => $key, 'customer_placeholder' => $what, 'is_required' => empty($row['needed']) ? 0 : 1];
        }
        if (!$account || !$ask || count($account) > 8 || count($ask) > 8) {
            return SetupController::wrong(__($account ? 'admin.tw_need_ask' : 'admin.tw_need_account'), $account ? 'ask' : 'account');
        }
        if ($refused = SetupController::password($request)) {
            return $refused;
        }
        $before = $way->exists ? self::told($way) : null;
        $way->fill(['method_name' => $name, 'method_fields' => $account, 'method_informations' => array_values($ask)])->save();
        if ($before !== self::told($way)) {
            SettingsBook::note(auth('admin')->id(), 'transfer_way', $before, self::told($way));
        }

        return response()->json(['message' => __('admin.method_saved')]);
    }

    public function turn(Request $request, string $id): JsonResponse
    {
        $on = $request->boolean('status');

        return DB::transaction(function () use ($id, $on) {
            $way = OfflinePaymentMethod::lockForUpdate()->findOrFail((int) $id);
            if (!$on && self::isLast($way)) {
                return SetupController::wrong(__('admin.tw_last'), 'status');
            }
            if ((bool) $way->status !== $on) {
                $way->update(['status' => $on ? 1 : 0]);
                SettingsBook::note(auth('admin')->id(), 'transfer_way', self::told($way), __($on ? 'admin.method_on' : 'admin.method_off', [], 'en'));
            }

            return response()->json(['message' => __($on ? 'admin.method_on' : 'admin.method_off')]);
        });
    }

    public function drop(string $id): JsonResponse
    {
        return DB::transaction(function () use ($id) {
            $way = OfflinePaymentMethod::lockForUpdate()->findOrFail((int) $id);
            if (self::isLast($way)) {
                return SetupController::wrong(__('admin.tw_last'), 'status');
            }
            // A customer can still correct what they filled in, and that needs the questions.
            $waits = OfflinePayments::where('status', '!=', 'verified')->where('payment_info', 'like', '%"method_id":%')->where('created_at', '>', now()->subDays(30))
                ->pluck('payment_info')->contains(fn ($info) => (int) (json_decode($info, true)['method_id'] ?? 0) === $way->id);
            if ($waits) {
                return SetupController::wrong(__('admin.tw_waits'), 'status');
            }
            $told = self::told($way);
            $way->delete();
            SettingsBook::note(auth('admin')->id(), 'transfer_way', $told, null);

            return response()->json(['message' => __('admin.method_away')]);
        });
    }

    /** Whether customers can choose to pay by transfer at all. */
    private static function open(): bool
    {
        return SettingsBook::one('offline_payment_status') === '1';
    }

    /** The app waits forever when customers can pay by transfer and there is no account. */
    private static function isLast(OfflinePaymentMethod $way): bool
    {
        return $way->status && self::open() && !OfflinePaymentMethod::where('status', 1)->whereKeyNot($way->id)->exists();
    }

    private static function told(OfflinePaymentMethod $way): string
    {
        return $way->method_name . ' · ' . collect($way->method_fields)->map(fn ($row) => self::label($row['input_name'] ?? '') . ': ' . ($row['input_data'] ?? ''))->implode(' · ');
    }

    /** The old page kept names as "account_number". */
    public static function label(?string $name): string
    {
        return Str::ucfirst(trim(str_replace('_', ' ', (string) $name)));
    }

    /** The name an answer is sent and kept under. Letters of every language stay. */
    private static function key(string $what): string
    {
        $key = trim(preg_replace('/[^\p{L}\p{M}\p{N}]+/u', '_', mb_strtolower($what)), '_');

        return in_array($key, self::TAKEN, true) || ctype_digit($key) ? "info_$key" : $key;
    }

    private static function rows(Request $request, string $name): array
    {
        return array_filter((array) $request->input($name), 'is_array');
    }

    private static function text($value): string
    {
        return is_scalar($value) ? trim(preg_replace('/\s+/u', ' ', (string) $value)) : '';
    }
}

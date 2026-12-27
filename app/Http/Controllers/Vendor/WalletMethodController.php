<?php

namespace App\Http\Controllers\Vendor;

use App\CentralLogics\Helpers;
use App\Http\Controllers\Controller;
use App\Models\DisbursementWithdrawalMethod;
use App\Models\WithdrawalMethod;
use App\Support\StoreOwned;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Where Waddy sends the store's money (RD-4). */
class WalletMethodController extends Controller
{
    public function index()
    {
        return view('vendor-views.money.accounts', [
            'types' => WithdrawalMethod::ofStatus(1)->get(),
            'accounts' => DisbursementWithdrawalMethod::where('store_id', Helpers::get_store_id())->orderByDesc('is_default')->latest('id')->get(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $method = WithdrawalMethod::ofStatus(1)->findOrFail($request->input('withdraw_method'));
        $fields = [];
        foreach ($method->method_fields as $field) {
            $value = trim((string) (is_scalar($typed = $request->input($field['input_name'])) ? $typed : ''));
            if ($value === '' && !empty($field['is_required'])) {
                return response()->json(['message' => __('panel.account_fill', ['field' => self::label($field)])], 422);
            }
            $fields[$field['input_name']] = mb_substr($value, 0, 255);
        }

        // The first one is where automatic payouts go; they stop without a main account.
        $first = !DisbursementWithdrawalMethod::where('store_id', Helpers::get_store_id())->where('is_default', 1)->exists();
        DB::table('disbursement_withdrawal_methods')->insert([
            'store_id' => Helpers::get_store_id(), 'withdrawal_method_id' => $method->id, 'method_name' => $method->method_name,
            'method_fields' => json_encode($fields), 'is_default' => (int) $first, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return response()->json(['message' => __('panel.account_saved'), 'to' => $request->input('back') === 'balance' && Helpers::employee_module_permission_check('wallet') ? route('vendor.wallet.index') : null]);
    }

    public function default($id): JsonResponse
    {
        $account = StoreOwned::inPanel(DisbursementWithdrawalMethod::class, $id);
        DB::transaction(function () use ($account) {
            DisbursementWithdrawalMethod::where('store_id', $account->store_id)->whereKeyNot($account->id)->update(['is_default' => 0]);
            $account->is_default = 1;
            $account->save();
        });

        return response()->json(['message' => __('panel.account_main_done', ['name' => $account->method_name])]);
    }

    public function delete($id): JsonResponse
    {
        StoreOwned::inPanel(DisbursementWithdrawalMethod::class, $id)->delete();

        return response()->json(['message' => __('panel.account_deleted')]);
    }

    /** What a field of an account type is called. Waddy names them "account_number"; the hint beside it is written for people. */
    public static function label(array $field): string
    {
        return trim((string) ($field['placeholder'] ?? '')) ?: ucfirst(str_replace('_', ' ', $field['input_name']));
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AdminPanel\CashDesk;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/** The old store page takes cash in here (until AD-5). The page of its own is MoneyController::cash. */
class AccountTransactionController extends Controller
{
    /** The page expects its errors with an answer of 200. */
    public function store(Request $request)
    {
        $wrong = fn (string $message) => response()->json(['errors' => [['code' => 'amount', 'message' => $message]]]);
        $said = Validator::make($request->all(), ['type' => 'required|in:store', 'store_id' => 'required|integer', 'method' => 'required|string|max:190', 'ref' => 'nullable|string|max:190', 'amount' => 'required|numeric|min:0.01']);
        if ($said->fails()) {
            return $wrong($said->errors()->first());
        }
        $vendor = \App\Models\Store::findOrFail($request->store_id)->vendor_id;

        return CashDesk::collect('store', $vendor, (float) $request->amount, $request->input('method'), $request->ref) ? response()->json(200) : $wrong(translate('messages.insufficient_balance'));
    }
}

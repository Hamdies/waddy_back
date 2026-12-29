<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\WalletBonus;
use App\Services\AdminPanel\OrderBoard;
use App\Services\AdminPanel\WalletDesk;
use App\Services\SheetDownload;
use App\Support\AppClock;
use App\Support\MoneyRange;
use App\Support\StoreWords;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/** All customers' wallets and points, and what they get extra when they top up (AD-6). */
class WalletDeskController extends Controller
{
    private const DATES = ['this_month', 'today', 'week', 'last_month', 'year', 'all'];

    public function moves(Request $request, $which)
    {
        abort_unless(isset(WalletDesk::OF[$which]), 404);
        $range = MoneyRange::read($request, self::DATES);
        $types = WalletDesk::types($which);
        $with = ['user' => null, 'type' => is_string($request->query('type')) && isset($types[$request->query('type')]) ? $request->query('type') : null, 'typed' => is_string($request->query('q')) ? trim(mb_substr($request->query('q'), 0, 80)) : ''];
        if ($request->query('as')) {
            return $this->file($request, $which, $with, $range);
        }
        $rows = WalletDesk::rows(WalletDesk::moves($which, $with, $range))->paginate(WalletDesk::PER_PAGE)->withQueryString();

        return view('admin-views.people.wallets', ['which' => $which, 'with' => $with, 'range' => $range, 'choices' => self::DATES, 'types' => $types, 'rows' => $rows, 'by' => WalletDesk::by($rows->items()),
            'held' => WalletDesk::held($which), 'sums' => WalletDesk::sums($which, WalletDesk::moves($which, $with, $range))]);
    }

    private function file(Request $request, string $which, array $with, MoneyRange $range)
    {
        $money = $which === 'money';
        $heads = [__('admin.col_when'), __('admin.find_customer'), __('admin.col_phone'), __('admin.move_what'), __('admin.move_in'), ...($money ? [__('admin.move_bonus')] : []), __('admin.move_out'), __('admin.move_after'), __('admin.col_order'), __('admin.move_note'), __('admin.money_by')];

        return SheetDownload::make(MoneyController::file("wallet-$which", $request), $heads, (function () use ($which, $with, $range, $money) {
            foreach (WalletDesk::moves($which, $with, $range)->select('m.*', 'u.f_name', 'u.l_name', 'u.phone')->lazyByIdDesc(500, 'm.id', 'id')->chunk(500) as $rows) {
                $by = WalletDesk::by($rows);
                foreach ($rows as $row) {
                    $about = WalletDesk::about($row);
                    yield [MoneyController::moment($row->created_at), trim("$row->f_name $row->l_name"), (string) $row->phone, WalletDesk::word($which, $row->transaction_type), (float) $row->credit, ...($money ? [(float) $row->admin_bonus] : []), (float) $row->debit, (float) $row->balance,
                        $about['order'] ?? '', $about['words'], (string) ($by[$row->admin_id ?? 0] ?? '')];
                }
            }
        })());
    }

    // ------------------------------------------------------------- top-up bonus

    public function bonuses()
    {
        return view('admin-views.people.bonuses', ['bonuses' => WalletBonus::withoutGlobalScope('translate')->with('translations')->orderByDesc('end_date')->orderByDesc('id')->paginate(30),
            'on' => DB::table('business_settings')->whereIn('key', ['wallet_status', 'add_fund_status'])->pluck('value')->filter()->count() === 2]);
    }

    /** On, off, not begun, or over. */
    public static function state(WalletBonus $bonus): string
    {
        $today = AppClock::now()->toDateString();

        return match (true) {
            !$bonus->end_date || $bonus->end_date->toDateString() < $today => 'over',
            !$bonus->status => 'paused',
            $bonus->start_date?->toDateString() > $today => 'soon',
            default => 'live',
        };
    }

    public function saveBonus(Request $request, $bonus = null): JsonResponse
    {
        $bonus = $bonus ? WalletBonus::findOrFail($bonus) : new WalletBonus(['status' => 1]);
        $validator = Validator::make($request->all(), [
            'title_en' => 'required_without:title_ar|nullable|string|max:191', 'title_ar' => 'nullable|string|max:191', 'about_en' => 'nullable|string|max:1000', 'about_ar' => 'nullable|string|max:1000',
            'kind' => 'required|in:percentage,amount', 'value' => ['required', 'numeric', 'min:0.01', 'max:' . ($request->input('kind') === 'percentage' ? 100 : 100000)],
            'most' => 'exclude_unless:kind,percentage|required|numeric|min:0.01|max:100000', 'least' => 'required|numeric|min:0|max:1000000',
            'first' => 'required|date_format:Y-m-d', 'last' => ['required', 'date_format:Y-m-d', 'after_or_equal:first', ...($bonus->exists ? [] : ['after_or_equal:' . AppClock::now()->toDateString()])],
        ], ['title_en.*' => __('admin.bonus_wrong_name'), 'title_ar.*' => __('admin.bonus_wrong_name'), 'value.*' => __('admin.bonus_wrong_value'), 'most.*' => __('admin.bonus_wrong_most'), 'least.*' => __('admin.bonus_wrong_least'), 'first.*' => __('panel.offer_wrong_dates'), 'last.*' => __('panel.offer_wrong_dates')]);
        if ($validator->fails()) {
            return self::wrong($validator->errors()->first(), $validator->errors()->keys()[0]);
        }
        $said = $validator->validated();
        // A set amount can not be more than what was put in: that would be money for nothing.
        if ($said['kind'] === 'amount' && (float) $said['value'] > (float) $said['least']) {
            return self::wrong(__('admin.bonus_wrong_more'), 'least');
        }
        DB::transaction(function () use ($bonus, $said) {
            $bonus->fill(['bonus_type' => $said['kind'], 'bonus_amount' => $said['value'], 'maximum_bonus_amount' => $said['most'] ?? 0, 'minimum_add_amount' => $said['least'], 'start_date' => $said['first'], 'end_date' => $said['last']]);
            $bonus->title = $said['title_en'] ?? '' ?: $said['title_ar'];
            $bonus->save();
            StoreWords::write($bonus, 'title', ['en' => $said['title_en'] ?? '', 'ar' => $said['title_ar'] ?? '']);
            StoreWords::write($bonus, 'description', ['en' => $said['about_en'] ?? '', 'ar' => $said['about_ar'] ?? '']);
            $bonus->save();
        });

        return response()->json(['message' => __('admin.bonus_saved')]);
    }

    public function turnBonus(Request $request, $bonus): JsonResponse
    {
        $on = (bool) $request->validate(['status' => 'required|boolean'])['status'];
        WalletBonus::findOrFail($bonus)->update(['status' => (int) $on]);

        return response()->json(['message' => __($on ? 'admin.bonus_on' : 'admin.bonus_off')]);
    }

    public function dropBonus($bonus): JsonResponse
    {
        $bonus = WalletBonus::findOrFail($bonus);
        DB::transaction(function () use ($bonus) {
            $bonus->translations()->delete();
            $bonus->delete();
        });

        return response()->json(['message' => __('admin.bonus_gone')]);
    }

    private static function wrong(string $message, ?string $field = null): JsonResponse
    {
        return response()->json(['message' => $message, 'field' => $field], 422);
    }
}

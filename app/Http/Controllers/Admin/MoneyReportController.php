<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Store;
use App\Services\AdminPanel\MoneyReports;
use App\Services\AdminPanel\Scope;
use App\Services\SheetDownload;
use App\Support\MoneyRange;
use Illuminate\Http\Request;

/** Reports and taxes (AD-4). What they count is in Services\AdminPanel\MoneyReports. */
class MoneyReportController extends Controller
{
    private const PER_PAGE = 30;
    private const DATES = ['this_month', 'today', 'week', 'last_month', 'year', 'all'];

    public function show(Request $request, $which)
    {
        return $this->page($request, 'reports', $which, MoneyReports::REPORTS);
    }

    public function taxes(Request $request, $which)
    {
        return $this->page($request, 'taxes', $which, MoneyReports::TAXES);
    }

    private function page(Request $request, string $group, $which, array $known)
    {
        abort_unless(in_array($which, $known, true), 404);
        $reports = $this->read($request);
        $told = $group === 'taxes' ? $reports->tax($which) : $reports->report($which);
        if ($request->query('as')) {
            return $this->file($request, "$group-$which", $told, $reports->range);
        }
        $list = $told['list']->paginate(self::PER_PAGE)->withQueryString();

        return view('admin-views.money.report', ['list' => $list] + $told + [
            'group' => $group, 'which' => $which, 'known' => $known, 'reports' => $reports, 'range' => $reports->range, 'choices' => self::DATES, 'zones' => MoneyReports::zones(),
            'kinds' => array_values(array_filter(['food', 'grocery', 'pets'], fn ($kind) => Scope::ids($kind))),
            'keep' => array_filter(['kind' => $reports->kind, 'zone' => $reports->zone, 'store' => $reports->store?->id, 'q' => $reports->typed, 'only' => $reports->only, 'rate' => $reports->rates]),
        ]);
    }

    private function read(Request $request): MoneyReports
    {
        $number = fn (string $name) => is_string($request->query($name)) && ctype_digit($request->query($name)) ? (int) $request->query($name) : null;
        $words = fn (string $name) => is_string($request->query($name)) ? trim(mb_substr($request->query($name), 0, 80)) : '';
        $rates = $request->query('rate');

        return new MoneyReports(MoneyRange::read($request, self::DATES), in_array($request->query('kind'), ['food', 'grocery', 'pets'], true) ? $request->query('kind') : null,
            Scope::adminZone() ? null : $number('zone'), $number('store') ? Store::findOrFail($number('store')) : null, $words('q'), $words('only'),
            is_array($rates) ? array_map(fn ($each) => array_values(array_filter((array) $each, fn ($id) => is_string($id) && ctype_digit($id))), array_intersect_key($rates, MoneyReports::BASES)) : []);
    }

    private function file(Request $request, string $name, array $told, MoneyRange $range)
    {
        $days = $range->key === 'all' ? 'all' : $range->from->format('Y-m-d') . '-to-' . $range->to->format('Y-m-d');

        return SheetDownload::make("$name-$days" . ($request->query('as') === 'csv' ? '.csv' : '.xlsx'), array_column($told['columns'], 'title'), (function () use ($told) {
            foreach ($told['list']->lazy(500) as $row) {
                yield array_map(fn ($column) => MoneyReports::plain($column, $row), $told['columns']);
            }
        })());
    }
}

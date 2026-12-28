<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** The dates of a report: one of the ready choices, or two days the person picked. Days are Cairo days, up to now. */
final class MoneyRange
{
    private const DAYS = ['today' => 1, 'week' => 7, 'month' => 30, 'quarter' => 90, 'year' => 365];

    private function __construct(public readonly string $key, public readonly Carbon $from, public readonly Carbon $to, public readonly bool $cut = false)
    {
    }

    /**
     * @param  string[]  $choices  the first one is used when the address names none
     * @param  int  $most  the longest range in days, 0 for any
     */
    public static function read(Request $request, array $choices, int $most = 0): self
    {
        $now = AppClock::now();
        [$from, $to] = [self::day($request->query('from')), self::day($request->query('to'))];
        if ($from && $to) {
            [$from, $to] = $from->lte($to) ? [$from, $to] : [$to, $from];
            [$from, $to] = [$from->min($now)->startOfDay(), $to->endOfDay()->min($now)];
            $cut = $most && $from->diffInDays($to->copy()->startOfDay()) >= $most;

            return new self('custom', $cut ? $to->copy()->startOfDay()->subDays($most - 1) : $from, $to, $cut);
        }
        $key = in_array($request->query('period'), $choices, true) ? $request->query('period') : $choices[0];

        if ($key === 'last_month') {
            return new self($key, $now->copy()->startOfMonth()->subMonth(), $now->copy()->startOfMonth()->subSecond());
        }
        if ($key === 'this_month') {
            return new self($key, $now->copy()->startOfMonth(), $now);
        }

        return new self($key, $key === 'all' ? Carbon::create(2000, 1, 1, 0, 0, 0, AppClock::timezone()) : $now->copy()->startOfDay()->subDays(self::DAYS[$key] - 1), $now);
    }

    private static function day($typed): ?Carbon
    {
        return is_string($typed) && preg_match('/^(20\d\d)-(\d\d)-(\d\d)$/', $typed, $part) && checkdate((int) $part[2], (int) $part[3], (int) $part[1])
            ? Carbon::create((int) $part[1], (int) $part[2], (int) $part[3], 0, 0, 0, AppClock::timezone()) : null;
    }

    public function days(): int
    {
        return (int) $this->from->copy()->startOfDay()->diffInDays($this->to->copy()->startOfDay()) + 1;
    }

    /** The bounds in the zone rows are stored in. @return Carbon[] */
    public function stored(): array
    {
        return [$this->from->copy()->timezone(AppClock::storageTimezone()), $this->to->copy()->timezone(AppClock::storageTimezone())];
    }

    /** What an address needs to show the same dates again. */
    public function query(): array
    {
        return $this->key === 'custom' ? ['from' => $this->from->format('Y-m-d'), 'to' => $this->to->format('Y-m-d')] : ['period' => $this->key];
    }

    /** "1 Dec to 12 Dec" */
    public function words(): string
    {
        $day = fn (Carbon $at) => $at->copy()->locale(app()->getLocale())->translatedFormat($at->isSameYear(AppClock::now()) ? 'j M' : 'j M Y');

        return $this->from->isSameDay($this->to) ? $day($this->from) : __('panel.range_words', ['from' => $day($this->from), 'to' => $day($this->to)]);
    }
}

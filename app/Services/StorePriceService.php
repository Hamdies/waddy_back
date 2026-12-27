<?php

namespace App\Services;

use App\Models\Item;
use App\Models\Store;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Prices from the dashboard's list (RD-3): one product, or many by a
 * percentage with an undo that is kept for some hours. Where Waddy approves
 * price changes, the new price goes to the approval list instead.
 */
class StorePriceService
{
    public const MIN_PERCENT = -90;
    public const MAX_PERCENT = 200;
    /** Each product for approval is a copy with its texts and photos, so a change of many is taken in parts. */
    public const MAX_WAITING = 500;

    private const CHUNK = 500;
    private const UNDO_HOURS = 6;

    public function __construct(private Store $store)
    {
    }

    private function items()
    {
        return DB::table('items')->where('store_id', $this->store->id)->where('is_approved', 1);
    }

    public static function needsApproval(): bool
    {
        $rules = ItemApproval::rules();

        return $rules['price'] || $rules['anything'];
    }

    /**
     * A price moved by a percentage, to a number that looks like a price: whole
     * from 20 up, halves from 5 up, quarters below. products.js shows the same.
     */
    public static function moved(float $price, int $percent): float
    {
        $cents = (int) round($price * 100);
        if ($cents <= 0) {
            return $price;
        }
        $exact = $cents * (100 + $percent) / 100;
        $step = $exact >= 2000 ? 100 : ($exact >= 500 ? 50 : 25);
        $new = (int) floor($exact / $step + .5) * $step;
        // Too small a change for that: to the piastre.
        if ($new <= 0 || $new === $cents) {
            $new = max(1, (int) floor($exact + .5));
        }

        return $new / 100;
    }

    /** The discount has to stay under the price; this is the check of the product form. */
    private static function allowed(object $item, float $price): bool
    {
        $off = $item->discount_type === 'amount' ? (float) $item->discount : $price * (float) $item->discount / 100;

        return $off <= 0 || $off < $price;
    }

    private static function cheapest(array $choices): ?float
    {
        $prices = array_filter(array_map(fn ($choice) => round((float) ($choice['price'] ?? 0), 2), $choices));

        return $prices ? min($prices) : null;
    }

    private static function choices(object $item): array
    {
        return json_decode($item->variations ?? '[]', true) ?: [];
    }

    /** @return array{price: float, waiting: bool}|string the new price, or why not, as a text key */
    public function set(int $id, float $price): array|string
    {
        return DB::transaction(function () use ($id, $price) {
            $item = $this->items()->where('id', $id)->lockForUpdate()->first();
            if (!$item) {
                return 'item_gone';
            }
            if (self::choices($item)) {
                return 'item_has_choices';
            }
            if (!self::allowed($item, $price)) {
                return 'price_under_discount';
            }
            if (round((float) $item->price, 2) === round($price, 2)) {
                return ['price' => $price, 'waiting' => false];
            }
            if (self::needsApproval()) {
                ItemApproval::waitingCopy((object) (['price' => $price] + (array) $item), ['price']);

                return ['price' => (float) $item->price, 'waiting' => true];
            }
            $this->items()->where('id', $id)->update(['price' => $price, 'updated_at' => now()]);

            return ['price' => $price, 'waiting' => false];
        });
    }

    /**
     * The price and stock of each choice (size, colour) of one product. The
     * product's own price goes along when it was that of the cheapest choice.
     *
     * @return array{waiting: bool}|string or why not, as a text key
     */
    public function setChoices(Item $item, array $wanted): array|string
    {
        return DB::transaction(function () use ($item, $wanted) {
            $row = DB::table('items')->where('id', $item->id)->lockForUpdate()->first();
            $choices = $prices = self::choices($row);
            foreach ($wanted as $one) {
                $at = array_search((string) $one['type'], array_map(strval(...), array_column($choices, 'type')), true);
                if ($at !== false) {
                    $choices[$at]['stock'] = $prices[$at]['stock'] = (int) $one['stock'];
                    $prices[$at]['price'] = round((float) $one['price'], 2);
                }
            }
            $moved = array_column($prices, 'price') != array_column($choices, 'price');
            if ($moved && array_filter($prices, fn ($choice, $at) => ($choice['price'] ?? 0) != ($choices[$at]['price'] ?? 0) && !self::allowed($row, (float) $choice['price']), ARRAY_FILTER_USE_BOTH)) {
                return 'price_under_discount';
            }
            $waits = $moved && (self::needsApproval() || ItemApproval::rules()['variation']);
            $price = round((float) $row->price, 2) === self::cheapest($choices) ? self::cheapest($prices) : (float) $row->price;
            if ($waits) {
                ItemApproval::waitingCopy((object) (['variations' => json_encode($prices), 'price' => $price] + (array) $row),
                    $price === (float) $row->price ? ['variations'] : ['variations', 'price']);
            }
            $saved = $waits ? $choices : $prices;
            DB::table('items')->where('id', $row->id)->update(['variations' => json_encode($saved), 'stock' => array_sum(array_column($saved, 'stock')), 'updated_at' => now()]
                + ($waits ? [] : ['price' => $price]));

            return ['waiting' => $waits];
        });
    }

    /**
     * Moves the prices of these products. A price that would fall under its
     * discount stays as it is.
     *
     * @param  int[]  $ids
     * @return array{changed: int, waiting: int, left: int}
     */
    public function change(array $ids, int $percent): array
    {
        $approval = self::needsApproval();
        $before = [];
        $left = 0;
        DB::transaction(function () use ($ids, $percent, $approval, &$before, &$left) {
            [$before, $left] = [[], 0];
            foreach (array_chunk($ids, self::CHUNK) as $chunk) {
                $items = $this->items()->whereIntegerInRaw('id', $chunk)->orderBy('id')->lockForUpdate()
                    ->get($approval ? ['*'] : ['id', 'price', 'discount', 'discount_type', 'variations']);
                $new = [];
                foreach ($items as $item) {
                    $price = self::moved((float) $item->price, $percent);
                    $choices = self::choices($item);
                    $moved = array_map(fn ($choice) => ['price' => self::moved((float) ($choice['price'] ?? 0), $percent)] + $choice, $choices);
                    if (!self::allowed($item, $price) || array_filter($moved, fn ($choice) => $choice['price'] > 0 && !self::allowed($item, $choice['price']))) {
                        $left++;
                        continue;
                    }
                    if ($price === (float) $item->price && $moved == $choices) {
                        continue;
                    }
                    $after = $choices ? json_encode($moved) : null;
                    if ($approval) {
                        ItemApproval::waitingCopy((object) (['price' => $price] + ($after ? ['variations' => $after] : []) + (array) $item), ['price', ...($after ? ['variations'] : [])]);
                    } else {
                        $new[$item->id] = $price;
                    }
                    $before[] = $after ? [$item->id, (float) $item->price, $price, $item->variations, $after] : [$item->id, (float) $item->price, $price];
                    if ($after && !$approval) {
                        $this->items()->where('id', $item->id)->update(['variations' => $after]);
                    }
                }
                $this->write($new);
            }
        });
        if ($before && !$approval) {
            Cache::put($this->key(), ['percent' => $percent, 'count' => count($before), 'at' => now()->timestamp, 'rows' => $before], now()->addHours(self::UNDO_HOURS));
        }

        return ['changed' => $approval ? 0 : count($before), 'waiting' => $approval ? count($before) : 0, 'left' => $left];
    }

    /** The last change of many prices, while it can be undone. */
    public function last(): ?array
    {
        $last = Cache::get($this->key());

        return $last ? ['percent' => $last['percent'], 'count' => $last['count'], 'at' => $last['at']] : null;
    }

    public function forget(): void
    {
        Cache::forget($this->key());
    }

    /** Puts the old prices back, except where the price was changed again since. */
    public function undo(): ?int
    {
        $last = Cache::pull($this->key());
        if (!$last) {
            return null;
        }

        return DB::transaction(function () use ($last) {
            $done = 0;
            foreach (array_chunk($last['rows'], self::CHUNK) as $chunk) {
                $now = $this->items()->whereIntegerInRaw('id', array_column($chunk, 0))->orderBy('id')->lockForUpdate()->get(['id', 'price', 'variations'])->keyBy('id');
                $back = [];
                foreach ($chunk as $row) {
                    [$id, $old, $new] = $row;
                    $item = $now->get($id);
                    if (!$item || round((float) $item->price, 2) !== round($new, 2)) {
                        continue;
                    }
                    if (isset($row[4])) {
                        // Stock may have been sold since, so only the prices go back.
                        $was = array_column(json_decode($row[3], true), 'price', 'type');
                        $choices = self::choices($item);
                        if (array_column($choices, 'price', 'type') != array_column(json_decode($row[4], true), 'price', 'type')) {
                            continue;
                        }
                        $this->items()->where('id', $id)->update(['variations' => json_encode(array_map(fn ($choice) => ['price' => $was[$choice['type']]] + $choice, $choices))]);
                    }
                    $back[$id] = $old;
                }
                $this->write($back);
                $done += count($back);
            }

            return $done;
        });
    }

    /** @param  array<int, float>  $prices  item id => price, one statement for all */
    private function write(array $prices): void
    {
        if (!$prices) {
            return;
        }
        $cases = $values = [];
        foreach ($prices as $id => $price) {
            $cases[] = 'WHEN ? THEN ?';
            array_push($values, $id, number_format($price, 2, '.', ''));
        }
        $ids = implode(',', array_keys($prices));
        DB::update('UPDATE items SET price = CASE id ' . implode(' ', $cases) . " END, updated_at = ? WHERE store_id = ? AND id IN ($ids)", [...$values, now(), $this->store->id]);
    }

    private function key(): string
    {
        return "store_price_undo_{$this->store->id}";
    }
}

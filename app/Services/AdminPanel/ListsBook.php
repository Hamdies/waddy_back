<?php

namespace App\Services\AdminPanel;

/**
 * The order of the lists in the customer app (AD-8). Each list has an order of its own ("usual") that needs no choices;
 * only another order lets one say what happens to closed stores and sold-out products. Offered here is what the app obeys.
 * New products have no choice: the app always shows the newest first.
 */
class ListsBook
{
    private const ITEM = ['order_count', 'review_count', 'rating', 'a_to_z', 'z_to_a'];

    private const WORD = ['latest', 'oldest', 'order_count', 'a_to_z', 'z_to_a'];

    /** card => list => [the orders to choose from, what else can be said] */
    private const LISTS = [
        'stores' => [
            'popular_store' => [['nearest_first', 'order_count', 'review_count', 'rating'], ['rating', 'temp_closed', 'unavailable']],
            'recommended_store' => [['order_count', 'review_count', 'rating'], ['rating', 'temp_closed', 'unavailable']],
            'top_offer_near_me_stores' => [['desc_discount', 'asc_discount', 'review_count', 'rating'], ['temp_closed', 'unavailable']],
            'latest_stores' => [['latest_created', 'review_count', 'rating', 'a_to_z', 'z_to_a'], ['temp_closed', 'unavailable']],
            'all_stores' => [['latest_created', 'first_created', ...self::ITEM], ['temp_closed', 'unavailable']],
        ],
        'products' => [
            'popular_item' => [['latest_created', 'first_created', ...self::ITEM], ['temp_closed', 'unavailable']],
            'best_reviewed_item' => [['order_count', 'review_count', 'rating'], ['temp_closed', 'unavailable']],
            'special_offer' => [self::ITEM, ['unavailable']],
            'item_campaign' => [['order_count', 'end_first', 'a_to_z', 'z_to_a'], []],
            'category_sub_category_item' => [self::ITEM, ['temp_closed', 'unavailable']],
            'brand_item' => [self::ITEM, ['temp_closed', 'unavailable']],
            'basic_medicine' => [self::ITEM, ['temp_closed', 'unavailable']],
            'product_search' => [[], ['temp_closed', 'unavailable']], // the best match is always first
        ],
        'words' => ['category_list' => [self::WORD, []], 'brand' => [self::WORD, []], 'common_condition' => [self::WORD, []]],
    ];

    public static function book(): array
    {
        return ['lists' => collect(self::LISTS)->mapWithKeys(function (array $lists, string $card) {
            $fields = [];
            foreach ($lists as $list => [$orders, $more]) {
                if ($orders) {
                    $fields["{$list}_sort_by_general"] = ['list', 'usual' => 'usual', 'of' => ['usual', ...$orders], 'names' => 'admin.sort_', 'at' => ['order', $list, 'general']];
                }
                foreach ($more as $what) {
                    $fields["{$list}_sort_by_$what"] = ['list', 'usual' => 'none', 'of' => $what === 'rating' ? ['none', 'two_plus', 'three_plus', 'three_half_plus', 'four_plus'] : ['none', 'last', 'remove'], 'names' => $what === 'rating' ? 'admin.least_' : 'admin.away_', 'at' => ['order', $list, $what]]
                        + ($orders ? ['when' => "{$list}_sort_by_general " . implode(' ', $orders)] : []);
                }
            }

            return ["lists_$card" => $fields];
        })->all()];
    }

    /** Has the list an order to choose, or is there only what happens to closed stores and sold-out products? */
    public static function hasOrder(string $list): bool
    {
        return collect(self::LISTS)->contains(fn ($lists) => !empty($lists[$list][0]));
    }
}

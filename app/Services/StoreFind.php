<?php

namespace App\Services;

use App\CentralLogics\Helpers;
use App\Models\Order;
use App\Models\Store;
use App\Services\Search\SearchQuery;

/** Orders and products for the dashboard's search window, while someone types (RD-2). */
class StoreFind
{
    private const SHOWN = 5;

    /** Order status => its name in lang/{locale}/panel.php */
    public const STATES = ['pending' => 'new', 'confirmed' => 'accepted', 'accepted' => 'accepted', 'processing' => 'preparing', 'handover' => 'ready', 'picked_up' => 'way',
        'delivered' => 'delivered', 'canceled' => 'canceled', 'failed' => 'failed', 'refund_requested' => 'refund_requested', 'refund_request_canceled' => 'delivered', 'refunded' => 'refunded'];

    /** Running orders when nothing is typed, else by number, name or phone. */
    public static function orders(Store $store, string $typed): array
    {
        $words = self::words($typed);
        $orders = $words
            ? Order::withoutGlobalScopes()->where('orders.store_id', $store->id)->StoreOrder()->NotDigitalOrder()
                ->when(!StoreOrderBoard::storeConfirms($store), fn ($query) => $query->where(fn ($q) => $q->where('order_status', '<>', 'pending')->orWhere('order_type', 'take_away')->orWhereIn('orders.id', StoreOrderBoard::running($store)->select('orders.id'))))
                ->where(function ($query) use ($words) {
                    foreach ($words as $word) {
                        $like = SearchQuery::contains($word);
                        $query->where(function ($q) use ($word, $like) {
                            $q->whereHas('customer', fn ($customer) => $customer->withoutGlobalScopes()->where('f_name', 'like', $like)->orWhere('l_name', 'like', $like)->orWhere('phone', 'like', $like));
                            if (ctype_digit($word)) {
                                $q->orWhere('orders.id', $word);
                            }
                            // The person at the door. The address is JSON as text: Arabic letters in it may be written as codes.
                            if (ctype_digit($word) && strlen($word) >= 6) {
                                $q->orWhere('orders.delivery_address', 'like', $like);
                            } elseif (mb_strlen($word) >= 3) {
                                $q->orWhere(fn ($guest) => $guest->where('orders.is_guest', 1)->where(fn ($address) => $address->where('orders.delivery_address', 'like', $like)
                                    ->orWhere('orders.delivery_address', 'like', SearchQuery::contains(trim(json_encode($word), '"')))));
                            }
                        });
                    }
                })
            : StoreOrderBoard::current($store);
        $current = StoreOrderBoard::current($store);

        return $orders->with(['customer' => fn ($query) => $query->withoutGlobalScopes()])
            // The number that was typed comes first.
            ->when(count($words) === 1 && ctype_digit($words[0]), fn ($query) => $query->orderByRaw('orders.id = ? desc', [$words[0]]))
            ->orderByDesc('orders.id')->limit($words ? self::SHOWN : 3)->get()
            ->map(function (Order $order) use ($current) {
                $address = json_decode($order->delivery_address ?? '', true) ?: [];
                $name = trim((string) ($address['contact_person_name'] ?? '')) ?: trim("{$order->customer?->f_name} {$order->customer?->l_name}") ?: __('panel.board_guest');
                $running = StoreOrderBoard::column($order) && (clone $current)->whereKey($order->id)->exists();

                return [
                    'icon' => 'orders', 'text' => "\u{2068}#$order->id\u{2069} \u{2068}$name\u{2069}", 'about' => __('panel.state_' . (self::STATES[$order->order_status] ?? 'new')),
                    'url' => $running ? route('vendor.order.board') . "#$order->id" : route('vendor.order.details', $order->id),
                ];
            })->all();
    }

    public static function products(Store $store, string $typed): array
    {
        $rows = (new StoreMenuService($store))->find($typed, self::SHOWN);

        return array_map(fn ($item) => [
            'icon' => 'products', 'text' => $item['name'], 'url' => route('vendor.item.edit', $item['id']),
            'about' => $item['status'] ? StoreOrderBoard::money($item['price']) : __('panel.search_off'),
        ], $rows);
    }

    /** @return string[] words, with phone numbers written in pieces put together */
    private static function words(string $typed): array
    {
        if (preg_match('/^[\s\d+()\-]+$/', $typed)) {
            $typed = preg_replace('/\D/', '', $typed);
        }

        return array_map(fn ($word) => ltrim($word, '#'), array_filter(SearchQuery::fromString($typed)->terms(), fn ($word) => ltrim($word, '#') !== ''));
    }
}

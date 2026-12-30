<?php

namespace App\Services\AdminPanel;

use App\Models\DeliveryMan;
use App\Models\Item;
use App\Models\Order;
use App\Models\Store;
use App\Models\User;
use App\Scopes\StoreScope;
use App\Services\Search\SearchQuery;
use App\Services\StoreFind;
use App\Support\AdminAccess;
use Illuminate\Database\Eloquent\Builder;

/** What the admin's frame asks on every page: the counts in its menu, and its search (AD-1). */
class Frame
{
    private const SHOWN = 4;

    /**
     * What waits for somebody, for the red numbers. The keys are those of AdminMenu::COUNTED.
     * Only what the person may open is counted.
     */
    public static function counts(): array
    {
        $of = fn (string $resource, string ...$codes) => Panel::allowed($resource)
            ? array_sum(array_map(fn ($code) => Panel::resource($resource)->statusCount('all', $code), $codes)) : 0;
        $can = fn (string $route, callable $count) => AdminAccess::can($route) ? $count() : 0;
        $orders = Panel::allowed('orders');

        return [
            'live' => $orders ? OrderBoard::current()->count() : 0,
            'latest' => $orders ? (int) Order::StoreOrder()->max('id') : 0,
            'refunds' => $of('orders', 'refundreq'),
            'transfers' => $can('admin.orders.transfers', fn () => Order::StoreOrder()->whereHas('offline_payments', fn ($q) => $q->where('status', 'pending'))->count()),
            'applications' => $can('admin.stores.applications', fn () => StoreDesk::applications('waiting')->count()),
            'joining' => $can('admin.people.riders.applications', fn () => RiderDesk::applications('waiting')->count()),
            'papers' => $can('admin.stores.papers', fn () => PaperDesk::waiting()->count()),
            'clinics' => $can('admin.stores.clinics', fn () => ClinicDesk::applications('waiting')->count()),
            'approvals' => $can('admin.products.approvals', fn () => ApprovalDesk::waiting()->count()),
            'support' => $can('admin.message.list', fn () => SupportInbox::waiting()->count()),
            'said' => $can('admin.message.list', fn () => (int) SupportInbox::waiting()->max('last_message_id')),
            'joins' => $can('admin.grow.campaigns', PromoDesk::asked(...)),
            'ads' => $can('admin.grow.ads', fn () => PromoDesk::ads('waiting')->count()),
            'spots' => $can('admin.grow.spots', fn () => array_sum(SpotsDesk::waiting())),
            'payouts' => $can('admin.money.payouts', fn () => PayoutDesk::total()['count']),
        ];
    }

    /** Settings, orders, stores, products, customers and riders that fit, each as {icon, text, about, url}. */
    public static function find(string $typed): array
    {
        $typed = trim(mb_substr($typed, 0, SearchQuery::MAX_LENGTH));
        $number = preg_match('/^[\s\d+()\-#٠-٩]+$/u', $typed) ? preg_replace('/\D/', '', strtr($typed, array_combine(mb_str_split('٠١٢٣٤٥٦٧٨٩'), range(0, 9)))) : null;
        if ($number === '' || mb_strlen($number ?? $typed) < ($number === null ? 2 : 1)) {
            return [];
        }
        // Numbers are kept with +20 and typed with 0, or the other way round.
        $phone = $number !== null && strlen($number) >= 5 ? SearchQuery::contains(preg_replace('/^(0020|20|0)/', '', $number)) : null;
        $words = $number === null ? array_map([SearchQuery::class, 'contains'], SearchQuery::fromString($typed)->terms()) : [];

        return [
            ...($number === null ? self::settings($typed) : []),
            ...self::orders($number, $phone, $words),
            ...self::people('admin.stores.show', Store::withoutGlobalScope('translate')->with('module'), 'store', $phone, $words, ['name'], fn ($store) => [$store->name, $store->module?->module_name]),
            ...self::people('admin.people.customer', User::query(), 'customer', $phone, $words, ['f_name', 'l_name'], fn ($user) => [trim("$user->f_name $user->l_name"), $user->phone]),
            ...self::people('admin.people.rider', DeliveryMan::query()->whereNull('store_id'), 'rider', $phone, $words, ['f_name', 'l_name'], fn ($rider) => [trim("$rider->f_name $rider->l_name"), $rider->phone]),
            ...($words ? self::people('admin.products.open', Item::withoutGlobalScope(StoreScope::class)->withoutGlobalScope('translate')->with(['store' => fn ($q) => $q->withoutGlobalScopes()]), 'product', null, $words, ['name'], fn ($item) => [$item->name, $item->store?->name]) : []),
        ];
    }

    private static function settings(string $typed): array
    {
        return AdminAccess::can('admin.setup.show') ? array_map(fn ($found) => [
            'icon' => 'settings', 'text' => __("admin.st_$found[key]"), 'about' => __("admin.page_set_$found[page]"),
            'url' => route('admin.setup.show', $found['page']) . "#$found[key]",
        ], SettingsBook::find($typed, self::SHOWN)) : [];
    }

    private static function orders(?string $number, ?string $phone, array $words): array
    {
        if (!AdminAccess::can('admin.orders.show')) {
            return [];
        }

        return Order::StoreOrder()->with(['customer' => fn ($q) => $q->withoutGlobalScopes(), 'store' => fn ($q) => $q->withoutGlobalScopes()])
            ->where(function (Builder $query) use ($number, $phone, $words) {
                if ($number !== null) {
                    $query->where('orders.id', $number);
                }
                if ($phone) {
                    $query->orWhereHas('customer', fn ($q) => $q->where('phone', 'like', $phone))->orWhere('orders.delivery_address', 'like', $phone);
                }
                if ($words) {
                    $query->whereHas('customer', fn ($q) => self::words($q, $words, ['f_name', 'l_name']));
                }
            })
            ->orderByDesc('orders.id')->limit(self::SHOWN)->get()
            ->map(fn (Order $order) => [
                'icon' => 'orders', 'url' => route('admin.orders.show', $order->id),
                'text' => "\u{2068}#$order->id\u{2069} \u{2068}" . ($order->store?->name ?? '') . "\u{2069}",
                'about' => __('panel.state_' . (StoreFind::STATES[$order->order_status] ?? 'new')),
            ])->all();
    }

    /** Anything with a name, and maybe a phone. Names of stores and products also in the other language. */
    private static function people(string $route, Builder $query, string $kind, ?string $phone, array $words, array $names, callable $say): array
    {
        if ((!$phone && !$words) || !AdminAccess::can($route)) {
            return [];
        }
        $model = $query->getModel();
        $query->where(function (Builder $q) use ($phone, $words, $names, $model) {
            if ($phone) {
                return $q->where('phone', 'like', $phone);
            }
            self::words($q, $words, $names);
            if (method_exists($model, 'translations')) {
                $q->orWhereIn($model->getQualifiedKeyName(), fn ($t) => $t->from('translations')->select('translationable_id')
                    ->where('translationable_type', $model::class)->where('key', 'name')
                    ->where(fn ($each) => collect($words)->each(fn ($word) => $each->where('value', 'like', $word))));
            }
        });

        return $query->orderByDesc($model->getQualifiedKeyName())->limit(self::SHOWN)->get()->map(function ($found) use ($route, $kind, $say) {
            [$name, $more] = $say($found);

            return [
                'icon' => ['store' => 'store', 'product' => 'products', 'customer' => 'people', 'rider' => 'rider'][$kind],
                'text' => "\u{2068}" . ($name ?: '—') . "\u{2069}", 'about' => __("admin.find_$kind") . ($more ? " · \u{2068}$more\u{2069}" : ''),
                'url' => route($route, $found->id),
            ];
        })->all();
    }

    /** Every word is in one of the columns. */
    private static function words(Builder $query, array $words, array $columns): Builder
    {
        return $query->where(function ($all) use ($words, $columns) {
            foreach ($words as $word) {
                $all->where(fn ($any) => collect($columns)->each(fn ($column) => $any->orWhere($column, 'like', $word)));
            }
        });
    }
}

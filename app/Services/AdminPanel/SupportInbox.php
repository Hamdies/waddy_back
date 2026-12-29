<?php

namespace App\Services\AdminPanel;

use App\CentralLogics\Helpers;
use App\Models\Admin;
use App\Models\Conversation;
use App\Models\DeliveryMan;
use App\Models\Message;
use App\Models\Order;
use App\Models\Store;
use App\Models\User;
use App\Models\UserInfo;
use App\Models\Vendor;
use App\Services\Search\SearchQuery;
use App\Services\StoreFind;
use App\Services\StoreNews;
use App\Services\StoreOrderBoard;
use App\Services\StorePushService;
use App\Support\AppClock;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * One inbox for what customers, stores and riders write to Waddy (AD-3).
 *
 * A chat waits for Waddy while the other side spoke last and nobody marked it
 * as done. Support's side of a conversation is 0; an admin's own number is only
 * on the messages, so everybody sees who answered.
 */
class SupportInbox
{
    public const SHOWN = 50;
    public const PHOTOS = 3;
    public const KINDS = ['customer', 'store', 'rider'];
    /** Chats that nobody answered for this long can be closed together. */
    public const OLD_DAYS = 7;

    /** Which user_infos column says who it is. */
    private const COLUMNS = ['customer' => 'user_id', 'store' => 'vendor_id', 'rider' => 'deliveryman_id'];

    /** user_infos.id of the other side. */
    private const THEIRS = "(case when conversations.sender_id = 0 or conversations.sender_type = 'admin' then conversations.receiver_id else conversations.sender_id end)";

    public const WITH = ['last_message', 'sender', 'receiver'];

    public static function all(): Builder
    {
        return Conversation::where(fn ($q) => $q->where('sender_type', 'admin')->orWhere('receiver_type', 'admin'))->whereNotNull('last_message_id');
    }

    public static function waiting(): Builder
    {
        return self::all()->where(fn ($q) => $q->whereNull('resolved_at')->orWhereColumn('resolved_at', '<', 'last_message_time'))
            ->whereHas('last_message', fn ($q) => $q->whereRaw('messages.sender_id = ' . self::THEIRS));
    }

    /** Important ones, then who waits longest; what is old already comes last. */
    public static function nextFirst(Builder $chats): Builder
    {
        return $chats->orderByRaw("case when conversations.priority in ('high', 'urgent') then 0 when conversations.last_message_time >= ? then 1 else 2 end", [now()->subDays(self::OLD_DAYS)])->orderBy('last_message_time');
    }

    /** @param  array{show: string, who: ?string, q: string}  $filter */
    public static function find(array $filter): Builder
    {
        $chats = match ($filter['show']) {
            'waiting' => self::nextFirst(self::waiting()),
            'mine' => self::all()->where('assignee_admin_id', auth('admin')->id())->orderByDesc('last_message_time'),
            default => self::all()->orderByDesc('last_message_time'),
        };
        if ($filter['who']) {
            $chats->whereIn(DB::raw(self::THEIRS), UserInfo::withoutGlobalScopes()->whereNotNull(self::COLUMNS[$filter['who']])->select('id'));
        }
        if (($typed = trim($filter['q'])) !== '') {
            $chats->whereIn(DB::raw(self::THEIRS), self::people($typed));
        }

        return $chats->with(self::WITH);
    }

    /** Whose name, phone, store or order it is. */
    private static function people(string $typed): Builder
    {
        $digits = preg_match('/^[\s\d+()\-#٠-٩]+$/u', $typed) ? preg_replace('/\D/', '', strtr($typed, array_combine(mb_str_split('٠١٢٣٤٥٦٧٨٩'), range(0, 9)))) : '';
        $people = UserInfo::withoutGlobalScopes()->select('id');
        if ($digits !== '') {
            $phone = SearchQuery::contains(preg_replace('/^(0020|20|0)/', '', $digits));
            $order = Order::withoutGlobalScopes()->where('id', $digits);

            return $people->where(fn ($q) => $q->where(fn ($q) => strlen($digits) >= 5 ? $q->where('phone', 'like', $phone) : $q->whereRaw('1 = 0'))
                ->orWhereIn('user_id', (clone $order)->where('is_guest', 0)->select('user_id')));
        }
        $words = array_map([SearchQuery::class, 'contains'], SearchQuery::fromString(mb_substr($typed, 0, SearchQuery::MAX_LENGTH))->terms()) ?: ['%'];
        $all = fn ($q, array $columns) => collect($words)->each(fn ($word) => $q->where(fn ($q) => collect($columns)->each(fn ($column) => $q->orWhere($column, 'like', $word))));

        return $people->where(fn ($q) => $q->where(fn ($q) => $all($q, ['f_name', 'l_name']))
            ->orWhereIn('vendor_id', Store::withoutGlobalScopes()->where(fn ($q) => $all($q, ['name']))->select('vendor_id')));
    }

    /** What a row of the list shows. Needs the relations of WITH. */
    public static function present(Conversation $chat): array
    {
        $person = self::other($chat);
        $last = $chat->last_message;
        $done = $chat->resolved_at && $chat->resolved_at >= $chat->last_message_time;

        return [
            'id' => $chat->id, 'kind' => $kind = self::kind($person), 'name' => self::nameOf($person, $kind),
            'text' => trim((string) $last?->message) ?: __('panel.need_message_photo'),
            'when' => $chat->last_message_time ? self::short($chat->last_message_time) : '', 'ago' => $chat->last_message_time ? OrderBoard::ago($chat->last_message_time) : '', 'day' => $chat->last_message_time ? StoreOrderBoard::day($chat->last_message_time) : '',
            'mine' => $last && $last->sender_id !== $person?->id, 'done' => (bool) $done,
            'waits' => !$done && $last && $last->sender_id === $person?->id,
            'important' => in_array($chat->priority, ['high', 'urgent'], true), 'assignee' => $chat->assignee_admin_id ? (int) $chat->assignee_admin_id : null,
        ];
    }

    /** The time of today, the day of before. */
    private static function short($time): string
    {
        return AppClock::isToday($time) ? StoreOrderBoard::clock($time) : Carbon::parse($time)->timezone(AppClock::timezone())->locale(app()->getLocale())->translatedFormat('j M');
    }

    public static function other(Conversation $chat): ?UserInfo
    {
        return $chat->sender_id === 0 || $chat->sender_type === 'admin' ? $chat->receiver : $chat->sender;
    }

    public static function kind(?UserInfo $person): string
    {
        return $person?->vendor_id ? 'store' : ($person?->deliveryman_id ? 'rider' : 'customer');
    }

    private static function nameOf(?UserInfo $person, string $kind): string
    {
        $store = $kind === 'store' ? self::store($person->vendor_id)?->name : null;

        return $store ?: trim("{$person?->f_name} {$person?->l_name}") ?: __("admin.find_$kind");
    }

    private static function store(int $vendor): ?Store
    {
        static $known = [];

        return app()->runningUnitTests() || !array_key_exists($vendor, $known) ? $known[$vendor] = Store::withoutGlobalScopes()->with('translations')->where('vendor_id', $vendor)->orderBy('id')->first() : $known[$vendor];
    }

    // ------------------------------------------------------------------ one chat

    /** Oldest first: the last ones, those before one, or those after one. Each with `by`, the admin who wrote it. */
    public static function messages(Conversation $chat, ?int $before = null, ?int $after = null): Collection
    {
        $query = Message::where('conversation_id', $chat->id)->with('sender');
        $messages = $after !== null ? $query->where('id', '>', $after)->orderBy('id')->limit(self::SHOWN)->get()
            : $query->when($before, fn ($q) => $q->where('id', '<', $before))->orderByDesc('id')->limit(self::SHOWN)->get()->reverse()->values();
        $theirs = self::other($chat)?->id;

        return $messages->each(function (Message $message) use ($theirs) {
            $message->mine = $message->sender_id !== $theirs;
            $message->by = $message->mine ? trim((string) $message->sender?->f_name) : null;
        });
    }

    public static function read(Conversation $chat): void
    {
        $theirs = self::other($chat)?->id;
        Message::where('conversation_id', $chat->id)->where('sender_id', $theirs)->where('is_seen', 0)->update(['is_seen' => 1]);
        if ($chat->unread_message_count && $chat->last_message?->sender_id === $theirs) {
            $chat->update(['unread_message_count' => 0]);
        }
    }

    /** Who it is: phone, their page, and the orders it may be about. */
    public static function about(string $kind, int $id): ?array
    {
        $orders = Order::StoreOrder()->with(['store' => fn ($q) => $q->withoutGlobalScopes()->with('translations')])->orderByDesc('id')->limit(4);
        [$found, $orders, $page] = match ($kind) {
            'store' => [$store = self::store($id), $store ? $orders->where('store_id', $store->id)->NotDigitalOrder() : null, $store ? ['admin.stores.show', $store->id] : null],
            'rider' => [$rider = DeliveryMan::withoutGlobalScopes()->find($id), $orders->where('delivery_man_id', $id), $rider && !$rider->store_id ? ['admin.people.rider', $id] : null],
            default => [User::withoutGlobalScopes()->find($id), $orders->where('user_id', $id)->where('is_guest', 0), ['admin.people.customer', $id]],
        };
        if (!$found) {
            return null;
        }

        return [
            'kind' => $kind, 'id' => $id, 'name' => $kind === 'store' ? $found->name : OrderBoard::name($found), 'phone' => $found->phone, 'page' => $page,
            'orders' => $orders->get()->map(fn (Order $order) => ['id' => $order->id, 'store' => $kind === 'store' ? null : $order->store?->name, 'when' => OrderBoard::ago($order->created_at),
                'running' => in_array($order->order_status, OrderBoard::RUNNING, true), 'state' => __('panel.state_' . (StoreFind::STATES[$order->order_status] ?? 'new')), 'amount' => StoreOrderBoard::money($order->order_amount)])->all(),
        ];
    }

    /** @return array{0: string, 1: int} the kind and the number of the customer, vendor or rider */
    public static function whose(Conversation $chat): array
    {
        $person = self::other($chat);

        return [$kind = self::kind($person), (int) $person?->{self::COLUMNS[$kind]}];
    }

    public static function with(string $kind, int $id): ?Conversation
    {
        $person = UserInfo::withoutGlobalScopes()->where(self::COLUMNS[$kind], $id)->value('id');

        return $person ? Conversation::where(fn ($q) => $q->whereConversation($person, 0))->latest('last_message_time')->first() : null;
    }

    // -------------------------------------------------------------------- answer

    /** Also starts the chat with somebody who never wrote. */
    public static function send(string $kind, int $id, ?Conversation $chat, ?string $words, array $photos): Message
    {
        $to = match ($kind) {
            'store' => Vendor::findOrFail($id), 'rider' => DeliveryMan::withoutGlobalScopes()->findOrFail($id), default => User::withoutGlobalScopes()->findOrFail($id),
        };
        $store = $kind === 'store' ? Store::withoutGlobalScopes()->where('vendor_id', $id)->orderBy('id')->first() : null;
        $admin = auth('admin')->user();
        $me = self::info('admin_id', $admin->id, $admin);
        $theirs = $chat ? self::other($chat)->id : self::info(self::COLUMNS[$kind], $id, $to, $store);
        $chat ??= Conversation::where(fn ($q) => $q->whereConversation($theirs, 0))->first() ?? Conversation::create([
            'sender_id' => 0, 'sender_type' => 'admin', 'receiver_id' => $theirs, 'receiver_type' => ['customer' => 'customer', 'store' => 'vendor', 'rider' => 'delivery_man'][$kind],
            'unread_message_count' => 0, 'last_message_time' => now(),
        ]);

        $message = new Message();
        $message->conversation_id = $chat->id;
        $message->sender_id = $me;
        $message->message = $words;
        if ($photos) {
            $message->file = json_encode(array_map(fn ($photo) => ['img' => Helpers::upload('conversation/', 'png', $photo), 'storage' => Helpers::getDisk()], $photos), JSON_UNESCAPED_SLASHES);
        }
        $theyWaited = !$chat->last_message_id || Message::whereKey($chat->last_message_id)->value('sender_id') === $theirs;
        $message->save();
        $chat->forceFill(['unread_message_count' => $theyWaited ? 1 : $chat->unread_message_count + 1, 'last_message_id' => $message->id, 'last_message_time' => now(), 'resolved_at' => null,
            'assignee_admin_id' => $chat->assignee_admin_id ?: $admin->id])->save(); // who answers first keeps it
        rescue(fn () => self::tell($kind, $to, $store, $chat, $message));

        return $message;
    }

    /** What the other side sees of somebody who never wrote before. */
    private static function info(string $column, int $id, $person, ?Store $store = null): int
    {
        $known = UserInfo::withoutGlobalScopes()->where($column, $id)->value('id');
        if ($known) {
            return $known;
        }
        $info = new UserInfo();
        $info->$column = $id;
        $info->f_name = $store?->name ?? $person->f_name;
        $info->l_name = $store ? '' : $person->l_name;
        $info->phone = $person->phone;
        $info->email = $person->email;
        $info->image = $store ? $store->logo : $person->image;
        $info->save();

        return $info->id;
    }

    /** The message on their phone. */
    private static function tell(string $kind, $to, ?Store $store, Conversation $chat, Message $message): void
    {
        $push = ['title' => translate('messages.message_from_admin'), 'description' => $message->message ?? translate('attachment'), 'order_id' => '', 'image' => '',
            'type' => 'message', 'conversation_id' => $chat->id, 'sender_type' => 'admin'];
        if ($kind === 'store') {
            if ($store) {
                StoreNews::say($store, 'message', filled($message->message) ? 'message' : 'message_photo', ['text' => (string) $message->message], $chat->id);
                StorePushService::send($store, $push);
            }

            return;
        }
        $token = $kind === 'rider' ? $to->fcm_token : $to->cm_firebase_token;
        if ($token && $token !== '@') {
            Helpers::send_push_notif_to_device($token, $push + ['message' => json_encode($message)]);
        }
    }

    // -------------------------------------------------------------- keeping order

    public static function done(Conversation $chat, bool $done): void
    {
        $chat->forceFill(['resolved_at' => $done ? now() : null])->save();
    }

    /** Everything that waits for more than a week, at once. Answers how many. */
    public static function closeOld(): int
    {
        return Conversation::whereIn('id', self::old()->pluck('id'))->update(['resolved_at' => now()]);
    }

    public static function old(): Builder
    {
        return self::waiting()->where('last_message_time', '<', now()->subDays(self::OLD_DAYS));
    }

    /** Who can be asked to answer: people whose role has support. @return array<int, string> */
    public static function team(): array
    {
        return Admin::withoutGlobalScopes()->with('role')->orderBy('f_name')->get()
            ->filter(fn (Admin $admin) => $admin->role_id === 1 || in_array('customer_management', json_decode($admin->role?->modules ?? '[]', true) ?: [], true))
            ->mapWithKeys(fn (Admin $admin) => [$admin->id => OrderBoard::name($admin)])->all();
    }
}

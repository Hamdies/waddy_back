<?php

namespace App\Services;

use App\CentralLogics\Helpers;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Store;
use App\Models\UserInfo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * A store writes with Waddy support, in the same conversation as the store
 * app's. Chats with customers and riders were closed (they call instead); old
 * ones can still be read.
 */
class StoreSupportChat
{
    public const SHOWN = 50;
    public const PHOTOS = 3;

    /** Support's side in a conversation; an admin's own number is only on the messages. */
    private const SUPPORT = 0;

    public function __construct(private Store $store)
    {
    }

    public function me(): ?int
    {
        return UserInfo::where('vendor_id', $this->store->vendor_id)->value('id');
    }

    public function withSupport(): ?Conversation
    {
        $me = $this->me();

        return $me ? Conversation::whereConversation($me, self::SUPPORT)->first() : null;
    }

    /** @return Collection<Conversation> with "other", the customer or rider, set */
    public function old(): Collection
    {
        if (!$me = $this->me()) {
            return collect();
        }

        return $this->closed($me)->with(['sender', 'receiver', 'last_message'])->whereHas('last_message')->orderByDesc('last_message_time')->limit(100)->get()
            ->each(fn ($chat) => $chat->setRelation('other', $chat->sender_id === $me ? $chat->receiver : $chat->sender));
    }

    /** One of this store's own conversations. */
    public function find(int $id): Conversation
    {
        $me = $this->me() ?? abort(404);

        return Conversation::whereUser($me)->with(['sender', 'receiver'])->findOrFail($id);
    }

    private function closed(int $me): Builder
    {
        return Conversation::whereUser($me)->where('sender_id', '<>', self::SUPPORT)->where('receiver_id', '<>', self::SUPPORT);
    }

    public function isOpen(?Conversation $chat): bool
    {
        return !$chat || $chat->sender_id === self::SUPPORT || $chat->receiver_id === self::SUPPORT;
    }

    /** Oldest first: the last ones, those before one, or those after one. */
    public function messages(Conversation $chat, ?int $before = null, ?int $after = null): Collection
    {
        $query = Message::where('conversation_id', $chat->id);
        if ($after !== null) {
            return $query->where('id', '>', $after)->orderBy('id')->limit(self::SHOWN)->get();
        }

        return $query->when($before, fn ($q) => $q->where('id', '<', $before))->orderByDesc('id')->limit(self::SHOWN)->get()->reverse()->values();
    }

    public function read(Conversation $chat): void
    {
        $me = $this->me();
        Message::where('conversation_id', $chat->id)->where('sender_id', '<>', $me)->where('is_seen', 0)->update(['is_seen' => 1]);
        if ($chat->unread_message_count && Message::where('id', $chat->last_message_id)->where('sender_id', '<>', $me)->exists()) {
            $chat->update(['unread_message_count' => 0]);
        }
    }

    public function send(?string $words, array $photos): Message
    {
        $me = $this->me() ?? $this->introduce();
        $chat = $this->withSupport() ?? Conversation::create([
            'sender_id' => $me, 'sender_type' => 'vendor', 'receiver_id' => self::SUPPORT, 'receiver_type' => 'admin',
            'unread_message_count' => 0, 'last_message_time' => now(),
        ]);
        $message = new Message();
        $message->conversation_id = $chat->id;
        $message->sender_id = $me;
        $message->message = $words;
        if ($photos) {
            $message->file = json_encode(array_map(fn ($photo) => ['img' => Helpers::upload('conversation/', 'png', $photo), 'storage' => Helpers::getDisk()], $photos), JSON_UNESCAPED_SLASHES);
        }
        $message->save();
        $chat->update(['unread_message_count' => ($chat->unread_message_count ?? 0) + 1, 'last_message_id' => $message->id, 'last_message_time' => now()]);

        return $message;
    }

    /** What support sees of a store that never wrote before. */
    private function introduce(): int
    {
        $vendor = $this->store->vendor;
        $info = new UserInfo();
        $info->vendor_id = $vendor->id;
        $info->f_name = $this->store->name;
        $info->l_name = '';
        $info->phone = $vendor->phone;
        $info->email = $vendor->email;
        $info->image = $this->store->logo;
        $info->save();

        return $info->id;
    }
}

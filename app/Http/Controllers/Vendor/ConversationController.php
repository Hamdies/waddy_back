<?php

namespace App\Http\Controllers\Vendor;

use App\CentralLogics\Helpers;
use App\Http\Controllers\Controller;
use App\Services\StoreSupportChat;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Messages between the store and Waddy support (RD-7). */
class ConversationController extends Controller
{
    public function list(Request $request)
    {
        $chats = new StoreSupportChat(Helpers::get_store_data());
        $support = $chats->withSupport();
        $chat = $request->filled('conversation') ? $chats->find((int) $request->conversation) : $support;
        $messages = $chat ? $chats->messages($chat, $request->integer('before') ?: null) : collect();
        if ($chat) {
            $chats->read($chat);
        }

        return view('vendor-views.messages.index', [
            'support' => $support, 'old' => $chats->old(), 'chat' => $chat, 'open' => $chats->isOpen($chat), 'me' => $chats->me(),
            'messages' => $messages, 'more' => $messages->count() === StoreSupportChat::SHOWN ? $messages->first()->id : null,
        ]);
    }

    /** What support wrote since the last message on the page. */
    public function news(Request $request): JsonResponse
    {
        $chats = new StoreSupportChat(Helpers::get_store_data());
        $chat = $chats->withSupport();
        $new = $chat ? $chats->messages($chat, after: (int) $request->after) : collect();
        if ($new->isNotEmpty()) {
            $chats->read($chat);
        }

        return $this->shown($chats, $new);
    }

    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'reply' => 'required_without:images|nullable|string|max:2000',
            'images' => 'nullable|array|max:' . StoreSupportChat::PHOTOS, 'images.*' => 'image|max:5120', 'after' => 'nullable|integer',
        ], ['reply.*' => __('panel.chat_wrong'), 'images.max' => __('panel.chat_photos_many', ['max' => StoreSupportChat::PHOTOS]), 'images.*' => __('panel.add_photo_wrong')]);
        $chats = new StoreSupportChat(Helpers::get_store_data());
        $chats->send(trim((string) $request->reply) ?: null, $request->file('images', []));

        return $this->shown($chats, $chats->messages($chats->withSupport(), after: (int) $request->after));
    }

    private function shown(StoreSupportChat $chats, $messages): JsonResponse
    {
        return response()->json(['html' => view('vendor-views.messages._messages', ['messages' => $messages, 'me' => $chats->me()])->render(), 'last' => $messages->last()?->id]);
    }
}

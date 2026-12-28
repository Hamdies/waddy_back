<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Conversation;
use App\Services\AdminPanel\SupportInbox;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Support (AD-3): what customers, stores and riders write to Waddy, in one inbox. */
class ConversationController extends Controller
{
    private const PER_PAGE = 30;

    public function list(Request $request)
    {
        $chat = $request->integer('chat') ?: $request->integer('conversation'); // links from before AD-3 say conversation

        return $this->inbox($request, $chat ? $this->chat($chat) : null);
    }

    /** From an order or a person's page: the chat with them, also when they never wrote. */
    public function with(Request $request, $kind, $id)
    {
        abort_unless(in_array($kind, SupportInbox::KINDS, true), 404);
        if ($chat = SupportInbox::with($kind, (int) $id)) {
            return to_route('admin.message.list', ['chat' => $chat->id, 'show' => 'all']);
        }

        return $this->inbox($request, null, SupportInbox::about($kind, (int) $id) ?? abort(404));
    }

    private function inbox(Request $request, ?Conversation $chat, ?array $about = null)
    {
        $filter = ['show' => in_array($request->query('show'), ['mine', 'all'], true) ? $request->query('show') : 'waiting',
            'who' => in_array($request->query('who'), SupportInbox::KINDS, true) ? $request->query('who') : null, 'q' => mb_substr(is_string($request->query('q')) ? $request->query('q') : '', 0, 80)];
        $chats = SupportInbox::find($filter)->paginate(self::PER_PAGE)->withQueryString();
        $before = $request->integer('before') ?: null;
        $messages = $chat ? SupportInbox::messages($chat, $before) : collect();
        if ($chat && !$request->ajax()) {
            SupportInbox::read($chat);
        }

        return view('admin-views.messages.index', [
            'filter' => $filter, 'chats' => $chats, 'rows' => collect($chats->items())->map(SupportInbox::present(...)),
            'waiting' => SupportInbox::waiting()->count(), 'old' => $filter['show'] === 'waiting' ? SupportInbox::old()->count() : 0,
            'chat' => $chat, 'one' => $chat ? SupportInbox::present($chat) : null, 'about' => $about ?? ($chat ? SupportInbox::about(...SupportInbox::whose($chat)) : null),
            'messages' => $messages, 'before' => $before, 'older' => $messages->count() === SupportInbox::SHOWN ? $messages->first()->id : null,
            'team' => $chat ? SupportInbox::team() : [],
        ]);
    }

    /** What was written after the last message that the page shows. */
    public function news(Request $request, $id): JsonResponse
    {
        $chat = $this->chat($id);
        $messages = SupportInbox::messages($chat, null, $request->integer('after'));
        SupportInbox::read($chat);

        return self::written($messages);
    }

    public function send(Request $request): JsonResponse
    {
        $in = $request->validate(['chat' => 'nullable|integer', 'kind' => ['required_without:chat', 'nullable', Rule::in(SupportInbox::KINDS)], 'id' => 'required_without:chat|nullable|integer',
            'reply' => 'required_without:images|nullable|string|max:2000', 'images' => 'nullable|array|max:' . SupportInbox::PHOTOS, 'images.*' => 'image|mimes:jpg,jpeg,png,webp,gif|max:10240', 'after' => 'nullable|integer'],
            ['reply.*' => __('panel.chat_wrong'), 'images.max' => __('panel.chat_photos_many', ['max' => SupportInbox::PHOTOS]), 'images.*' => __('admin.chat_photo_wrong')]);
        $chat = !empty($in['chat']) ? $this->chat($in['chat']) : null;
        [$kind, $id] = $chat ? SupportInbox::whose($chat) : [$in['kind'], (int) $in['id']];
        $message = SupportInbox::send($kind, $id, $chat, filled($in['reply'] ?? null) ? trim($in['reply']) : null, $request->file('images', []));
        if (!$chat) {
            return response()->json(['url' => route('admin.message.list', ['chat' => $message->conversation_id, 'show' => 'all'])]);
        }

        return self::written(SupportInbox::messages($chat, null, (int) ($in['after'] ?? 0)));
    }

    /** Done, important, or who answers. */
    public function set(Request $request, $id): JsonResponse
    {
        $in = $request->validate(['done' => 'sometimes|boolean', 'important' => 'sometimes|boolean', 'assignee' => 'sometimes|nullable|integer']);
        $chat = $this->chat($id);
        if (array_key_exists('done', $in)) {
            SupportInbox::done($chat, (bool) $in['done']);

            return response()->json(['message' => __($in['done'] ? 'admin.chat_done_said' : 'admin.chat_open_said'), 'undo' => $in['done'] ? ['url' => route('admin.message.set', $chat->id), 'body' => ['done' => 0]] : null]);
        }
        if (array_key_exists('important', $in)) {
            $chat->forceFill(['priority' => $in['important'] ? 'high' : 'normal'])->save();

            return response()->json(['message' => __($in['important'] ? 'admin.chat_important_said' : 'admin.chat_normal_said')]);
        }
        $name = ($in['assignee'] ?? null) ? (SupportInbox::team()[$in['assignee']] ?? abort(422)) : null;
        $chat->forceFill(['assignee_admin_id' => $in['assignee'] ?? null])->save();

        return response()->json(['message' => $name ? __('admin.chat_given', ['name' => $name]) : __('admin.chat_given_none')]);
    }

    public function closeOld(): JsonResponse
    {
        return response()->json(['message' => __('admin.chat_old_done', ['count' => SupportInbox::closeOld()])]);
    }

    /** The address of a chat before AD-3. */
    public function view($conversation_id, $user_id)
    {
        return to_route('admin.message.list', ['chat' => $conversation_id, 'show' => 'all']);
    }

    private function chat($id): Conversation
    {
        return SupportInbox::all()->with(SupportInbox::WITH)->findOrFail($id);
    }

    private static function written($messages): JsonResponse
    {
        return response()->json(['html' => view('admin-views.messages._messages', compact('messages'))->render()]);
    }
}

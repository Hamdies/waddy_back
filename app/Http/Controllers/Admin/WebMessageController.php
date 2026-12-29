<?php

namespace App\Http\Controllers\Admin;

use App\CentralLogics\Helpers;
use App\Http\Controllers\Controller;
use App\Models\Contact;
use App\Models\Newsletter;
use App\Services\Search\SearchQuery;
use App\Services\SheetDownload;
use App\Support\AppClock;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;

/** What people send from Waddy's website: messages, and email addresses for news (AD-6). */
class WebMessageController extends Controller
{
    private const PER_PAGE = 30;

    public function index(Request $request)
    {
        $show = $request->query('show') === 'done' ? 'done' : 'waiting';
        $typed = self::typed($request);
        $rows = self::found($show, $typed)->paginate(self::PER_PAGE)->withQueryString();
        $open = is_string($request->query('open')) && ctype_digit($request->query('open')) ? Contact::find($request->query('open')) : null;
        $one = $open ?? $rows->first();

        return view('admin-views.people.messages', ['show' => $show, 'typed' => $typed, 'rows' => $rows, 'opened' => (bool) $open, 'one' => $one, 'said' => $one ? self::read($one) : null, 'mail' => (bool) config('mail.status'), 'waiting' => Contact::where('seen', 0)->count()]);
    }

    private static function found(string $show, string $typed)
    {
        return Contact::where('seen', $show === 'done' ? 1 : 0)->when($typed !== '', function ($q) use ($typed) {
            $like = SearchQuery::contains($typed);
            $q->where(fn ($any) => $any->where('name', 'like', $like)->orWhere('email', 'like', $like)->orWhere('subject', 'like', $like)->orWhere('message', 'like', $like));
        })->orderBy('id', $show === 'done' ? 'desc' : 'asc');
    }

    /** The website puts the phone under the message and the order into the subject. */
    private static function read(Contact $contact): array
    {
        $words = trim(preg_replace('/\n\nPhone: ([^\n]*)$/', '', str_replace("\r", '', (string) $contact->message)));
        $reply = json_decode((string) $contact->reply, true);

        return ['words' => $words, 'phone' => preg_match('/\n\nPhone: ([^\n]*)$/', str_replace("\r", '', (string) $contact->message), $found) ? trim($found[1]) : null,
            'order' => preg_match('/\(order #\s*#?(\d{1,18})\)/', (string) $contact->subject, $found) ? (int) $found[1] : null,
            'note' => (string) $contact->feedback === '0' ? '' : (string) $contact->feedback, 'reply' => is_array($reply) ? ['subject' => (string) ($reply['subject'] ?? ''), 'words' => trim(strip_tags((string) ($reply['body'] ?? '')))] : null];
    }

    /** By email from Waddy's own address. */
    public function reply(Request $request, $message): JsonResponse
    {
        $contact = Contact::findOrFail($message);
        $said = $request->validate(['subject' => 'required|string|max:190', 'words' => 'required|string|max:5000'], ['*' => __('admin.web_empty')]);
        if (!config('mail.status')) {
            return response()->json(['message' => __('admin.web_mail_off')], 422);
        }
        try {
            // The mail page prints the text as it is, so it is made safe here.
            Mail::send('email-templates.customer-message', ['body' => nl2br(e($said['words'])), 'name' => $contact->name], fn ($mail) => $mail->to($contact->email, $contact->name)->subject($said['subject']));
        } catch (\Throwable $failed) {
            report($failed);

            return response()->json(['message' => __('admin.web_not_sent')], 422);
        }
        $contact->reply = json_encode(['subject' => $said['subject'], 'body' => $said['words']], JSON_UNESCAPED_UNICODE);
        $contact->seen = 1;
        $contact->save();

        return response()->json(['message' => __('admin.web_sent', ['name' => $contact->name]), 'to' => route('admin.people.messages')]);
    }

    /** Dealt with, or waiting again; with a note for Waddy's people. */
    public function set(Request $request, $message): JsonResponse
    {
        $contact = Contact::findOrFail($message);
        $said = $request->validate(['done' => 'required|boolean', 'note' => 'nullable|string|max:250']);
        $contact->seen = (int) $said['done'];
        if ($request->has('note')) {
            $contact->feedback = trim((string) ($said['note'] ?? '')) ?: '0';
        }
        $contact->save();

        return response()->json(['message' => __($said['done'] ? 'admin.web_done' : 'admin.web_again'), 'to' => route('admin.people.messages', $said['done'] ? [] : ['open' => $contact->id])]);
    }

    public function drop($message): JsonResponse
    {
        Contact::findOrFail($message)->delete();

        return response()->json(['message' => __('admin.web_gone'), 'to' => route('admin.people.messages')]);
    }

    // ------------------------------------------------------------- mailing list

    public function emails(Request $request)
    {
        $typed = self::typed($request);

        return view('admin-views.people.emails', ['typed' => $typed, 'rows' => self::listed($typed)->paginate(50)->withQueryString(), 'many' => Newsletter::count()]);
    }

    private static function listed(string $typed)
    {
        return Newsletter::when($typed !== '', fn ($q) => $q->where('email', 'like', SearchQuery::contains($typed)))->orderByDesc('id');
    }

    public function emailsFile(Request $request)
    {
        return SheetDownload::make('emails-' . AppClock::now()->toDateString() . ($request->query('as') === 'csv' ? '.csv' : '.xlsx'), [__('admin.col_email'), __('admin.col_joined')], (function () use ($request) {
            foreach (self::listed(self::typed($request))->lazy(500) as $row) {
                yield [$row->email, $row->created_at ? MoneyController::moment($row->created_at) : ''];
            }
        })());
    }

    public function dropEmail($email): JsonResponse
    {
        Newsletter::findOrFail($email)->delete();

        return response()->json(['message' => __('admin.mail_gone')]);
    }

    private static function typed(Request $request): string
    {
        return is_string($request->query('q')) ? trim(mb_substr($request->query('q'), 0, 80)) : '';
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\TestEmailSender;
use App\Models\AutomatedMessage;
use App\Models\OrderCancelReason;
use App\Models\RefundReason;
use App\Services\AdminPanel\CleanUp;
use App\Services\AdminPanel\SettingError;
use App\Services\AdminPanel\SettingsBook;
use App\Support\StoreWords;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/** Settings of the business on short pages, and the reasons and ready messages people choose from (AD-8). */
class SetupController extends Controller
{
    /** Tabs of the page before AD-8 => where their settings are now. The rest of the old tabs come in later parts. */
    private const BEFORE = [
        'business' => 'company', 'order' => 'orders', 'store' => 'stores', 'customer' => 'customers', 'deliveryman' => 'riders', 'disbursement' => 'payouts', 'refund-settings' => 'complaints', 'websocket' => 'live', 'priority' => 'lists',
    ];

    /** list => [model, its text, the longest text, who chooses from it] */
    public const LISTS = [
        'cancel' => [OrderCancelReason::class, 'reason', 255, ['customer', 'store', 'deliveryman', 'admin']],
        'refund' => [RefundReason::class, 'reason', 191, []],
        'ready' => [AutomatedMessage::class, 'message', 255, []],
    ];

    public function show(string $page)
    {
        $cards = SettingsBook::page($page);

        return view('admin-views.setup.page', [
            'page' => $page, 'cards' => $cards, 'values' => SettingsBook::values($page), 'changes' => SettingsBook::changes($page),
            'careful' => in_array($page, SettingsBook::CAREFUL, true), 'map' => collect($cards)->collapse()->contains(fn ($about) => $about[0] === 'place'),
        ]);
    }

    public function save(Request $request, string $page): JsonResponse
    {
        SettingsBook::page($page); // 404 for a page that is not there
        $me = auth('admin')->user();
        if (in_array($page, SettingsBook::CAREFUL, true)) {
            if ($refused = self::password($request)) {
                return $refused;
            }
        }
        $asked = array_intersect_key($request->all(), SettingsBook::all($page));
        if ($request->has('latitude')) {
            $asked['default_location'] = $request->input('latitude') . ', ' . $request->input('longitude');
        }
        foreach ((array) $request->input('remove') as $key) {
            if (is_string($key) && isset(SettingsBook::all($page)[$key]) && ($asked[$key] ?? '') === '') {
                $asked[$key] = SettingsBook::REMOVE;
            }
        }
        try {
            $many = SettingsBook::save($page, $asked, (array) json_decode((string) $request->input('was'), true), $me->id);
        } catch (SettingError $error) {
            return self::wrong($error->getMessage(), $error->field);
        }

        return response()->json(['message' => __($many ? 'admin.st_saved' : 'admin.st_same')]);
    }

    /** Sends a mail with the server that is saved, so that the team sees whether it works. */
    public function mail(Request $request): JsonResponse
    {
        $to = $request->input('to');
        if (!is_string($to) || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return self::wrong(__('admin.st_wrong_email'), 'to');
        }
        if (!RateLimiter::attempt('setup-mail:' . auth('admin')->id(), 5, fn () => true, 300)) {
            return self::wrong(__('admin.st_wrong_tries'), 'to');
        }
        try {
            Mail::to($to)->send(new TestEmailSender());
        } catch (\Throwable $error) {
            report($error);

            return self::wrong(__('admin.st_mail_failed', ['why' => Str::limit($error->getMessage(), 200)]), 'to');
        }

        return response()->json(['message' => __('admin.st_mail_sent', ['to' => $to])]);
    }

    // -------------------------------------------------------- clean database

    public function old()
    {
        return view('admin-views.setup.clean', ['counts' => CleanUp::counts(), 'history' => CleanUp::history()]);
    }

    public function clean(Request $request): JsonResponse
    {
        $groups = $request->input('groups');
        if (!is_array($groups) || !$groups || array_filter($groups, fn ($group) => !is_string($group) || !isset(CleanUp::GROUPS[$group]))) {
            return self::wrong(__('admin.clean_choose'), 'groups');
        }
        $days = (int) $request->input('days');
        if (!in_array($days, CleanUp::AGES, true)) {
            return self::wrong(__('admin.clean_choose_age'), 'days');
        }
        if ($refused = self::password($request)) {
            return $refused;
        }
        [$gone, $done] = CleanUp::clean($groups, $days, auth('admin')->id());

        return response()->json(['message' => __($done ? 'admin.clean_done' : 'admin.clean_more', ['many' => number_format($gone)])]);
    }

    /** Addresses of the old settings page. */
    public function before(Request $request, ?string $tab = null)
    {
        $tab ??= is_string($request->query('tab')) ? $request->query('tab') : 'business';
        if ($tab === 'automated-message') {
            return to_route('admin.setup.reasons');
        }

        return isset(self::BEFORE[$tab]) ? to_route('admin.setup.show', self::BEFORE[$tab]) : app()->call([app(BusinessSettingsController::class), 'business_index'], ['tab' => $tab]);
    }

    // -------------------------------------------------------- reasons and messages

    public function reasons()
    {
        $rows = fn (string $list) => self::LISTS[$list][0]::withoutGlobalScope('translate')->with('translations')->orderBy('id')->get();

        return view('admin-views.setup.reasons', ['cancel' => $rows('cancel')->groupBy('user_type'), 'refund' => $rows('refund'), 'ready' => $rows('ready')]);
    }

    public function write(Request $request, string $list, ?string $id = null): JsonResponse
    {
        [$model, $text, $most, $people] = self::list($list);
        $row = $id === null ? new $model() : self::row($list, $id);
        $texts = ['en' => trim((string) $request->string('text_en')), 'ar' => trim((string) $request->string('text_ar'))];
        if ($texts['en'] === '' && $texts['ar'] === '') {
            return self::wrong(__('admin.st_reason_empty'), 'text_en');
        }
        foreach ($texts as $language => $words) {
            if (mb_strlen($words) > $most) {
                return self::wrong(__('admin.st_wrong_long', ['name' => __("admin.st_text_$language"), 'most' => $most]), "text_$language");
            }
        }
        if ($people) {
            if (!in_array($request->input('who'), $people, true)) {
                return self::wrong(__('admin.st_reason_who'), 'who');
            }
            $row->user_type = $request->input('who');
        }
        DB::transaction(function () use ($row, $text, $texts) {
            $row->$text = $texts['en'] !== '' ? $texts['en'] : $texts['ar'];
            $row->save(); // the texts of both languages need its number
            StoreWords::write($row, $text, $texts);
        });

        return response()->json(['message' => __($id === null ? 'admin.st_reason_added' : 'admin.st_reason_saved')]);
    }

    public function turn(Request $request, string $list, string $id): JsonResponse
    {
        $row = self::row($list, $id);
        $row->status = $request->boolean('status') ? 1 : 0;
        $row->save();

        return response()->json(['message' => __($row->status ? 'admin.st_reason_on' : 'admin.st_reason_off')]);
    }

    public function drop(string $list, string $id): JsonResponse
    {
        $row = self::row($list, $id);
        $row->translations()->delete();
        $row->delete();

        return response()->json(['message' => __('admin.st_reason_gone')]);
    }

    private static function list(string $list): array
    {
        abort_unless(isset(self::LISTS[$list]), 404);

        return self::LISTS[$list];
    }

    private static function row(string $list, string $id)
    {
        return self::list($list)[0]::withoutGlobalScope('translate')->findOrFail((int) $id);
    }

    /** What cannot be taken back asks for the password of the person who does it. */
    public static function password(Request $request): ?JsonResponse
    {
        $me = auth('admin')->user();
        $tries = "setup-password:$me->id";
        if (RateLimiter::tooManyAttempts($tries, 5)) {
            return self::wrong(__('admin.st_wrong_tries'), 'current');
        }
        if (!is_string($request->input('current')) || !Hash::check($request->input('current'), (string) $me->password)) {
            RateLimiter::hit($tries, 300);

            return self::wrong(__('admin.st_wrong_password'), 'current');
        }
        RateLimiter::clear($tries);

        return null;
    }

    public static function wrong(string $message, string $field): JsonResponse
    {
        return response()->json(['message' => $message, 'field' => $field], 422);
    }
}

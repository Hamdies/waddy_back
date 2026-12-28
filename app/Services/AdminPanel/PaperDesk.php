<?php

namespace App\Services\AdminPanel;

use App\Models\Store;
use App\Models\StoreDocument;
use App\Services\StoreDocumentService;
use App\Services\StoreOrderBoard;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** Papers and bank details that stores sent and Waddy checks (MA-4, AD-5). What a yes changes is in StoreDocumentService. */
class PaperDesk
{
    public const PER_PAGE = 30;

    /** Why a paper is refused; the store reads it. */
    public const REASONS = ['unclear', 'old', 'other_paper', 'name'];

    /** Papers without a last day. */
    private const NO_END = ['bank', 'commercial_register'];

    public static function waiting(): Builder
    {
        return self::all()->where('status', 'pending');
    }

    private static function all(): Builder
    {
        return StoreDocument::with(['store.module', 'store.vendor'])->whereIn('store_id', Store::withoutGlobalScopes(['translate', 'storage'])->select('stores.id')); // within the person's zone
    }

    public static function page(string $show, string $typed): LengthAwarePaginator
    {
        return ($show === 'decided' ? self::all()->where('status', '!=', 'pending')->orderByDesc('reviewed_at')->orderByDesc('id') : self::waiting()->orderBy('id'))
            ->when($typed !== '', fn ($q) => $q->whereIn('store_id', StoreDesk::named(Store::withoutGlobalScopes(['translate', 'storage'])->select('stores.id'), $typed)))
            ->paginate(self::PER_PAGE)->withQueryString();
    }

    public static function find(int $id): ?StoreDocument
    {
        return self::all()->find($id);
    }

    public static function name(StoreDocument $paper): string
    {
        return StoreDocumentService::label($paper->type, $paper->store?->module?->module_type)[app()->getLocale() === 'ar' ? 1 : 0];
    }

    public static function detail(StoreDocument $paper): array
    {
        $bank = $paper->type === 'bank';
        $now = $bank ? $paper->store?->vendor : null;
        $file = strtolower(pathinfo((string) $paper->file, PATHINFO_EXTENSION));

        return [
            'paper' => $paper, 'name' => self::name($paper), 'bank' => $bank, 'ends' => !in_array($paper->type, self::NO_END, true), 'waits' => $paper->status === 'pending',
            'file' => $paper->file ? route('admin.stores.papers.file', $paper->id) : null, 'picture' => in_array($file, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true),
            'number' => $bank ? $paper->details['account_no'] ?? null : $paper->number, 'issuer' => $bank ? $paper->details['bank_name'] ?? null : $paper->issued_by, 'holder' => $bank ? $paper->details['holder_name'] ?? null : $paper->holder_name,
            'day' => $paper->expires_at?->toDateString(), 'now' => $now?->account_no ? array_filter([$now->bank_name, $now->holder_name, $now->account_no]) : [],
            'when' => StoreOrderBoard::day($paper->created_at), 'by' => StoreDesk::by($paper->reviewed_by),
        ];
    }

    /** @return string|null why not, as a word of lang/admin.php */
    public static function decide(int $id, bool $yes, array $read, ?string $note): ?string
    {
        $me = (int) auth('admin')->id();

        return DB::transaction(function () use ($id, $yes, $read, $note, $me) {
            $paper = self::find($id) ? StoreDocument::lockForUpdate()->find($id) : null;
            if (!$paper) {
                return 'paper_none';
            }
            if ($paper->status !== 'pending') {
                return 'paper_already';
            }
            if (!$yes) {
                StoreDocumentService::reject($paper, $me, (string) $note);

                return null;
            }
            if ($paper->type === 'bank') { // a typing mistake of the store can be put right first
                $paper->details = array_merge($paper->details ?? [], array_filter(['account_no' => $read['number'] ?? null, 'bank_name' => $read['issued_by'] ?? null, 'holder_name' => $read['holder_name'] ?? null]));
                $read = [];
            } elseif (!in_array($paper->type, self::NO_END, true) && empty($read['expires_at'])) {
                return 'paper_day';
            }
            StoreDocumentService::approve($paper, $me, $read);

            return null;
        });
    }
}

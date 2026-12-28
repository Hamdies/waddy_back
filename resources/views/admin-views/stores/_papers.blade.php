@php
    use App\Services\AdminPanel\StoreDesk;
    use App\Services\StoreDocumentService;
    use App\Services\StoreOrderBoard;
    $tones = ['verified' => 'paid', 'review' => '', 'expiring' => '', 'expired' => 'refused', 'rejected' => 'refused', 'missing' => 'quiet'];
@endphp
<section class="wh-card ws-card">
    @foreach ($papers as $paper)
        @php($last = $sent[$paper['type']][0] ?? null)
        <div class="ws-row as-row">
            <p><b>{{ StoreDocumentService::label($paper['type'], $store->module?->module_type)[app()->getLocale() === 'ar' ? 1 : 0] }}</b>
                <small dir="auto">{{ implode(' · ', array_filter([$paper['issued_by'] ?? $paper['bank_name'] ?? null, $paper['number'] ?? (($paper['account_last4'] ?? null) ? "•••• $paper[account_last4]" : null), ($paper['expires_at'] ?? null) ? __('admin.paper_to', ['date' => StoreDesk::day($paper['expires_at'])]) : null])) ?: (in_array($paper['state'], ['review', 'rejected'], true) && $last ? __('admin.paper_sent', ['date' => StoreOrderBoard::day($last->created_at)]) : __('admin.paper_nothing')) }}</small>
                @if ($paper['note'])<small class="ao-red" dir="auto">{{ $paper['note'] }}</small>@endif</p>
            <span class="wm-state" data-state="{{ $tones[$paper['state']] }}">{{ __("admin.paper_state_$paper[state]") }}</span>
            @if ($last)<a class="wh-do" href="{{ route('admin.stores.papers', ['open' => $last->id] + ($last->status === 'pending' ? [] : ['show' => 'decided'])) }}">{{ __($last->status === 'pending' ? 'admin.need_check' : 'admin.paper_see') }}</a>@endif
        </div>
    @endforeach
</section>

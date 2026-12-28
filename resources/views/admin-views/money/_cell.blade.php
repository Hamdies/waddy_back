{{-- One value of a report's list. Needs $column, $row, $links. --}}
@php
    use App\Http\Controllers\Vendor\ReportController as Words;
    use App\Services\StoreOrderBoard;
    $value = $column['of']($row);
@endphp
@switch ($column['is'])
    @case('order')@if (!$value)–@elseif ($links['order'])<a class="wm-a" href="{{ route('admin.orders.show', $value) }}"><bdi>#{{ $value }}</bdi></a>@else<b><bdi>#{{ $value }}</bdi></b>@endif @break
    @case('store')@if (!$value)–@else<a class="wm-a" dir="auto" href="{{ request()->fullUrlWithQuery(['store' => $value->id, 'q' => null, 'page' => null]) }}">{{ $value->name }}</a>@endif @break
    @case('product')<b dir="auto">{{ $value->name }}</b>@break
    @case('payout')<b><bdi>#{{ $value->disbursement_id }}</bdi></b>@break
    @case('day'){{ $value ? StoreOrderBoard::day($value) : '–' }}@break
    @case('state')<span class="wm-state" data-state="{{ in_array($value, ['delivered', 'refund_requested', 'refund_request_canceled'], true) ? 'paid' : (in_array($value, ['canceled', 'failed', 'refunded'], true) ? 'refused' : 'waiting') }}">{{ Words::state($value) }}</span>@break
    @case('paid')<span class="wm-state" data-state="{{ ['completed' => 'paid', 'canceled' => 'refused'][$value] ?? 'waiting' }}">{{ __("panel.payout_$value") }}</span>@break
    @case('money')@if ($column['strong'])<b>{{ StoreOrderBoard::money((float) $value) }}</b>@else{{ StoreOrderBoard::money((float) $value) }}@endif @break
    @case('count'){{ number_format((float) $value) }}@break
    @case('percent')<bdi>{{ round((float) $value, 1) }}%</bdi>@break
    @case('rating'){{ $value === null ? '–' : round((float) $value, 1) }}@break
    @default<span dir="auto">{{ $value ?: '–' }}</span>
@endswitch

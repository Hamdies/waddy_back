@foreach ($messages as $message)
    <li data-id="{{ $message->id }}" @class(['ch-mine' => $message->mine])>
        <div class="ch-say">
            @foreach ($message->file_full_url as $photo)<a href="{{ $photo }}" target="_blank" rel="noopener"><img src="{{ $photo }}" alt="{{ __('panel.chat_photo') }}" loading="lazy"></a>@endforeach
            @if (trim((string) $message->message) !== '')<p dir="auto">{{ $message->message }}</p>@endif
            @if ($message->order_id && \App\Support\AdminAccess::can('admin.orders.panel'))<a class="as-order" href="{{ route('admin.orders.show', $message->order_id) }}" data-open="{{ $message->order_id }}">{{ __('panel.order') }} <bdi>#{{ $message->order_id }}</bdi></a>@endif
        </div>
        <small>@if ($message->by)<bdi>{{ $message->by }}</bdi> · @endif{{ \App\Services\StoreOrderBoard::day($message->created_at) }}</small>
    </li>
@endforeach

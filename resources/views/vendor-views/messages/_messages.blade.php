@foreach ($messages as $message)
    <li data-id="{{ $message->id }}" @class(['ch-mine' => $message->sender_id === $me])>
        <div class="ch-say">
            @foreach ($message->file_full_url as $photo)<a href="{{ $photo }}" target="_blank" rel="noopener"><img src="{{ $photo }}" alt="{{ __('panel.chat_photo') }}" loading="lazy"></a>@endforeach
            @if (trim((string) $message->message) !== '')<p dir="auto">{{ $message->message }}</p>@endif
        </div>
        <small>{{ \App\Services\StoreOrderBoard::day($message->created_at) }}</small>
    </li>
@endforeach

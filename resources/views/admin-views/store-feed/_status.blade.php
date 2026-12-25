@php($tone = ['applied' => 'success', 'tested' => 'info', 'queued' => 'secondary', 'ignored' => 'secondary', 'held' => 'warning'][$status] ?? 'danger')
<span class="badge badge-soft-{{ $tone }}">{{ translate('messages.feed_status_' . $status) }}</span>

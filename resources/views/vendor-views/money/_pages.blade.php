@if ($list->hasPages())
    <nav class="wm-pages" aria-label="{{ __('panel.list_pages') }}">
        @if ($list->previousPageUrl())<a class="wp-plain" rel="prev" href="{{ $list->previousPageUrl() }}">{{ __('panel.newer') }}</a>@endif
        <span>{{ __('panel.page_of', ['page' => $list->currentPage(), 'pages' => $list->lastPage()]) }}</span>
        @if ($list->nextPageUrl())<a class="wp-plain" rel="next" href="{{ $list->nextPageUrl() }}">{{ __('panel.older') }}</a>@endif
    </nav>
@endif

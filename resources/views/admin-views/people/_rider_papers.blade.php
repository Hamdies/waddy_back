{{-- The pictures of a rider's ID. Needs $rider. --}}
@php $papers = \App\Services\AdminPanel\RiderDesk::papers($rider); @endphp
@if ($papers)<div class="pe-papers">@foreach ($papers as $n => $paper)<a href="{{ $paper }}" target="_blank" rel="noopener noreferrer"><img src="{{ $paper }}" alt="{{ __('admin.rd_paper_n', ['n' => $n + 1]) }}" loading="lazy"></a>@endforeach</div>@endif

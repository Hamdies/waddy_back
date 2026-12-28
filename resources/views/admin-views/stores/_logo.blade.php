{{-- A store's logo, or the first letter of its name. Needs logo and name. --}}
<i class="ao-letter as-logo" aria-hidden="true">{{ mb_strtoupper(mb_substr(trim($name), 0, 1)) }}@if ($logo)<img src="{{ $logo }}" alt="" loading="lazy" onerror="this.remove()">@endif</i>

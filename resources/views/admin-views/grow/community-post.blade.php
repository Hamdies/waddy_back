{{-- One post of Maadi Community, or a new one, and what people answered. --}}
@extends('layouts.admin.next')
@php
    use App\Models\CommunityPost;
    use App\Services\AdminPanel\CommunityDesk;
    use App\Services\Community;
    use App\Support\VendorDesign;
    $icon = VendorDesign::icon(...);
    $zoneName = fn ($zone) => $zone->display_name ?: $zone->name;
    $title = $post->exists ? $post->say('title') : __('admin.cm_new');
    $picture = $post->image ? \App\CentralLogics\Helpers::get_full_url(Community::PICTURES, $post->image, \App\CentralLogics\Helpers::getDisk()) : null;
    $board = $votes ?? $ratings;
@endphp
@section('title', $title)
@include('admin-views.grow._files')
@section('content')
    <div class="mo as pe gr">
        <a class="wp-link gr-back" href="{{ route('admin.grow.community') }}">{{ __('admin.page_community') }}</a>
        <div class="ao-head"><div><h1 dir="auto">{{ $title }}</h1>@if ($post->exists)<p class="al-about">{{ __("admin.cm_state_{$post->state()}") }} · {{ __('admin.cm_until', ['day' => CommunityDesk::day($post->show_until)]) }}</p>@endif</div></div>
        <div @class(['as-two' => $post->exists, 'as-narrow' => !$post->exists])>
            <form class="wh-card gr-place" action="{{ $post->exists ? route('admin.grow.community.save', $post->id) : route('admin.grow.community.add') }}" data-send data-parts novalidate>
                @csrf
                <fieldset class="wg-seg"><legend>{{ __('admin.cm_kind') }}</legend>@foreach (CommunityPost::KINDS as $kind)<label><input type="radio" name="kind" value="{{ $kind }}" @checked($post->kind === $kind)><span>{{ __("admin.cm_kind_$kind") }}</span></label>@endforeach</fieldset>
                <div class="wg-pair">
                    <label class="wm-field"><span>{{ __('admin.cm_title_en') }}</span><input name="title_en" value="{{ $post->title_en }}" maxlength="191" dir="ltr" autocomplete="off"></label>
                    <label class="wm-field"><span>{{ __('admin.cm_title_ar') }}</span><input name="title_ar" value="{{ $post->title_ar }}" maxlength="191" dir="rtl" autocomplete="off"></label>
                    <label class="wm-field"><span>{{ __('admin.cm_text_en') }} <small>{{ __('panel.optional') }}</small></span><textarea name="text_en" rows="4" maxlength="3000" dir="ltr">{{ $post->text_en }}</textarea></label>
                    <label class="wm-field"><span>{{ __('admin.cm_text_ar') }} <small>{{ __('panel.optional') }}</small></span><textarea name="text_ar" rows="4" maxlength="3000" dir="rtl">{{ $post->text_ar }}</textarea></label>
                </div>
                @include('vendor-views.grow._picture', ['name' => 'image', 'label' => __('panel.banner_picture'), 'about' => __('admin.cm_picture_about'), 'ratio' => '2 / 1', 'pictureNow' => $picture])

                <div class="gr-place" data-when="kind event" @if ($post->kind !== 'event') hidden @endif>
                    <h2>{{ __('admin.cm_event') }}</h2>
                    <div class="wg-pair">
                        <label class="wm-field"><span>{{ __('admin.cm_starts') }}</span><input type="datetime-local" name="starts_at" value="{{ CommunityDesk::typed($post->starts_at) }}"></label>
                        <label class="wm-field"><span>{{ __('admin.cm_ends') }} <small>{{ __('panel.optional') }}</small></span><input type="datetime-local" name="ends_at" value="{{ CommunityDesk::typed($post->ends_at) }}"></label>
                        <label class="wm-field"><span>{{ __('admin.cm_venue_en') }}</span><input name="venue_en" value="{{ $post->venue_en }}" maxlength="191" dir="ltr" autocomplete="off"></label>
                        <label class="wm-field"><span>{{ __('admin.cm_venue_ar') }}</span><input name="venue_ar" value="{{ $post->venue_ar }}" maxlength="191" dir="rtl" autocomplete="off"></label>
                        <label class="wm-field"><span>{{ __('admin.cm_address') }} <small>{{ __('panel.optional') }}</small></span><input name="address" value="{{ $post->address }}" maxlength="500" dir="auto" autocomplete="off"></label>
                        <label class="wm-field"><span>{{ __('admin.cm_point') }} <small>{{ __('panel.optional') }}</small></span><input name="point" value="{{ $post->latitude !== null ? "$post->latitude, $post->longitude" : '' }}" placeholder="29.9601, 31.2495" maxlength="60" dir="ltr" autocomplete="off"><small>{{ __('admin.cm_point_about') }}</small></label>
                    </div>
                </div>

                <h2>{{ __('admin.cm_ask') }}</h2>
                <fieldset class="wg-seg gr-four"><legend>{{ __('admin.cm_ask_about') }}</legend>@foreach (CommunityPost::ASKS as $ask)<label><input type="radio" name="ask" value="{{ $ask }}" @checked($post->ask === $ask) @disabled($answered && $post->ask !== $ask)><span>{{ __("admin.cm_ask_$ask") }}</span></label>@endforeach</fieldset>
                <div class="gr-place" data-when="ask choice rating ideas" @if ($post->ask === 'none') hidden @endif>
                    <div class="wg-pair">
                        <label class="wm-field"><span>{{ __('admin.cm_question_en') }} <small>{{ __('panel.optional') }}</small></span><input name="question_en" value="{{ $post->question_en }}" maxlength="191" dir="ltr" autocomplete="off"><small>{{ __('admin.cm_question_about') }}</small></label>
                        <label class="wm-field"><span>{{ __('admin.cm_question_ar') }} <small>{{ __('panel.optional') }}</small></span><input name="question_ar" value="{{ $post->question_ar }}" maxlength="191" dir="rtl" autocomplete="off"></label>
                        <label class="wm-field"><span>{{ __('admin.cm_closes') }} <small>{{ __('panel.optional') }}</small></span><input type="datetime-local" name="closes_at" value="{{ CommunityDesk::typed($post->closes_at) }}"><small>{{ __('admin.cm_closes_about') }}</small>
                            <span class="cm-days">@foreach (CommunityDesk::LENGTHS as $days)<button type="button" class="wp-plain" data-moment="closes_at" data-value="{{ CommunityDesk::in_days($days) }}">{{ trans_choice('admin.cm_days', $days, ['count' => $days]) }}</button>@endforeach</span></label>
                    </div>
                </div>
                <div class="gr-place" data-when="ask choice" @if ($post->ask !== 'choice') hidden @endif>
                    <div>@for ($i = 0; $i < CommunityDesk::OPTIONS; $i++)
                        <div class="wg-pair cm-option" @if ($i >= max(2, count($options))) hidden @endif>
                            <input type="hidden" name="option_id[]" value="{{ $options[$i]['id'] ?? '' }}">
                            <label class="wm-field"><span>{{ __('admin.cm_option_en', ['number' => $i + 1]) }}</span><input name="option_en[]" value="{{ $options[$i]['en'] ?? '' }}" maxlength="100" dir="ltr" autocomplete="off"></label>
                            <label class="wm-field"><span>{{ __('admin.cm_option_ar', ['number' => $i + 1]) }}</span><input name="option_ar[]" value="{{ $options[$i]['ar'] ?? '' }}" maxlength="100" dir="rtl" autocomplete="off"></label>
                        </div>
                    @endfor
                    @if (!$answered && count($options) < CommunityDesk::OPTIONS)<button type="button" class="wp-link" data-next-row=".cm-option">{{ __('admin.cm_option_add') }}</button>@endif</div>
                    @if ($answered)<p class="wg-small">{{ __('admin.cm_options_stay') }}</p>@endif
                    <label class="wm-field"><span>{{ __('admin.cm_results') }}</span><select name="results">@foreach (CommunityPost::RESULTS as $when)<option value="{{ $when }}" @selected($post->results === $when)>{{ __("admin.cm_results_$when") }}</option>@endforeach</select></label>
                </div>
                <p class="wg-small" data-when="ask rating ideas" @if (!in_array($post->ask, ['rating', 'ideas'], true)) hidden @endif>{{ __('admin.cm_private') }}</p>

                @if ($post->exists)<div class="gr-place" data-when="ask choice rating ideas" @if ($post->ask === 'none') hidden @endif>
                    <h2>{{ __('admin.cm_outcome') }}</h2><p class="wg-small">{{ __('admin.cm_outcome_about') }}</p>
                    <label class="wm-field"><span>{{ __('admin.cm_outcome_state') }}</span><select name="outcome">@foreach (CommunityPost::OUTCOMES as $outcome)<option value="{{ $outcome }}" @selected($post->outcome === $outcome)>{{ __("admin.cm_outcome_$outcome") }}</option>@endforeach</select></label>
                    <div class="wg-pair">
                        <label class="wm-field"><span>{{ __('admin.cm_text_en') }}</span><textarea name="outcome_en" rows="2" maxlength="500" dir="ltr">{{ $post->outcome_en }}</textarea></label>
                        <label class="wm-field"><span>{{ __('admin.cm_text_ar') }}</span><textarea name="outcome_ar" rows="2" maxlength="500" dir="rtl">{{ $post->outcome_ar }}</textarea></label>
                    </div>
                </div>@endif

                <h2>{{ __('admin.cm_button') }}</h2>
                <fieldset class="wg-seg"><legend>{{ __('admin.banner_opens') }}</legend>@foreach (CommunityPost::BUTTONS as $button)<label><input type="radio" name="button" value="{{ $button }}" @checked($post->button === $button)><span>{{ __("admin.cm_button_$button") }}</span></label>@endforeach</fieldset>
                <div data-when="button store" @if ($post->button !== 'store') hidden @endif>@include('admin-views.grow._pick', ['what' => 'stores', 'name' => 'store', 'label' => __('admin.find_store'), 'one' => true, 'now' => $store ? [['id' => $store->id, 'text' => $store->name]] : []])</div>
                <label class="wm-field" data-when="button link" @if ($post->button !== 'link') hidden @endif><span>{{ __('panel.banner_link') }}</span><input type="url" name="link" value="{{ $post->button === 'link' ? $post->button_value : '' }}" maxlength="255" dir="ltr" placeholder="https://"></label>
                <div class="wg-pair" data-when="button store link" @if ($post->button === 'none') hidden @endif>
                    <label class="wm-field"><span>{{ __('admin.cm_button_en') }}</span><input name="button_en" value="{{ $post->button_en }}" maxlength="60" dir="ltr" autocomplete="off"></label>
                    <label class="wm-field"><span>{{ __('admin.cm_button_ar') }}</span><input name="button_ar" value="{{ $post->button_ar }}" maxlength="60" dir="rtl" autocomplete="off"></label>
                </div>

                <h2>{{ __('admin.cm_when') }}</h2>
                <div class="wg-pair">
                    <label class="wm-field"><span>{{ __('admin.cm_from') }} <small>{{ __('panel.optional') }}</small></span><input type="datetime-local" name="show_from" value="{{ CommunityDesk::typed($post->show_from) }}"><small>{{ __('admin.cm_from_about') }}</small></label>
                    <label class="wm-field"><span>{{ __('admin.cm_to') }} <small>{{ __('panel.optional') }}</small></span><input type="datetime-local" name="show_until" value="{{ CommunityDesk::typed($post->show_until) }}"><small>{{ __('admin.cm_to_about') }}</small></label>
                    <label class="wm-field"><span>{{ __('admin.rep_zone') }}</span><select name="zone">@unless ($mine)<option value="">{{ __('admin.rep_every_zone') }}</option>@endunless @foreach ($zones as $zone)<option value="{{ $zone->id }}" @selected($post->zone_id === $zone->id)>{{ $zoneName($zone) }}</option>@endforeach</select></label>
                </div>
                <label class="wg-check"><input type="checkbox" name="pinned" value="1" @checked($post->pinned)><span>{{ __('admin.cm_pin') }}</span></label>
                <label class="wg-check"><input type="checkbox" name="notify" value="1" @checked($post->notify)><span>{{ __('admin.cm_notify') }}<small>{{ __('admin.cm_notify_about') }}</small></span></label>
                <p class="wp-wrong" role="alert" hidden></p>
                <button class="wp-go">{{ __($post->exists ? 'panel.save' : 'admin.cm_publish') }}</button>
            </form>

            @if ($post->exists)<div class="as-side">
                <section class="wh-card"><div class="gr-on-row"><p><b>{{ __('admin.cm_shown') }}</b><small>{{ __('admin.cm_shown_about') }}</small></p>@include('vendor-views.grow._switch', ['url' => route('admin.grow.community.turn', $post->id), 'on' => $post->is_on, 'label' => __('admin.cm_switch', ['name' => $title])])</div></section>
                @if ($interested || $post->kind === 'event')<section class="wh-card"><h2>{{ __('admin.cm_interest') }}</h2><p class="gr-words"><b>{{ trans_choice('admin.cm_interested', $interested, ['count' => number_format($interested)]) }}</b></p></section>@endif
                @if ($board)<section class="wh-card"><h2>{{ __('admin.cm_answers_title') }}</h2>
                    <p class="gr-words"><b>{{ trans_choice('admin.cm_answers', $board['total'], ['count' => number_format($board['total'])]) }}</b>@if ($ratings && $ratings['average']) · {{ __('admin.cm_average', ['number' => number_format($ratings['average'], 1)]) }}@endif</p>
                    <ol class="gr-board cm-board">@foreach ($board['rows'] as $row)<li><div><b dir="auto">{{ $row->name }}</b><span class="gr-line" aria-hidden="true"><i style="inline-size: {{ $row->percent }}%"></i></span></div><p><b>{{ $row->percent }}%</b><small>{{ number_format($row->votes) }}</small></p></li>@endforeach</ol>
                    @if ($ratings && $ratings['comments']->isNotEmpty())<h2>{{ __('admin.cm_comments') }}</h2><ul class="gr-prizes">@foreach ($ratings['comments'] as $comment)<li><div><b>{{ $comment->score }} ★</b> <span dir="auto">{{ $comment->comment }}</span><small>{{ CommunityDesk::day($comment->updated_at) }}</small></div></li>@endforeach</ul>@endif
                </section>@endif
                @if ($wishes)<section class="wh-card"><h2>{{ __('admin.cm_wishes') }}</h2>
                    @if ($wishes->isEmpty())<p class="wm-none">{{ __('admin.cm_wishes_none') }}</p>@else
                    <p class="wg-small">{{ __('admin.cm_wishes_about') }}</p>
                    <form class="gr-place" action="{{ route('admin.grow.community.group', $post->id) }}" data-send novalidate>@csrf
                        <ul class="gr-prizes">@foreach ($wishes as $wish)<li><label class="wg-check"><input type="checkbox" name="wishes[]" value="{{ $wish->wish }}"><span dir="auto">{{ $wish->named ?? $wish->example }}</span></label><b>{{ trans_choice('admin.cm_people', $wish->people, ['count' => number_format($wish->people)]) }}</b></li>@endforeach</ul>
                        <label class="wm-field"><span>{{ __('admin.cm_group_name') }}</span><input name="name" maxlength="100" dir="auto" autocomplete="off"></label>
                        <p class="wp-wrong" role="alert" hidden></p>
                        <button class="wp-plain">{{ __('admin.cm_group') }}</button>
                    </form>
                    @if ($wishes->count() > 1)<a class="wp-go cm-poll" href="{{ route('admin.grow.community.new', ['from' => $post->id]) }}">{{ __('admin.cm_make_poll') }}</a>@endif
                    @endif
                </section>@endif
                <section class="wh-card">@if ($answered)<a class="wp-link" href="{{ route('admin.grow.community.file', $post->id) }}">{{ __('admin.cm_file') }}</a><p class="wg-small">{{ __('admin.cm_kept') }}</p>@else<form action="{{ route('admin.grow.community.drop', $post->id) }}" data-send data-ask="{{ __('admin.cm_drop_ask') }}">@csrf @method('DELETE')<button class="wp-link wp-bad">{{ __('panel.delete') }}</button></form>@endif</section>
            </div>@endif
        </div>
    </div>
@endsection

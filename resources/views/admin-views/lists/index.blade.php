{{-- What stores and products choose from (AD-5): categories, store types, add-ons, add-on groups, units, options. See WordList. --}}
@extends('layouts.admin.next')
@php
    use App\CentralLogics\Helpers;
    use App\Services\AdminPanel\StoreDesk;
    use App\Support\ProducePreference;
    use App\Support\VendorDesign;
    $icon = VendorDesign::icon(...);
    $name = $list->list;
    $key = str_replace('-', '_', $name);
    $own = $with['own'];
    $to = fn (string $what, array $more = []) => route("admin.lists.$name.$what", $more);
    $kinds = $list->kinds();
    $asked = array_filter(['kind' => $with['kind'] === $kinds->keys()->first() ? null : $with['kind'], 'of' => $own ? 'stores' : null, 'store' => $with['store'], 'q' => $with['typed']]);
    $tree = $name === 'categories' && !$own;
    $perStore = $name === 'addons' || $own;
    $stores = $perStore ? $list->stores($with['kind']) : collect();
    $parents = $tree ? $list->parents($with['kind'])->mapWithKeys(fn ($main) => [$main->id => $list->called($main)[0]]) : collect();
    $shown = $rows instanceof \Illuminate\Contracts\Pagination\Paginator ? $rows->items() : $rows;
    $groups = $list->has('group') ? $list->groups($shown) : collect();
    $typeKinds = $name === 'types' ? StoreDesk::kinds()->concat(\App\Models\Module::whereIn('id', $rows->pluck('module_id')->filter()->unique())->get())->unique('id')->pluck('module_name', 'id') : collect();
    $taxes = $list->has('taxes') ? $list->taxes() : collect();
    $price = fn ($value) => rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');
    $photo = fn ($row) => in_array((string) $row->image, ['', 'def.png'], true) ? null : $row->image_full_url;
    $pictures = $list->has('image') && !$own;
    $counts = !in_array($name, ['addons'], true);
    $fill = function ($row) use ($list, $taxes, $tree, $name, $price) {
        $had = $taxes->isNotEmpty() ? $row->taxVats->pluck('tax_id') : collect();

        return json_encode($list->names($row) + match (true) {
            $tree => ['parent' => (string) ($row->parent_id ?: ''), 'priority' => (string) min(2, (int) $row->priority), 'ask' => (string) $row->prep_option],
            $name === 'types' => ['kind' => (string) $row->module_id, 'order' => $row->priority],
            $name === 'addons' => ['price' => $price($row->price), 'group' => (string) $row->addon_category_id],
            default => [],
        } + $taxes->mapWithKeys(fn ($tax) => ["tax_$tax->id" => $had->contains($tax->id)])->all());
    };
@endphp
@section('title', __("admin.page_$key"))
@include('admin-views.products._files')
@push('head')<link rel="stylesheet" href="{{ asset('public/assets/admin/lists/lists.css') }}?v={{ @filemtime(public_path('assets/admin/lists/lists.css')) }}">@endpush
@section('content')
    <div class="mo as al">
        <div class="ao-head">
            <div><h1>{{ __("admin.page_$key") }}</h1><p class="al-about">{{ __('admin.word_about_' . ($own ? 'own' : $key)) }}</p></div>
            <button type="button" class="wp-go as-new" data-open="al-form" data-fill="{}">{{ $icon('plus') }}{{ __("admin.word_new_$key") }}</button>
        </div>
        @if ($kinds->count() > 1)
            <nav class="wm-chips ao-chips" aria-label="{{ __('admin.col_kind') }}">@foreach ($kinds as $kind => $called)<a href="{{ $to('index', array_filter(['kind' => $kind, 'of' => $own ? 'stores' : null])) }}" @if ($kind === $with['kind']) aria-current="page" @endif>{{ $called }}</a>@endforeach</nav>
        @endif
        <div class="mo-filter">
            <form data-filter role="search">
                @if ($kinds->count() > 1)<input type="hidden" name="kind" value="{{ $with['kind'] }}">@endif
                <label class="wp-search">{{ $icon('search') }}<input type="search" name="q" value="{{ $with['typed'] }}" maxlength="80" placeholder="{{ __('admin.word_find') }}" aria-label="{{ __('admin.word_find') }}"></label>
                @if ($name === 'categories')<select name="of" aria-label="{{ __('admin.word_whose') }}"><option value="">{{ __('admin.word_shared') }}</option><option value="stores" @selected($own)>{{ __('admin.word_own') }}</option></select>@endif
                @if ($perStore && $stores->isNotEmpty())<select name="store" aria-label="{{ __('admin.find_store') }}"><option value="">{{ __('admin.items_all_stores') }}</option>@foreach ($stores as $store)<option value="{{ $store->id }}" @selected($with['store'] === $store->id)>{{ $store->name }}</option>@endforeach</select>@endif
                <a class="wb-plain mo-chip" href="{{ $to('file', $asked) }}">{{ $icon('doc') }}{{ __('panel.download_excel') }}</a>
                @if ($list->about['upload'])<button type="button" class="wb-plain mo-chip" data-open="al-upload">{{ __('admin.word_upload') }}</button>@endif
            </form>
        </div>
        @if ($rows->isEmpty())
            <p class="wb-none"><img src="{{ VendorDesign::asset('w-pale.png') }}" alt="" width="72" height="72">{{ __($with['typed'] !== '' ? 'panel.search_empty' : 'admin.word_none') }}</p>
        @else
            <div class="wp-card ap-list al-list"><table class="wp-table">
                <thead><tr><th>{{ __('admin.word_name') }}</th>@if ($name === 'addons')<th class="wp-number">{{ __('panel.product_price') }}</th>@endif @if ($counts)<th class="wp-number">{{ __('admin.word_used_' . (['types' => 'stores', 'addon-groups' => 'addons'][$name] ?? 'products')) }}</th>@endif @if ($list->about['on'])<th class="wp-on">{{ __('panel.col_on') }}</th>@endif<th class="al-do" aria-label="{{ __('panel.edit') }}"></th></tr></thead>
                <tbody>@foreach ($rows as $row)
                    @php
                        [$mine, $other] = $list->called($row);
                        $many = (int) ($used[$row->id] ?? 0);
                        $held = $list->held($row, $many);
                        $said = array_filter([
                            $perStore ? $row->store?->name : null,
                            $name === 'types' ? ($row->module_id ? ($typeKinds[$row->module_id] ?? '') : __('admin.rep_every_kind')) : null,
                            $name === 'addons' && $row->addon_category_id ? $groups[$row->addon_category_id] ?? null : null,
                            $tree && $row->priority ? __('admin.word_priority_' . min(2, (int) $row->priority)) : null,
                            $tree && ProducePreference::isOption($row->prep_option) ? __("admin.word_ask_$row->prep_option") : null,
                        ]);
                    @endphp
                    <tr @class(['al-under' => $tree && $row->parent_id && $rows->contains('id', $row->parent_id)])>
                        <td class="wp-product"><div>
                            @if ($pictures)<span class="wp-photo" data-tone="{{ $row->id % 4 }}">@if ($photo($row))<img src="{{ $photo($row) }}" alt="" width="48" height="48" loading="lazy">@else{{ mb_strtoupper(mb_substr($mine, 0, 1)) }}@endif</span>@endif
                            <div class="wp-words"><b><bdi>{{ $mine }}</bdi></b>
                                <small>@if ($other === null)<span class="wp-warm">{{ __('admin.word_untranslated') }}</span>@elseif ($other !== '')<bdi>{{ $other }}</bdi>@endif @foreach ($said as $each)@if (!$loop->first || $other !== '') · @endif<bdi>{{ $each }}</bdi>@endforeach</small></div>
                        </div></td>
                        @if ($name === 'addons')<td class="wp-number"><bdi>{{ Helpers::format_currency($row->price) }}</bdi></td>@endif
                        @if ($counts)<td class="wp-number"><small class="al-label">{{ __('admin.word_used_' . (['types' => 'stores', 'addon-groups' => 'addons'][$name] ?? 'products')) }}</small> {{ number_format($many) }}</td>@endif
                        @if ($list->about['on'])<td class="wp-on">@include('vendor-views.grow._switch', ['url' => $to('set', ['id' => $row->id]), 'on' => $row->status, 'label' => __('panel.item_on_of', ['name' => $mine])])</td>@endif
                        <td class="al-do"><div>
                            @if ($tree)<label class="al-star" title="{{ __('admin.word_star') }}"><input type="checkbox" data-switch="{{ $to('set', ['id' => $row->id, 'what' => 'featured']) }}" @checked($row->featured) aria-label="{{ __('admin.word_star_of', ['name' => $mine]) }}">{{ $icon('star') }}</label>@endif
                            @if ($tree && !$row->parent_id)<button type="button" class="al-icon" data-open="al-form" data-fill="{{ json_encode(['parent' => (string) $row->id]) }}" data-title="{{ __('admin.word_under', ['name' => $mine]) }}" title="{{ __('admin.word_under', ['name' => $mine]) }}" aria-label="{{ __('admin.word_under', ['name' => $mine]) }}">{{ $icon('plus') }}</button>@endif
                            <button type="button" class="al-icon" data-open="al-form" data-fill="{{ $fill($row) }}" @if ($pictures) data-pictures="{{ json_encode(['image' => $photo($row)]) }}" @endif data-action="{{ $to('save', ['id' => $row->id]) }}" data-title="{{ __('admin.word_edit', ['name' => $mine]) }}" title="{{ __('panel.edit') }}" aria-label="{{ __('admin.word_edit', ['name' => $mine]) }}">{{ $icon('edit') }}</button>
                            <form action="{{ $to('delete', ['id' => $row->id]) }}" data-send @unless ($held) data-ask="{{ $name === 'types' && $many ? trans_choice('admin.word_delete_stores', $many, ['name' => $mine, 'count' => $many]) : __('admin.word_delete_ask', ['name' => $mine]) }}" @endunless>@csrf @method('DELETE')<button @class(['al-icon', 'al-held' => $held]) title="{{ $held ?? __('panel.delete') }}" aria-label="{{ __('admin.word_delete', ['name' => $mine]) }}">{{ $icon('close') }}</button></form>
                        </div></td>
                    </tr>
                @endforeach</tbody>
            </table></div>
            @if ($rows instanceof \Illuminate\Contracts\Pagination\Paginator)@include('vendor-views.money._pages', ['list' => $rows])@endif
        @endif
    </div>

    <dialog class="wd-dialog wp-dialog wg-dialog" id="al-form" aria-labelledby="al-form-title">
        <form action="{{ $to('add') }}" data-send novalidate>
            @csrf
            <header><h2 id="al-form-title">{{ __("admin.word_new_$key") }}</h2><button type="button" class="wp-x" data-close aria-label="{{ __('panel.close') }}">{{ $icon('close') }}</button></header>
            <div @class(['al-top' => $pictures])>
                @if ($pictures)@include('vendor-views.grow._picture', ['name' => 'image', 'label' => __('admin.word_picture'), 'about' => '', 'ratio' => 1, 'clear' => true])@endif
                <div class="wm-fields">
                    <label class="wm-field"><span>{{ __('admin.word_en') }}</span><input name="en" maxlength="{{ $list->about['max'] }}" dir="ltr" autocomplete="off"></label>
                    <label class="wm-field"><span>{{ __('admin.word_ar') }}</span><input name="ar" maxlength="{{ $list->about['max'] }}" dir="rtl" autocomplete="off"></label>
                </div>
            </div>
            @if ($kinds->isNotEmpty())<input type="hidden" name="kind" value="{{ $with['kind'] }}">@endif
            @if ($name === 'types')
                <div class="wg-pair">
                    <label class="wm-field"><span>{{ __('admin.col_kind') }}</span><select name="kind"><option value="">{{ __('admin.rep_every_kind') }}</option>@foreach ($typeKinds as $id => $called)<option value="{{ $id }}">{{ $called }}</option>@endforeach</select></label>
                    <label class="wm-field"><span>{{ __('admin.word_order') }}</span><input name="order" inputmode="numeric" maxlength="4" value="0" autocomplete="off"></label>
                </div>
            @endif
            @if ($perStore)<label class="wm-field al-new"><span>{{ __('admin.find_store') }}</span><select name="store"><option value="">{{ __('admin.word_store_pick') }}</option>@foreach ($stores as $store)<option value="{{ $store->id }}" @selected($with['store'] === $store->id)>{{ $store->name }}</option>@endforeach</select></label>@endif
            @if ($name === 'addons')
                <div class="wg-pair">
                    <label class="wm-field"><span>{{ __('panel.col_price', ['symbol' => Helpers::currency_symbol()]) }}</span><input name="price" inputmode="decimal" maxlength="15" autocomplete="off"></label>
                    <label class="wm-field"><span>{{ __('admin.word_group') }}</span><select name="group"><option value="">{{ __('admin.word_group_none') }}</option>@foreach ($groups as $id => $called)<option value="{{ $id }}">{{ $called }}</option>@endforeach</select></label>
                </div>
            @endif
            @if ($tree)
                <label class="wm-field"><span>{{ __('admin.word_parent') }}</span><select name="parent"><option value="">{{ __('admin.word_parent_none') }}</option>@foreach ($parents as $id => $called)<option value="{{ $id }}">{{ $called }}</option>@endforeach</select></label>
                <div class="wg-pair">
                    <label class="wm-field"><span>{{ __('admin.word_priority') }}</span><select name="priority">@foreach ([0, 1, 2] as $each)<option value="{{ $each }}">{{ __("admin.word_priority_$each") }}</option>@endforeach</select></label>
                    <label class="wm-field"><span>{{ __('admin.word_ask') }}</span><select name="ask"><option value="">{{ __('admin.word_ask_none') }}</option>@foreach (array_keys(ProducePreference::OPTIONS) as $each)<option value="{{ $each }}">{{ __("admin.word_ask_$each") }}</option>@endforeach</select></label>
                </div>
            @endif
            @if ($taxes->isNotEmpty())
                <fieldset class="wm-pick"><legend class="al-legend">{{ __('admin.word_taxes') }}@if ($tree) <small>{{ __('admin.word_taxes_main') }}</small>@endif</legend><input type="hidden" name="taxed" value="1">
                    @foreach ($taxes as $tax)<label class="wg-check"><input type="checkbox" name="tax_{{ $tax->id }}" value="1"><span>{{ $tax->name }} <bdi>{{ (float) $tax->tax_rate }}%</bdi></span></label>@endforeach</fieldset>
            @endif
            <p class="wp-wrong" role="alert" hidden></p>
            <button class="wp-go">{{ __('panel.save') }}</button>
        </form>
    </dialog>

    @if ($list->about['upload'])
        <dialog class="wd-dialog wp-dialog wg-dialog" id="al-upload" aria-labelledby="al-upload-title">
            <form action="{{ $to('upload', array_filter(['kind' => $with['kind']])) }}" data-send>
                @csrf
                <header><h2 id="al-upload-title">{{ __('admin.word_upload_title') }}</h2><button type="button" class="wp-x" data-close aria-label="{{ __('panel.close') }}">{{ $icon('close') }}</button></header>
                <ol class="al-steps"><li>{{ __('admin.word_upload_1') }} <a class="wm-a" href="{{ $to('file', $asked) }}">{{ __('panel.download_excel') }}</a></li><li>{{ __('admin.word_upload_2') }}</li><li>{{ __('admin.word_upload_3') }}@if ($kinds->count() > 1) {{ __('admin.word_upload_kind', ['kind' => $kinds[$with['kind']] ?? '']) }}@endif</li></ol>
                <label class="wm-field"><span>{{ __('admin.word_file') }}</span><input type="file" name="file" accept=".xlsx,.csv" required></label>
                <p class="wp-wrong al-wrong" role="alert" hidden></p>
                <button class="wp-go">{{ __('admin.word_upload') }}</button>
            </form>
        </dialog>
    @endif
@endsection

{{-- Where Waddy sends the store's money (RD-4). --}}
@extends('layouts.vendor.next')

@php
    use App\Http\Controllers\Vendor\WalletMethodController;
    use App\Support\VendorDesign;
    $icon = fn ($name) => VendorDesign::icon($name);
    $kind = fn ($field) => ['number' => 'text', 'phone' => 'tel', 'email' => 'email', 'date' => 'date'][$field['input_type'] ?? ''] ?? 'text';
@endphp

@section('title', __('panel.payout_method'))

@include('vendor-views.money._files')

@section('content')
    <div class="wp-head">
        <h1>{{ __('panel.payout_method') }}</h1>
        @if ($types->isNotEmpty())<button type="button" class="wp-go" data-open="wm-add">{{ $icon('plus') }}{{ __('panel.account_add') }}</button>@endif
    </div>

    @if ($accounts->isNotEmpty() && !$accounts->contains('is_default', true))
        <p class="wp-note">{{ __('panel.account_no_main') }}</p>
    @endif

    @if ($accounts->isEmpty())
        <section class="wh-card wh-calm"><img src="{{ VendorDesign::asset('w-pale.png') }}" alt="" width="72"><p>{{ __($types->isEmpty() ? 'panel.account_no_types' : 'panel.account_empty') }}</p></section>
    @endif
    <ul class="wm-accounts">
        @foreach ($accounts as $account)
            <li class="wh-card">
                <div class="wm-over"><h2>{{ $account->method_name }}</h2>@if ($account->is_default)<span class="wm-state" data-state="paid">{{ __('panel.account_main') }}</span>@endif</div>
                @php($hints = collect($types->firstWhere('id', $account->withdrawal_method_id)?->method_fields)->keyBy('input_name'))
                <dl>
                    @foreach (array_filter((array) json_decode($account->method_fields, true), fn ($value) => is_scalar($value) && $value !== '') as $name => $value)
                        <div><dt>{{ WalletMethodController::label($hints[$name] ?? ['input_name' => $name]) }}</dt><dd><bdi>{{ $value }}</bdi></dd></div>
                    @endforeach
                </dl>
                <div class="wm-row">
                    @unless ($account->is_default)
                        <form action="{{ route('vendor.wallet-method.default', $account->id) }}" data-send>@csrf<button class="wp-plain">{{ __('panel.account_make_main') }}</button></form>
                    @endunless
                    <form action="{{ route('vendor.wallet-method.delete', $account->id) }}" data-send data-ask="{{ __('panel.account_delete_ask', ['name' => $account->method_name]) }}">@csrf @method('DELETE')<button class="wp-link wp-bad">{{ __('panel.account_delete') }}</button></form>
                </div>
            </li>
        @endforeach
    </ul>

    @if ($types->isNotEmpty())
        <dialog class="wd-dialog wp-dialog" id="wm-add" aria-labelledby="wm-add-title" @if (request('add')) data-now @endif>
            <form action="{{ route('vendor.wallet-method.store') }}" data-send>
                @csrf
                <input type="hidden" name="back" value="{{ request('back') === 'balance' ? 'balance' : '' }}">
                <header><h2 id="wm-add-title">{{ __('panel.account_add') }}</h2><button type="button" class="wp-x" data-close aria-label="{{ __('panel.close') }}">{{ $icon('close') }}</button></header>
                <fieldset class="wm-pick">
                    <legend>{{ __('panel.account_type') }}</legend>
                    @foreach ($types as $type)
                        <label><input type="radio" name="withdraw_method" value="{{ $type->id }}" required data-type @checked($loop->first)><span>{{ $type->method_name }}</span></label>
                    @endforeach
                </fieldset>
                @foreach ($types as $type)
                    <fieldset class="wm-fields" data-fields="{{ $type->id }}" @unless ($loop->first) hidden disabled @endunless>
                        @foreach ($type->method_fields as $field)
                            <label class="wm-field"><span>{{ WalletMethodController::label($field) }}@if (empty($field['is_required'])) <small>{{ __('panel.account_optional') }}</small>@endif</span>
                                <input type="{{ $kind($field) }}" name="{{ $field['input_name'] }}" maxlength="255" autocomplete="off" dir="auto" @if (($field['input_type'] ?? '') === 'number') inputmode="numeric" @endif @if (!empty($field['is_required'])) required @endif></label>
                        @endforeach
                    </fieldset>
                @endforeach
                <p class="wp-wrong" role="alert" hidden></p>
                <button class="wp-go">{{ __('panel.account_save') }}</button>
            </form>
        </dialog>
    @endif
@endsection

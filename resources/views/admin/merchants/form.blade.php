@extends('admin.layouts.app')
@section('title', $merchant->exists ? __('admin.edit') : __('admin.merchants.add'))
@section('content')
<form method="POST" action="{{ $merchant->exists ? route('admin.merchants.update', $merchant) : route('admin.merchants.store') }}" class="ui-card-static max-w-2xl space-y-4 p-6">
    @csrf
    @if($merchant->exists) @method('PUT') @endif
    <div class="grid gap-4 sm:grid-cols-2">
        <div>
            <label class="mb-1 block text-sm font-medium">{{ __('admin.merchants.owner') }}</label>
            <input name="full_name" value="{{ old('full_name', $merchant->user?->full_name) }}" required class="ui-input" @error('full_name') aria-invalid="true" @enderror>
            @include('admin.components.field-error', ['field' => 'full_name'])
        </div>
        <div>
            <label class="mb-1 block text-sm font-medium">{{ __('admin.merchants.phone') }}</label>
            <input type="tel" name="phone_number" value="{{ old('phone_number', $merchant->user?->phone_number) }}" required class="ui-input" dir="ltr" @error('phone_number') aria-invalid="true" @enderror>
            @include('admin.components.field-error', ['field' => 'phone_number'])
        </div>
        <div>
            <label class="mb-1 block text-sm font-medium">{{ __('admin.email') }}</label>
            <input type="email" name="email" value="{{ old('email', $merchant->user?->email) }}" class="ui-input" dir="ltr" @error('email') aria-invalid="true" @enderror>
            @include('admin.components.field-error', ['field' => 'email'])
        </div>
        <div>
            <label class="mb-1 block text-sm font-medium">{{ __('admin.password') }} {{ $merchant->exists ? '('.__('admin.optional').')' : '' }}</label>
            <input type="password" name="password" {{ $merchant->exists ? '' : 'required' }} class="ui-input" dir="ltr" @error('password') aria-invalid="true" @enderror>
            @include('admin.components.field-error', ['field' => 'password'])
        </div>
        <div class="sm:col-span-2">
            <label class="mb-1 block text-sm font-medium">{{ __('admin.merchants.business_name') }}</label>
            <input name="business_name" value="{{ old('business_name', $merchant->business_name) }}" required class="ui-input" @error('business_name') aria-invalid="true" @enderror>
            @include('admin.components.field-error', ['field' => 'business_name'])
        </div>
        <div class="sm:col-span-2">
            <label class="mb-1 block text-sm font-medium">{{ __('admin.merchants.address') }}</label>
            <textarea name="business_address" class="ui-textarea" rows="2" @error('business_address') aria-invalid="true" @enderror>{{ old('business_address', $merchant->business_address) }}</textarea>
            @include('admin.components.field-error', ['field' => 'business_address'])
        </div>
        <div>
            <label class="mb-1 block text-sm font-medium">{{ __('admin.merchants.merchant_code') }}</label>
            <input name="merchant_code" value="{{ old('merchant_code', $merchant->merchant_code) }}" placeholder="{{ __('admin.merchants.code_auto') }}" class="ui-input" dir="ltr" @error('merchant_code') aria-invalid="true" @enderror>
            @include('admin.components.field-error', ['field' => 'merchant_code'])
        </div>
    </div>
    <input type="hidden" name="is_approved" value="0">
    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_approved" value="1" @checked(old('is_approved', $merchant->is_approved))> {{ __('admin.approved') }}</label>
    <button class="ui-btn ui-btn-primary">{{ __('admin.save') }}</button>
</form>
@endsection

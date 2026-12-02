@extends('admin.layouts.app')
@section('title', $coupon->exists ? __('admin.edit') : __('admin.coupons.add'))
@section('content')
@php
    $isAr = app()->getLocale() === 'ar';
    $currentType = old('type', $coupon->type ?? 'percentage');
    $currentScope = old('scope', $coupon->scope ?? 'all');
    $categories = $categories ?? collect();
    $products = $products ?? collect();
    $merchants = $merchants ?? collect();
@endphp
<form method="POST" action="{{ $coupon->exists ? route('admin.coupons.update', $coupon) : route('admin.coupons.store') }}" class="ui-card-static max-w-2xl space-y-4 p-6" id="coupon-form">
    @csrf @if($coupon->exists) @method('PUT') @endif
    <div class="grid gap-4 sm:grid-cols-2">
        <div>
            <label for="c-code" class="mb-1 block text-sm font-medium">{{ __('admin.coupons.code') }}</label>
            <input id="c-code" name="code" value="{{ old('code', $coupon->code) }}" required class="ui-input" dir="ltr" @error('code') aria-invalid="true" @enderror>
            @include('admin.components.field-error', ['field' => 'code'])
        </div>
        <div>
            <label for="c-name" class="mb-1 block text-sm font-medium">{{ __('admin.coupons.name') }}</label>
            <input id="c-name" name="name" value="{{ old('name', $coupon->name) }}" class="ui-input" @error('name') aria-invalid="true" @enderror>
            @include('admin.components.field-error', ['field' => 'name'])
        </div>
        <div class="sm:col-span-2">
            <label for="c-description" class="mb-1 block text-sm font-medium">{{ __('admin.coupons.description') }}</label>
            <textarea id="c-description" name="description" rows="2" class="ui-input" @error('description') aria-invalid="true" @enderror>{{ old('description', $coupon->description) }}</textarea>
            @include('admin.components.field-error', ['field' => 'description'])
        </div>
        <div>
            <label for="c-type" class="mb-1 block text-sm font-medium">{{ __('admin.coupons.type') }}</label>
            <select id="c-type" name="type" class="ui-select" @error('type') aria-invalid="true" @enderror>
                <option value="percentage" @selected($currentType==='percentage')>{{ __('admin.coupons.type_percentage') }}</option>
                <option value="fixed" @selected($currentType==='fixed')>{{ __('admin.coupons.type_fixed') }}</option>
            </select>
            @include('admin.components.field-error', ['field' => 'type'])
        </div>
        <div>
            <label for="c-value" class="mb-1 block text-sm font-medium">{{ __('admin.coupons.value') }}</label>
            <input id="c-value" type="number" step="0.01" min="0" name="value" value="{{ old('value', $coupon->value) }}" required class="ui-input" @if($currentType === 'percentage') max="100" @endif @error('value') aria-invalid="true" @enderror>
            @include('admin.components.field-error', ['field' => 'value'])
        </div>
        <div>
            <label for="c-scope" class="mb-1 block text-sm font-medium">{{ __('admin.coupons.scope') }}</label>
            <select id="c-scope" name="scope" class="ui-select" @error('scope') aria-invalid="true" @enderror>
                @foreach(['all','category','product','merchant'] as $scope)
                    <option value="{{ $scope }}" @selected($currentScope===$scope)>{{ __('admin.coupons.scope_'.$scope) }}</option>
                @endforeach
            </select>
            @include('admin.components.field-error', ['field' => 'scope'])
        </div>
        <div>
            <label for="c-assignment" class="mb-1 block text-sm font-medium">{{ __('admin.coupons.assignment') }}</label>
            <select id="c-assignment" name="assignment" class="ui-select" @error('assignment') aria-invalid="true" @enderror>
                <option value="public_code" @selected(old('assignment', $coupon->assignment ?? 'public_code')==='public_code')>{{ __('admin.coupons.assignment_public_code') }}</option>
                <option value="personal_grant" @selected(old('assignment', $coupon->assignment)==='personal_grant')>{{ __('admin.coupons.assignment_personal_grant') }}</option>
            </select>
            @include('admin.components.field-error', ['field' => 'assignment'])
        </div>

        {{-- Scope targets: only the one matching the chosen scope is shown and submitted --}}
        <div class="sm:col-span-2" data-scope-target="category" @if($currentScope !== 'category') hidden @endif>
            <label for="c-category" class="mb-1 block text-sm font-medium">{{ __('admin.coupons.scope_category') }}</label>
            <select id="c-category" name="category_id" class="ui-select" @if($currentScope !== 'category') disabled @else required @endif @error('category_id') aria-invalid="true" @enderror>
                <option value="">{{ __('admin.coupons.choose') }}</option>
                @foreach($categories as $category)
                    <option value="{{ $category->id }}" @selected((string) old('category_id', $coupon->category_id) === (string) $category->id)>{{ $isAr ? $category->name_ar : ($category->name_en ?: $category->name_ar) }}</option>
                @endforeach
            </select>
            @include('admin.components.field-error', ['field' => 'category_id'])
        </div>
        <div class="sm:col-span-2" data-scope-target="product" @if($currentScope !== 'product') hidden @endif>
            <label for="c-product" class="mb-1 block text-sm font-medium">{{ __('admin.coupons.scope_product') }}</label>
            <select id="c-product" name="product_id" class="ui-select" @if($currentScope !== 'product') disabled @else required @endif @error('product_id') aria-invalid="true" @enderror>
                <option value="">{{ __('admin.coupons.choose') }}</option>
                @foreach($products as $product)
                    <option value="{{ $product->id }}" @selected((string) old('product_id', $coupon->product_id) === (string) $product->id)>{{ $isAr ? $product->name_ar : ($product->name_en ?: $product->name_ar) }}{{ $product->sku ? ' · '.$product->sku : '' }}</option>
                @endforeach
            </select>
            @include('admin.components.field-error', ['field' => 'product_id'])
        </div>
        <div class="sm:col-span-2" data-scope-target="merchant" @if($currentScope !== 'merchant') hidden @endif>
            <label for="c-merchant" class="mb-1 block text-sm font-medium">{{ __('admin.coupons.scope_merchant') }}</label>
            <select id="c-merchant" name="merchant_id" class="ui-select" @if($currentScope !== 'merchant') disabled @else required @endif @error('merchant_id') aria-invalid="true" @enderror>
                <option value="">{{ __('admin.coupons.choose') }}</option>
                @foreach($merchants as $merchant)
                    <option value="{{ $merchant->id }}" @selected((string) old('merchant_id', $coupon->merchant_id) === (string) $merchant->id)>{{ $merchant->business_name }}{{ $merchant->merchant_code ? ' · '.$merchant->merchant_code : '' }}</option>
                @endforeach
            </select>
            @include('admin.components.field-error', ['field' => 'merchant_id'])
        </div>

        <div>
            <label for="c-usage" class="mb-1 block text-sm font-medium">{{ __('admin.coupons.usage_limit') }}</label>
            <input id="c-usage" type="number" min="1" name="usage_limit" value="{{ old('usage_limit', $coupon->usage_limit) }}" class="ui-input" @error('usage_limit') aria-invalid="true" @enderror>
            @include('admin.components.field-error', ['field' => 'usage_limit'])
        </div>
        <div>
            <label for="c-usage-pc" class="mb-1 block text-sm font-medium">{{ __('admin.coupons.usage_limit_per_customer') }}</label>
            <input id="c-usage-pc" type="number" min="1" name="usage_limit_per_customer" value="{{ old('usage_limit_per_customer', $coupon->usage_limit_per_customer) }}" class="ui-input" @error('usage_limit_per_customer') aria-invalid="true" @enderror>
            @include('admin.components.field-error', ['field' => 'usage_limit_per_customer'])
        </div>
        <div>
            <label for="c-from" class="mb-1 block text-sm font-medium">{{ __('admin.coupons.valid_from') }}</label>
            <input id="c-from" type="datetime-local" name="valid_from" value="{{ old('valid_from', optional($coupon->valid_from)->format('Y-m-d\TH:i')) }}" required class="ui-input" @error('valid_from') aria-invalid="true" @enderror>
            @include('admin.components.field-error', ['field' => 'valid_from'])
        </div>
        <div>
            <label for="c-to" class="mb-1 block text-sm font-medium">{{ __('admin.coupons.valid_to') }}</label>
            <input id="c-to" type="datetime-local" name="valid_to" value="{{ old('valid_to', optional($coupon->valid_to)->format('Y-m-d\TH:i')) }}" required class="ui-input" @error('valid_to') aria-invalid="true" @enderror>
            @include('admin.components.field-error', ['field' => 'valid_to'])
        </div>
        <div>
            <label for="c-min-order" class="mb-1 block text-sm font-medium">{{ __('admin.coupons.min_order') }}</label>
            <input id="c-min-order" type="number" step="0.01" min="0" name="min_order_amount" value="{{ old('min_order_amount', $coupon->min_order_amount ?? 0) }}" class="ui-input" @error('min_order_amount') aria-invalid="true" @enderror>
            @include('admin.components.field-error', ['field' => 'min_order_amount'])
        </div>
        <div>
            <label for="c-max-discount" class="mb-1 block text-sm font-medium">{{ __('admin.coupons.max_discount') }}</label>
            <input id="c-max-discount" type="number" step="0.01" min="0" name="max_discount_amount" value="{{ old('max_discount_amount', $coupon->max_discount_amount) }}" class="ui-input" @error('max_discount_amount') aria-invalid="true" @enderror>
            @include('admin.components.field-error', ['field' => 'max_discount_amount'])
        </div>
    </div>
    <div class="flex flex-wrap gap-4">
        <input type="hidden" name="is_active" value="0">
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $coupon->is_active ?? true))> {{ __('admin.active') }}</label>
        <input type="hidden" name="is_public" value="0">
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_public" value="1" @checked(old('is_public', $coupon->is_public ?? true))> {{ __('admin.coupons.is_public') }}</label>
    </div>
    <button class="ui-btn ui-btn-primary">{{ __('admin.save') }}</button>
</form>
@endsection

@push('scripts')
<script>
    (function () {
        const form = document.getElementById('coupon-form');
        if (!form) return;
        const typeSelect = form.querySelector('[name="type"]');
        const valueInput = form.querySelector('[name="value"]');
        const scopeSelect = form.querySelector('[name="scope"]');

        function syncType() {
            if (typeSelect.value === 'percentage') {
                valueInput.setAttribute('max', '100');
            } else {
                valueInput.removeAttribute('max');
            }
        }

        function syncScope() {
            form.querySelectorAll('[data-scope-target]').forEach(function (box) {
                const on = box.dataset.scopeTarget === scopeSelect.value;
                const select = box.querySelector('select');
                box.hidden = !on;
                select.disabled = !on;
                select.required = on;
            });
        }

        typeSelect.addEventListener('change', syncType);
        scopeSelect.addEventListener('change', syncScope);
        syncType();
        syncScope();
    })();
</script>
@endpush

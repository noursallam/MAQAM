@extends('admin.layouts.app')

@section('title', __('admin.nav.products'))
@section('subtitle', __('admin.commerce.catalog_subtitle'))

@section('actions')
<a href="{{ route('admin.products.import') }}" class="ui-btn ui-btn-ghost inline-flex items-center gap-2">
    <svg class="h-4 w-4 text-[#217346]" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
        <path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8l-6-6zm1 7V3.5L19.5 9H15zM8.2 17.2l1.5-2.4-1.4-2.3h1.5l.8 1.5.8-1.5h1.5l-1.4 2.3 1.5 2.4h-1.5l-.9-1.6-.9 1.6H8.2z"/>
    </svg>
    {{ __('admin.import.action') }}
</a>
<a href="{{ route('admin.products.export') }}" class="ui-btn ui-btn-ghost">{{ __('admin.export_excel') }}</a>
<a href="{{ route('admin.categories.create') }}" class="ui-btn ui-btn-ghost">+ {{ __('admin.commerce.add_category') }}</a>
<a href="{{ route('admin.products.create') }}" class="ui-btn ui-btn-primary">{{ __('admin.commerce.add_product') }}</a>
@endsection

@section('content')
@php $isAr = app()->getLocale() === 'ar'; @endphp
<form class="ui-toolbar">
    <input name="q" value="{{ request('q') }}" placeholder="{{ __('admin.commerce.search_placeholder') }}" class="ui-input max-w-md">
    <label class="ui-chip">
        <input type="checkbox" name="low_stock" value="1" @checked(request('low_stock')) onchange="this.form.submit()">
        {{ __('admin.home.low_stock') }}
    </label>
</form>

<div class="grid gap-5 sm:grid-cols-2 xl:grid-cols-4">
    @forelse($products as $product)
        @php
            $qty = $product->stock_quantity;
            $badgeClass = $qty <= 0 ? 'bg-red-100 text-red-700 border-red-200' : ($qty < 50 ? 'bg-amber-100 text-amber-700 border-amber-200' : 'bg-emerald-100 text-emerald-700 border-emerald-200');
            $badgeLabel = $qty <= 0 ? __('admin.commerce.out_of_stock') : ($qty < 50 ? __('admin.commerce.low_stock') : __('admin.commerce.high_stock'));
            $thumb = $product->thumbnailUrl();
        @endphp
        <a href="{{ route('admin.products.edit', $product) }}" class="group block">
            <article class="overflow-hidden rounded-xl border border-[#E6E6EA] bg-white transition-all hover:border-maqam-gold hover:shadow-md">
                <div class="relative aspect-square overflow-hidden bg-[#F1F1F3]">
                    @if($thumb)
                        <img src="{{ $thumb }}" alt="{{ ($isAr ? ($product->name_ar ?: $product->name_en) : ($product->name_en ?: $product->name_ar)) }}" 
                             class="h-full w-full object-cover transition-transform group-hover:scale-105">
                    @else
                        <div class="flex h-full w-full items-center justify-center">
                            <svg class="h-16 w-16 text-maqam-muted/40" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/>
                            </svg>
                        </div>
                    @endif
                    <span class="absolute start-3 top-3 rounded-full px-2 py-1 text-xs font-medium {{ $badgeClass }}">
                        {{ $badgeLabel }}
                    </span>
                    @if($qty > 0 && $qty < 50)
                        <div class="absolute end-3 top-3 flex h-6 w-6 items-center justify-center rounded-full bg-amber-100 text-amber-600">
                            <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                            </svg>
                        </div>
                    @endif
                </div>
                <div class="p-4">
                    <div class="truncate font-semibold text-maqam-ink">{{ ($isAr ? ($product->name_ar ?: $product->name_en) : ($product->name_en ?: $product->name_ar)) }}</div>
                    <div class="mt-1 flex items-center gap-1 text-xs text-maqam-muted">
                        <span>{{ $product->category ? ($isAr ? $product->category->name_ar : ($product->category->name_en ?: $product->category->name_ar)) : '—' }}</span>
                        <span class="text-[#E6E6EA]">·</span>
                        <span dir="ltr" class="font-mono">{{ $product->sku }}</span>
                    </div>
                    <div class="mt-3 flex items-end justify-between">
                        <div class="text-lg font-bold text-maqam-ink">{{ number_format($product->price, 0) }} <span class="text-sm font-medium text-maqam-muted">{{ __('admin.currency') }}</span></div>
                        <div class="text-sm font-medium {{ $qty <= 0 ? 'text-red-600' : ($qty < 50 ? 'text-amber-600' : 'text-emerald-600') }}">
                            {{ __('admin.commerce.in_stock_count', ['count' => $qty]) }}
                        </div>
                    </div>
                </div>
            </article>
        </a>
    @empty
        <div class="ui-empty col-span-full">
            <div class="mb-4 flex h-20 w-20 items-center justify-center rounded-full bg-[#F1F1F3]">
                <svg class="h-10 w-10 text-maqam-muted/40" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/>
                </svg>
            </div>
            <p class="font-semibold">{{ __('admin.commerce.empty') }}</p>
            <p class="ui-muted mt-2">{{ __('admin.commerce.empty_hint') }}</p>
            <div class="mt-6 flex flex-wrap justify-center gap-3">
                <a href="{{ route('admin.categories.create') }}" class="ui-btn ui-btn-ghost">{{ __('admin.commerce.add_category') }}</a>
                <a href="{{ route('admin.products.import') }}" class="ui-btn ui-btn-ghost">{{ __('admin.import.action') }}</a>
                <a href="{{ route('admin.products.create') }}" class="ui-btn ui-btn-primary">{{ __('admin.commerce.add_product') }}</a>
            </div>
        </div>
    @endforelse
</div>
<div class="mt-6">{{ $products->links() }}</div>
@endsection

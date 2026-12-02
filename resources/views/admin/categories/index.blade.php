@extends('admin.layouts.app')
@section('title', __('admin.nav.store_categories'))
@section("subtitle", __("admin.categories.subtitle"))
@section('actions')
<a href="{{ route('admin.categories.create') }}" class="ui-btn ui-btn-primary">{{ __("admin.commerce.add_category") }}</a>
<a href="{{ route('admin.products.create') }}" class="ui-btn ui-btn-ghost">{{ __("admin.commerce.add_product") }}</a>
@endsection
@section("content")
@php $isAr = app()->getLocale() === "ar"; @endphp
<div class="grid gap-5 sm:grid-cols-2 xl:grid-cols-3">
    @forelse($categories as $category)
        <article class="overflow-hidden rounded-xl border border-[#E6E6EA] bg-white transition-all hover:border-maqam-gold hover:shadow-md">
            <a href="{{ route('admin.categories.edit', $category) }}" class="group block">
                <div class="relative aspect-square overflow-hidden bg-[#F1F1F3]">
                    @if($category->hasImage())
                        <img src="{{ $category->image_url }}" alt="{{ $isAr ? $category->name_ar : ($category->name_en ?: $category->name_ar) }}"
                             class="h-full w-full object-cover transition-transform group-hover:scale-105">
                    @else
                        <div class="flex h-full w-full items-center justify-center">
                            <svg class="h-16 w-16 text-maqam-muted/40" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1" d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z"/>
                            </svg>
                        </div>
                    @endif
                    <span class="absolute start-3 top-3 rounded-full px-2 py-1 text-xs font-medium {{ $category->is_active ? 'bg-emerald-100 text-emerald-700 border border-emerald-200' : 'bg-gray-100 text-gray-700 border border-gray-200' }}">
                        {{ $category->is_active ? __('admin.commerce.visible') : __('admin.commerce.hidden') }}
                    </span>
                </div>
            </a>
            <div class="p-4">
                <a href="{{ route('admin.categories.edit', $category) }}" class="block truncate font-semibold text-maqam-ink hover:text-maqam-gold-dark">{{ $isAr ? $category->name_ar : ($category->name_en ?: $category->name_ar) }}</a>
                <div class="mt-1 flex items-center gap-1 text-xs text-maqam-muted">
                    <span>{{ $isAr ? $category->name_en : $category->name_ar }}</span>
                    <span class="text-[#E6E6EA]">·</span>
                    <span dir="ltr" class="font-mono">{{ $category->slug }}</span>
                </div>
                @if($category->parent)
                    <div class="mt-2 text-xs text-maqam-muted">{{ __("admin.categories.child_of", ["name" => $isAr ? $category->parent->name_ar : ($category->parent->name_en ?: $category->parent->name_ar)]) }}</div>
                @endif
                <div class="mt-3 flex items-center justify-between gap-2">
                    <div class="text-sm font-medium text-maqam-gold-dark">
                        {{ __("admin.categories.products_count", ["count" => $category->products()->count()]) }}
                    </div>
                    <form method="POST" action="{{ route('admin.categories.toggle', $category) }}">
                        @csrf
                        <button type="submit" class="ui-btn ui-btn-ghost text-xs !py-1.5">
                            {{ $category->is_active ? __('admin.commerce.hide') : __('admin.commerce.show') }}
                        </button>
                    </form>
                </div>
            </div>
        </article>
    @empty
        <div class="ui-empty col-span-full">
            <div class="mb-4 flex h-20 w-20 items-center justify-center rounded-full bg-[#F1F1F3]">
                <svg class="h-10 w-10 text-maqam-muted/40" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1" d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z"/>
                </svg>
            </div>
            <p class="font-semibold">{{ __("admin.categories.empty") }}</p>
            <p class="ui-muted mt-2">{{ __("admin.categories.empty_hint") }}</p>
            <a href="{{ route('admin.categories.create') }}" class="ui-btn ui-btn-primary mt-6">{{ __("admin.categories.add_first") }}</a>
        </div>
    @endforelse
</div>
<div class="mt-6">{{ $categories->links() }}</div>
@endsection

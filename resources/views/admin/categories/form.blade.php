@extends('admin.layouts.app')
@section('title', $category->exists ? __('admin.categories.edit') : __('admin.commerce.add_category'))
@section('breadcrumbs')
<a href="{{ route('admin.categories.index') }}" class="hover:text-maqam-ink">{{ __('admin.nav.store_categories') }}</a>
<span class="mx-1">/</span>
<span>{{ $category->exists ? __('admin.edit') : __('admin.categories.new') }}</span>
@endsection
@section('content')
@php $isAr = app()->getLocale() === 'ar'; @endphp
<form method="POST" action="{{ $category->exists ? route('admin.categories.update', $category) : route('admin.categories.store') }}"
      enctype="multipart/form-data" class="ui-card-static max-w-xl space-y-4 p-6">
    @csrf @if($category->exists) @method('PUT') @endif
    <div>
        <label for="cat-name-ar" class="mb-1 block text-sm font-medium">{{ __('admin.categories.name_ar') }}</label>
        <input id="cat-name-ar" name="name_ar" value="{{ old('name_ar', $category->name_ar) }}" required class="ui-input" dir="rtl" @error('name_ar') aria-invalid="true" @enderror>
        @include('admin.components.field-error', ['field' => 'name_ar'])
    </div>
    <div>
        <label for="cat-name-en" class="mb-1 block text-sm font-medium">{{ __('admin.categories.name_en') }}</label>
        <input id="cat-name-en" name="name_en" value="{{ old('name_en', $category->name_en) }}" required class="ui-input" dir="ltr" @error('name_en') aria-invalid="true" @enderror>
        @include('admin.components.field-error', ['field' => 'name_en'])
    </div>
    <div>
        <label for="cat-slug" class="mb-1 block text-sm font-medium">{{ __('admin.categories.slug') }}</label>
        <input id="cat-slug" name="slug" value="{{ old('slug', $category->slug) }}" placeholder="{{ __('admin.categories.slug_placeholder') }}" class="ui-input" dir="ltr" @error('slug') aria-invalid="true" @enderror>
        @include('admin.components.field-error', ['field' => 'slug'])
    </div>
    <div>
        <label for="cat-parent" class="mb-1 block text-sm font-medium">{{ __('admin.categories.parent') }}</label>
        <select id="cat-parent" name="parent_id" class="ui-select" @error('parent_id') aria-invalid="true" @enderror>
            <option value="">{{ __('admin.categories.no_parent') }}</option>
            @foreach($parents as $parent)
                <option value="{{ $parent->id }}" @selected(old('parent_id', $category->parent_id)==$parent->id)>{{ $isAr ? $parent->name_ar : ($parent->name_en ?: $parent->name_ar) }}</option>
            @endforeach
        </select>
        @include('admin.components.field-error', ['field' => 'parent_id'])
    </div>
    <div>
        <label for="cat-image" class="mb-1 block text-sm font-medium">{{ __('admin.categories.image') }}</label>
        <input id="cat-image" type="file" name="image" accept="image/*" class="ui-input" @error('image') aria-invalid="true" @enderror>
        @include('admin.components.field-error', ['field' => 'image'])
        @if($category->hasImage())
            <div class="mt-2 flex items-center gap-3">
                <img src="{{ $category->image_url }}" alt="{{ $isAr ? $category->name_ar : ($category->name_en ?: $category->name_ar) }}" class="h-20 w-20 rounded-lg object-cover border border-[#E6E6EA]">
                <label class="flex items-center gap-2 text-sm text-red-600">
                    <input type="checkbox" name="delete_image" value="1">
                    {{ __('admin.commerce.delete_current_image') }}
                </label>
            </div>
        @endif
        <p class="ui-muted mt-2">{{ __('admin.categories.image_hint') }}</p>
    </div>
    <input type="hidden" name="is_active" value="0">
    <label class="flex items-center gap-2 text-sm">
        <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $category->is_active ?? true))>
        {{ __('admin.commerce.visible_in_store') }}
    </label>
    <div class="flex gap-3">
        <button class="ui-btn ui-btn-primary">{{ __('admin.categories.save') }}</button>
        <a href="{{ route('admin.categories.index') }}" class="ui-btn ui-btn-ghost">{{ __('admin.cancel') }}</a>
    </div>
</form>
@endsection

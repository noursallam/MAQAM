@extends('admin.layouts.app')

@section('title', __('admin.notifications.composer'))
@section('subtitle', __('admin.notifications.composer_subtitle'))

@section('content')
@php
    $isAr = app()->getLocale() === 'ar';
    $segments = [
        'all' => __('admin.notifications.all_users'),
        'customers' => __('admin.notifications.all_customers'),
        'merchants' => __('admin.notifications.all_merchants'),
        'rank' => __('admin.notifications.by_rank'),
        'inactive' => __('admin.notifications.inactive'),
        'new' => __('admin.notifications.new_users'),
        'active' => __('admin.notifications.active_users'),
        'phone' => __('admin.notifications.by_phone'),
    ];
    $currentSegment = old('segment', 'all');
@endphp
<form method="POST" action="{{ route('admin.notifications.store') }}" class="grid gap-6 lg:grid-cols-2" id="notifForm">
    @csrf
    <div class="ui-card-static space-y-4 p-6">
        <div>
            <label for="title_ar" class="mb-1 block text-sm font-medium">{{ __('admin.notifications.title_field') }} (AR)</label>
            <input name="title" id="title_ar" value="{{ old('title') }}" required class="ui-input" dir="rtl" @error('title') aria-invalid="true" @enderror
                   oninput="document.getElementById('prev_title').textContent=this.value||'—'">
            @include('admin.components.field-error', ['field' => 'title'])
        </div>
        <div>
            <label for="body_ar" class="mb-1 block text-sm font-medium">{{ __('admin.notifications.body') }} (AR)</label>
            <textarea name="body" id="body_ar" rows="4" required class="ui-textarea" dir="rtl" @error('body') aria-invalid="true" @enderror
                      oninput="document.getElementById('prev_body').textContent=this.value||'—'">{{ old('body') }}</textarea>
            @include('admin.components.field-error', ['field' => 'body'])
        </div>
        <div>
            <label for="title_en" class="mb-1 block text-sm font-medium">{{ __('admin.notifications.title_field') }} (EN)</label>
            <input name="title_en" id="title_en" value="{{ old('title_en') }}" class="ui-input" dir="ltr" @error('title_en') aria-invalid="true" @enderror>
            @include('admin.components.field-error', ['field' => 'title_en'])
        </div>
        <div>
            <label for="body_en" class="mb-1 block text-sm font-medium">{{ __('admin.notifications.body') }} (EN)</label>
            <textarea name="body_en" id="body_en" rows="3" class="ui-textarea" dir="ltr" @error('body_en') aria-invalid="true" @enderror>{{ old('body_en') }}</textarea>
            @include('admin.components.field-error', ['field' => 'body_en'])
        </div>
        <div>
            <label for="notif_type" class="mb-1 block text-sm font-medium">{{ __('admin.notifications.type') }}</label>
            <select name="type" id="notif_type" class="ui-select" @error('type') aria-invalid="true" @enderror>
                @foreach(['rank_upgrade','offer','reminder','order_update','promotion'] as $type)
                    <option value="{{ $type }}" @selected(old('type') === $type)>{{ __('admin.notifications.'.$type) }}</option>
                @endforeach
            </select>
            @include('admin.components.field-error', ['field' => 'type'])
        </div>
        <div>
            <label for="segment" class="mb-1 block text-sm font-medium">{{ __('admin.notifications.audience') }}</label>
            <select name="segment" id="segment" class="ui-select" @error('segment') aria-invalid="true" @enderror>
                @foreach($segments as $value => $label)
                    <option value="{{ $value }}" @selected($currentSegment === $value)>{{ $label }}</option>
                @endforeach
            </select>
            @include('admin.components.field-error', ['field' => 'segment'])
        </div>
        <div id="rankBox" @class(['hidden' => $currentSegment !== 'rank'])>
            <label for="rank_id" class="mb-1 block text-sm font-medium">{{ __('admin.nav.ranks') }}</label>
            <select name="rank_id" id="rank_id" class="ui-select" @error('rank_id') aria-invalid="true" @enderror>
                @foreach($ranks as $rank)
                    <option value="{{ $rank->id }}" @selected((string) old('rank_id') === (string) $rank->id)>{{ $isAr ? $rank->name_ar : ($rank->name_en ?: $rank->name_ar) }}</option>
                @endforeach
            </select>
            @include('admin.components.field-error', ['field' => 'rank_id'])
        </div>
        <div id="phoneBox" @class(['hidden' => $currentSegment !== 'phone'])>
            <label for="notif_phone" class="mb-1 block text-sm font-medium">{{ __('admin.notifications.phone') }}</label>
            <input type="tel" name="phone" id="notif_phone" value="{{ old('phone') }}" class="ui-input" dir="ltr" inputmode="tel" placeholder="010 1234 5678" @error('phone') aria-invalid="true" @enderror>
            <p class="ui-muted mt-1 text-xs">{{ __('admin.notifications.phone_hint') }}</p>
            @include('admin.components.field-error', ['field' => 'phone'])
        </div>
        <button class="ui-btn ui-btn-primary">{{ __('admin.notifications.send') }}</button>
    </div>

    <div class="ui-card-static p-6">
        <h3 class="ui-section-title mb-4">{{ __('admin.notifications.preview') }}</h3>
        <div class="mx-auto max-w-sm rounded-2xl bg-maqam-navy p-4 text-white">
            <div class="mb-3 text-center text-[10px] text-white/40">MAQAM</div>
            <div class="rounded-xl bg-white/10 p-4">
                <div id="prev_title" class="font-semibold">{{ old('title') ?: '—' }}</div>
                <div id="prev_body" class="mt-2 text-sm text-white/70">{{ old('body') ?: '—' }}</div>
            </div>
        </div>
        <p class="ui-muted mt-6">{{ __('admin.notifications.composer_subtitle') }}</p>
    </div>
</form>
@push('scripts')
<script>
    (function () {
        const form = document.getElementById('notifForm');
        const segment = document.getElementById('segment');
        const rankSelect = document.getElementById('rank_id');
        const phoneInput = document.getElementById('notif_phone');
        const confirmAll = @json(__('admin.notifications.confirm_send_all'));
        const confirmSegment = @json(__('admin.notifications.confirm_send'));

        function syncSegment() {
            document.getElementById('rankBox').classList.toggle('hidden', segment.value !== 'rank');
            document.getElementById('phoneBox').classList.toggle('hidden', segment.value !== 'phone');
            phoneInput.required = segment.value === 'phone';
        }
        segment.addEventListener('change', syncSegment);
        syncSegment();

        // Sending can't be undone: say who will receive it before it goes out
        form.addEventListener('submit', function (e) {
            let label = segment.options[segment.selectedIndex].text;
            if (segment.value === 'rank' && rankSelect && rankSelect.selectedIndex >= 0) {
                label += ' — ' + rankSelect.options[rankSelect.selectedIndex].text;
            } else if (segment.value === 'phone') {
                label += ' — ' + phoneInput.value;
            }
            const message = segment.value === 'all' ? confirmAll : confirmSegment.replace(':segment', label);
            if (!window.confirm(message)) {
                e.preventDefault();
            }
        });
    })();
</script>
@endpush
@endsection

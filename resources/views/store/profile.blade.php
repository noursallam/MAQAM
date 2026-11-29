@extends('store.layouts.app')

@section('title', __('store.profile.title'))

@section('content')
@php
    $locale = app()->getLocale();
    $avatar = mb_substr($user->full_name, 0, 2);
    $statusColors = [
        'new' => 'background:rgba(59,130,246,.15);color:#60a5fa;',
        'processing' => 'background:rgba(234,179,8,.15);color:#facc15;',
        'shipped' => 'background:rgba(168,85,247,.15);color:#c084fc;',
        'delivered' => 'background:rgba(34,197,94,.15);color:#22c55e;',
        'cancelled' => 'background:rgba(239,68,68,.15);color:#f87171;',
        'refunded' => 'background:rgba(148,163,184,.15);color:#94a3b8;',
    ];
    $statusLabels = [
        'new' => __('store.profile.status_new'),
        'processing' => __('store.profile.status_processing'),
        'shipped' => __('store.profile.status_shipped'),
        'delivered' => __('store.profile.status_delivered'),
        'cancelled' => __('store.profile.status_cancelled'),
        'refunded' => __('store.profile.status_refunded'),
    ];
    // Accounts created by phone get a generated placeholder address; do not show it as the user's email.
    $displayEmail = str_ends_with((string) $user->email, '@customer.maqam-eg.com') ? '' : $user->email;
@endphp

<section class="mq-page">
    <div class="mq-container">
        <div class="mq-breadcrumb">
            <a href="{{ route('store.home') }}">{{ __('store.common.home') }}</a>
            <span class="sep">/</span>
            <span>{{ __('store.profile.heading') }}</span>
        </div>
        <h1 class="mq-page-title">{{ __('store.profile.heading') }}</h1>
        <p class="mq-page-lead">{{ __('store.profile.lead') }}</p>

        <div class="mq-profile-layout">
            <aside class="mq-profile-side">
                <div class="mq-panel mq-profile-card">
                    <div class="mq-profile-avatar">{{ $avatar }}</div>
                    <h2>{{ $user->full_name }}</h2>
                    <p dir="ltr">{{ $user->phone_number }}</p>
                    @if ($rank)
                        <span class="mq-rank-badge">{{ $locale === 'ar' ? $rank->name_ar : $rank->name_en }}</span>
                    @endif
                    <div class="mq-profile-nav">
                        <a href="#wallet" class="is-active">{{ __('store.profile.wallet_nav') }}</a>
                        <a href="#orders">{{ __('store.profile.orders_nav') }}</a>
                        <a href="#tx">{{ __('store.profile.tx_nav') }}</a>
                        <a href="#settings">{{ __('store.profile.settings_nav') }}</a>
                        <a href="{{ route('store.loyalty') }}">{{ __('store.profile.loyalty_nav') }}</a>
                        <form action="{{ route('store.logout') }}" method="POST" style="margin-top:1rem;padding-top:.75rem;border-top:1px solid var(--mq-border);">
                            @csrf
                            <button type="submit" class="mq-btn mq-btn-ghost mq-btn-block" style="font-size:.85rem;color:#f87171;">
                                {{ __('store.auth.logout') }}
                            </button>
                        </form>
                    </div>
                </div>
            </aside>

            <div class="mq-profile-main">
                <!-- Loyalty Wallet -->
                <div class="mq-panel" id="wallet">
                    <h3 class="mq-side-title">{{ __('store.profile.wallet') }}</h3>
                    <div class="mq-wallet-grid">
                        <div class="mq-wallet-stat">
                            <span>{{ __('store.profile.balance') }}</span>
                            <strong>{{ number_format($customer?->points_balance ?? 0) }}</strong>
                        </div>
                        <div class="mq-wallet-stat">
                            <span>{{ __('store.profile.current_rank') }}</span>
                            <strong>{{ $rank ? ($locale === 'ar' ? $rank->name_ar : $rank->name_en) : __('store.profile.rank_default') }}</strong>
                        </div>
                        <div class="mq-wallet-stat">
                            <span>{{ $nextRank ? __('store.profile.to_rank', ['rank' => $locale === 'ar' ? ($nextRank->name_ar ?: $nextRank->name_en) : ($nextRank->name_en ?: $nextRank->name_ar)]) : __('store.profile.top_rank') }}</span>
                            <strong>{{ $nextRank ? number_format($pointsLeft).' '.__('store.common.points') : __('store.profile.top_rank_reached') }}</strong>
                        </div>
                    </div>
                    <div class="mq-progress">
                        <div class="mq-progress-bar" style="width:{{ $progressPercent }}%"></div>
                    </div>
                    <p class="mq-muted-note">{{ __('store.profile.wallet_hint') }}</p>
                    <a href="{{ route('store.loyalty') }}" class="mq-btn mq-btn-ghost">{{ __('store.profile.how_loyalty') }}</a>
                </div>

                <!-- Recent Orders -->
                <div class="mq-panel" id="orders">
                    <h3 class="mq-side-title">{{ __('store.profile.recent_orders') }}</h3>
                    @if ($orders->isEmpty())
                        <div style="text-align:center;padding:2rem 1rem;color:var(--mq-muted);">
                            <p style="margin:0 0 1rem;">{{ __('store.profile.no_orders') }}</p>
                            <a href="{{ route('store.shop') }}" class="mq-btn mq-btn-primary">{{ __('store.common.shop_now') }}</a>
                        </div>
                    @else
                        <div class="mq-order-list">
                            @foreach ($orders as $o)
                                <div class="mq-order-row" style="padding:.9rem 0;border-bottom:1px solid var(--mq-border);">
                                    <div>
                                        <a href="{{ route('store.order.confirmation', $o->order_number) }}" style="color:inherit;text-decoration:none;">
                                            <strong style="color:var(--mq-gold);">#{{ $o->order_number }}</strong>
                                        </a>
                                        <div style="font-size:.82rem;color:var(--mq-muted);margin-top:.2rem;">
                                            {{ $o->items->map(fn ($it) => $it->product ? ($locale === 'ar' ? ($it->product->name_ar ?: $it->product->name_en) : ($it->product->name_en ?: $it->product->name_ar)) : null)->filter()->take(2)->join(' + ') ?: __('store.profile.order_fallback') }}
                                            · {{ $o->created_at->format('Y/m/d') }}
                                        </div>
                                    </div>
                                    <em class="mq-status" style="border-radius:12px;padding:.2rem .75rem;font-size:.8rem;font-style:normal;{{ $statusColors[$o->status] ?? '' }}">
                                        {{ $statusLabels[$o->status] ?? $o->status }}
                                    </em>
                                    <span style="font-weight:700;">{{ number_format((float) $o->total_amount, 2) }} {{ __('store.common.egp') }}</span>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>

                <!-- Points Transactions -->
                <div class="mq-panel" id="tx">
                    <h3 class="mq-side-title">{{ __('store.profile.transactions') }}</h3>
                    @if ($transactions->isEmpty())
                        <p style="color:var(--mq-muted);margin:0;">{{ __('store.profile.no_transactions') }}</p>
                    @else
                        <div class="mq-tx-list">
                            @foreach ($transactions as $tx)
                                <div class="mq-tx-row">
                                    <div>
                                        <span>{{ $tx->description ?: __('store.profile.tx_default') }}</span>
                                        <div style="font-size:.78rem;color:var(--mq-muted);">{{ $tx->created_at->format('Y/m/d H:i') }}</div>
                                    </div>
                                    @if ($tx->amount > 0)
                                        <strong class="up">+{{ $tx->amount }}</strong>
                                    @else
                                        <strong class="down">{{ $tx->amount }}</strong>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>

                <!-- Account Settings -->
                <div class="mq-panel" id="settings">
                    <h3 class="mq-side-title">{{ __('store.profile.account_data') }}</h3>
                    <form class="mq-profile-form" action="{{ route('store.profile.update') }}" method="POST">
                        @csrf
                        @method('PUT')
                        <div class="mq-field">
                            <label for="profile_name">{{ __('store.profile.full_name') }}</label>
                            <input type="text" id="profile_name" name="full_name" value="{{ old('full_name', $user->full_name) }}" autocomplete="name" required @error('full_name') aria-invalid="true" aria-describedby="err_full_name" @enderror>
                            @error('full_name')
                                <span class="mq-field-error" id="err_full_name">{{ $message }}</span>
                            @enderror
                        </div>
                        <div class="mq-field">
                            <label for="profile_phone">{{ __('store.profile.phone') }}</label>
                            <input type="tel" id="profile_phone" value="{{ $user->phone_number }}" dir="ltr" disabled style="opacity:.7;cursor:not-allowed;">
                        </div>
                        <div class="mq-field">
                            <label for="profile_email">{{ __('store.profile.email') }}</label>
                            <input type="email" id="profile_email" name="email" value="{{ old('email', $displayEmail) }}" placeholder="name@email.com" autocomplete="email" dir="ltr" @error('email') aria-invalid="true" aria-describedby="err_email" @enderror>
                            @error('email')
                                <span class="mq-field-error" id="err_email">{{ $message }}</span>
                            @enderror
                        </div>
                        <div class="mq-field">
                            <label for="profile_city">{{ __('store.profile.city') }}</label>
                            <input type="text" id="profile_city" name="city" value="{{ old('city', $addresses->first()?->city) }}" autocomplete="address-level2" @error('city') aria-invalid="true" aria-describedby="err_city" @enderror>
                            @error('city')
                                <span class="mq-field-error" id="err_city">{{ $message }}</span>
                            @enderror
                        </div>
                        <div class="mq-field">
                            <label for="profile_address">{{ __('store.profile.address') }}</label>
                            <input type="text" id="profile_address" name="address" value="{{ old('address', $addresses->first()?->address_line1) }}" placeholder="{{ __('store.profile.address_ph') }}" autocomplete="street-address" @error('address') aria-invalid="true" aria-describedby="err_address" @enderror>
                            @error('address')
                                <span class="mq-field-error" id="err_address">{{ $message }}</span>
                            @enderror
                        </div>
                        <button type="submit" class="mq-btn mq-btn-primary">{{ __('store.common.save') }}</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</section>
@endsection

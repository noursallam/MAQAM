@extends('store.layouts.app')

@section('title', __('store.checkout.title'))

@section('content')
@php
    $locale = app()->getLocale();
    $pointsRate = 10; // 10 points = 1 EGP
    $pointsNeeded = (int) ceil($summary['total'] * $pointsRate);
    $userPoints = $customer?->points_balance ?? 0;
    $hasEnoughPoints = $userPoints >= $pointsNeeded && $pointsNeeded > 0;
@endphp

<section class="mq-page">
    <div class="mq-container">
        <div class="mq-breadcrumb">
            <a href="{{ route('store.home') }}">{{ __('store.common.home') }}</a>
            <span class="sep">/</span>
            <a href="{{ route('store.cart') }}">{{ __('store.nav.cart') }}</a>
            <span class="sep">/</span>
            <span>{{ __('store.checkout.heading') }}</span>
        </div>
        <h1 class="mq-page-title">{{ __('store.checkout.heading') }}</h1>
        <p class="mq-page-lead">{{ __('store.checkout.lead') }}</p>

        <div class="mq-checkout-layout">
            <form class="mq-panel" action="{{ route('store.checkout.process') }}" method="POST">
                @csrf
                <h3 class="mq-side-title">{{ __('store.checkout.shipping_data') }}</h3>

                <div class="mq-field">
                    <label for="checkout_name">{{ __('store.checkout.full_name') }} *</label>
                    <input type="text" id="checkout_name" name="full_name" autocomplete="name" value="{{ old('full_name', $user?->full_name) }}" placeholder="{{ __('store.checkout.full_name_ph') }}" required @error('full_name') aria-invalid="true" aria-describedby="err_full_name" @enderror>
                    @error('full_name')
                        <span class="mq-field-error" id="err_full_name">{{ $message }}</span>
                    @enderror
                </div>

                <div class="mq-field">
                    <label for="checkout_phone">{{ __('store.checkout.phone') }} *</label>
                    <input type="tel" id="checkout_phone" name="phone" autocomplete="tel-national" inputmode="numeric" value="{{ old('phone', $user?->phone_number) }}" placeholder="01xxxxxxxxx" dir="ltr" required @error('phone') aria-invalid="true" aria-describedby="err_phone" @enderror>
                    @error('phone')
                        <span class="mq-field-error" id="err_phone">{{ $message }}</span>
                    @enderror
                </div>

                <div class="mq-field">
                    <label for="checkout_gov">{{ __('store.checkout.governorate') }} *</label>
                    <select id="checkout_gov" name="governorate" autocomplete="address-level1" required @error('governorate') aria-invalid="true" aria-describedby="err_governorate" @enderror>
                        @php
                            $selectedGov = old('governorate', $defaultAddress?->governorate ?? 'القاهرة');
                            // The submitted value stays the Arabic name; only the label follows the locale.
                            $govs = [
                                'القاهرة' => ['القاهرة', 'Cairo'],
                                'الجيزة' => ['الجيزة', 'Giza'],
                                'الإسكندرية' => ['الإسكندرية', 'Alexandria'],
                                'القليوبية' => ['القليوبية', 'Qalyubia'],
                                'الدقهلية' => ['الدقهلية - المنصورة', 'Dakahlia'],
                                'الشرقية' => ['الشرقية - الزقازيق', 'Sharqia'],
                                'الغربية' => ['الغربية - طنطا', 'Gharbia'],
                                'المنوفية' => ['المنوفية', 'Menofia'],
                                'البحيرة' => ['البحيرة', 'Beheira'],
                                'دمياط' => ['دمياط', 'Damietta'],
                                'بورسعيد' => ['بورسعيد', 'Port Said'],
                                'الإسماعيلية' => ['الإسماعيلية', 'Ismailia'],
                                'السويس' => ['السويس', 'Suez'],
                                'كفر الشيخ' => ['كفر الشيخ', 'Kafr El Sheikh'],
                                'الفيوم' => ['الفيوم', 'Fayoum'],
                                'بني سويف' => ['بني سويف', 'Beni Suef'],
                                'المنيا' => ['المنيا', 'Minya'],
                                'أسيوط' => ['أسيوط', 'Asyut'],
                                'سوهاج' => ['سوهاج', 'Sohag'],
                                'قنا' => ['قنا', 'Qena'],
                                'الأقصر' => ['الأقصر', 'Luxor'],
                                'أسوان' => ['أسوان', 'Aswan'],
                                'البحر الأحمر' => ['البحر الأحمر - الغردقة', 'Red Sea'],
                            ];
                        @endphp
                        @foreach ($govs as $val => [$labelAr, $labelEn])
                            <option value="{{ $val }}" {{ $selectedGov === $val ? 'selected' : '' }}>{{ $locale === 'ar' ? $labelAr : $labelEn }}</option>
                        @endforeach
                    </select>
                    @error('governorate')
                        <span class="mq-field-error" id="err_governorate">{{ $message }}</span>
                    @enderror
                </div>

                <div class="mq-field">
                    <label for="checkout_city">{{ __('store.checkout.city_district') }} *</label>
                    <input type="text" id="checkout_city" name="city" autocomplete="address-level2" value="{{ old('city', $defaultAddress?->city) }}" placeholder="{{ __('store.checkout.city_ph') }}" required @error('city') aria-invalid="true" aria-describedby="err_city" @enderror>
                    @error('city')
                        <span class="mq-field-error" id="err_city">{{ $message }}</span>
                    @enderror
                </div>

                <div class="mq-field">
                    <label for="checkout_address">{{ __('store.checkout.address') }} *</label>
                    <textarea id="checkout_address" name="address" autocomplete="street-address" rows="3" placeholder="{{ __('store.checkout.address_ph') }}" required @error('address') aria-invalid="true" aria-describedby="err_address" @enderror>{{ old('address', $defaultAddress?->address_line1) }}</textarea>
                    @error('address')
                        <span class="mq-field-error" id="err_address">{{ $message }}</span>
                    @enderror
                </div>

                <div class="mq-field">
                    <label for="checkout_notes">{{ __('store.checkout.notes') }}</label>
                    <input type="text" id="checkout_notes" name="notes" value="{{ old('notes') }}" placeholder="{{ __('store.checkout.notes_ph') }}">
                </div>

                @php $selectedPayment = old('payment_method', 'kashier'); @endphp
                <h3 class="mq-side-title" style="margin-top:2rem;" id="checkout_payment_title">{{ __('store.checkout.payment') }}</h3>
                <div class="mq-filter-group" role="radiogroup" aria-labelledby="checkout_payment_title" style="display:flex;flex-direction:column;gap:.75rem;" @error('payment_method') aria-invalid="true" aria-describedby="err_payment_method" @enderror>
                    <label style="padding:.75rem 1rem;border:1px solid var(--mq-border);border-radius:8px;background:rgba(255,255,255,.03);cursor:pointer;display:flex;align-items:center;gap:.75rem;">
                        <input type="radio" name="payment_method" value="kashier" @checked($selectedPayment === 'kashier')>
                        <div>
                            <strong>{{ __('store.checkout.kashier_title') }}</strong>
                            <div style="font-size:.82rem;color:var(--mq-muted);margin-top:.15rem;">
                                {{ __('store.checkout.kashier_desc') }}
                            </div>
                        </div>
                    </label>

                    <label style="padding:.75rem 1rem;border:1px solid var(--mq-border);border-radius:8px;background:rgba(255,255,255,.03);cursor:pointer;display:flex;align-items:center;gap:.75rem;">
                        <input type="radio" name="payment_method" value="cod" @checked($selectedPayment === 'cod')>
                        <div>
                            <strong>{{ __('store.checkout.cod') }}</strong>
                            <div style="font-size:.82rem;color:var(--mq-muted);margin-top:.15rem;">
                                {{ __('store.checkout.cod_desc') }}
                            </div>
                        </div>
                    </label>

                    @auth
                        <label style="padding:.75rem 1rem;border:1px solid var(--mq-border);border-radius:8px;background:rgba(255,255,255,.03);cursor:{{ $hasEnoughPoints ? 'pointer' : 'not-allowed' }};opacity:{{ $hasEnoughPoints ? '1' : '.6' }};display:flex;align-items:center;gap:.75rem;">
                            <input type="radio" name="payment_method" value="wallet" @checked($hasEnoughPoints && $selectedPayment === 'wallet') @disabled(! $hasEnoughPoints)>
                            <div>
                                <strong>{{ __('store.checkout.wallet') }}</strong>
                                <div style="font-size:.82rem;color:var(--mq-muted);margin-top:.15rem;">
                                    {{ __('store.checkout.wallet_needed', ['needed' => number_format($pointsNeeded), 'balance' => number_format($userPoints)]) }}
                                    @if (! $hasEnoughPoints)
                                        — <span style="color:#f87171;">{{ __('store.checkout.wallet_insufficient') }}</span>
                                    @endif
                                </div>
                            </div>
                        </label>
                    @endauth
                </div>
                @error('payment_method')
                    <span class="mq-field-error" id="err_payment_method">{{ $message }}</span>
                @enderror

                <button type="submit" class="mq-btn mq-btn-primary mq-btn-block" style="margin-top:2rem;padding:.9rem 1.5rem;font-size:1.05rem;">
                    {{ __('store.checkout.confirm') }}
                </button>
            </form>

            <aside class="mq-panel">
                <h3 class="mq-side-title">{{ __('store.checkout.summary') }}</h3>

                <div style="max-height:280px;overflow-y:auto;margin-bottom:1rem;padding-bottom:.5rem;border-bottom:1px solid var(--mq-border);">
                    @foreach ($cart->items as $item)
                        @php
                            $prod = $item->product;
                            $pName = $prod ? ($locale === 'ar' ? ($prod->name_ar ?: $prod->name_en) : ($prod->name_en ?: $prod->name_ar)) : __('store.common.product_n', ['id' => $item->product_id]);
                        @endphp
                        <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:.75rem;margin-bottom:.75rem;font-size:.9rem;">
                            <div>
                                <strong>{{ $pName }}</strong>
                                @if (!empty($item->option_label))
                                    <div style="color:var(--mq-gold);font-size:.78rem;font-weight:600;">{{ $item->option_label }}</div>
                                @endif
                                <div style="color:var(--mq-muted);font-size:.82rem;">× {{ $item->quantity }} · {{ number_format($item->unit_price, 2) }} {{ __('store.common.egp') }}</div>
                            </div>
                            <div style="white-space:nowrap;font-weight:600;">
                                {{ number_format($item->unit_price * $item->quantity, 2) }} {{ __('store.common.egp') }}
                            </div>
                        </div>
                    @endforeach
                </div>

                <div class="mq-summary-row">
                    <span>{{ __('store.common.subtotal') }}</span>
                    <span>{{ number_format($summary['subtotal'], 2) }} {{ __('store.common.egp') }}</span>
                </div>

                @if ($summary['discount'] > 0)
                    <div class="mq-summary-row" style="color:#22c55e;">
                        <span>{{ __('store.cart.discount') }}</span>
                        <span>−{{ number_format($summary['discount'], 2) }} {{ __('store.common.egp') }}</span>
                    </div>
                @endif

                <div class="mq-summary-row">
                    <span>{{ __('store.common.shipping') }}</span>
                    <span>
                        @if ($summary['shipping'] <= 0)
                            <em style="color:#22c55e;font-style:normal;">{{ __('store.cart.free_shipping') }}</em>
                        @else
                            {{ number_format($summary['shipping'], 2) }} {{ __('store.common.egp') }}
                        @endif
                    </span>
                </div>

                <div class="mq-summary-row total">
                    <span>{{ __('store.common.total') }}</span>
                    <span>{{ number_format($summary['total'], 2) }} {{ __('store.common.egp') }}</span>
                </div>

                <div style="margin-top:1rem;font-size:.82rem;color:var(--mq-muted);line-height:1.5;">
                    🔒 {{ __('store.checkout.kashier_note') }}
                </div>
            </aside>
        </div>
    </div>
</section>
@endsection

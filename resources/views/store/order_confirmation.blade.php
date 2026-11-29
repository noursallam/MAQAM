@extends('store.layouts.app')

@section('title', __('store.order.confirmation_title'))

@section('content')
@php
    $locale = app()->getLocale();
    $statusColors = [
        'new' => 'background:rgba(59,130,246,.15);color:#60a5fa;border:1px solid rgba(59,130,246,.3);',
        'processing' => 'background:rgba(234,179,8,.15);color:#facc15;border:1px solid rgba(234,179,8,.3);',
        'shipped' => 'background:rgba(168,85,247,.15);color:#c084fc;border:1px solid rgba(168,85,247,.3);',
        'delivered' => 'background:rgba(34,197,94,.15);color:#22c55e;border:1px solid rgba(34,197,94,.3);',
        'cancelled' => 'background:rgba(239,68,68,.15);color:#f87171;border:1px solid rgba(239,68,68,.3);',
        'refunded' => 'background:rgba(148,163,184,.15);color:#94a3b8;border:1px solid rgba(148,163,184,.3);',
    ];
    $statusKey = 'store.order.status_' . $order->status;
    $statusLabel = \Illuminate\Support\Facades\Lang::has($statusKey) ? __($statusKey) : $order->status;

    // The header has to match what actually happened to the order.
    $isClosed = in_array($order->status, ['cancelled', 'refunded'], true);
    if ($isClosed) {
        $heroState = 'cancelled';
        $heroTitle = __($order->status === 'refunded' ? 'store.order.refunded_title' : 'store.order.cancelled_title');
    } elseif ($order->payment_method === 'kashier' && $order->payment_status === 'failed') {
        $heroState = 'cancelled';
        $heroTitle = __('store.order.payment_failed_title');
    } elseif ($order->payment_method === 'kashier' && $order->payment_status !== 'paid') {
        $heroState = 'pending';
        $heroTitle = __('store.order.pending_title');
    } else {
        $heroState = 'success';
        $heroTitle = __('store.order.thanks_title');
    }
    $heroColors = [
        'success' => ['rgba(34,197,94,.15)', 'rgba(34,197,94,.3)', '#22c55e'],
        'pending' => ['rgba(234,179,8,.15)', 'rgba(234,179,8,.3)', '#facc15'],
        'cancelled' => ['rgba(239,68,68,.15)', 'rgba(239,68,68,.3)', '#f87171'],
    ][$heroState];

    $methodKey = 'store.order.method_' . $order->payment_method;
    $methodLabel = \Illuminate\Support\Facades\Lang::has($methodKey) ? __($methodKey) : strtoupper((string) $order->payment_method);
@endphp

<section class="mq-page">
    <div class="mq-container" style="max-width:820px;">
        <div class="mq-panel" style="text-align:center;padding:3rem 1.5rem 2rem;margin-bottom:2rem;">
            <div style="width:64px;height:64px;margin:0 auto 1.25rem;border-radius:50%;background:{{ $heroColors[0] }};border:1px solid {{ $heroColors[1] }};display:flex;align-items:center;justify-content:center;" aria-hidden="true">
                <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="{{ $heroColors[2] }}" stroke-width="2.2">
                    @if ($heroState === 'success')
                        <path d="M20 6 9 17l-5-5"/>
                    @elseif ($heroState === 'pending')
                        <circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>
                    @else
                        <path d="M18 6 6 18M6 6l12 12"/>
                    @endif
                </svg>
            </div>
            <h1 style="font-size:1.8rem;margin:0 0 .5rem;">{{ $heroTitle }}</h1>
            @if ($heroState === 'pending')
                <p style="color:var(--mq-muted);margin:0 0 .75rem;">{{ __('store.order.pending_text') }}</p>
            @elseif ($heroState === 'cancelled' && ! $isClosed)
                <p style="color:var(--mq-muted);margin:0 0 .75rem;">{{ __('store.checkout.payment_declined') }}</p>
            @endif
            <p style="color:var(--mq-muted);margin:0 0 1rem;font-size:1.05rem;">
                {{ __('store.order.number') }}: <strong style="color:var(--mq-gold);letter-spacing:1px;" dir="ltr">#{{ $order->order_number }}</strong>
            </p>
            <div style="display:inline-block;padding:.4rem 1.1rem;border-radius:20px;font-size:.9rem;font-weight:600;{{ $statusColors[$order->status] ?? '' }}">
                {{ $statusLabel }}
            </div>
        </div>

        <div class="mq-panel" style="margin-bottom:2rem;">
            <h3 class="mq-side-title">{{ __('store.order.items_title') }}</h3>
            <table class="mq-table" style="margin-bottom:1.5rem;">
                <thead>
                    <tr>
                        <th>{{ __('store.cart.product') }}</th>
                        <th>{{ __('store.common.price') }}</th>
                        <th>{{ __('store.common.qty') }}</th>
                        <th style="text-align:end;">{{ __('store.common.total') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($order->items as $item)
                        @php
                            $prod = $item->product;
                            $name = $prod ? ($locale === 'ar' ? ($prod->name_ar ?: $prod->name_en) : ($prod->name_en ?: $prod->name_ar)) : __('store.common.product_n', ['id' => $item->product_id]);
                        @endphp
                        <tr>
                            <td>
                                <strong>{{ $name }}</strong>
                                @if (!empty($item->option_label))
                                    <div style="color:var(--mq-gold);font-size:.78rem;font-weight:600;margin-top:.2rem;">{{ $item->option_label }}</div>
                                @endif
                            </td>
                            <td>{{ number_format($item->unit_price, 2) }} {{ __('store.common.egp') }}</td>
                            <td>× {{ $item->quantity }}</td>
                            <td style="text-align:end;font-weight:600;">{{ number_format($item->subtotal, 2) }} {{ __('store.common.egp') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

            <div style="border-top:1px solid var(--mq-border);padding-top:1rem;">
                <div class="mq-summary-row">
                    <span>{{ __('store.common.subtotal') }}</span>
                    <span>{{ number_format($order->subtotal, 2) }} {{ __('store.common.egp') }}</span>
                </div>
                @if ($order->discount > 0)
                    <div class="mq-summary-row" style="color:#22c55e;">
                        <span>{{ __('store.cart.discount') }}</span>
                        <span>−{{ number_format($order->discount, 2) }} {{ __('store.common.egp') }}</span>
                    </div>
                @endif
                <div class="mq-summary-row">
                    <span>{{ __('store.common.shipping') }}</span>
                    <span>{{ $order->shipping_cost > 0 ? number_format($order->shipping_cost, 2) . ' ' . __('store.common.egp') : __('store.cart.free_shipping') }}</span>
                </div>
                <div class="mq-summary-row total">
                    <span>{{ __('store.common.total') }}</span>
                    <span style="color:var(--mq-gold);">{{ number_format($order->total_amount, 2) }} {{ __('store.common.egp') }}</span>
                </div>
            </div>
        </div>

        <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(280px, 1fr));gap:1.5rem;margin-bottom:2.5rem;">
            <div class="mq-panel">
                <h3 class="mq-side-title">{{ __('store.order.shipping_title') }}</h3>
                @if ($order->shippingAddress)
                    <p style="margin:0 0 .35rem;"><strong>{{ $order->shippingAddress->recipient_name }}</strong></p>
                    <p style="margin:0 0 .35rem;color:var(--mq-muted);" dir="ltr">{{ $order->shippingAddress->phone }}</p>
                    <p style="margin:0 0 .35rem;color:var(--mq-muted);">{{ $order->shippingAddress->governorate }} — {{ $order->shippingAddress->city }}</p>
                    <p style="margin:0;color:var(--mq-muted);">{{ $order->shippingAddress->address_line1 }}</p>
                @endif
            </div>

            <div class="mq-panel">
                <h3 class="mq-side-title">{{ __('store.order.payment_title') }}</h3>
                <p style="margin:0 0 .5rem;">
                    {{ __('store.order.payment_method') }}:
                    <strong>{{ $methodLabel }}</strong>
                </p>
                <p style="margin:0;">
                    {{ __('store.order.payment_status') }}:
                    @if ($order->payment_status === 'paid')
                        <span style="color:#22c55e;font-weight:700;">{{ __('store.order.pay_paid') }}</span>
                    @elseif ($order->payment_status === 'failed')
                        <span style="color:#f87171;font-weight:700;">{{ __('store.order.pay_failed') }}</span>
                    @elseif ($order->payment_status === 'refunded')
                        <span style="color:#94a3b8;font-weight:700;">{{ __('store.order.pay_refunded') }}</span>
                    @elseif ($order->payment_method === 'cod')
                        <span style="color:#facc15;font-weight:700;">{{ __('store.order.pay_on_delivery') }}</span>
                    @else
                        <span style="color:#facc15;font-weight:700;">{{ __('store.order.pay_pending') }}</span>
                    @endif
                </p>
            </div>
        </div>

        <div style="text-align:center;display:flex;gap:1rem;justify-content:center;flex-wrap:wrap;">
            @auth
                <a href="{{ route('store.profile') }}#orders" class="mq-btn mq-btn-primary">{{ __('store.order.track') }}</a>
            @endauth
            <a href="{{ route('store.shop') }}" class="mq-btn mq-btn-ghost">{{ __('store.common.continue_shopping') }}</a>
        </div>
    </div>
</section>
@endsection

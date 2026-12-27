<!DOCTYPE html>
@php
    $locale = app()->getLocale();
    $isRtl = $locale === 'ar';
@endphp
<html lang="{{ $locale }}" dir="{{ $isRtl ? 'rtl' : 'ltr' }}" data-theme="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', __('store.store_name'))</title>
    <meta name="description" content="@yield('meta_description', __('store.meta_description'))">
    <script>
        (function () {
            try {
                var saved = localStorage.getItem('maqam_store_theme');
                var theme = saved || (window.matchMedia('(prefers-color-scheme: light)').matches ? 'light' : 'dark');
                document.documentElement.setAttribute('data-theme', theme);
            } catch (e) {
                document.documentElement.setAttribute('data-theme', 'dark');
            }
        })();
    </script>
    <link rel="icon" type="image/png" href="{{ asset('identity/MAQAM-03.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:ital,opsz,wght@0,9..40,300..700;1,9..40,300..700&family=IBM+Plex+Sans+Arabic:wght@300;400;500;600;700&family=Inter:ital,opsz,wght@0,14..32,300..700;1,14..32,300..700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('store/css/app.css') . '?v=' . filemtime(public_path('store/css/app.css')) }}">
    @stack('styles')
</head>
<body class="mq-store"
      data-i18n-cart-added="{{ __('store.cart.item_added') }}"
      data-i18n-cart-failed="{{ __('store.cart.add_failed') }}"
      data-i18n-cart-error="{{ __('store.cart.add_error') }}"
      data-i18n-theme-light="{{ __('store.nav.theme_light') }}"
      data-i18n-theme-dark="{{ __('store.nav.theme_dark') }}">
    <div class="mq-announce" aria-label="{{ __('store.announce.quality') }}">
        <div class="mq-announce-track">
            @foreach ([false, true] as $duplicate)
                <div class="mq-announce-group" @if ($duplicate) aria-hidden="true" @endif>
                    <span>{{ __('store.announce.quality') }}</span>
                    <span>{{ __('store.announce.loyalty') }}</span>
                    <span>{{ __('store.announce.shipping') }}</span>
                </div>
            @endforeach
        </div>
    </div>

    <header class="mq-header">
        <div class="mq-container mq-header-row">
            <a class="mq-logo" href="{{ route('store.home') }}" aria-label="{{ __('store.brand') }}">
                <img src="{{ asset('identity/MAQAM-logo-header.png') }}" alt="MAQAM">
            </a>

            <nav class="mq-nav" id="mqNav" aria-label="{{ __('store.nav.main') }}">
                <a href="{{ route('store.home') }}" class="{{ request()->routeIs('store.home') ? 'is-active' : '' }}">{{ __('store.nav.home') }}</a>
                <a href="{{ route('store.shop') }}" class="{{ request()->routeIs('store.shop*') || request()->routeIs('store.product') ? 'is-active' : '' }}">{{ __('store.nav.shop') }}</a>
                <a href="{{ route('store.loyalty') }}" class="{{ request()->routeIs('store.loyalty') ? 'is-active' : '' }}">{{ __('store.nav.loyalty') }}</a>
                <a href="{{ route('store.about') }}" class="{{ request()->routeIs('store.about') ? 'is-active' : '' }}">{{ __('store.nav.about') }}</a>
                <a href="{{ route('store.faq') }}" class="{{ request()->routeIs('store.faq') ? 'is-active' : '' }}">{{ __('store.nav.faq') }}</a>
                <a href="{{ url('/links') }}" class="{{ request()->is('links') ? 'is-active' : '' }}">روابطنا</a>
                <a href="{{ route('store.contact') }}" class="{{ request()->routeIs('store.contact') ? 'is-active' : '' }}">{{ __('store.nav.contact') }}</a>
                <div class="mq-nav-mobile-tools">
                    <form method="POST" action="{{ route('store.locale') }}" class="mq-lang-switch mq-lang-switch-compact">
                        @csrf
                        @if ($locale === 'ar')
                            <button type="submit" name="locale" value="en" aria-label="English">EN</button>
                        @else
                            <button type="submit" name="locale" value="ar" aria-label="العربية">ع</button>
                        @endif
                    </form>
                    <button type="button" class="mq-icon-btn mq-theme-toggle" data-mq-theme-toggle aria-label="{{ __('store.nav.theme') }}">
                        <svg class="icon-sun" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg>
                        <svg class="icon-moon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 14.5A8.5 8.5 0 1 1 9.5 3 7 7 0 0 0 21 14.5z"/></svg>
                    </button>
                </div>
            </nav>

            <div class="mq-header-actions">
                <form method="POST" action="{{ route('store.locale') }}" class="mq-lang-switch mq-lang-switch-compact">
                    @csrf
                    @if ($locale === 'ar')
                        <button type="submit" name="locale" value="en" aria-label="English">EN</button>
                    @else
                        <button type="submit" name="locale" value="ar" aria-label="العربية">ع</button>
                    @endif
                </form>
                <button type="button" class="mq-icon-btn mq-theme-toggle" data-mq-theme-toggle aria-label="{{ __('store.nav.theme') }}">
                    <svg class="icon-sun" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg>
                    <svg class="icon-moon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 14.5A8.5 8.5 0 1 1 9.5 3 7 7 0 0 0 21 14.5z"/></svg>
                </button>
                <button type="button" class="mq-icon-btn" data-mq-search-open aria-label="{{ __('store.nav.search') }}" aria-haspopup="dialog">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
                </button>
                <a href="{{ route('store.cart') }}" class="mq-icon-btn mq-cart-wrap" aria-label="{{ __('store.nav.cart') }}">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 6h15l-1.5 9h-12z"/><path d="M6 6 5 3H2"/><circle cx="9" cy="20" r="1"/><circle cx="18" cy="20" r="1"/></svg>
                    <span class="mq-badge" id="mqCartBadge">{{ $cartCount ?? 0 }}</span>
                </a>
                @auth
                    <a href="{{ route('store.profile') }}" class="mq-icon-btn mq-account-btn is-logged" aria-label="{{ __('store.nav.account') }}" title="{{ auth()->user()->full_name }}">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21a8 8 0 0 0-16 0"/><circle cx="12" cy="8" r="4"/></svg>
                    </a>
                @else
                    <a href="{{ route('store.login') }}" class="mq-icon-btn mq-account-btn" aria-label="{{ __('store.footer.login') }}" title="{{ __('store.footer.login') }}">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21a8 8 0 0 0-16 0"/><circle cx="12" cy="8" r="4"/></svg>
                    </a>
                @endauth
                <button type="button" class="mq-icon-btn mq-menu-toggle" id="mqMenuToggle" aria-label="{{ __('store.nav.menu') }}" aria-expanded="false">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 6h16M4 12h16M4 18h16"/></svg>
                </button>
            </div>
        </div>
    </header>

    <main>
        @if (session('success'))
            <div class="mq-container" style="margin-top:1rem;">
                <div class="mq-alert mq-alert-success" role="alert" style="background:rgba(34,197,94,.15);border:1px solid rgba(34,197,94,.3);color:#22c55e;padding:.75rem 1rem;border-radius:8px;font-size:.92rem;">
                    {{ session('success') }}
                </div>
            </div>
        @endif
        @if (session('info'))
            <div class="mq-container" style="margin-top:1rem;">
                <div class="mq-alert mq-alert-info" role="alert" style="background:rgba(59,130,246,.15);border:1px solid rgba(59,130,246,.3);color:#60a5fa;padding:.75rem 1rem;border-radius:8px;font-size:.92rem;">
                    {{ session('info') }}
                </div>
            </div>
        @endif
        @if ($errors->any())
            <div class="mq-container" style="margin-top:1rem;">
                <div class="mq-alert mq-alert-danger" role="alert" style="background:rgba(239,68,68,.15);border:1px solid rgba(239,68,68,.3);color:#f87171;padding:.75rem 1rem;border-radius:8px;font-size:.92rem;">
                    <ul style="margin:0;padding-inline-start:1.2rem;">
                        @foreach ($errors->all() as $err)
                            <li>{{ $err }}</li>
                        @endforeach
                    </ul>
                </div>
            </div>
        @endif
        @yield('content')
    </main>

    <footer class="mq-footer" style="--mq-footer-image: url('{{ asset('identity/3.png') }}')">
        <div class="mq-footer-bg" aria-hidden="true"></div>
        <div class="mq-container mq-footer-inner">
            <div class="mq-footer-grid">
                <div class="mq-footer-brand">
                    <a class="mq-logo" href="{{ route('store.home') }}">
                        <img src="{{ asset('identity/MAQAM-logo-header.png') }}" alt="MAQAM">
                    </a>
                    <p>{{ __('store.footer.tagline') }}</p>
                </div>
                <div class="mq-footer-col">
                    <h3>{{ __('store.footer.store') }}</h3>
                    <ul>
                        <li><a href="{{ route('store.shop') }}">{{ __('store.footer.all_products') }}</a></li>
                        <li><a href="{{ route('store.loyalty') }}">{{ __('store.footer.loyalty') }}</a></li>
                        <li><a href="{{ route('store.faq') }}">{{ __('store.footer.faq') }}</a></li>
                        <li><a href="{{ route('store.about') }}">{{ __('store.footer.about') }}</a></li>
                    </ul>
                </div>
                <div class="mq-footer-col">
                    <h3>{{ __('store.footer.account') }}</h3>
                    <ul>
                        <li><a href="{{ route('store.profile') }}">{{ __('store.footer.profile') }}</a></li>
                        <li><a href="{{ route('store.login') }}">{{ __('store.footer.login') }}</a></li>
                        <li><a href="{{ route('store.cart') }}">{{ __('store.footer.cart') }}</a></li>
                        <li><a href="{{ route('store.checkout') }}">{{ __('store.footer.checkout') }}</a></li>
                    </ul>
                </div>
                <div class="mq-footer-col">
                    <h3>{{ __('store.footer.policies') }}</h3>
                    <ul>
                        <li><a href="{{ route('store.privacy') }}">{{ __('store.footer.privacy') }}</a></li>
                        <li><a href="{{ route('store.terms') }}">{{ __('store.footer.terms') }}</a></li>
                        <li><a href="{{ route('store.shipping') }}">{{ __('store.footer.shipping') }}</a></li>
                        <li><a href="{{ route('store.returns') }}">{{ __('store.footer.returns') }}</a></li>
                    </ul>
                </div>
            </div>
            <div class="mq-footer-bottom">
                <span>© {{ date('Y') }} {{ __('store.brand') }}. {{ __('store.footer.rights') }}</span>
                <span><a href="{{ route('store.contact') }}">{{ __('store.footer.contact_us') }}</a></span>
            </div>
        </div>
    </footer>

    <div class="mq-float" aria-label="{{ __('store.nav.quick_contact') }}">
@if(!empty($storeSettings['facebook']))
        <a class="mq-float-facebook"
           href="{{ $storeSettings['facebook'] }}"
           target="_blank"
           rel="noopener noreferrer"
           aria-label="Facebook">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                <path d="M13.5 21v-8h2.7l.4-3.1h-3.1V8c0-.9.3-1.5 1.6-1.5h1.7V3.7c-.3 0-1.4-.1-2.6-.1-2.6 0-4.3 1.6-4.3 4.5v1.8H7v3.1h2.9v8h3.6z"/>
            </svg>
        </a>
@endif
        <a class="mq-float-call" href="tel:{{ $storeSettings['phone'] ?? '01001234567' }}" aria-label="{{ __('store.nav.call') }}">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor"><path d="M6.6 10.8c1.4 2.8 3.8 5.1 6.6 6.6l2.2-2.2c.3-.3.7-.4 1.1-.3 1.2.4 2.5.6 3.8.6.6 0 1 .4 1 1V20c0 .6-.4 1-1 1C10.6 21 3 13.4 3 4c0-.6.4-1 1-1h3.5c.6 0 1 .4 1 1 0 1.3.2 2.6.6 3.8.1.4 0 .8-.3 1.1L6.6 10.8z"/></svg>
        </a>
        <a class="mq-float-wa" href="https://wa.me/{{ $storeSettings['whatsapp'] ?? '201001234567' }}" target="_blank" rel="noopener" aria-label="{{ __('store.nav.whatsapp') }}">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="currentColor"><path d="M12.04 2C6.58 2 2.15 6.4 2.15 11.84c0 1.96.52 3.8 1.44 5.4L2 22l4.92-1.55a9.86 9.86 0 0 0 5.12 1.4h.01c5.46 0 9.89-4.4 9.89-9.84S17.5 2 12.04 2zm5.74 14.1c-.24.68-1.4 1.24-1.93 1.32-.5.07-1.12.1-1.81-.11-.42-.13-.95-.31-1.64-.61-2.88-1.25-4.76-4.15-4.9-4.34-.14-.2-1.16-1.54-1.16-2.94s.73-2.08 1-2.51c.24-.4.54-.5.72-.5h.52c.17 0 .4-.06.62.47.24.58.8 2 .87 2.14.07.14.12.3.02.48-.1.2-.15.3-.3.47-.14.16-.3.36-.43.48-.14.14-.29.29-.12.56.17.28.74 1.22 1.6 1.98 1.1.97 2.02 1.27 2.3 1.41.29.14.45.12.62-.07.17-.2.72-.84.91-1.13.2-.28.39-.24.65-.14.27.1 1.7.8 2 .95.29.14.48.22.55.34.07.13.07.74-.17 1.42z"/></svg>
        </a>
    </div>

    <div class="mq-search-modal" id="mqSearchModal" hidden>
        <div class="mq-search-backdrop" data-mq-search-close></div>
        <div class="mq-search-dialog" role="dialog" aria-modal="true" aria-labelledby="mqSearchTitle">
            <div class="mq-search-dialog-head">
                <h2 id="mqSearchTitle">{{ __('store.search.title') }}</h2>
                <button type="button" class="mq-icon-btn" data-mq-search-close aria-label="{{ __('store.search.close') }}">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 6 6 18M6 6l12 12"/></svg>
                </button>
            </div>
            <form class="mq-search-form" action="{{ route('store.shop') }}" method="get" role="search">
                <div class="mq-search-field">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
                    <input
                        id="mqSearchInput"
                        type="search"
                        name="q"
                        value="{{ request('q') }}"
                        placeholder="{{ __('store.search.placeholder') }}"
                        autocomplete="off"
                        aria-label="{{ __('store.search.label') }}"
                    >
                    <button type="submit" class="mq-btn mq-btn-primary">{{ __('store.search.button') }}</button>
                </div>
            </form>
            <div class="mq-search-suggestions">
                <span>{{ __('store.search.suggestions') }}</span>
                <div class="mq-search-chips">
                    <a href="{{ route('store.shop', ['q' => __('store.categories.sockets')]) }}">{{ __('store.categories.sockets') }}</a>
                    <a href="{{ route('store.shop', ['q' => __('store.categories.switches')]) }}">{{ __('store.categories.switches') }}</a>
                    <a href="{{ route('store.shop', ['q' => __('store.categories.cables')]) }}">{{ __('store.categories.cables') }}</a>
                    <a href="{{ route('store.shop', ['q' => __('store.categories.lighting')]) }}">{{ __('store.categories.lighting') }}</a>
                </div>
            </div>
        </div>
    </div>

    @include('store.partials.chat-widget')
    @auth
        @include('store.partials.permission-prompt')
    @endauth

    <script src="{{ asset('store/js/app.js') }}"></script>
    @stack('scripts')
</body>
</html>

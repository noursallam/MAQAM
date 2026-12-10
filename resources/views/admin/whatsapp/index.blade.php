@extends('admin.layouts.app')

@section('title', __('admin.whatsapp.title'))
@section('subtitle', __('admin.whatsapp.subtitle'))

@section('content')
@if(! $configured)
    <div class="ui-empty">
        <p class="ui-muted">{{ __($dashboardUrl ? 'admin.whatsapp.not_configured_wazinder' : 'admin.whatsapp.not_configured') }}</p>
    </div>
@else
<div class="grid gap-6 xl:grid-cols-3" x-data="whatsappLink()" x-init="refresh(); watch()" @visibilitychange.document="watch()">
    <div class="ui-card-static p-6 xl:col-span-2">
        <div class="flex items-start justify-between gap-4">
            <div>
                <h2 class="ui-section-title" x-text="loading ? @js(__('admin.whatsapp.checking')) : labels[state]"></h2>
                <p class="ui-muted mt-1" x-show="!loading" x-text="hints[state]"></p>
            </div>
            <span class="ui-badge" x-show="!loading" :class="state === 'connected' ? 'ui-badge-ok' : 'ui-badge-warn'" x-text="labels[state]"></span>
        </div>

        <p class="mt-4 rounded-xl border border-red-200 bg-red-50 p-3 text-sm text-red-700" x-show="error" x-text="error" x-cloak></p>

        {{-- What the WhatsApp service reports, so a dropped link can be traced --}}
        <dl class="mt-4 grid gap-x-6 gap-y-1 text-xs ui-muted sm:grid-cols-2" x-show="!loading && state !== 'connected'" x-cloak>
            <div x-show="lastDisconnect"><dt class="inline font-medium">{{ __('admin.whatsapp.last_disconnect') }}:</dt> <dd class="inline" dir="ltr" x-text="lastDisconnect"></dd></div>
            <div><dt class="inline font-medium">{{ __('admin.whatsapp.raw_status') }}:</dt> <dd class="inline" dir="ltr" x-text="rawStatus || '—'"></dd></div>
            <div x-show="checkedAt"><dt class="inline font-medium">{{ __('admin.whatsapp.checked_at') }}:</dt> <dd class="inline" dir="ltr" x-text="checkedAt"></dd></div>
        </dl>

        <div class="mt-6" x-show="state === 'connected' || (state === 'reconnecting' && phone)" x-cloak>
            <div class="rounded-xl border border-[#E6E6EA] bg-[#F4F4F5] p-4 text-sm">
                <div class="font-medium" x-text="name || '—'"></div>
                <div class="ui-muted" dir="ltr" x-text="phone ? '+' + phone : ''"></div>
            </div>
            @unless($dashboardUrl)
            <button type="button" class="ui-btn ui-btn-dark !bg-red-600 !border-red-600 mt-4" x-show="state === 'connected'" @click="disconnect()" :disabled="busy">{{ __('admin.whatsapp.disconnect') }}</button>
            @endunless
        </div>

        @if($dashboardUrl)
        <div class="mt-6 text-center">
            <a href="{{ $dashboardUrl }}" target="_blank" rel="noopener" class="ui-btn ui-btn-primary">{{ __('admin.whatsapp.open_dashboard') }}</a>
        </div>
        @else
        <div class="mt-6" x-show="!loading && state !== 'connected'" x-cloak>
            <div class="flex flex-col items-center gap-3" x-show="qr">
                <img :src="qr" alt="QR" class="h-72 w-72 rounded-xl border border-[#E6E6EA] bg-white p-2">
                <p class="ui-muted">{{ __('admin.whatsapp.waiting_scan') }}</p>
            </div>
            <div class="mt-4 flex flex-wrap justify-center gap-2">
                <button type="button" class="ui-btn ui-btn-primary" @click="connect()" :disabled="busy"
                        x-text="busy ? @js(__('admin.whatsapp.generating')) : (qr ? @js(__('admin.whatsapp.refresh_qr')) : (state === 'reconnecting' ? @js(__('admin.whatsapp.link_again')) : @js(__('admin.whatsapp.generate_qr'))))"></button>
                <button type="button" class="ui-btn ui-btn-ghost text-red-700" @click="reset()" :disabled="busy">{{ __('admin.whatsapp.reset') }}</button>
            </div>
            <p class="ui-muted mt-3 text-center">{{ __('admin.whatsapp.reset_hint') }}</p>
        </div>
        @endif
    </div>

    <div class="ui-card-static p-6 xl:col-span-1">
        <h2 class="mb-4 ui-section-title">{{ __('admin.whatsapp.steps_title') }}</h2>
        <ol class="list-decimal space-y-2 ps-5 text-sm">
            <li>{{ __('admin.whatsapp.step_1') }}</li>
            <li>{{ __('admin.whatsapp.step_2') }}</li>
            <li>{{ __($dashboardUrl ? 'admin.whatsapp.step_3_wazinder' : 'admin.whatsapp.step_3') }}</li>
        </ol>
    </div>
</div>
@endif
@endsection

@push('scripts')
<script>
function whatsappLink() {
    return {
        loading: true,
        busy: false,
        state: 'disconnected',
        rawStatus: '',
        lastDisconnect: null,
        checkedAt: '',
        phone: null,
        name: null,
        qr: null,
        error: '',
        timer: null,
        labels: {
            connected: @js(__('admin.whatsapp.connected')),
            reconnecting: @js(__('admin.whatsapp.reconnecting')),
            not_loaded: @js(__('admin.whatsapp.not_loaded')),
            disconnected: @js(__('admin.whatsapp.disconnected')),
        },
        hints: {
            connected: @js(__('admin.whatsapp.connected_hint')),
            reconnecting: @js(__('admin.whatsapp.reconnecting_hint')),
            not_loaded: @js(__('admin.whatsapp.not_loaded_hint')),
            disconnected: @js(__($dashboardUrl ? 'admin.whatsapp.external_hint' : 'admin.whatsapp.disconnected_hint')),
        },

        async call(url, method = 'GET', body = null) {
            const res = await fetch(url, {
                method,
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                },
                body: body ? JSON.stringify(body) : null,
            });
            const data = await res.json().catch(() => ({}));
            if (!res.ok || !data.ok) {
                const err = new Error(data.message || @js(__('admin.whatsapp.error')));
                err.data = data;
                throw err;
            }
            return data;
        },

        async refresh() {
            try {
                const s = await this.call(@js(route('admin.whatsapp.status')));
                this.state = this.labels[s.state] ? s.state : (s.connected ? 'connected' : 'disconnected');
                this.rawStatus = s.status;
                this.lastDisconnect = s.last_disconnect;
                this.phone = s.phone;
                this.name = s.name;
                this.checkedAt = new Date().toLocaleTimeString();
                if (this.state === 'connected') {
                    this.qr = null;
                }
                this.error = '';
            } catch (e) {
                this.error = e.message;
            } finally {
                this.loading = false;
                this.watch();
            }
        },

        async connect(force = false) {
            this.busy = true;
            this.error = '';
            try {
                const r = await this.call(@js(route('admin.whatsapp.connect')), 'POST', force ? { force: true } : null);
                this.qr = r.qr;
                this.watch();
            } catch (e) {
                if (e.data && e.data.needs_confirm) {
                    this.busy = false;
                    if (confirm(e.message)) return this.connect(true);
                } else if (e.data && e.data.state === 'connected') {
                    await this.refresh();
                } else {
                    this.error = e.message;
                }
            } finally {
                this.busy = false;
            }
        },

        async reset() {
            if (!confirm(@js(__('admin.whatsapp.reset_confirm')))) return;
            this.busy = true;
            this.error = '';
            try {
                const r = await this.call(@js(route('admin.whatsapp.reset')), 'POST');
                this.qr = r.qr;
                this.watch();
            } catch (e) {
                this.error = e.message;
            } finally {
                this.busy = false;
            }
        },

        async disconnect() {
            if (!confirm(@js(__('admin.whatsapp.disconnect_confirm')))) return;
            this.busy = true;
            this.error = '';
            try {
                await this.call(@js(route('admin.whatsapp.disconnect')), 'DELETE');
                this.state = 'disconnected';
                this.phone = this.name = null;
            } catch (e) {
                this.error = e.message;
            } finally {
                this.busy = false;
            }
        },

        // Keeps checking while the page is open, so a drop or a recovery shows up
        // without a reload: fast while a QR waits to be scanned, slow otherwise.
        watch() {
            clearTimeout(this.timer);
            if (document.hidden) return;
            const wait = this.qr && this.state !== 'connected' ? 3000 : 15000;
            this.timer = setTimeout(() => this.refresh(), wait);
        },
    };
}
</script>
@endpush

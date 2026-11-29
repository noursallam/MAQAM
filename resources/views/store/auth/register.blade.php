@extends('store.layouts.app')

@section('title', __('store.auth.register_title'))

@section('content')
<section class="mq-page">
    <div class="mq-container">
        <div class="mq-auth">
            <h1 class="mq-page-title" style="text-align:center">{{ __('store.auth.register_heading') }}</h1>
            <p class="mq-page-lead" style="text-align:center">{{ __('store.auth.register_lead') }}</p>
            <form class="mq-panel" action="{{ route('store.register.submit') }}" method="POST">
                @csrf
                <div class="mq-field">
                    <label for="reg_name">{{ __('store.auth.full_name') }} *</label>
                    <input type="text" id="reg_name" name="full_name" value="{{ old('full_name') }}" placeholder="{{ __('store.auth.name_ph') }}" autocomplete="name" required autofocus @error('full_name') aria-invalid="true" aria-describedby="err_full_name" @enderror>
                    @error('full_name')
                        <span class="mq-field-error" id="err_full_name">{{ $message }}</span>
                    @enderror
                </div>
                <div class="mq-field">
                    <label for="reg_phone">{{ __('store.auth.phone') }} *</label>
                    <input type="tel" id="reg_phone" name="phone" value="{{ old('phone') }}" placeholder="01xxxxxxxxx" dir="ltr" inputmode="numeric" autocomplete="tel-national" required @error('phone') aria-invalid="true" aria-describedby="err_phone" @enderror>
                    @error('phone')
                        <span class="mq-field-error" id="err_phone">{{ $message }}</span>
                    @enderror
                </div>
                <div class="mq-field">
                    <label for="reg_email">{{ __('store.auth.email') }}</label>
                    <input type="email" id="reg_email" name="email" value="{{ old('email') }}" placeholder="name@email.com" dir="ltr" autocomplete="email" @error('email') aria-invalid="true" aria-describedby="err_email" @enderror>
                    @error('email')
                        <span class="mq-field-error" id="err_email">{{ $message }}</span>
                    @enderror
                </div>
                <div class="mq-field">
                    <label for="reg_password">{{ __('store.auth.password') }} *</label>
                    <input type="password" id="reg_password" name="password" placeholder="••••••••" autocomplete="new-password" minlength="6" required aria-describedby="reg_password_hint" @error('password') aria-invalid="true" aria-errormessage="err_password" @enderror>
                    <small class="mq-field-hint" id="reg_password_hint">{{ __('store.auth.password_hint') }}</small>
                    @error('password')
                        <span class="mq-field-error" id="err_password">{{ $message }}</span>
                    @enderror
                </div>
                <button type="submit" class="mq-btn mq-btn-primary mq-btn-block">{{ __('store.auth.create') }}</button>
                <div class="mq-auth-alt">
                    {{ __('store.auth.have_account') }} <a href="{{ route('store.login') }}">{{ __('store.auth.login_heading') }}</a>
                </div>
            </form>
        </div>
    </div>
</section>
@endsection

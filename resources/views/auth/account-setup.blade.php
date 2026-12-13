@extends('layouts.app')
@section('title', 'Activate your account')
@section('auth-layout', 'true')

@section('content')
<div class="auth-container auth-container--login">
    @include('auth.brand-panel')
    <main class="main-panel">
        <section class="form-wrapper" aria-labelledby="setup-title">
            <div class="form-header">
                <div class="campus-pill">USTP PORTAL</div>
                <h1 class="form-title" id="setup-title">Activate your CompliTrack account</h1>
                <p class="form-subtitle">Create a password to finish setting up your account and open your dashboard.</p>
            </div>

            @if ($errors->any())
                <div x-page-notice class="status-toast" role="alert">{{ $errors->first() }}</div>
            @endif

            <form method="POST" action="{{ route('account.setup.password') }}" class="auth-form">
                @csrf
                <div class="form-group">
                    <label class="form-label" for="password">New password</label>
                    <input class="form-input" id="password" name="password" type="password" autocomplete="new-password" minlength="12" required autofocus aria-describedby="password-hint">
                    <p class="form-instructions" id="password-hint">Use at least 12 characters.</p>
                </div>
                <div class="form-group">
                    <label class="form-label" for="password_confirmation">Confirm new password</label>
                    <input class="form-input" id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" minlength="12" required>
                </div>
                <button class="btn btn-primary" type="submit">
                    <span>Activate account and continue</span>
                    <span class="btn-arrow" aria-hidden="true">&rarr;</span>
                </button>
            </form>
        </section>
    </main>
</div>
@endsection

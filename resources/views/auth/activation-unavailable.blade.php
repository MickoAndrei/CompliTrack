@extends('layouts.app')
@section('title', 'Account activation')
@section('auth-layout', 'true')

@section('content')
<div class="auth-container auth-container--login">
    @include('auth.brand-panel')
    <main class="main-panel">
        <section class="form-wrapper" aria-labelledby="activation-title">
            <div class="form-header">
                <div class="campus-pill">USTP PORTAL</div>
                <h1 class="form-title" id="activation-title">Activation link unavailable</h1>
                <p class="form-instructions">Your invitation may be incomplete, expired, or already used. If you still need to set up your account, contact your administrator for a new activation link.</p>
            </div>
            @if (! auth()->user()?->passwordChangeRequired)
                <a class="back-link-btn" href="{{ route('login') }}"><span class="back-arrow" aria-hidden="true">&larr;</span> Go to sign in</a>
            @endif
        </section>
    </main>
</div>
@endsection

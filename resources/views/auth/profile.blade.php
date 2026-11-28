@extends('layouts.app')
@section('title', 'My Profile')
@section('heading', 'My Profile')
@section('subtitle', 'Account details & security')
@push('styles')
    <link rel="stylesheet" href="{{ asset('css/profile.css') }}?v={{ filemtime(public_path('css/profile.css')) }}">
@endpush
@section('content')
@php
    $profileUser = auth()->user();
    $roleNames = ['Super Admin', 'Admin', 'Auditor', 'Auditee'];
    $profileInitials = collect(explode(' ', $profileUser->fullName ?? 'U'))->filter()->take(2)->map(fn ($part) => mb_substr($part, 0, 1))->implode('');
    $avatarUrl = $profileUser->avatarUrl();
@endphp
<section class="super-admin-profile-page" x-data="profilePage({ avatarUrl: @js($avatarUrl) })">
    <div x-page-notice="error ? 'error' : 'success'" x-cloak x-show="error || message" x-transition class="profile-feedback" :class="error ? 'is-error' : 'is-success'" :role="error ? 'alert' : 'status'" aria-live="polite">
        <span x-text="error || message"></span>
        <button type="button" @click="error = null; message = null" aria-label="Dismiss message"><i data-lucide="x" aria-hidden="true"></i></button>
    </div>

    @if (session('status'))
        <div x-page-notice class="profile-feedback is-success" role="status">{{ session('status') }}</div>
    @endif
    @if ($profileUser->passwordChangeRequired)
        <div x-page-notice class="profile-feedback is-error" role="alert">Your administrator issued a temporary password. Change it below before continuing to use CompliTrack.</div>
    @endif

    <article class="super-admin-profile-card">
        <header class="super-admin-profile-identity">
            <div class="super-admin-profile-avatar">
                <button type="button" class="profile-photo-open" @click="openPhotoPreview()" :disabled="!avatarUrl" aria-label="View full-size profile picture" aria-haspopup="dialog">
                <img x-show="avatarUrl" :src="avatarUrl" alt="Profile photo" class="profile-photo" data-user-avatar>
                <span x-show="!avatarUrl" class="super-admin-profile-crest" data-user-avatar-fallback aria-hidden="true">
                    <span>USTP</span>
                </span>
                </button>
                <input x-ref="avatarInput" type="file" accept="image/jpeg,image/png,image/webp" class="sr-only" @change="uploadAvatar($event)">
                <button type="button" class="super-admin-profile-camera" @click="$refs.avatarInput.click()" :disabled="uploading" aria-label="Upload or update profile picture">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14.5 4h-5L7.7 6H5a2 2 0 0 0-2 2v10a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V8a2 2 0 0 0-2-2h-2.7z"/><circle cx="12" cy="13" r="3"/></svg>
                </button>
            </div>
            <h2>{{ $profileUser->fullName }}</h2>
            <div class="profile-role-details">
                <x-role-badge :role-id="$profileUser->roleId" class="super-admin-profile-role" :data-profile-role="(int) $profileUser->roleId" />
                <x-organizational-responsibility :user="$profileUser" />
            </div>
            <p class="super-admin-profile-avatar-hint" x-text="uploading ? 'Uploading photo…' : (avatarUrl ? 'Select your photo to enlarge it, or the camera to update it' : 'Select the camera to add a profile photo')"></p>
        </header>

        <form method="POST" action="{{ route('profile.update') }}" class="super-admin-profile-form">
            @csrf
            @method('PATCH')
            <label class="super-admin-profile-field">
                <span>Full Name</span>
                <input type="text" name="fullName" value="{{ old('fullName', $profileUser->fullName) }}" autocomplete="name" maxlength="255" required>
                @error('fullName')<small class="profile-field-error">{{ $message }}</small>@enderror
            </label>
            <label class="super-admin-profile-field">
                <span>Email Address</span>
                <input type="email" value="{{ $profileUser->email }}" readonly aria-readonly="true">
            </label>
            <label class="super-admin-profile-field">
                <span>Role</span>
                <input type="text" value="{{ $roleNames[(int) $profileUser->roleId] ?? 'Unknown' }}" data-profile-role="{{ (int) $profileUser->roleId }}" readonly aria-readonly="true">
            </label>
            <button type="submit" class="super-admin-profile-save">Save Profile</button>
            @if ($errors->has('fullName'))
                <p class="profile-form-error" role="alert">Your profile details could not be saved.</p>
            @endif
        </form>

        <form method="POST" action="{{ route('profile.password.update') }}" class="super-admin-password-form" x-data="{ currentVisible: false, newVisible: false, confirmVisible: false, password: '', confirmation: '', submitting: false }" @submit="submitting = true">
            @csrf
            @method('PATCH')
            <h3>Change Password</h3>
            <p class="password-requirements">Use at least 12 characters. A long, unique passphrase is recommended.</p>
            <p class="password-requirements">Last changed: {{ $profileUser->passwordChangedAt?->format('M j, Y') ?? 'Not recorded' }}</p>
            <label class="super-admin-profile-field">
                <span>Current Password</span>
                <span class="profile-password-input"><input :type="currentVisible ? 'text' : 'password'" type="password" name="current_password" autocomplete="current-password" required><button type="button" @click="currentVisible = !currentVisible" :class="{ 'password-visible': currentVisible }" :aria-label="currentVisible ? 'Hide current password' : 'Show current password'" :aria-pressed="currentVisible.toString()"><i data-lucide="eye" class="password-show-icon" aria-hidden="true"></i><i data-lucide="eye-off" class="password-hide-icon" aria-hidden="true"></i></button></span>
                @error('current_password')<small class="profile-field-error">{{ $message }}</small>@enderror
            </label>
            <label class="super-admin-profile-field">
                <span>New Password</span>
                <span class="profile-password-input"><input :type="newVisible ? 'text' : 'password'" type="password" name="password" autocomplete="new-password" minlength="12" x-model="password" required><button type="button" @click="newVisible = !newVisible" :class="{ 'password-visible': newVisible }" :aria-label="newVisible ? 'Hide new password' : 'Show new password'" :aria-pressed="newVisible.toString()"><i data-lucide="eye" class="password-show-icon" aria-hidden="true"></i><i data-lucide="eye-off" class="password-hide-icon" aria-hidden="true"></i></button></span>
                <small class="password-requirements" x-show="password" x-text="password.length < 12 ? 'Use at least 12 characters.' : 'Length requirement met.'" aria-live="polite"></small>
                @error('password')<small class="profile-field-error">{{ $message }}</small>@enderror
            </label>
            <label class="super-admin-profile-field">
                <span>Confirm New Password</span>
                <span class="profile-password-input"><input :type="confirmVisible ? 'text' : 'password'" type="password" name="password_confirmation" autocomplete="new-password" minlength="12" x-model="confirmation" required><button type="button" @click="confirmVisible = !confirmVisible" :class="{ 'password-visible': confirmVisible }" :aria-label="confirmVisible ? 'Hide password confirmation' : 'Show password confirmation'" :aria-pressed="confirmVisible.toString()"><i data-lucide="eye" class="password-show-icon" aria-hidden="true"></i><i data-lucide="eye-off" class="password-hide-icon" aria-hidden="true"></i></button></span>
                <small class="profile-field-error" x-show="confirmation && confirmation !== password" x-cloak>Passwords do not match.</small>
            </label>
            <button type="submit" class="super-admin-password-submit" :disabled="submitting || (confirmation && confirmation !== password)" x-text="submitting ? 'Updating password…' : @js($profileUser->passwordChangeRequired ? 'Set Password & Continue to Dashboard' : 'Update Password')">Update Password</button>
            <button type="reset" class="profile-password-cancel" @click="password = ''; confirmation = ''; currentVisible = false; newVisible = false; confirmVisible = false">Cancel</button>
        </form>

        <div class="super-admin-profile-actions">
            <form method="POST" action="{{ route('logout') }}" data-session-logout>
                @csrf
                <button type="submit" class="super-admin-switch-account">Switch Account</button>
            </form>
            <form method="POST" action="{{ route('logout') }}" data-session-logout>
                @csrf
                <button type="submit" class="super-admin-profile-logout"><i data-lucide="log-out" aria-hidden="true"></i><span>Log Out</span></button>
            </form>
        </div>
        <p class="super-admin-switch-hint">Switch Account securely ends this session and returns you to sign in.</p>
    </article>
    <dialog class="profile-photo-preview" x-ref="photoPreview" aria-labelledby="profile-photo-preview-title" @click="closePhotoOnBackdrop($event)">
        <header><h3 id="profile-photo-preview-title">Profile picture</h3><button type="button" @click="$refs.photoPreview.close()" aria-label="Close profile picture"><i data-lucide="x" aria-hidden="true"></i></button></header>
        <img :src="avatarUrl || null" alt="Full-size profile picture" x-show="!photoPreviewError" x-on:error="photoPreviewError = true">
        <p x-page-notice x-show="photoPreviewError" x-cloak role="alert">This profile picture could not be loaded. Close the preview and try again.</p>
    </dialog>
</section>
@endsection

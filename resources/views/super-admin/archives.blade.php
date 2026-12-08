@extends('layouts.app')
@section('title', 'Document Storage')
@section('body-class', 'document-storage-page')
@section('heading', 'Document Storage')
@section('subtitle', 'Technical administration · no default access to QMS document contents.')
@push('styles')
<link rel="stylesheet" href="{{ asset('css/document-storage.css') }}?v={{ filemtime(public_path('css/document-storage.css')) }}">
@endpush
@section('content')
<section class="storage-page" aria-label="Document storage">
    <p class="storage-notice">Super Admin access is limited to technical metadata and storage operations.</p>
    <div class="storage-grid">
        <article class="storage-card">
            <h2><span class="metric-icon-box blue" aria-hidden="true"><i data-lucide="hard-drive"></i></span>Storage service</h2>
            <strong>{{ $storage['status'] }}</strong>
            <p>Last check {{ $checkedAt }}</p>
        </article>
        <article class="storage-card">
            <h2><span class="metric-icon-box green" aria-hidden="true"><i data-lucide="shield-check"></i></span>Integrity checks</h2>
            <strong>{{ $integrity['status'] ?? 'Not run' }}</strong>
            @if ($integrity)<p>Last check {{ $integrity['checkedAt'] }}</p>@endif
        </article>
        <article class="storage-card">
            <h2><span class="metric-icon-box purple" aria-hidden="true"><i data-lucide="history"></i></span>Backup / restore drill</h2>
            <p>Latest successful backup<br>{{ $backupAt ?? $backupStatus }}</p>
            <p>Latest successful restore drill<br>{{ $restoreAt ?? $backupStatus }}</p>
        </article>
    </div>
    <section class="storage-card">
        <h2><span class="metric-icon-box amber" aria-hidden="true"><i data-lucide="activity"></i></span>Storage diagnostics</h2>
        <div class="storage-actions">
            <a class="storage-button" href="{{ route('super-admin.documents.status') }}">Storage status</a>
            <a class="storage-button" href="{{ route('super-admin.documents.integrity') }}">Integrity metadata</a>
            <a class="storage-button" href="/super-admin/dashboard#system-health">Service health</a>
            <a class="storage-button" href="/super-admin/help">Help</a>
        </div>
    </section>
    <section class="storage-card">
        <h2><span class="metric-icon-box danger" aria-hidden="true"><i data-lucide="lock-keyhole"></i></span>Restricted document content</h2>
        <p>Super Admins cannot browse, edit, share, or upload institutional audit documents.</p>
    </section>
</section>
@endsection

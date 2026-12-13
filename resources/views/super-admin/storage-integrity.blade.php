@extends('layouts.app')
@section('title', 'Integrity metadata')
@section('heading', 'Integrity metadata')
@section('subtitle', 'Technical administration · authorized metadata only')
@push('styles')
<link rel="stylesheet" href="{{ asset('css/document-storage.css') }}?v={{ filemtime(public_path('css/document-storage.css')) }}">
@endpush
@section('content')
<section class="storage-page" aria-label="Integrity metadata">
    <p class="storage-notice">The integrity check writes a temporary file to private storage, verifies its SHA-256 checksum, and removes it. It does not open institutional audit documents.</p>
    <dl class="storage-list" aria-live="polite">
        <div><dt>Test file checksum verification</dt><dd>{{ $integrity['status'] ?? 'Not run' }}</dd></div>
        <div><dt>Last integrity check in this session</dt><dd>{{ $integrity['checkedAt'] ?? 'Not recorded' }}</dd></div>
    </dl>
    <div class="storage-actions">
        <form method="post" action="{{ route('super-admin.documents.verify') }}">
            @csrf
            <button class="storage-button" type="submit">Run integrity check</button>
        </form>
        <a class="storage-button" href="{{ route('super-admin.documents') }}">Back to Document Storage</a>
    </div>
</section>
@endsection

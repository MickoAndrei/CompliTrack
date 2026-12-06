@extends('layouts.app')
@section('title', 'Document Storage')
@section('heading', 'Document Storage')
@section('subtitle', 'Technical administration · no default access to QMS document contents.')
@push('styles')
<link rel="stylesheet" href="{{ asset('css/document-storage.css') }}?v={{ filemtime(public_path('css/document-storage.css')) }}">
@endpush
@section('content')
<section class="storage-page" aria-label="Document storage">
    <div class="storage-heading"><h2>Document Storage</h2><a class="storage-button" href="/super-admin/help">Help</a></div>
    <p class="storage-notice">ICT access is restricted to technical metadata and storage operations. Functional document permissions are managed separately.</p>
    <div class="storage-grid">
        <article class="storage-card"><h3>Storage service</h3><strong>Not monitored</strong><p>Last verified check: not available</p></article>
        <article class="storage-card"><h3>Integrity checks</h3><strong>Not recorded</strong><p>Last verified check: not available</p></article>
        <article class="storage-card"><h3>Backup / restore drill</h3><strong>Not recorded</strong><p>Last verified check: not available</p></article>
    </div>
    <section class="storage-card"><h3>Storage diagnostics</h3><p>Monitor storage availability, capacity, integrity and backup metadata without opening documents.</p>
        <div class="storage-actions"><a class="storage-button" href="/super-admin/documents/storage-status">Storage status</a><a class="storage-button" href="/super-admin/documents/integrity">Integrity metadata</a><a class="storage-button" href="/super-admin/dashboard#system-health">Service health</a></div>
    </section>
    <section class="storage-card"><h3>Restricted document content</h3><p>No browsing, editing, sharing or uploading institutional audit documents under the ICT responsibility.</p></section>
</section>
@endsection

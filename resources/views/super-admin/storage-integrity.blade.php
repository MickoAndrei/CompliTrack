@extends('layouts.app')
@section('title', 'Integrity metadata')
@section('heading', 'Integrity metadata')
@section('subtitle', 'Technical administration · authorized metadata only')
@push('styles')
<link rel="stylesheet" href="{{ asset('css/document-storage.css') }}?v={{ filemtime(public_path('css/document-storage.css')) }}">
@endpush
@section('content')
<section class="storage-page" aria-label="Integrity metadata">
    <h2>Integrity metadata</h2>
    <p class="storage-notice">No default permission to open, edit, share or upload institutional audit documents.</p>
    <dl class="storage-list"><div><dt>Checksum verification</dt><dd>Not recorded</dd></div><div><dt>Technical record identifier</dt><dd>Not selected</dd></div><div><dt>Last integrity check</dt><dd>Not recorded</dd></div></dl>
    <a class="storage-button" href="/super-admin/documents">Back to Document Storage</a>
</section>
@endsection

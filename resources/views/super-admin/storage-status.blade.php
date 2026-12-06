@extends('layouts.app')
@section('title', 'Storage status')
@section('heading', 'Storage status')
@section('subtitle', 'Technical administration · authorized metadata only')
@push('styles')
<link rel="stylesheet" href="{{ asset('css/document-storage.css') }}?v={{ filemtime(public_path('css/document-storage.css')) }}">
@endpush
@section('content')
<section class="storage-page" aria-label="Storage status">
    <h2>Storage status</h2>
    <p class="storage-notice">No default permission to open, edit, share or upload institutional audit documents.</p>
    <dl class="storage-list"><div><dt>Storage availability</dt><dd>Not monitored</dd></div><div><dt>Capacity and utilization</dt><dd>Not monitored</dd></div><div><dt>Last service check</dt><dd>Not recorded</dd></div></dl>
    <a class="storage-button" href="/super-admin/documents">Back to Document Storage</a>
</section>
@endsection

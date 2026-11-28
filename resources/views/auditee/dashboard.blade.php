@extends('layouts.app')
@section('audit-cycle-selector', 'enabled')
@section('title', 'My Dashboard')
@section('heading', 'My Dashboard')
@section('subtitle', 'Your audit results, evidence, and follow-ups.')
@push('styles')
    <link rel="stylesheet" href="{{ asset('css/auditee-dashboard.css') }}?v={{ filemtime(public_path('css/auditee-dashboard.css')) }}">
@endpush
@section('content')
<div x-data="auditeeCycleDashboard" :aria-busy="loading">
    <div class="audit-cycle-skeleton" x-show="loading" aria-label="Loading dashboard"><span></span><span></span><span></span><span></span></div>
    <div class="audit-cycle-error" x-cloak x-show="error"><span x-text="error"></span><button type="button" @click="load()">Retry</button></div>
    <div x-show="!loading && !error" x-html="html">
        @include('auditee.partials.dashboard-content')
    </div>
</div>
@include('auditee.result-modal')
@endsection

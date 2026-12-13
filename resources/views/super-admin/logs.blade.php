@extends('layouts.app')
@section('title', 'System Activity Logs')
@section('body-class', 'system-activity-logs-page')
@push('styles')<link rel="stylesheet" href="{{ asset('css/activity-logs.css') }}?v={{ filemtime(public_path('css/activity-logs.css')) }}">@endpush
@section('heading', 'System Activity Logs')
@section('subtitle', 'Trace account, audit, document, and security activities.')
@section('content')
<x-activity-logs />
@endsection

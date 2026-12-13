@extends('layouts.app')
@section('title', 'Storage status')
@section('body-class', 'document-storage-page')
@section('heading', 'Storage status')
@section('subtitle', 'Technical administration · authorized metadata only')
@push('styles')
<link rel="stylesheet" href="{{ asset('css/document-storage.css') }}?v={{ filemtime(public_path('css/document-storage.css')) }}">
@endpush
@section('content')
<section class="storage-page" aria-label="Storage status">
    <dl class="storage-list">
        <div>
            <dt><span class="metric-icon-box blue" aria-hidden="true"><i data-lucide="hard-drive"></i></span>Storage availability</dt>
            <dd>{{ $storage['status'] }}</dd>
            <dd>{{ $storage['detail'] }}</dd>
        </div>
        <div>
            <dt><span class="metric-icon-box purple" aria-hidden="true"><i data-lucide="database"></i></span>Capacity and utilization</dt>
            @if ($capacity)
                @php
                    $usedPercent = $capacity['usedPercent'];
                    $usageLevel = match (true) {
                        $usedPercent > 90 => 'high',
                        $usedPercent >= 80 => 'elevated',
                        default => 'normal',
                    };
                @endphp
                <dd>{{ number_format($capacity['free'] / (1024 ** 3), 2) }} GiB free of {{ number_format($capacity['total'] / (1024 ** 3), 2) }} GiB ({{ $usedPercent }}% used)</dd>
                <dd><meter class="storage-usage-meter" data-usage="{{ $usageLevel }}" min="0" max="100" value="{{ $usedPercent }}" aria-label="Storage volume used"></meter></dd>
                <dd>These figures cover the entire storage volume.</dd>
            @else
                <dd>Capacity unavailable</dd>
            @endif
        </div>
        <div>
            <dt><span class="metric-icon-box amber" aria-hidden="true"><i data-lucide="clock"></i></span>Last service check</dt>
            <dd>{{ $checkedAt }}</dd>
        </div>
    </dl>
    <div class="storage-actions">
        <a class="storage-button" href="{{ route('super-admin.documents.status') }}">Refresh storage status</a>
        <a class="storage-button" href="{{ route('super-admin.documents') }}">Back to Document Storage</a>
    </div>
</section>
@endsection

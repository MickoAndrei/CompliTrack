<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    @php
        $showPortal = auth()->check() && ! $__env->hasSection('auth-layout');
    @endphp
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @if ($showPortal)
        <script src="{{ asset('js/sidebar.js') }}?v={{ filemtime(public_path('js/sidebar.js')) }}"></script>
    @endif
    @if ($showPortal && ! request()->is('/', 'login', 'forgot-password', 'reset-password'))
        <script src="{{ asset('js/appearance.js') }}?v={{ filemtime(public_path('js/appearance.js')) }}"></script>
    @endif
    <script src="{{ asset('js/tab-session.js') }}?v={{ filemtime(public_path('js/tab-session.js')) }}"></script>
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'CompliTrack') | USTP Quality Assurance</title>
    <link rel="preload" href="{{ asset('fonts/inter/inter-3100e775e861.woff2') }}" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="{{ asset('fonts/plusjakartasans/plusjakartasans-153fc85b7029.woff2') }}" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="{{ asset('css/fonts.css') }}?v={{ filemtime(public_path('css/fonts.css')) }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <link rel="stylesheet" href="{{ asset('css/page-notices.css') }}?v={{ filemtime(public_path('css/page-notices.css')) }}">
    @unless ($showPortal)
        <link rel="stylesheet" href="{{ asset('css/auth-login.css') }}">
    @endunless
    @if ($showPortal)
        @php
            $portalStyles = [
                0 => 'css/super-admin-portal.css',
                1 => 'css/admin-portal.css',
                2 => 'css/super-admin-portal.css',
                3 => 'css/super-admin-portal.css',
            ];
            $portalRole = (int) auth()->user()->roleId;
            $profilePath = match ($portalRole) {
                0 => '/super-admin/profile',
                1 => '/admin/profile',
                2 => '/auditor/profile',
                3 => '/auditee/profile',
                default => '/profile',
            };
        @endphp
        @if (isset($portalStyles[$portalRole]))
            <link rel="stylesheet" href="{{ asset($portalStyles[$portalRole]) }}">
        @endif
    @endif
    @if ($showPortal && in_array($portalRole, [2, 3], true))<link rel="stylesheet" href="{{ asset('css/auditor-ui.css') }}?v={{ filemtime(public_path('css/auditor-ui.css')) }}">@endif
    @if ($showPortal && $portalRole === 1)<link rel="stylesheet" href="{{ asset('css/admin-ui.css') }}?v={{ filemtime(public_path('css/admin-ui.css')) }}">@endif
    @stack('styles')
    <link rel="stylesheet" href="{{ asset('css/filter-popover.css') }}?v={{ filemtime(public_path('css/filter-popover.css')) }}">
    @if ($showPortal)
        <link rel="stylesheet" href="{{ asset('css/portal-header.css') }}?v={{ filemtime(public_path('css/portal-header.css')) }}">
        <link rel="stylesheet" href="{{ asset('css/portal-typography.css') }}?v={{ filemtime(public_path('css/portal-typography.css')) }}">
    @endif
    @if ($showPortal)
        <link rel="stylesheet" href="{{ asset('css/sidebar.css') }}?v={{ filemtime(public_path('css/sidebar.css')) }}">
    @endif
    @if ($showPortal && ! request()->is('/', 'login', 'forgot-password', 'reset-password'))
        <link rel="stylesheet" href="{{ asset('css/appearance.css') }}?v={{ filemtime(public_path('css/appearance.css')) }}">
    @endif
    @if ($showPortal && $portalRole === 3)<link rel="stylesheet" href="{{ asset('css/auditee-oversight.css') }}?v={{ filemtime(public_path('css/auditee-oversight.css')) }}">@endif
    @if ($showPortal)<link rel="stylesheet" href="{{ asset('css/chevrons.css') }}?v={{ filemtime(public_path('css/chevrons.css')) }}">@endif
</head>
<body class="min-h-screen @yield('body-class')" data-user-id="{{ auth()->id() }}" data-portal-role="{{ auth()->user()?->roleId }}">
    @if ($showPortal)
        @php($portalLayout = 'app-container')
        @php($mainLayout = 'main-wrapper')
        @php($contentLayout = match ($portalRole) {
            0 => 'view-content-container',
            1 => 'content-area',
            2 => 'view-content-container',
            3 => 'view-content-container',
            default => '',
        })
        <div class="{{ $portalLayout }}" x-data="sidebarNavigation()" @keydown.escape.window="dismissSidebar()">
            <div x-cloak class="sidebar-backdrop" :class="{ 'is-open': sidebarOpen }" @click="setSidebarExpanded(false)" aria-hidden="true"></div>
            @include('partials.sidebar')
            <div class="{{ $mainLayout }}" :inert="isMobile && sidebarOpen">
                @include('partials.navbar')
                <main id="main-content" class="{{ $contentLayout }}">
                    @yield('content')
                </main>
            </div>
        </div>
    @else
        @yield('content')
    @endif
    @stack('scripts')
    @if ($showPortal && $portalRole === 1)<x-atl-review-modal />@endif
</body>
</html>

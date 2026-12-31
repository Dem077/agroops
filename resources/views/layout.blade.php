<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#164b3b">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="AgroNAT">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <meta name="description" content="AgroNAT daily activity board for Production, Operations, and Sales.">
    <link rel="manifest" href="/manifest.webmanifest">
    <link rel="icon" href="/agro-logo.svg" type="image/svg+xml">
    <link rel="apple-touch-icon" href="/icons/icon-192.png">
    <title>@yield('title', 'AgroNAT · Daily activity board')</title>
    <script>
        (() => { let theme = 'light'; try { if (localStorage.getItem('agronat-theme') === 'dark') theme = 'dark'; } catch {} document.documentElement.dataset.theme = theme; })();
    </script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
<x-app-nav />
<x-pwa-install />
@yield('content')
<x-mobile-nav />
<x-call-widget />
<x-image-viewer />
@auth
@if(auth()->user()->approved_at && auth()->user()->active)
<div data-notification-context data-user-id="{{ auth()->id() }}" data-feed-url="{{ route('notifications.count') }}" data-subscribe-url="{{ route('push.store') }}" data-public-key="{{ config('warehouse.push.public_key') }}"></div>
<aside class="notification-toast" data-notification-toast role="status" hidden><strong data-notification-title></strong><p data-notification-body></p><a data-notification-open href="{{ route('notifications.index') }}">View</a><button type="button" data-notification-dismiss aria-label="Dismiss notification">×</button></aside>
@endif
@endauth
</body>
</html>

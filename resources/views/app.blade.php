<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full bg-gray-50">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title inertia>VyCTL: Open-source Web UI for VyOS Routers</title>
    <meta name="description" content="VyCTL is a modern web UI for managing VyOS routers. Dashboard, firewall, BGP, VPN, NOC monitoring, alerting, and more, all from your browser.">
    <meta name="keywords" content="VyOS, router management, network management, firewall, BGP, OSPF, WireGuard, IPsec, NOC, VyCTL">
    <meta name="author" content="VyCTL">
    <meta name="robots" content="index, follow">
    <link rel="canonical" href="{{ config('app.url') }}">

    <!-- Open Graph / WhatsApp / Facebook -->
    <meta property="og:type" content="website">
    <meta property="og:url" content="{{ config('app.url') }}">
    <meta property="og:title" content="VyCTL: Open-source Web UI for VyOS Routers">
    <meta property="og:description" content="Manage your VyOS routers from a modern web interface. Real-time dashboard, firewall editor, BGP/OSPF config, VPN tunnels, NOC monitoring, alerting, web terminal, and 80+ features.">
    <meta property="og:image" content="{{ config('app.url') }}/og-image.png">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta property="og:site_name" content="VyCTL">

    <!-- Twitter Card -->
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="VyCTL: Open-source Web UI for VyOS Routers">
    <meta name="twitter:description" content="Manage VyOS routers from your browser. Dashboard, firewall, BGP, VPN, NOC, alerting, web terminal, and more.">
    <meta name="twitter:image" content="{{ config('app.url') }}/og-image.png">

    <!-- Favicons -->
    <link rel="icon" type="image/svg+xml" href="/favicon.svg">
    <link rel="icon" type="image/png" sizes="32x32" href="/favicon-32x32.png">
    <link rel="icon" type="image/png" sizes="16x16" href="/favicon-16x16.png">
    <link rel="apple-touch-icon" sizes="180x180" href="/apple-touch-icon.png">
    <meta name="theme-color" content="#2563eb">

    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700" rel="stylesheet" />
    @routes
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @inertiaHead
</head>
<body class="h-full font-sans antialiased">
    @inertia
</body>
</html>

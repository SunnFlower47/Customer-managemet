<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <!-- PWA Meta Tags -->
    <meta name="theme-color" content="#0f172a">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <meta name="apple-mobile-web-app-title" content="WiFi Management">

    @php
        $companyProfile = \App\Support\PortalServerHelper::safeCompanyProfile();
        $companyName = $companyProfile->nama_perusahaan ?? 'AndriNet';
        $faviconUrl = $companyProfile && $companyProfile->logo_url ? $companyProfile->logo_url : asset('icon-192x192.png');

        $portalData = \App\Support\PortalServerHelper::resolveServers();
        $portalServers = $portalData['servers'];
        $currentHost = $portalData['current_host'];
        $isKnownServer = $portalData['is_known_server'];
    @endphp

    <title>{{ $companyName }} — Pilih Server Portal</title>

    <!-- Favicon -->
    <link rel="icon" type="image/png" sizes="32x32" href="{{ $faviconUrl }}">
    <link rel="icon" type="image/png" sizes="16x16" href="{{ $faviconUrl }}">
    <link rel="apple-touch-icon" href="{{ $faviconUrl }}">
    <link rel="shortcut icon" href="{{ $faviconUrl }}">
    <link rel="manifest" href="{{ asset('manifest.json') }}">

    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=plus-jakarta-sans:600,700,800|inter:400,500,600|jetbrains-mono:500&display=swap" rel="stylesheet" />

    <!-- Tailwind CSS CDN -->
    <script src="https://cdn.tailwindcss.com"></script>

    <!-- Font Awesome 6 -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

    <style>
        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
            background-color: #f8fafc;
            background-image: radial-gradient(circle at 50% 0%, rgba(37, 99, 235, 0.08), transparent 55%);
        }
        .font-display {
            font-family: 'Plus Jakarta Sans', 'Inter', sans-serif;
        }
        .font-mono-code {
            font-family: 'JetBrains Mono', ui-monospace, SFMono-Regular, monospace;
        }
    </style>
</head>
<body class="antialiased text-slate-800 min-h-screen flex flex-col justify-between selection:bg-blue-600 selection:text-white">

    <!-- Minimal Top Bar -->
    <header class="w-full max-w-5xl mx-auto px-5 sm:px-8 pt-6 flex items-center justify-between">
        <a href="{{ url('/') }}" class="inline-flex items-center gap-2.5 text-slate-900">
            @if($companyProfile && $companyProfile->logo_path)
                <img src="{{ $companyProfile->logo_url }}" alt="{{ $companyName }}" class="h-8 w-8 object-contain rounded-lg">
            @else
                <div class="h-8 w-8 rounded-lg bg-slate-900 text-white flex items-center justify-center text-xs">
                    <i class="fas fa-wifi"></i>
                </div>
            @endif
            <span class="font-display font-bold text-sm sm:text-base tracking-tight">{{ $companyName }}</span>
        </a>

        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-white border border-slate-200 text-[11px] font-mono-code text-slate-500 shadow-2xs">
            <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
            {{ $currentHost ?: 'localhost' }}
        </span>
    </header>

    <!-- Centered Portal Launcher -->
    <main class="w-full max-w-md mx-auto px-5 py-10">
        <div class="text-center mb-7">
            @if($companyProfile && $companyProfile->logo_path)
                <img src="{{ $companyProfile->logo_url }}"
                     alt="{{ $companyName }}"
                     class="h-14 w-14 object-contain mx-auto mb-4 rounded-2xl">
            @else
                <div class="h-14 w-14 rounded-2xl bg-slate-900 text-white flex items-center justify-center text-xl mx-auto mb-4 shadow-md shadow-slate-900/15">
                    <i class="fas fa-wifi"></i>
                </div>
            @endif

            <h1 class="font-display text-2xl sm:text-3xl font-extrabold text-slate-900 tracking-tight">
                Pilih Server Portal
            </h1>
            <p class="text-sm text-slate-500 mt-1.5">
                Pilih server tujuan untuk masuk ke dashboard {{ $companyName }}.
            </p>
        </div>

        <!-- Clean Server Options Card -->
        <div class="bg-white rounded-2xl border border-slate-200/90 shadow-lg shadow-slate-900/5 p-2.5 space-y-2">
            @foreach($portalServers as $server)
                @php
                    $isBlue = ($server['accent'] ?? 'blue') === 'blue';
                @endphp
                <a href="{{ $server['login_url'] }}"
                   class="group flex items-center gap-3.5 p-4 rounded-xl border transition-all duration-150 {{ $server['is_current'] ? 'bg-slate-50/90 border-slate-300 shadow-2xs' : 'bg-white border-transparent hover:bg-slate-50 hover:border-slate-200' }}">
                    <div class="h-11 w-11 rounded-xl flex items-center justify-center flex-shrink-0 transition-transform duration-150 group-hover:scale-105 {{ $isBlue ? 'bg-blue-50 text-blue-600' : 'bg-emerald-50 text-emerald-600' }}">
                        <i class="fas {{ $server['icon'] ?? 'fa-server' }} text-base"></i>
                    </div>

                    <div class="min-w-0 flex-1">
                        <div class="flex items-center gap-2">
                            <span class="font-display font-bold text-sm sm:text-base text-slate-900 truncate">
                                {{ $server['name'] }}
                            </span>
                            <span class="text-[11px] font-medium px-2 py-0.5 rounded-md {{ $isBlue ? 'bg-blue-50 text-blue-700' : 'bg-emerald-50 text-emerald-700' }}">
                                {{ $server['badge'] }}
                            </span>
                            @if($server['is_current'])
                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 flex-shrink-0" title="Server aktif saat ini"></span>
                            @endif
                        </div>
                        <p class="text-xs font-mono-code text-slate-500 truncate mt-0.5">
                            {{ $server['host'] }}
                        </p>
                    </div>

                    <div class="h-8 w-8 rounded-lg flex items-center justify-center text-slate-400 group-hover:text-slate-900 group-hover:bg-white transition flex-shrink-0">
                        <i class="fas fa-arrow-right text-xs transition-transform duration-150 group-hover:translate-x-0.5"></i>
                    </div>
                </a>
            @endforeach
        </div>

        @if(!$isKnownServer)
            <div class="mt-4 text-center">
                <a href="{{ route('login') }}"
                   class="inline-flex items-center gap-1.5 text-xs font-medium text-slate-500 hover:text-blue-600 transition">
                    <span>Login ke server lokal (<span class="font-mono-code">{{ $currentHost ?: 'localhost' }}</span>)</span>
                    <i class="fas fa-arrow-right text-[10px]"></i>
                </a>
            </div>
        @endif
    </main>

    <!-- Minimal Footer -->
    <footer class="w-full max-w-5xl mx-auto px-5 sm:px-8 pb-6 text-center text-xs text-slate-400">
        &copy; {{ date('Y') }} {{ $companyName }} &bull; WiFi Management System
    </footer>

</body>
</html>

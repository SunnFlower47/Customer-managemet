<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="scroll-smooth">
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

        $stats = \App\Support\PortalServerHelper::safeWelcomeStats();
        $totalPelanggan = $stats['total_pelanggan'];
        $totalPaket = $stats['total_paket'];

        $portalData = \App\Support\PortalServerHelper::resolveServers();
        $portalServers = $portalData['servers'];
        $currentHost = $portalData['current_host'];
        $isKnownServer = $portalData['is_known_server'];
        $activeServer = $portalData['active_server'];
    @endphp

    <title>{{ $companyName }} — WiFi Billing &amp; Network Management</title>

    <!-- Favicon -->
    <link rel="icon" type="image/png" sizes="32x32" href="{{ $faviconUrl }}">
    <link rel="icon" type="image/png" sizes="16x16" href="{{ $faviconUrl }}">
    <link rel="apple-touch-icon" href="{{ $faviconUrl }}">
    <link rel="shortcut icon" href="{{ $faviconUrl }}">
    <link rel="manifest" href="{{ asset('manifest.json') }}">

    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=plus-jakarta-sans:500,600,700,800|inter:400,500,600,700|jetbrains-mono:500,600&display=swap" rel="stylesheet" />

    <!-- Tailwind CSS CDN -->
    <script src="https://cdn.tailwindcss.com"></script>

    <!-- Font Awesome 6 -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

    <style>
        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
        }
        h1, h2, h3, .font-display {
            font-family: 'Plus Jakarta Sans', 'Inter', sans-serif;
        }
        .font-mono-code {
            font-family: 'JetBrains Mono', ui-monospace, SFMono-Regular, monospace;
        }
        .page-bg {
            background-color: #f8fafc;
            background-image:
                radial-gradient(at 0% 0%, rgba(37, 99, 235, 0.11) 0px, transparent 48%),
                radial-gradient(at 100% 10%, rgba(16, 185, 129, 0.09) 0px, transparent 42%),
                radial-gradient(#cbd5e1 0.75px, transparent 0.75px);
            background-size: 100% 100%, 100% 100%, 28px 28px;
        }
    </style>
</head>
<body class="antialiased text-slate-800 page-bg min-h-screen flex flex-col justify-between selection:bg-blue-600 selection:text-white">

    <!-- NAVBAR -->
    <header class="sticky top-0 z-40 bg-white/80 backdrop-blur-lg border-b border-slate-200/70">
        <div class="max-w-6xl mx-auto px-5 sm:px-8 h-16 flex items-center justify-between gap-4">
            <a href="{{ url('/') }}" class="flex items-center gap-3 min-w-0">
                @if($companyProfile && $companyProfile->logo_path)
                    <img src="{{ $companyProfile->logo_url }}" alt="{{ $companyName }}" class="h-9 w-9 object-contain rounded-xl flex-shrink-0">
                @else
                    <div class="h-9 w-9 rounded-xl bg-gradient-to-br from-blue-600 to-indigo-700 text-white flex items-center justify-center text-sm shadow-sm flex-shrink-0">
                        <i class="fas fa-wifi"></i>
                    </div>
                @endif
                <div class="truncate">
                    <span class="font-display font-extrabold text-base text-slate-900 leading-tight block truncate">{{ $companyName }}</span>
                    <span class="text-[11px] font-medium text-slate-500 block truncate">WiFi Billing &amp; Network</span>
                </div>
            </a>

            <div class="flex items-center gap-3">
                <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-slate-100/90 border border-slate-200/80 text-[11px] font-mono-code font-medium text-slate-600">
                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
                    {{ $currentHost ?: 'localhost' }}
                </span>
            </div>
        </div>
    </header>

    <!-- MAIN CONTENT -->
    <main class="flex-1 flex flex-col justify-center">
        <section class="max-w-6xl w-full mx-auto px-5 sm:px-8 py-12 sm:py-16 lg:py-20">
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-10 lg:gap-12 items-center">

                <!-- LEFT: Brand Headline + Summary + Compact Stats -->
                <div class="lg:col-span-6 space-y-6 text-center lg:text-left">
                    <div class="inline-flex items-center gap-2 px-3 py-1.5 rounded-full bg-white border border-slate-200 shadow-2xs text-xs font-semibold text-slate-700">
                        <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                        <span>Sistem Operasional ISP Aktif</span>
                    </div>

                    <h1 class="font-display text-3xl sm:text-4xl lg:text-[2.75rem] font-extrabold text-slate-900 tracking-tight leading-[1.14]">
                        Kelola Billing &amp; Jaringan
                        <span class="text-blue-600">{{ $companyName }}</span>
                        dalam Satu Tempat
                    </h1>

                    <p class="text-sm sm:text-base text-slate-600 leading-relaxed max-w-xl mx-auto lg:mx-0">
                        Pantau pelanggan, tagihan bulanan otomatis, auto-isolir MikroTik, status OLT/ONU, dan pembukuan keuangan dengan cepat dari portal server Anda.
                    </p>

                    <!-- Compact Inline Metrics -->
                    <div class="grid grid-cols-3 gap-3 pt-2 max-w-lg mx-auto lg:mx-0">
                        <div class="bg-white/90 rounded-2xl border border-slate-200/80 px-4 py-3.5 shadow-2xs">
                            <p class="font-mono-code text-lg sm:text-xl font-bold text-slate-900">{{ number_format($totalPelanggan) }}</p>
                            <p class="text-[11px] sm:text-xs font-medium text-slate-500 mt-0.5">Pelanggan</p>
                        </div>
                        <div class="bg-white/90 rounded-2xl border border-slate-200/80 px-4 py-3.5 shadow-2xs">
                            <p class="font-mono-code text-lg sm:text-xl font-bold text-slate-900">{{ number_format($totalPaket) }}</p>
                            <p class="text-[11px] sm:text-xs font-medium text-slate-500 mt-0.5">Paket Aktif</p>
                        </div>
                        <div class="bg-white/90 rounded-2xl border border-slate-200/80 px-4 py-3.5 shadow-2xs">
                            <p class="font-mono-code text-lg sm:text-xl font-bold text-emerald-600">{{ count($portalServers) }} Server</p>
                            <p class="text-[11px] sm:text-xs font-medium text-slate-500 mt-0.5">Portal Aktif</p>
                        </div>
                    </div>
                </div>

                <!-- RIGHT: Elevated Multi-Server Login Card -->
                <div class="lg:col-span-6">
                    <div class="bg-white rounded-3xl border border-slate-200/90 shadow-xl shadow-slate-900/5 p-6 sm:p-8 relative overflow-hidden">
                        <div class="absolute inset-x-0 top-0 h-1 bg-gradient-to-r from-blue-600 via-indigo-600 to-emerald-500"></div>

                        <div class="flex items-center justify-between gap-3 mb-6">
                            <div>
                                <p class="text-[11px] font-bold uppercase tracking-wider text-blue-600">Pilih Server Portal</p>
                                <h2 class="font-display text-xl sm:text-2xl font-extrabold text-slate-900 mt-0.5">Masuk ke Dashboard</h2>
                            </div>
                            <div class="h-11 w-11 rounded-2xl bg-slate-100 text-slate-700 flex items-center justify-center flex-shrink-0">
                                <i class="fas fa-right-to-bracket"></i>
                            </div>
                        </div>

                        <div class="space-y-3.5">
                            @foreach($portalServers as $server)
                                @php
                                    $isBlue = ($server['accent'] ?? 'blue') === 'blue';
                                    $activeBorder = $isBlue
                                        ? 'border-blue-500 bg-blue-50/40 ring-2 ring-blue-500/15'
                                        : 'border-emerald-500 bg-emerald-50/40 ring-2 ring-emerald-500/15';
                                    $hoverBorder = $isBlue
                                        ? 'border-slate-200 bg-white hover:border-blue-400 hover:bg-blue-50/30'
                                        : 'border-slate-200 bg-white hover:border-emerald-400 hover:bg-emerald-50/30';
                                    $iconStyle = $isBlue
                                        ? 'bg-gradient-to-br from-blue-600 to-indigo-600 text-white shadow-blue-600/20'
                                        : 'bg-gradient-to-br from-emerald-600 to-teal-600 text-white shadow-emerald-600/20';
                                    $badgeStyle = $isBlue
                                        ? 'bg-blue-100/80 text-blue-700'
                                        : 'bg-emerald-100/80 text-emerald-700';
                                @endphp
                                <a href="{{ $server['login_url'] }}"
                                   class="group block rounded-2xl border p-4 sm:p-5 transition-all duration-200 hover:-translate-y-0.5 hover:shadow-md {{ $server['is_current'] ? $activeBorder : $hoverBorder }}">
                                    <div class="flex items-center gap-4">
                                        <div class="h-12 w-12 rounded-2xl {{ $iconStyle }} shadow-md flex items-center justify-center text-base flex-shrink-0">
                                            <i class="fas {{ $server['icon'] ?? 'fa-server' }}"></i>
                                        </div>

                                        <div class="min-w-0 flex-1">
                                            <div class="flex flex-wrap items-center gap-2">
                                                <span class="font-display font-bold text-base text-slate-900">{{ $server['name'] }}</span>
                                                <span class="text-[11px] font-semibold px-2 py-0.5 rounded-full {{ $badgeStyle }}">
                                                    {{ $server['badge'] }}
                                                </span>
                                                @if($server['is_current'])
                                                    <span class="inline-flex items-center gap-1 text-[10px] font-bold px-2 py-0.5 rounded-full bg-slate-900 text-white">
                                                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-400 animate-pulse"></span>
                                                        Server Ini
                                                    </span>
                                                @endif
                                            </div>
                                            <p class="text-xs font-mono-code font-medium text-slate-600 mt-1 truncate">
                                                {{ $server['host'] }}
                                            </p>
                                            <p class="text-xs text-slate-500 mt-1 line-clamp-1">
                                                {{ $server['description'] }}
                                            </p>
                                        </div>

                                        <div class="h-9 w-9 rounded-xl bg-slate-100 group-hover:bg-slate-900 text-slate-500 group-hover:text-white flex items-center justify-center transition-colors flex-shrink-0">
                                            <i class="fas fa-arrow-right text-xs transition-transform duration-200 group-hover:translate-x-0.5"></i>
                                        </div>
                                    </div>
                                </a>
                            @endforeach
                        </div>

                        @if(!$isKnownServer)
                            <div class="mt-4 pt-4 border-t border-slate-100 flex items-center justify-between gap-2 text-xs text-slate-500">
                                <span>Akses lokal (<span class="font-mono-code text-slate-700">{{ $currentHost ?: 'localhost' }}</span>)</span>
                                <a href="{{ route('login') }}" class="font-semibold text-blue-600 hover:text-blue-700 inline-flex items-center gap-1">
                                    <span>Login Lokal</span>
                                    <i class="fas fa-arrow-right text-[10px]"></i>
                                </a>
                            </div>
                        @endif
                    </div>
                </div>
            </div>

            <!-- COMPACT 4-ITEM CAPABILITY STRIP -->
            <div class="mt-14 pt-10 border-t border-slate-200/80 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                <div class="bg-white/85 rounded-2xl border border-slate-200/80 p-4 flex items-start gap-3.5">
                    <div class="h-9 w-9 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center flex-shrink-0">
                        <i class="fas fa-file-invoice-dollar text-sm"></i>
                    </div>
                    <div>
                        <h3 class="font-display font-bold text-sm text-slate-900">Tagihan &amp; Auto-Isolir</h3>
                        <p class="text-xs text-slate-500 mt-0.5 leading-relaxed">Generate bulanan fleksibel &amp; buka isolir otomatis saat lunas.</p>
                    </div>
                </div>

                <div class="bg-white/85 rounded-2xl border border-slate-200/80 p-4 flex items-start gap-3.5">
                    <div class="h-9 w-9 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center flex-shrink-0">
                        <i class="fas fa-network-wired text-sm"></i>
                    </div>
                    <div>
                        <h3 class="font-display font-bold text-sm text-slate-900">MikroTik &amp; OLT Sync</h3>
                        <p class="text-xs text-slate-500 mt-0.5 leading-relaxed">Sinkronisasi PPPoE, API-SSL, dan monitoring ONU real-time.</p>
                    </div>
                </div>

                <div class="bg-white/85 rounded-2xl border border-slate-200/80 p-4 flex items-start gap-3.5">
                    <div class="h-9 w-9 rounded-xl bg-sky-50 text-sky-600 flex items-center justify-center flex-shrink-0">
                        <i class="fas fa-map-location-dot text-sm"></i>
                    </div>
                    <div>
                        <h3 class="font-display font-bold text-sm text-slate-900">Mapping ODP &amp; ODC</h3>
                        <p class="text-xs text-slate-500 mt-0.5 leading-relaxed">Peta sebaran jaringan, slot port, dan koordinat pelanggan.</p>
                    </div>
                </div>

                <div class="bg-white/85 rounded-2xl border border-slate-200/80 p-4 flex items-start gap-3.5">
                    <div class="h-9 w-9 rounded-xl bg-indigo-50 text-indigo-600 flex items-center justify-center flex-shrink-0">
                        <i class="fas fa-paper-plane text-sm"></i>
                    </div>
                    <div>
                        <h3 class="font-display font-bold text-sm text-slate-900">Laporan &amp; Telegram</h3>
                        <p class="text-xs text-slate-500 mt-0.5 leading-relaxed">Rekap keuangan akurat serta alert gangguan via Bot Telegram.</p>
                    </div>
                </div>
            </div>
        </section>
    </main>

    <!-- CLEAN FOOTER -->
    <footer class="border-t border-slate-200/80 bg-white/75 py-5 px-5 sm:px-8 text-xs text-slate-500">
        <div class="max-w-6xl mx-auto flex flex-col sm:flex-row items-center justify-between gap-3">
            <p>&copy; {{ date('Y') }} <span class="font-semibold text-slate-700">{{ $companyName }}</span>. All rights reserved.</p>
            <div class="flex items-center gap-4">
                @foreach($portalServers as $index => $server)
                    @if($index > 0)
                        <span class="text-slate-300">&bull;</span>
                    @endif
                    <a href="{{ $server['login_url'] }}" class="font-mono-code text-slate-600 hover:text-blue-600 transition">
                        {{ $server['host'] }}
                    </a>
                @endforeach
            </div>
        </div>
    </footer>

</body>
</html>

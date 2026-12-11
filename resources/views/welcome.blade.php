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
    <meta name="apple-mobile-web-app-title" content="WiFi Customer Management">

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

    <title>{{ $companyName }} — Portal Billing & Manajemen Jaringan WiFi</title>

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
        .hero-surface {
            background-color: #f8fafc;
            background-image:
                radial-gradient(at 15% 10%, rgba(37, 99, 235, 0.12) 0px, transparent 48%),
                radial-gradient(at 85% 15%, rgba(16, 185, 129, 0.11) 0px, transparent 45%),
                radial-gradient(#cbd5e1 0.8px, transparent 0.8px);
            background-size: 100% 100%, 100% 100%, 28px 28px;
        }
        .server-card {
            transition: transform 0.22s ease, box-shadow 0.22s ease, border-color 0.22s ease;
        }
        .server-card:hover {
            transform: translateY(-3px);
        }
    </style>
</head>
<body class="antialiased text-slate-800 bg-white selection:bg-blue-600 selection:text-white">

    <!-- NAVBAR -->
    <header class="sticky top-0 z-50 bg-white/85 backdrop-blur-lg border-b border-slate-200/80">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex items-center justify-between h-16 gap-4">

                <!-- Brand -->
                <a href="{{ url('/') }}" class="flex items-center gap-3 group min-w-0">
                    @if($companyProfile && $companyProfile->logo_path)
                        <img src="{{ $companyProfile->logo_url }}"
                             alt="{{ $companyName }}"
                             class="h-9 w-9 object-contain rounded-xl flex-shrink-0">
                    @else
                        <div class="h-9 w-9 bg-gradient-to-br from-blue-600 to-indigo-700 text-white rounded-xl flex items-center justify-center font-bold text-sm shadow-sm flex-shrink-0">
                            <i class="fas fa-wifi"></i>
                        </div>
                    @endif
                    <div class="truncate">
                        <span class="font-display text-base font-extrabold text-slate-900 leading-tight block tracking-tight truncate">{{ $companyName }}</span>
                        <span class="text-[11px] font-medium text-slate-500 block truncate">ISP Billing &amp; Network Portal</span>
                    </div>
                </a>

                <!-- Center Nav -->
                <nav class="hidden md:flex items-center gap-7 text-sm font-medium text-slate-600">
                    <a href="#pilih-server" class="hover:text-blue-600 transition-colors">Pilih Server</a>
                    <a href="#fitur" class="hover:text-blue-600 transition-colors">Fitur Utama</a>
                    <a href="#statistik" class="hover:text-blue-600 transition-colors">Statistik</a>
                </nav>

                <!-- Right Actions -->
                <div class="flex items-center gap-2.5">
                    <span class="hidden sm:inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-slate-100 border border-slate-200 text-[11px] font-mono-code font-medium text-slate-600">
                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                        {{ $currentHost ?: 'localhost' }}
                    </span>
                    <a href="#pilih-server"
                       class="inline-flex items-center gap-2 px-4 py-2 text-xs sm:text-sm font-semibold text-white bg-slate-900 hover:bg-blue-700 rounded-xl shadow-sm transition-all duration-200 active:scale-[0.98]">
                        <i class="fas fa-right-to-bracket text-xs"></i>
                        <span>Pilih Login</span>
                    </a>
                </div>
            </div>
        </div>
    </header>

    <main>
        <!-- HERO + MULTI-SERVER LOGIN SELECTOR -->
        <section class="hero-surface relative border-b border-slate-200/80 pt-12 pb-16 sm:pt-16 sm:pb-24 overflow-hidden">
            <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 relative z-10">

                <!-- Hero Copy -->
                <div class="text-center max-w-3xl mx-auto mb-10 sm:mb-12">
                    <div class="inline-flex items-center gap-2 px-3.5 py-1.5 rounded-full bg-white/90 border border-slate-200 shadow-xs text-slate-700 text-xs font-semibold mb-5">
                        <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span>
                        <span>Multi-Server ISP Management Portal</span>
                        @if($activeServer)
                            <span class="text-slate-300">|</span>
                            <span class="font-mono-code text-blue-600">{{ $activeServer['host'] }}</span>
                        @endif
                    </div>

                    @if($companyProfile && $companyProfile->logo_path)
                        <div class="mb-5 flex justify-center">
                            <img src="{{ $companyProfile->logo_url }}"
                                 alt="{{ $companyName }}"
                                 class="h-16 w-16 sm:h-20 sm:w-20 object-contain drop-shadow-sm">
                        </div>
                    @endif

                    <h1 class="font-display text-3xl sm:text-5xl font-extrabold text-slate-900 tracking-tight leading-[1.15] mb-4">
                        Pilih Server Portal untuk
                        <span class="bg-gradient-to-r from-blue-600 via-indigo-600 to-emerald-600 bg-clip-text text-transparent">Masuk ke Dashboard</span>
                    </h1>

                    <p class="text-sm sm:text-base lg:text-lg text-slate-600 max-w-2xl mx-auto leading-relaxed">
                        Kelola pelanggan, tagihan bulanan otomatis, auto-isolir MikroTik, monitoring OLT, dan laporan keuangan {{ $companyName }}. Pilih server tujuan Anda di bawah ini.
                    </p>
                </div>

                <!-- SERVER PICKER CARDS -->
                <div id="pilih-server" class="scroll-mt-24 max-w-4xl mx-auto">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-5 sm:gap-6">
                        @foreach($portalServers as $server)
                            @php
                                $isBlue = ($server['accent'] ?? 'blue') === 'blue';
                                $cardBorder = $server['is_current']
                                    ? ($isBlue ? 'border-blue-500 ring-2 ring-blue-500/20' : 'border-emerald-500 ring-2 ring-emerald-500/20')
                                    : 'border-slate-200/90 hover:border-slate-300';
                                $iconBg = $isBlue
                                    ? 'bg-gradient-to-br from-blue-600 to-indigo-600 text-white shadow-blue-600/25'
                                    : 'bg-gradient-to-br from-emerald-600 to-teal-600 text-white shadow-emerald-600/25';
                                $badgeClass = $isBlue
                                    ? 'bg-blue-50 text-blue-700 border-blue-200'
                                    : 'bg-emerald-50 text-emerald-700 border-emerald-200';
                                $btnClass = $isBlue
                                    ? 'bg-blue-600 hover:bg-blue-700 text-white shadow-blue-600/20'
                                    : 'bg-emerald-600 hover:bg-emerald-700 text-white shadow-emerald-600/20';
                            @endphp
                            <div class="server-card bg-white rounded-2xl p-6 sm:p-7 border {{ $cardBorder }} shadow-lg shadow-slate-900/5 flex flex-col justify-between relative overflow-hidden">
                                <!-- Top subtle accent bar -->
                                <div class="absolute inset-x-0 top-0 h-1 {{ $isBlue ? 'bg-gradient-to-r from-blue-500 to-indigo-600' : 'bg-gradient-to-r from-emerald-500 to-teal-600' }}"></div>

                                <div>
                                    <div class="flex items-start justify-between gap-3 mb-5">
                                        <div class="w-12 h-12 rounded-2xl {{ $iconBg }} shadow-lg flex items-center justify-center text-lg flex-shrink-0">
                                            <i class="fas {{ $server['icon'] ?? 'fa-server' }}"></i>
                                        </div>
                                        <div class="flex flex-wrap items-center justify-end gap-1.5">
                                            <span class="inline-flex items-center px-2.5 py-1 rounded-full text-[11px] font-semibold border {{ $badgeClass }}">
                                                {{ $server['badge'] }}
                                            </span>
                                            @if($server['is_current'])
                                                <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[11px] font-semibold bg-slate-900 text-white">
                                                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-400 animate-pulse"></span>
                                                    Server Ini
                                                </span>
                                            @endif
                                        </div>
                                    </div>

                                    <h2 class="font-display text-xl font-extrabold text-slate-900 tracking-tight">
                                        {{ $server['name'] }}
                                    </h2>

                                    <div class="mt-2 mb-3 inline-flex items-center gap-2 px-3 py-1 rounded-lg bg-slate-50 border border-slate-200/80 text-xs font-mono-code text-slate-700">
                                        <i class="fas fa-globe text-slate-400 text-[11px]"></i>
                                        <span>{{ $server['host'] }}</span>
                                    </div>

                                    <p class="text-sm text-slate-600 leading-relaxed">
                                        {{ $server['description'] }}
                                    </p>
                                </div>

                                <div class="mt-6 pt-5 border-t border-slate-100">
                                    <a href="{{ $server['login_url'] }}"
                                       class="w-full inline-flex items-center justify-center gap-2.5 px-5 py-3.5 rounded-xl text-sm font-bold shadow-md transition-all duration-200 active:scale-[0.98] {{ $btnClass }}">
                                        <i class="fas fa-right-to-bracket text-xs"></i>
                                        <span>Login ke {{ $server['host'] }}</span>
                                        <i class="fas fa-arrow-right text-xs ml-auto opacity-80"></i>
                                    </a>
                                </div>
                            </div>
                        @endforeach
                    </div>

                    @if(!$isKnownServer)
                        <div class="mt-4 flex flex-col sm:flex-row items-center justify-between gap-3 px-4 py-3 rounded-xl bg-white/90 border border-slate-200 text-xs text-slate-600 shadow-xs">
                            <div class="flex items-center gap-2">
                                <span class="w-2 h-2 rounded-full bg-amber-500"></span>
                                <span>Anda sedang mengakses dari host lokal (<code class="font-mono-code font-semibold text-slate-800">{{ $currentHost ?: 'localhost' }}</code>).</span>
                            </div>
                            <a href="{{ route('login') }}" class="inline-flex items-center gap-1.5 font-semibold text-blue-600 hover:text-blue-700 whitespace-nowrap">
                                <span>Login ke Server Lokal</span>
                                <i class="fas fa-arrow-right text-[10px]"></i>
                            </a>
                        </div>
                    @endif
                </div>

            </div>
        </section>

        <!-- STATS BAR -->
        <section id="statistik" class="bg-white border-b border-slate-200/70 py-10">
            <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8">
                <div class="grid grid-cols-2 md:grid-cols-4 gap-5 lg:gap-8">
                    <div class="rounded-2xl bg-slate-50/80 border border-slate-200/70 p-5 text-center">
                        <p class="font-mono-code text-2xl sm:text-3xl font-bold text-slate-900 tracking-tight">{{ number_format($totalPelanggan) }}</p>
                        <p class="text-xs sm:text-sm font-medium text-slate-500 mt-1">Pelanggan Terdaftar</p>
                    </div>
                    <div class="rounded-2xl bg-slate-50/80 border border-slate-200/70 p-5 text-center">
                        <p class="font-mono-code text-2xl sm:text-3xl font-bold text-slate-900 tracking-tight">{{ number_format($totalPaket) }}</p>
                        <p class="text-xs sm:text-sm font-medium text-slate-500 mt-1">Paket Layanan Aktif</p>
                    </div>
                    <div class="rounded-2xl bg-slate-50/80 border border-slate-200/70 p-5 text-center">
                        <p class="font-mono-code text-2xl sm:text-3xl font-bold text-emerald-600 tracking-tight">{{ count($portalServers) }} Server</p>
                        <p class="text-xs sm:text-sm font-medium text-slate-500 mt-1">Akses Portal Terpadu</p>
                    </div>
                    <div class="rounded-2xl bg-slate-50/80 border border-slate-200/70 p-5 text-center">
                        <p class="font-mono-code text-2xl sm:text-3xl font-bold text-blue-600 tracking-tight">24/7</p>
                        <p class="text-xs sm:text-sm font-medium text-slate-500 mt-1">Monitoring &amp; Alert</p>
                    </div>
                </div>
            </div>
        </section>

        <!-- FEATURES SECTION -->
        <section id="fitur" class="py-16 sm:py-20 bg-slate-50/70">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">

                <div class="text-center max-w-2xl mx-auto mb-12">
                    <p class="text-xs font-bold uppercase tracking-widest text-blue-600 mb-2">Solusi Operasional ISP</p>
                    <h2 class="font-display text-2xl sm:text-3xl font-extrabold text-slate-900 tracking-tight">Satu Platform untuk Billing &amp; Jaringan</h2>
                    <p class="text-sm sm:text-base text-slate-600 mt-2">Dirancang agar tim admin, teknisi, dan penagih bekerja cepat tanpa berpindah banyak alat.</p>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                    <!-- Feature 1 -->
                    <div class="bg-white rounded-2xl p-6 border border-slate-200/80 shadow-xs hover:shadow-md hover:border-blue-300 transition-all duration-200 flex flex-col justify-between">
                        <div>
                            <div class="w-11 h-11 bg-blue-50 text-blue-600 rounded-xl flex items-center justify-center text-base mb-5">
                                <i class="fas fa-users"></i>
                            </div>
                            <h3 class="font-display text-lg font-bold text-slate-900 mb-2">Manajemen Pelanggan</h3>
                            <p class="text-sm text-slate-600 leading-relaxed">
                                Pengelolaan data pelanggan lengkap dengan akun PPPoE, paket historis, tanggal bayar, penagih, serta status aktif/isolir.
                            </p>
                        </div>
                        <div class="mt-5 pt-4 border-t border-slate-100 text-xs font-semibold text-blue-600">
                            Pencarian cepat &bull; Riwayat paket aman
                        </div>
                    </div>

                    <!-- Feature 2 -->
                    <div class="bg-white rounded-2xl p-6 border border-slate-200/80 shadow-xs hover:shadow-md hover:border-emerald-300 transition-all duration-200 flex flex-col justify-between">
                        <div>
                            <div class="w-11 h-11 bg-emerald-50 text-emerald-600 rounded-xl flex items-center justify-center text-base mb-5">
                                <i class="fas fa-file-invoice-dollar"></i>
                            </div>
                            <h3 class="font-display text-lg font-bold text-slate-900 mb-2">Tagihan Otomatis &amp; Auto-Isolir</h3>
                            <p class="text-sm text-slate-600 leading-relaxed">
                                Generate tagihan bulanan serentak atau bertahap sesuai tanggal bayar, verifikasi bukti transfer, hingga auto-isolir &amp; buka isolir otomatis saat lunas.
                            </p>
                        </div>
                        <div class="mt-5 pt-4 border-t border-slate-100 text-xs font-semibold text-emerald-600">
                            Jadwal fleksibel &bull; Invoice PDF
                        </div>
                    </div>

                    <!-- Feature 3 -->
                    <div class="bg-white rounded-2xl p-6 border border-slate-200/80 shadow-xs hover:shadow-md hover:border-sky-300 transition-all duration-200 flex flex-col justify-between">
                        <div>
                            <div class="w-11 h-11 bg-sky-50 text-sky-600 rounded-xl flex items-center justify-center text-base mb-5">
                                <i class="fas fa-map-location-dot"></i>
                            </div>
                            <h3 class="font-display text-lg font-bold text-slate-900 mb-2">Mapping ODP &amp; Distribusi</h3>
                            <p class="text-sm text-slate-600 leading-relaxed">
                                Pemetaan koordinat ODC, box ODP, kapasitas port, dan titik rumah pelanggan pada peta interaktif untuk memudahkan teknisi lapangan.
                            </p>
                        </div>
                        <div class="mt-5 pt-4 border-t border-slate-100 text-xs font-semibold text-sky-600">
                            Batch mapping &bull; Pantau slot ODP
                        </div>
                    </div>

                    <!-- Feature 4 -->
                    <div class="bg-white rounded-2xl p-6 border border-slate-200/80 shadow-xs hover:shadow-md hover:border-amber-300 transition-all duration-200 flex flex-col justify-between">
                        <div>
                            <div class="w-11 h-11 bg-amber-50 text-amber-600 rounded-xl flex items-center justify-center text-base mb-5">
                                <i class="fas fa-chart-line"></i>
                            </div>
                            <h3 class="font-display text-lg font-bold text-slate-900 mb-2">Laporan Keuangan</h3>
                            <p class="text-sm text-slate-600 leading-relaxed">
                                Rekap pendapatan tagihan &amp; non-tagihan, pencatatan pengeluaran operasional, grafik bulanan, dan laporan laba rugi siap ekspor.
                            </p>
                        </div>
                        <div class="mt-5 pt-4 border-t border-slate-100 text-xs font-semibold text-amber-600">
                            Export CSV &amp; PDF &bull; Rekap per penagih
                        </div>
                    </div>

                    <!-- Feature 5 -->
                    <div class="bg-white rounded-2xl p-6 border border-slate-200/80 shadow-xs hover:shadow-md hover:border-indigo-300 transition-all duration-200 flex flex-col justify-between">
                        <div>
                            <div class="w-11 h-11 bg-indigo-50 text-indigo-600 rounded-xl flex items-center justify-center text-base mb-5">
                                <i class="fas fa-network-wired"></i>
                            </div>
                            <h3 class="font-display text-lg font-bold text-slate-900 mb-2">MikroTik, OLT &amp; Bot Telegram</h3>
                            <p class="text-sm text-slate-600 leading-relaxed">
                                Sinkronisasi PPPoE MikroTik (mendukung API-SSL), monitoring OLT/ONU real-time, serta alert gangguan &amp; kontrol cepat via Bot Telegram.
                            </p>
                        </div>
                        <div class="mt-5 pt-4 border-t border-slate-100 text-xs font-semibold text-indigo-600">
                            Anti-flap alert &bull; Isolir 2 langkah
                        </div>
                    </div>

                    <!-- Feature 6 -->
                    <div class="bg-white rounded-2xl p-6 border border-slate-200/80 shadow-xs hover:shadow-md hover:border-slate-300 transition-all duration-200 flex flex-col justify-between">
                        <div>
                            <div class="w-11 h-11 bg-slate-100 text-slate-700 rounded-xl flex items-center justify-center text-base mb-5">
                                <i class="fas fa-shield-halved"></i>
                            </div>
                            <h3 class="font-display text-lg font-bold text-slate-900 mb-2">Hak Akses &amp; Audit Trail</h3>
                            <p class="text-sm text-slate-600 leading-relaxed">
                                Kontrol peran bertingkat (Admin, Operator, Penagih) dengan isolasi data per penagih dan pencatatan audit trail tanpa membocorkan secret.
                            </p>
                        </div>
                        <div class="mt-5 pt-4 border-t border-slate-100 text-xs font-semibold text-slate-600">
                            Role permission &bull; Log aktivitas aman
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- BOTTOM MULTI-SERVER CTA -->
        <section class="py-14 bg-white border-t border-slate-200/80">
            <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8">
                <div class="rounded-3xl p-8 sm:p-11 text-center text-white relative overflow-hidden shadow-xl"
                     style="background: linear-gradient(135deg, #0b1120 0%, #172554 55%, #1d4ed8 100%);">
                    <div class="absolute -top-20 -right-16 w-64 h-64 rounded-full bg-blue-500/20 blur-3xl pointer-events-none"></div>
                    <div class="absolute -bottom-24 -left-16 w-64 h-64 rounded-full bg-emerald-500/15 blur-3xl pointer-events-none"></div>

                    <div class="relative z-10">
                        <p class="text-xs font-bold uppercase tracking-widest text-sky-300 mb-2">Akses Cepat Portal</p>
                        <h2 class="font-display text-2xl sm:text-3xl font-extrabold mb-3 tracking-tight">Siap Memulai Operasional Hari Ini?</h2>
                        <p class="text-sm sm:text-base text-blue-100/90 max-w-xl mx-auto mb-7">
                            Pilih server tujuan Anda untuk langsung masuk ke dashboard manajemen {{ $companyName }}.
                        </p>
                        <div class="flex flex-col sm:flex-row items-center justify-center gap-3">
                            @foreach($portalServers as $server)
                                <a href="{{ $server['login_url'] }}"
                                   class="w-full sm:w-auto inline-flex items-center justify-center gap-2.5 px-6 py-3.5 rounded-xl text-sm font-bold transition shadow-md {{ ($server['accent'] ?? 'blue') === 'blue' ? 'bg-white text-slate-900 hover:bg-blue-50' : 'bg-emerald-500 text-white hover:bg-emerald-400' }}">
                                    <i class="fas {{ $server['icon'] ?? 'fa-server' }} text-xs"></i>
                                    <span>{{ $server['name'] }} ({{ $server['host'] }})</span>
                                    <i class="fas fa-arrow-right text-xs opacity-75"></i>
                                </a>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </main>

    <!-- FOOTER -->
    <footer class="bg-white border-t border-slate-200 py-8 px-4 sm:px-6 lg:px-8 text-slate-500 text-xs sm:text-sm">
        <div class="max-w-7xl mx-auto flex flex-col sm:flex-row items-center justify-between gap-4">
            <p>
                &copy; {{ date('Y') }} <span class="font-semibold text-slate-700">{{ $companyName }}</span>. All rights reserved.
            </p>
            <div class="flex flex-wrap items-center justify-center gap-4 text-xs">
                @foreach($portalServers as $index => $server)
                    @if($index > 0)
                        <span class="text-slate-300">&bull;</span>
                    @endif
                    <a href="{{ $server['login_url'] }}" class="font-medium text-slate-600 hover:text-blue-600 transition font-mono-code">
                        {{ $server['host'] }}
                    </a>
                @endforeach
            </div>
        </div>
    </footer>

</body>
</html>

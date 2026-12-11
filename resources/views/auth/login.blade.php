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
    <meta name="apple-mobile-web-app-title" content="WiFi Customer">

    @php
        $companyProfile = \App\Support\PortalServerHelper::safeCompanyProfile();
        $companyName = $companyProfile->nama_perusahaan ?? 'AndriNet';
        $faviconUrl = $companyProfile && $companyProfile->logo_url ? $companyProfile->logo_url : asset('icon-192x192.png');

        $portalData = \App\Support\PortalServerHelper::resolveServers();
        $portalServers = $portalData['servers'];
        $currentHost = $portalData['current_host'];
        $activeServer = $portalData['active_server'];
        $activeServerLabel = $activeServer
            ? ($activeServer['name'] . ' — ' . $activeServer['host'])
            : ($currentHost ?: 'localhost');
    @endphp

    <title>Login — {{ $companyName }} ({{ $activeServer['host'] ?? ($currentHost ?: 'Portal') }})</title>

    <!-- Favicon -->
    <link rel="icon" type="image/png" sizes="32x32" href="{{ $faviconUrl }}">
    <link rel="icon" type="image/png" sizes="16x16" href="{{ $faviconUrl }}">
    <link rel="apple-touch-icon" href="{{ $faviconUrl }}">
    <link rel="shortcut icon" href="{{ $faviconUrl }}">
    <link rel="manifest" href="{{ asset('manifest.json') }}">

    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=plus-jakarta-sans:500,600,700,800|inter:400,500,600,700|jetbrains-mono:500,600&display=swap" rel="stylesheet" />

    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>

    <!-- Font Awesome 6 -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

    <style>
        body { font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif; }
        h1, h2, h3, .font-display { font-family: 'Plus Jakarta Sans', 'Inter', sans-serif; }
        .font-mono-code { font-family: 'JetBrains Mono', ui-monospace, SFMono-Regular, monospace; }

        .brand-panel {
            background:
                radial-gradient(circle at 80% 18%, rgba(56, 189, 248, 0.22), transparent 40%),
                radial-gradient(circle at 18% 85%, rgba(16, 185, 129, 0.18), transparent 42%),
                linear-gradient(145deg, #070d1d 0%, #0f1f48 52%, #172554 100%);
        }
        .grid-overlay {
            background-image:
                linear-gradient(rgba(255, 255, 255, 0.04) 1px, transparent 1px),
                linear-gradient(90deg, rgba(255, 255, 255, 0.04) 1px, transparent 1px);
            background-size: 36px 36px;
        }
        .input-field {
            transition: border-color 0.18s ease, box-shadow 0.18s ease, background-color 0.18s ease;
            border: 1.5px solid #e2e8f0;
        }
        .input-field:focus {
            border-color: #2563eb;
            box-shadow: 0 0 0 3.5px rgba(37, 99, 235, 0.14);
            outline: none;
        }
        .btn-login {
            background: linear-gradient(135deg, #2563eb 0%, #1d4ed8 100%);
            transition: transform 0.18s ease, box-shadow 0.18s ease;
            box-shadow: 0 6px 18px rgba(37, 99, 235, 0.28);
        }
        .btn-login:hover:not(:disabled) {
            transform: translateY(-1px);
            box-shadow: 0 10px 24px rgba(37, 99, 235, 0.36);
        }
        .btn-login:disabled { opacity: 0.72; cursor: not-allowed; }
    </style>
</head>
<body class="antialiased bg-slate-50 text-slate-800">
    <div class="min-h-screen flex">

        <!-- ====== LEFT BRANDING PANEL (Desktop) ====== -->
        <aside class="hidden lg:flex lg:w-[48%] xl:w-1/2 brand-panel relative overflow-hidden text-white flex-col justify-between p-12 xl:p-14">
            <div class="grid-overlay absolute inset-0 pointer-events-none"></div>

            <!-- Top: Brand -->
            <div class="relative z-10 flex items-center justify-between">
                <a href="{{ route('welcome') }}" class="inline-flex items-center gap-3.5 text-white hover:opacity-90 transition-opacity">
                    @if($companyProfile && $companyProfile->logo_path)
                        <img src="{{ $companyProfile->logo_url }}" alt="{{ $companyName }}" class="h-11 w-11 object-contain rounded-xl bg-white/10 p-1">
                    @else
                        <div class="h-11 w-11 bg-blue-500/25 border border-blue-400/35 rounded-xl flex items-center justify-center">
                            <i class="fas fa-wifi text-white text-lg"></i>
                        </div>
                    @endif
                    <div>
                        <p class="font-display font-extrabold text-base text-white leading-tight">{{ $companyName }}</p>
                        <p class="text-blue-200/80 text-xs">ISP Billing &amp; Network Portal</p>
                    </div>
                </a>

                <a href="{{ route('welcome') }}"
                   class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-white/10 hover:bg-white/15 border border-white/15 text-xs font-medium text-blue-100 transition">
                    <i class="fas fa-arrow-left text-[10px]"></i>
                    <span>Beranda</span>
                </a>
            </div>

            <!-- Middle: Headline + Active Server Card + Highlights -->
            <div class="relative z-10 my-auto py-10 max-w-md">
                <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-white/10 border border-white/15 text-xs font-semibold text-sky-200 mb-5">
                    <span class="w-2 h-2 rounded-full bg-emerald-400 animate-pulse"></span>
                    <span>Terhubung ke</span>
                    <span class="font-mono-code text-white">{{ $activeServer['host'] ?? ($currentHost ?: 'localhost') }}</span>
                </div>

                <h1 class="font-display text-3xl xl:text-4xl font-extrabold text-white leading-[1.18] tracking-tight mb-3">
                    Selamat Datang Kembali di
                    <span class="text-sky-300">{{ $companyName }}</span>
                </h1>

                <p class="text-blue-100/85 text-sm leading-relaxed mb-8">
                    Masuk menggunakan akun administrator, operator, atau penagih resmi untuk mengelola tagihan, pelanggan, dan perangkat jaringan.
                </p>

                <!-- Server Info Card -->
                <div class="rounded-2xl p-5 space-y-4 shadow-2xl"
                     style="background: rgba(255, 255, 255, 0.08); backdrop-filter: blur(14px); border: 1px solid rgba(255, 255, 255, 0.16);">
                    <div class="flex items-center gap-3">
                        <div class="h-9 w-9 rounded-xl bg-emerald-500/20 border border-emerald-400/30 flex items-center justify-center text-emerald-300 flex-shrink-0">
                            <i class="fas fa-shield-halved text-sm"></i>
                        </div>
                        <div class="min-w-0">
                            <p class="text-white text-sm font-bold truncate">{{ $activeServerLabel }}</p>
                            <p class="text-blue-200/80 text-xs">Sesi terenkripsi &bull; Multi-Role Access</p>
                        </div>
                    </div>

                    <div class="grid grid-cols-3 gap-2 pt-3 border-t border-white/10 text-[11px] text-blue-100/90">
                        <div class="flex items-center gap-1.5">
                            <i class="fas fa-check-circle text-emerald-400"></i>
                            <span>Billing Auto</span>
                        </div>
                        <div class="flex items-center gap-1.5">
                            <i class="fas fa-check-circle text-emerald-400"></i>
                            <span>MikroTik/OLT</span>
                        </div>
                        <div class="flex items-center gap-1.5">
                            <i class="fas fa-check-circle text-emerald-400"></i>
                            <span>Bot Telegram</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Bottom: Copyright -->
            <div class="relative z-10 flex items-center justify-between text-xs text-blue-200/70">
                <span>&copy; {{ date('Y') }} {{ $companyName }}</span>
                <span class="font-mono-code">WiFi Management</span>
            </div>
        </aside>

        <!-- ====== RIGHT PANEL: Login Form & Server Switcher ====== -->
        <main class="w-full lg:w-[52%] xl:w-1/2 flex flex-col justify-center px-5 sm:px-10 lg:px-14 xl:px-20 py-10 bg-white">
            <div class="max-w-md w-full mx-auto">

                <!-- Top Navigation (Mobile) -->
                <div class="flex items-center justify-between lg:hidden mb-6">
                    <a href="{{ route('welcome') }}" class="inline-flex items-center gap-2 text-xs sm:text-sm font-semibold text-slate-500 hover:text-slate-900 transition">
                        <i class="fas fa-arrow-left text-xs"></i>
                        <span>Kembali ke Beranda</span>
                    </a>
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-slate-100 border border-slate-200 text-[11px] font-mono-code text-slate-600">
                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                        {{ $currentHost ?: 'localhost' }}
                    </span>
                </div>

                <!-- Mobile Brand Header -->
                <div class="lg:hidden flex items-center gap-3.5 mb-7">
                    @if($companyProfile && $companyProfile->logo_path)
                        <img src="{{ $companyProfile->logo_url }}" alt="{{ $companyName }}" class="h-12 w-12 object-contain rounded-xl border border-slate-200 p-1">
                    @else
                        <div class="h-12 w-12 bg-gradient-to-br from-blue-600 to-indigo-700 rounded-xl flex items-center justify-center shadow-sm">
                            <i class="fas fa-wifi text-white text-lg"></i>
                        </div>
                    @endif
                    <div>
                        <h1 class="font-display text-lg font-extrabold text-slate-900 leading-tight">{{ $companyName }}</h1>
                        <p class="text-slate-500 text-xs">ISP Billing &amp; Network Portal</p>
                    </div>
                </div>

                <!-- Server Switcher -->
                <div class="mb-7 rounded-2xl border border-slate-200 bg-slate-50/90 p-3">
                    <div class="flex items-center justify-between px-1 mb-2.5">
                        <span class="text-[11px] font-bold uppercase tracking-wider text-slate-500">
                            <i class="fas fa-server mr-1 text-slate-400"></i>Server Portal Tujuan
                        </span>
                        <span class="text-[11px] text-slate-400">Klik untuk pindah server</span>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                        @foreach($portalServers as $server)
                            @php
                                $isBlue = ($server['accent'] ?? 'blue') === 'blue';
                                $activeClasses = $isBlue
                                    ? 'bg-white border-blue-500 ring-2 ring-blue-500/15 shadow-xs'
                                    : 'bg-white border-emerald-500 ring-2 ring-emerald-500/15 shadow-xs';
                                $inactiveClasses = 'bg-slate-100/70 border-transparent hover:bg-white hover:border-slate-200';
                            @endphp
                            <a href="{{ $server['login_url'] }}"
                               class="group flex items-center justify-between gap-2 px-3 py-2.5 rounded-xl border transition-all {{ $server['is_current'] ? $activeClasses : $inactiveClasses }}">
                                <div class="min-w-0">
                                    <div class="flex items-center gap-1.5">
                                        <span class="w-2 h-2 rounded-full flex-shrink-0 {{ $server['is_current'] ? 'bg-emerald-500 animate-pulse' : 'bg-slate-300 group-hover:bg-slate-400' }}"></span>
                                        <span class="text-xs font-bold text-slate-900 truncate">{{ $server['name'] }}</span>
                                    </div>
                                    <p class="text-[11px] font-mono-code text-slate-500 truncate mt-0.5">{{ $server['host'] }}</p>
                                </div>
                                @if($server['is_current'])
                                    <span class="text-[10px] font-bold px-2 py-0.5 rounded-md {{ $isBlue ? 'bg-blue-50 text-blue-700' : 'bg-emerald-50 text-emerald-700' }} flex-shrink-0">
                                        Aktif
                                    </span>
                                @else
                                    <i class="fas fa-arrow-up-right-from-square text-[10px] text-slate-400 group-hover:text-blue-600 flex-shrink-0"></i>
                                @endif
                            </a>
                        @endforeach
                    </div>
                </div>

                <!-- Form Header -->
                <div class="mb-6">
                    <h2 class="font-display text-2xl sm:text-3xl font-extrabold text-slate-900 tracking-tight">Masuk ke Dashboard</h2>
                    <p class="text-slate-500 text-sm mt-1">
                        Login untuk <span class="font-mono-code font-semibold text-slate-700">{{ $activeServer['host'] ?? ($currentHost ?: 'localhost') }}</span>
                    </p>
                </div>

                <!-- Session Status / Error Alerts -->
                @if (session('status'))
                    <div class="mb-5 rounded-xl bg-emerald-50 border border-emerald-200 p-4 text-sm text-emerald-800 flex items-center gap-2.5">
                        <i class="fas fa-check-circle text-emerald-600"></i>
                        <span>{{ session('status') }}</span>
                    </div>
                @endif

                @if ($errors && $errors->any())
                    <div class="mb-5 rounded-xl bg-rose-50 border border-rose-200 p-4" role="alert">
                        <div class="flex items-start gap-3">
                            <div class="h-5 w-5 bg-rose-100 rounded-full flex items-center justify-center flex-shrink-0 mt-0.5">
                                <i class="fas fa-exclamation text-rose-600 text-[11px]"></i>
                            </div>
                            <ul class="text-sm text-rose-700 space-y-0.5">
                                @foreach ($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        </div>
                    </div>
                @endif

                <!-- Login Form -->
                <form method="POST" action="{{ route('login') }}" id="loginForm" class="space-y-5">
                    @csrf

                    <!-- Email -->
                    <div>
                        <label for="email" class="block text-sm font-semibold text-slate-700 mb-1.5">Alamat Email</label>
                        <div class="relative">
                            <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none">
                                <i class="fas fa-envelope text-slate-400 text-sm"></i>
                            </div>
                            <input
                                id="email"
                                name="email"
                                type="email"
                                autocomplete="email"
                                required
                                autofocus
                                class="input-field block w-full pl-10 pr-4 py-3 rounded-xl bg-slate-50 text-slate-900 text-sm placeholder-slate-400 focus:bg-white"
                                placeholder="admin@andrinet.id"
                                value="{{ old('email') }}"
                            >
                        </div>
                    </div>

                    <!-- Password -->
                    <div>
                        <label for="password" class="block text-sm font-semibold text-slate-700 mb-1.5">Password</label>
                        <div class="relative">
                            <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none">
                                <i class="fas fa-lock text-slate-400 text-sm"></i>
                            </div>
                            <input
                                id="password"
                                name="password"
                                type="password"
                                autocomplete="current-password"
                                required
                                class="input-field block w-full pl-10 pr-11 py-3 rounded-xl bg-slate-50 text-slate-900 text-sm placeholder-slate-400 focus:bg-white"
                                placeholder="Masukkan password Anda"
                            >
                            <button type="button"
                                    onclick="togglePassword()"
                                    aria-label="Tampilkan atau sembunyikan password"
                                    class="absolute inset-y-0 right-0 pr-3.5 flex items-center text-slate-400 hover:text-slate-700 transition">
                                <i id="eyeIcon" class="fas fa-eye text-sm"></i>
                            </button>
                        </div>
                    </div>

                    <!-- Remember me -->
                    <div class="flex items-center justify-between">
                        <label class="flex items-center gap-2 cursor-pointer select-none">
                            <input id="remember"
                                   name="remember"
                                   type="checkbox"
                                   class="h-4 w-4 rounded text-blue-600 border-slate-300 focus:ring-blue-500"
                                   @checked(old('remember'))>
                            <span class="text-sm text-slate-600">Ingat sesi login saya</span>
                        </label>
                    </div>

                    <!-- Submit -->
                    <button type="submit"
                            id="submitBtn"
                            class="btn-login w-full flex justify-center items-center gap-2.5 py-3.5 px-4 rounded-xl text-sm font-bold text-white">
                        <span id="buttonText">Masuk ke Dashboard</span>
                        <i id="buttonIcon" class="fas fa-arrow-right text-xs"></i>
                        <svg id="buttonSpinner" class="h-4 w-4 animate-spin hidden" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                        </svg>
                    </button>
                </form>

                <!-- Footer -->
                <div class="mt-8 pt-6 border-t border-slate-100 flex flex-col sm:flex-row items-center justify-between gap-2 text-xs text-slate-400">
                    <span>&copy; {{ date('Y') }} {{ $companyName }}</span>
                    <a href="{{ route('welcome') }}" class="text-slate-500 hover:text-blue-600 font-medium transition">
                        Lihat semua server portal
                    </a>
                </div>
            </div>
        </main>
    </div>

    <script>
        function togglePassword() {
            const pwd = document.getElementById('password');
            const icon = document.getElementById('eyeIcon');
            if (!pwd || !icon) return;

            if (pwd.type === 'password') {
                pwd.type = 'text';
                icon.classList.replace('fa-eye', 'fa-eye-slash');
            } else {
                pwd.type = 'password';
                icon.classList.replace('fa-eye-slash', 'fa-eye');
            }
        }

        document.getElementById('loginForm')?.addEventListener('submit', function () {
            const btn = document.getElementById('submitBtn');
            const text = document.getElementById('buttonText');
            const icon = document.getElementById('buttonIcon');
            const spinner = document.getElementById('buttonSpinner');
            if (btn) btn.disabled = true;
            if (text) text.textContent = 'Memproses...';
            icon?.classList.add('hidden');
            spinner?.classList.remove('hidden');
        });
    </script>
</body>
</html>

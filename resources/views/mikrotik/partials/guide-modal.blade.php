{{-- Modal Panduan Lengkap MikroTik (4 Tab Interaktif + Toggle RouterOS v7 & v6) --}}
<div x-data="{
        show: false,
        tab: 'public-ssl',
        ros: 'v7',
        copiedKey: null,
        copyText(key, text) {
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(text).then(() => {
                    this.copiedKey = key;
                    setTimeout(() => { if (this.copiedKey === key) this.copiedKey = null; }, 1800);
                });
            }
        }
     }"
     x-show="show"
     x-on:open-guide-mikrotik.window="show = true; if ($event.detail && $event.detail.tab) { tab = $event.detail.tab; }"
     x-on:open-modal.window="if ($event.detail === 'guide-modal') show = true"
     x-on:keydown.escape.window="show = false"
     class="fixed inset-0 z-50 overflow-y-auto"
     role="dialog"
     aria-modal="true"
     style="display: none;">

    {{-- Backdrop --}}
    <div x-show="show"
         x-transition:enter="ease-out duration-200"
         x-transition:enter-start="opacity-0"
         x-transition:enter-end="opacity-100"
         x-transition:leave="ease-in duration-150"
         x-transition:leave-start="opacity-100"
         x-transition:leave-end="opacity-0"
         x-on:click="show = false"
         class="fixed inset-0 bg-slate-900/60"></div>

    <div class="flex min-h-full items-center justify-center p-4">
        <div x-show="show"
             x-transition:enter="ease-out duration-200"
             x-transition:enter-start="opacity-0 translate-y-3 sm:scale-95"
             x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100"
             x-transition:leave="ease-in duration-150"
             x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100"
             x-transition:leave-end="opacity-0 translate-y-3 sm:scale-95"
             class="relative w-full max-w-4xl rounded-2xl bg-white shadow-2xl border border-gray-200 overflow-hidden">

            {{-- Header --}}
            <div class="bg-gradient-to-r from-indigo-600 to-blue-600 px-6 py-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-white">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-xl bg-white/15 flex items-center justify-center text-lg flex-shrink-0">
                        <i class="fas fa-book-open"></i>
                    </div>
                    <div>
                        <h3 class="text-base sm:text-lg font-bold">Panduan Lengkap Integrasi &amp; Keamanan MikroTik</h3>
                        <p class="text-xs text-indigo-100">Mendukung <strong>RouterOS v7</strong> &amp; <strong>RouterOS v6</strong> — pilih versi MikroTik Anda di bawah</p>
                    </div>
                </div>
                <div class="flex items-center gap-2 self-end sm:self-auto">
                    {{-- Pemilih Versi RouterOS --}}
                    <div class="inline-flex rounded-xl p-1" style="background-color: rgba(15,23,42,0.35);">
                        <button type="button" x-on:click="ros = 'v7'"
                                :style="ros === 'v7' ? 'background-color:#ffffff;color:#312e81;' : 'color:#e0e7ff;'"
                                class="px-3 py-1 rounded-lg text-xs font-bold transition">
                            RouterOS v7
                        </button>
                        <button type="button" x-on:click="ros = 'v6'"
                                :style="ros === 'v6' ? 'background-color:#ffffff;color:#312e81;' : 'color:#e0e7ff;'"
                                class="px-3 py-1 rounded-lg text-xs font-bold transition">
                            RouterOS v6
                        </button>
                    </div>
                    <button type="button" x-on:click="show = false" class="w-8 h-8 rounded-lg bg-white/15 hover:bg-white/25 flex items-center justify-center transition">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
            </div>

            {{-- Tabs --}}
            <div class="border-b border-gray-200 bg-gray-50 px-4 sm:px-6 flex gap-1 overflow-x-auto">
                <button type="button" x-on:click="tab = 'public-ssl'"
                        :class="tab === 'public-ssl' ? 'border-indigo-600 text-indigo-700 bg-white' : 'border-transparent text-gray-600 hover:text-gray-900'"
                        class="px-4 py-3 text-xs sm:text-sm font-semibold border-b-2 whitespace-nowrap transition">
                    <i class="fas fa-lock mr-1.5"></i>1. IP Publik &amp; API-SSL (8729)
                </button>
                <button type="button" x-on:click="tab = 'user-isolir'"
                        :class="tab === 'user-isolir' ? 'border-indigo-600 text-indigo-700 bg-white' : 'border-transparent text-gray-600 hover:text-gray-900'"
                        class="px-4 py-3 text-xs sm:text-sm font-semibold border-b-2 whitespace-nowrap transition">
                    <i class="fas fa-user-shield mr-1.5"></i>2. User API &amp; Profile Isolir
                </button>
                <button type="button" x-on:click="tab = 'vpn'"
                        :class="tab === 'vpn' ? 'border-indigo-600 text-indigo-700 bg-white' : 'border-transparent text-gray-600 hover:text-gray-900'"
                        class="px-4 py-3 text-xs sm:text-sm font-semibold border-b-2 whitespace-nowrap transition">
                    <i class="fas fa-project-diagram mr-1.5"></i>3. Jalur VPN (v7 &amp; v6)
                </button>
                <button type="button" x-on:click="tab = 'troubleshoot'"
                        :class="tab === 'troubleshoot' ? 'border-indigo-600 text-indigo-700 bg-white' : 'border-transparent text-gray-600 hover:text-gray-900'"
                        class="px-4 py-3 text-xs sm:text-sm font-semibold border-b-2 whitespace-nowrap transition">
                    <i class="fas fa-stethoscope mr-1.5"></i>4. Tes Port &amp; Troubleshooting
                </button>
            </div>

            {{-- Body --}}
            <div class="p-6 max-h-[66vh] overflow-y-auto space-y-5 text-sm text-gray-700">

                {{-- Indikator Versi Aktif --}}
                <div class="flex items-center justify-between rounded-xl px-4 py-2.5 text-xs border"
                     :class="ros === 'v7' ? 'bg-indigo-50 border-indigo-200 text-indigo-900' : 'bg-amber-50 border-amber-200 text-amber-950'">
                    <div>
                        <i class="fas fa-microchip mr-1.5"></i>
                        Menampilkan perintah untuk: <strong x-text="ros === 'v7' ? 'MikroTik RouterOS v7 (v7.x)' : 'MikroTik RouterOS v6 (v6.43+)'"></strong>
                    </div>
                    <button type="button" x-on:click="ros = (ros === 'v7' ? 'v6' : 'v7')" class="font-bold underline">
                        Ganti ke <span x-text="ros === 'v7' ? 'RouterOS v6' : 'RouterOS v7'"></span>
                    </button>
                </div>

                {{-- TAB 1: IP PUBLIK & API-SSL --}}
                <div x-show="tab === 'public-ssl'" class="space-y-4">
                    <div class="bg-amber-50 border-l-4 border-amber-500 p-3.5 rounded-r-xl text-xs text-amber-950">
                        <strong>Wajib Keamanan IP Publik:</strong> Jangan membuka port API (<code class="font-mono">8728</code>/<code class="font-mono">8729</code>) ke seluruh internet (<code class="font-mono">0.0.0.0/0</code>). Selalu pakai <strong>API-SSL (8729)</strong> dan batasi <code class="font-mono">address</code> hanya untuk IP server hosting/VPS Anda!
                    </div>

                    @php
                        $cmdCheckIp = "curl -s https://api.ipify.org; echo";
                        $cmdApiSslV7 = "# RouterOS v7 — Buat sertifikat TLS & aktifkan API-SSL (8729)\n/certificate add name=api-ssl-cert common-name=mikrotik-api days-valid=3650 key-usage=tls-server\n/certificate sign api-ssl-cert\n/ip service set api-ssl disabled=no port=8729 certificate=api-ssl-cert address=<IP_SERVER_HOSTING>/32";
                        $cmdApiSslV6 = "# RouterOS v6 — Buat sertifikat & aktifkan API-SSL (8729)\n/certificate add name=api-ssl-cert common-name=mikrotik-api days-valid=3650\n/certificate sign api-ssl-cert\n/ip service set api-ssl disabled=no port=8729 certificate=api-ssl-cert address=<IP_SERVER_HOSTING>/32\n\n# Catatan: Jika pakai jaringan LAN / VPN (bukan IP publik), boleh juga pakai port 8728:\n# /ip service set api disabled=no port=8728 address=<IP_SERVER_LOKAL>/32";
                    @endphp

                    <div class="border border-gray-200 rounded-xl overflow-hidden">
                        <div class="bg-gray-50 px-4 py-2.5 border-b border-gray-200 flex items-center justify-between">
                            <span class="text-xs font-bold text-gray-800">Langkah 1 — Cek IP Keluar Server Hosting/VPS (di SSH Server)</span>
                            <button type="button" x-on:click="copyText('chk_ip', @js($cmdCheckIp))"
                                    class="px-2.5 py-1 text-xs font-semibold rounded-lg border border-gray-300 bg-white hover:bg-gray-100 text-gray-700">
                                <i class="fas" :class="copiedKey === 'chk_ip' ? 'fa-check text-green-600' : 'fa-copy'"></i>
                                <span x-text="copiedKey === 'chk_ip' ? 'Disalin' : 'Salin'"></span>
                            </button>
                        </div>
                        <pre style="background-color:#0f172a;color:#7dd3fc;" class="p-4 text-xs font-mono overflow-x-auto leading-relaxed">{{ $cmdCheckIp }}</pre>
                    </div>

                    {{-- V7 --}}
                    <div x-show="ros === 'v7'" class="border border-gray-200 rounded-xl overflow-hidden">
                        <div class="bg-gray-50 px-4 py-2.5 border-b border-gray-200 flex items-center justify-between">
                            <span class="text-xs font-bold text-gray-800">Langkah 2 (RouterOS v7) — Aktifkan API-SSL (8729) &amp; Whitelist IP</span>
                            <button type="button" x-on:click="copyText('api_ssl_v7', @js($cmdApiSslV7))"
                                    class="px-2.5 py-1 text-xs font-semibold rounded-lg border border-gray-300 bg-white hover:bg-gray-100 text-gray-700">
                                <i class="fas" :class="copiedKey === 'api_ssl_v7' ? 'fa-check text-green-600' : 'fa-copy'"></i>
                                <span x-text="copiedKey === 'api_ssl_v7' ? 'Disalin' : 'Salin'"></span>
                            </button>
                        </div>
                        <pre style="background-color:#0f172a;color:#86efac;" class="p-4 text-xs font-mono overflow-x-auto leading-relaxed">{{ $cmdApiSslV7 }}</pre>
                    </div>

                    {{-- V6 --}}
                    <div x-show="ros === 'v6'" class="border border-gray-200 rounded-xl overflow-hidden">
                        <div class="bg-gray-50 px-4 py-2.5 border-b border-gray-200 flex items-center justify-between">
                            <span class="text-xs font-bold text-gray-800">Langkah 2 (RouterOS v6) — Aktifkan API-SSL (8729) &amp; Whitelist IP</span>
                            <button type="button" x-on:click="copyText('api_ssl_v6', @js($cmdApiSslV6))"
                                    class="px-2.5 py-1 text-xs font-semibold rounded-lg border border-gray-300 bg-white hover:bg-gray-100 text-gray-700">
                                <i class="fas" :class="copiedKey === 'api_ssl_v6' ? 'fa-check text-green-600' : 'fa-copy'"></i>
                                <span x-text="copiedKey === 'api_ssl_v6' ? 'Disalin' : 'Salin'"></span>
                            </button>
                        </div>
                        <pre style="background-color:#0f172a;color:#86efac;" class="p-4 text-xs font-mono overflow-x-auto leading-relaxed">{{ $cmdApiSslV6 }}</pre>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3 text-xs">
                        <div class="bg-blue-50 border border-blue-200 rounded-xl p-3">
                            <p class="font-bold text-blue-900 mb-1">Setting di Form Tambah/Edit Router</p>
                            <p class="text-blue-800">Isi Port <strong>8729</strong>, centang <strong>Gunakan API-SSL (TLS)</strong>, dan <strong>matikan</strong> <em>Verifikasi Sertifikat SSL</em> jika memakai sertifikat self-signed MikroTik.</p>
                        </div>
                        <div class="bg-green-50 border border-green-200 rounded-xl p-3">
                            <p class="font-bold text-green-900 mb-1">Cek `.env` Server</p>
                            <p class="text-green-800">Pastikan <code class="font-mono font-bold">MIKROTIK_TESTING_MODE=false</code> lalu jalankan <code class="font-mono">php artisan config:clear</code> agar terhubung ke router asli.</p>
                        </div>
                    </div>
                </div>

                {{-- TAB 2: USER API & PROFILE ISOLIR --}}
                <div x-show="tab === 'user-isolir'" class="space-y-4">
                    @php
                        $cmdUserV7 = "# RouterOS v7 — Buat user khusus API (non-admin)\n/user group add name=billing-api policy=api,read,write\n/user add name=billing_bot group=billing-api password=\"GantiPasswordKuat123!\"";
                        $cmdUserV6 = "# RouterOS v6 — Buat user khusus API (non-admin)\n/user group add name=billing-api policy=api,read,write,!local,!telnet,!ssh,!ftp,!reboot,!policy,!test,!winbox,!password,!web,!sniff,!sensitive,!romon\n/user add name=billing_bot group=billing-api password=\"GantiPasswordKuat123!\"";
                        $cmdProfileIsolir = "# Berlaku untuk RouterOS v6 & v7 — Buat PPP Profile ISOLIR + Firewall Blokir\n/ppp profile add name=ISOLIR address-list=ISOLIR_LIST rate-limit=128k/128k comment=\"Profile Isolir Billing\"\n/ip firewall filter add chain=forward src-address-list=ISOLIR_LIST protocol=udp dst-port=53 action=accept comment=\"Allow DNS Isolir\"\n/ip firewall filter add chain=forward src-address-list=ISOLIR_LIST action=drop comment=\"Blokir Internet Pelanggan Isolir\"";
                    @endphp

                    <div x-show="ros === 'v7'" class="border border-gray-200 rounded-xl overflow-hidden">
                        <div class="bg-gray-50 px-4 py-2.5 border-b border-gray-200 flex items-center justify-between">
                            <span class="text-xs font-bold text-gray-800">1. Buat User Khusus API (RouterOS v7)</span>
                            <button type="button" x-on:click="copyText('usr_v7', @js($cmdUserV7))"
                                    class="px-2.5 py-1 text-xs font-semibold rounded-lg border border-gray-300 bg-white hover:bg-gray-100 text-gray-700">
                                <i class="fas" :class="copiedKey === 'usr_v7' ? 'fa-check text-green-600' : 'fa-copy'"></i>
                                <span x-text="copiedKey === 'usr_v7' ? 'Disalin' : 'Salin'"></span>
                            </button>
                        </div>
                        <pre style="background-color:#0f172a;color:#86efac;" class="p-4 text-xs font-mono overflow-x-auto leading-relaxed">{{ $cmdUserV7 }}</pre>
                    </div>

                    <div x-show="ros === 'v6'" class="border border-gray-200 rounded-xl overflow-hidden">
                        <div class="bg-gray-50 px-4 py-2.5 border-b border-gray-200 flex items-center justify-between">
                            <span class="text-xs font-bold text-gray-800">1. Buat User Khusus API (RouterOS v6)</span>
                            <button type="button" x-on:click="copyText('usr_v6', @js($cmdUserV6))"
                                    class="px-2.5 py-1 text-xs font-semibold rounded-lg border border-gray-300 bg-white hover:bg-gray-100 text-gray-700">
                                <i class="fas" :class="copiedKey === 'usr_v6' ? 'fa-check text-green-600' : 'fa-copy'"></i>
                                <span x-text="copiedKey === 'usr_v6' ? 'Disalin' : 'Salin'"></span>
                            </button>
                        </div>
                        <pre style="background-color:#0f172a;color:#86efac;" class="p-4 text-xs font-mono overflow-x-auto leading-relaxed">{{ $cmdUserV6 }}</pre>
                    </div>

                    <div class="border border-gray-200 rounded-xl overflow-hidden">
                        <div class="bg-gray-50 px-4 py-2.5 border-b border-gray-200 flex items-center justify-between">
                            <span class="text-xs font-bold text-gray-800">2. Buat PPP Profile ISOLIR (Berlaku untuk v6 &amp; v7)</span>
                            <button type="button" x-on:click="copyText('prof_iso', @js($cmdProfileIsolir))"
                                    class="px-2.5 py-1 text-xs font-semibold rounded-lg border border-gray-300 bg-white hover:bg-gray-100 text-gray-700">
                                <i class="fas" :class="copiedKey === 'prof_iso' ? 'fa-check text-green-600' : 'fa-copy'"></i>
                                <span x-text="copiedKey === 'prof_iso' ? 'Disalin' : 'Salin'"></span>
                            </button>
                        </div>
                        <pre style="background-color:#0f172a;color:#86efac;" class="p-4 text-xs font-mono overflow-x-auto leading-relaxed">{{ $cmdProfileIsolir }}</pre>
                    </div>

                    <div class="bg-indigo-50 border border-indigo-200 rounded-xl p-3.5 text-xs text-indigo-900 space-y-1">
                        <p class="font-bold">Cara Kerja Isolir &amp; Unisolir di Aplikasi:</p>
                        <p>• Saat pelanggan diisolir (manual, auto-isolir, atau Bot Telegram <code class="font-mono">/isolir</code>), sistem menyimpan <strong>profile asli</strong> ke <code class="font-mono">isolir_logs</code>, mengganti profile ke <strong>Profile Isolir</strong> router, lalu memutus sesi aktif (<em>kick</em>).</p>
                        <p>• Saat lunas / di-unisolir, sistem mengembalikan <strong>profile asli semula</strong> secara otomatis.</p>
                    </div>
                </div>

                {{-- TAB 3: JALUR VPN (V7 WIREGUARD & V6 L2TP/IPSEC) --}}
                <div x-show="tab === 'vpn'" class="space-y-4">
                    @php
                        $cmdWgV7 = "# RouterOS v7 — WireGuard VPN ke VPS (paling cepat & ringan)\n/interface wireguard add name=wg-vps listen-port=51820\n/interface wireguard print\n/ip address add address=10.88.0.2/24 interface=wg-vps\n/interface wireguard peers add interface=wg-vps \\\n  public-key=\"<VPS_PUBLIC_KEY>\" \\\n  endpoint-address=<IP_VPS> \\\n  endpoint-port=51820 \\\n  allowed-address=10.88.0.1/32 \\\n  persistent-keepalive=25s";
                        $cmdL2tpV6 = "# RouterOS v6 — L2TP/IPsec Client ke VPS (karena v6 belum ada WireGuard)\n/interface l2tp-client add name=l2tp-vps \\\n  connect-to=<IP_VPS> \\\n  user=mikrotik-kantor \\\n  password=\"PasswordVpnKuat123!\" \\\n  use-ipsec=yes \\\n  ipsec-secret=\"SecretIpsecKuat123!\" \\\n  allow=mschap2 \\\n  disabled=no\n\n# Setelah status Running (R), tambahkan NAT jika VPS juga mengakses OLT di LAN:\n/ip firewall nat add chain=srcnat src-address=10.88.0.1 dst-address=192.168.100.0/24 action=masquerade comment=\"NAT VPS ke OLT LAN\"";
                    @endphp

                    <div x-show="ros === 'v7'" class="space-y-3">
                        <div class="bg-indigo-50 border-l-4 border-indigo-500 p-3.5 rounded-r-xl text-xs text-indigo-900">
                            <strong>RouterOS v7:</strong> Gunakan <strong>WireGuard</strong> — sangat stabil, hemat CPU, dan otomatis reconnect walau MikroTik tanpa IP publik.
                        </div>
                        <div class="border border-gray-200 rounded-xl overflow-hidden">
                            <div class="bg-gray-50 px-4 py-2.5 border-b border-gray-200 flex items-center justify-between">
                                <span class="text-xs font-bold text-gray-800">Setup WireGuard di MikroTik (RouterOS v7)</span>
                                <button type="button" x-on:click="copyText('wg_v7', @js($cmdWgV7))"
                                        class="px-2.5 py-1 text-xs font-semibold rounded-lg border border-gray-300 bg-white hover:bg-gray-100 text-gray-700">
                                    <i class="fas" :class="copiedKey === 'wg_v7' ? 'fa-check text-green-600' : 'fa-copy'"></i>
                                    <span x-text="copiedKey === 'wg_v7' ? 'Disalin' : 'Salin'"></span>
                                </button>
                            </div>
                            <pre style="background-color:#0f172a;color:#86efac;" class="p-4 text-xs font-mono overflow-x-auto leading-relaxed">{{ $cmdWgV7 }}</pre>
                        </div>
                    </div>

                    <div x-show="ros === 'v6'" class="space-y-3">
                        <div class="bg-amber-50 border-l-4 border-amber-500 p-3.5 rounded-r-xl text-xs text-amber-950">
                            <strong>RouterOS v6:</strong> WireGuard belum tersedia di v6, jadi gunakan <strong>L2TP/IPsec</strong> (atau OpenVPN) untuk menghubungkan MikroTik kantor ke VPS secara terenkripsi.
                        </div>
                        <div class="border border-gray-200 rounded-xl overflow-hidden">
                            <div class="bg-gray-50 px-4 py-2.5 border-b border-gray-200 flex items-center justify-between">
                                <span class="text-xs font-bold text-gray-800">Setup L2TP/IPsec Client di MikroTik (RouterOS v6)</span>
                                <button type="button" x-on:click="copyText('l2tp_v6', @js($cmdL2tpV6))"
                                        class="px-2.5 py-1 text-xs font-semibold rounded-lg border border-gray-300 bg-white hover:bg-gray-100 text-gray-700">
                                    <i class="fas" :class="copiedKey === 'l2tp_v6' ? 'fa-check text-green-600' : 'fa-copy'"></i>
                                    <span x-text="copiedKey === 'l2tp_v6' ? 'Disalin' : 'Salin'"></span>
                                </button>
                            </div>
                            <pre style="background-color:#0f172a;color:#86efac;" class="p-4 text-xs font-mono overflow-x-auto leading-relaxed">{{ $cmdL2tpV6 }}</pre>
                        </div>
                    </div>

                    <p class="text-xs text-gray-600">
                        Setelah tunnel VPN aktif, masukkan IP VPN MikroTik (mis. <code class="font-mono font-semibold">10.88.0.2</code>) pada form router di aplikasi billing.
                    </p>
                </div>

                {{-- TAB 4: TES PORT & TROUBLESHOOTING --}}
                <div x-show="tab === 'troubleshoot'" class="space-y-4">
                    @php
                        $cmdTestPort = "php -r \"var_dump(@fsockopen('ssl://<IP_MIKROTIK>', 8729, \\\$e, \\\$s, 5), \\\$e, \\\$s);\"";
                    @endphp

                    <div class="border border-gray-200 rounded-xl overflow-hidden">
                        <div class="bg-gray-50 px-4 py-2.5 border-b border-gray-200 flex items-center justify-between">
                            <span class="text-xs font-bold text-gray-800">Tes Tembus Port 8729 dari SSH Hosting / Server (3 Detik)</span>
                            <button type="button" x-on:click="copyText('tst_port', @js($cmdTestPort))"
                                    class="px-2.5 py-1 text-xs font-semibold rounded-lg border border-gray-300 bg-white hover:bg-gray-100 text-gray-700">
                                <i class="fas" :class="copiedKey === 'tst_port' ? 'fa-check text-green-600' : 'fa-copy'"></i>
                                <span x-text="copiedKey === 'tst_port' ? 'Disalin' : 'Salin'"></span>
                            </button>
                        </div>
                        <pre style="background-color:#0f172a;color:#fde047;" class="p-4 text-xs font-mono overflow-x-auto leading-relaxed">{{ $cmdTestPort }}</pre>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3 text-xs">
                        <div class="bg-gray-50 border border-gray-200 rounded-xl p-3">
                            <p class="font-bold text-gray-900">Connection Timed Out</p>
                            <p class="text-gray-600 mt-0.5">Port 8729/8728 diblokir firewall MikroTik atau firewall outbound shared hosting. Cek whitelist IP hosting di MikroTik, atau coba ubah port <code class="font-mono">api-ssl</code> ke <code class="font-mono">8443</code> / <code class="font-mono">443</code>.</p>
                        </div>
                        <div class="bg-gray-50 border border-gray-200 rounded-xl p-3">
                            <p class="font-bold text-gray-900">SSL Handshake / Verify Failed</p>
                            <p class="text-gray-600 mt-0.5">Edit router di aplikasi lalu <strong>matikan centang Verifikasi Sertifikat SSL</strong> jika MikroTik memakai sertifikat self-signed.</p>
                        </div>
                        <div class="bg-gray-50 border border-gray-200 rounded-xl p-3">
                            <p class="font-bold text-gray-900">Perbedaan Login RouterOS v6 vs v7</p>
                            <p class="text-gray-600 mt-0.5">RouterOS v6.43+ dan v7 sudah memakai protokol login API modern yang sama. Pastikan di form router memilih versi RouterOS yang sesuai.</p>
                        </div>
                        <div class="bg-gray-50 border border-gray-200 rounded-xl p-3">
                            <p class="font-bold text-gray-900">Status Selalu "Simulasi / Testing"</p>
                            <p class="text-gray-600 mt-0.5">Ubah <code class="font-mono">MIKROTIK_TESTING_MODE=false</code> di <code class="font-mono">.env</code> server lalu jalankan <code class="font-mono">php artisan config:clear</code>.</p>
                        </div>
                    </div>
                </div>

            </div>

            {{-- Footer --}}
            <div class="bg-gray-50 border-t border-gray-200 px-6 py-3 flex items-center justify-between">
                <p class="text-xs text-gray-500">Password router selalu dienkripsi otomatis di database &amp; dikecualikan dari audit log.</p>
                <button type="button" x-on:click="show = false"
                        class="px-4 py-2 text-xs sm:text-sm font-semibold bg-indigo-600 text-white rounded-xl hover:bg-indigo-700 transition">
                    Mengerti, Tutup
                </button>
            </div>
        </div>
    </div>
</div>

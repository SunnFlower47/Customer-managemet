{{-- Modal Panduan Lengkap OLT (5 Tab Interaktif - Ramah Pemula) --}}
<div x-data="{
        show: false,
        tab: 'basics',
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
     x-on:open-guide-olt.window="show = true; tab = ($event.detail && $event.detail.tab) ? $event.detail.tab : 'basics';"
     x-on:open-guide-olt-create.window="show = true; tab = 'basics';"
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
         class="fixed inset-0 bg-slate-900/60 backdrop-blur-xs"></div>

    <div class="flex min-h-full items-center justify-center p-4">
        <div x-show="show"
             x-transition:enter="ease-out duration-200"
             x-transition:enter-start="opacity-0 translate-y-3 sm:scale-95"
             x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100"
             x-transition:leave="ease-in duration-150"
             x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100"
             x-transition:leave-end="opacity-0 translate-y-3 sm:scale-95"
             class="relative w-full max-w-4xl rounded-2xl bg-white shadow-2xl border border-gray-200 overflow-hidden">

            {{-- Header Modal --}}
            <div class="bg-gradient-to-r from-indigo-600 to-purple-600 px-6 py-4 flex items-center justify-between text-white">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-xl bg-white/15 flex items-center justify-center text-lg">
                        <i class="fas fa-book-open"></i>
                    </div>
                    <div>
                        <h3 class="text-base sm:text-lg font-bold">Panduan Lengkap Integrasi &amp; Monitoring OLT</h3>
                        <p class="text-xs text-indigo-100">Penjelasan simpel dari nol (tanpa perlu pusing OID), cara isi form, setup ZTE, dan verifikasi aman</p>
                    </div>
                </div>
                <button type="button" x-on:click="show = false" class="w-8 h-8 rounded-lg bg-white/10 hover:bg-white/20 flex items-center justify-center transition">
                    <i class="fas fa-times"></i>
                </button>
            </div>

            {{-- Tab Navigation --}}
            <div class="border-b border-gray-200 bg-gray-50 px-4 sm:px-6 flex gap-1 overflow-x-auto">
                <button type="button" x-on:click="tab = 'basics'"
                        :class="tab === 'basics' ? 'border-indigo-600 text-indigo-700 bg-white' : 'border-transparent text-gray-600 hover:text-gray-900'"
                        class="px-3.5 py-3 text-xs sm:text-sm font-semibold border-b-2 whitespace-nowrap transition">
                    <i class="fas fa-lightbulb mr-1.5"></i>1. Pahami Dulu (Pemula)
                </button>
                <button type="button" x-on:click="tab = 'form'"
                        :class="tab === 'form' ? 'border-indigo-600 text-indigo-700 bg-white' : 'border-transparent text-gray-600 hover:text-gray-900'"
                        class="px-3.5 py-3 text-xs sm:text-sm font-semibold border-b-2 whitespace-nowrap transition">
                    <i class="fas fa-clipboard-list mr-1.5"></i>2. Cara Isi Form
                </button>
                <button type="button" x-on:click="tab = 'zte-c3xx'"
                        :class="tab === 'zte-c3xx' ? 'border-indigo-600 text-indigo-700 bg-white' : 'border-transparent text-gray-600 hover:text-gray-900'"
                        class="px-3.5 py-3 text-xs sm:text-sm font-semibold border-b-2 whitespace-nowrap transition">
                    <i class="fas fa-terminal mr-1.5"></i>3. ZTE C300/C320
                </button>
                <button type="button" x-on:click="tab = 'zte-c600'"
                        :class="tab === 'zte-c600' ? 'border-indigo-600 text-indigo-700 bg-white' : 'border-transparent text-gray-600 hover:text-gray-900'"
                        class="px-3.5 py-3 text-xs sm:text-sm font-semibold border-b-2 whitespace-nowrap transition">
                    <i class="fas fa-server mr-1.5"></i>4. ZTE C600 Titan
                </button>
                <button type="button" x-on:click="tab = 'verify'"
                        :class="tab === 'verify' ? 'border-indigo-600 text-indigo-700 bg-white' : 'border-transparent text-gray-600 hover:text-gray-900'"
                        class="px-3.5 py-3 text-xs sm:text-sm font-semibold border-b-2 whitespace-nowrap transition">
                    <i class="fas fa-shield-alt mr-1.5"></i>5. Verifikasi &amp; Troubleshooting
                </button>
            </div>

            {{-- Modal Body --}}
            <div class="p-6 max-h-[68vh] overflow-y-auto space-y-5 text-sm text-gray-700">

                {{-- TAB 1: PAHAMI DULU (PEMULA) --}}
                <div x-show="tab === 'basics'" class="space-y-4">
                    {{-- Ringkasan Alur Visual --}}
                    <div class="rounded-2xl bg-gradient-to-r from-indigo-50 via-blue-50 to-purple-50 border border-indigo-200 p-4">
                        <p class="text-xs font-bold text-indigo-900 uppercase tracking-wide mb-3">Cara Kerja Monitoring OLT (Sangat Simpel)</p>
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
                            <div class="bg-white rounded-xl p-3 border border-indigo-100 shadow-xs">
                                <div class="flex items-center gap-2 font-bold text-gray-900 mb-1">
                                    <span class="w-6 h-6 rounded-full bg-indigo-600 text-white flex items-center justify-center text-xs">1</span>
                                    Di Perangkat OLT
                                </div>
                                <p class="text-gray-600">Pastikan <strong>SNMPv2c Read-Only (RO)</strong> aktif. Catat <strong>IP OLT</strong> dan nama <strong>Community</strong>-nya saja.</p>
                            </div>
                            <div class="bg-white rounded-xl p-3 border border-indigo-100 shadow-xs">
                                <div class="flex items-center gap-2 font-bold text-gray-900 mb-1">
                                    <span class="w-6 h-6 rounded-full bg-indigo-600 text-white flex items-center justify-center text-xs">2</span>
                                    Di Form Aplikasi Ini
                                </div>
                                <p class="text-gray-600">Masukkan IP OLT, Port <strong>161</strong>, dan Community. Biarkan <strong>Profil OLT = Auto-detect</strong>.</p>
                            </div>
                            <div class="bg-white rounded-xl p-3 border border-indigo-100 shadow-xs">
                                <div class="flex items-center gap-2 font-bold text-gray-900 mb-1">
                                    <span class="w-6 h-6 rounded-full bg-emerald-600 text-white flex items-center justify-center text-xs">3</span>
                                    Otomatis Terbaca
                                </div>
                                <p class="text-gray-600">Aplikasi otomatis membaca daftar ONU, status (Online/LOS/Dying Gasp), dan sinyal RX Power.</p>
                            </div>
                        </div>
                    </div>

                    {{-- Penjelasan OID (Anti Bingung) --}}
                    <div class="border border-emerald-200 bg-emerald-50/70 rounded-xl p-4 space-y-2">
                        <h4 class="font-bold text-emerald-950 text-sm flex items-center gap-2">
                            <i class="fas fa-check-circle text-emerald-600"></i>
                            Apa Itu OID? Apakah Saya Harus Mengatur OID di OLT?
                        </h4>
                        <p class="text-xs text-emerald-900 leading-relaxed">
                            <strong>TIDAK PERLU sama sekali!</strong> Bayangkan OLT seperti <strong>lemari arsip dengan banyak laci bernomor</strong>:
                            laci #1 menyimpan Serial Number ONU, laci #2 menyimpan status Online/LOS, laci #3 menyimpan sinyal RX Power.
                            Angka <strong>OID</strong> (<code class="font-mono bg-white px-1 rounded">1.3.6.1.4.1.3902...</code>) hanyalah <em>nomor laci bawaan pabrik OLT</em>.
                        </p>
                        <p class="text-xs text-emerald-900 leading-relaxed">
                            Seluruh daftar nomor laci (OID) untuk ZTE C300, C320, dan C600 <strong>sudah tertanam otomatis di dalam profil aplikasi</strong>. Kamu tidak perlu menghafal ataupun mengubah OID di OLT!
                        </p>
                    </div>

                    {{-- Syarat Jaringan & Server --}}
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-xs">
                        <div class="border border-amber-200 bg-amber-50 rounded-xl p-4 space-y-1.5">
                            <h4 class="font-bold text-amber-950 flex items-center gap-1.5">
                                <i class="fas fa-network-wired text-amber-600"></i>
                                Syarat Server &amp; Jaringan (Penting!)
                            </h4>
                            <p class="text-amber-900 leading-relaxed">
                                Server tempat aplikasi berjalan <strong>harus bisa <code class="font-mono">ping</code> ke IP lokal OLT</strong> dan ekstensi PHP <code class="font-mono">snmp</code> aktif:
                            </p>
                            <ul class="space-y-1 text-amber-900">
                                <li>• <strong>VPS + VPN WireGuard/OpenVPN</strong> ke MikroTik kantor (paling stabil 24 jam).</li>
                                <li>• <strong>Server Lokal (Mini PC) + Cloudflare Tunnel</strong> (langsung 1 LAN dengan OLT, gratis bulanan).</li>
                                <li>• <strong>Shared Hosting biasa:</strong> tidak bisa VPN &amp; umumnya memblokir port SNMP 161 (hanya untuk billing).</li>
                            </ul>
                        </div>

                        <div class="border border-blue-200 bg-blue-50 rounded-xl p-4 space-y-1.5">
                            <h4 class="font-bold text-blue-950 flex items-center gap-1.5">
                                <i class="fas fa-shield-alt text-blue-600"></i>
                                Aman untuk OLT Produksi?
                            </h4>
                            <p class="text-blue-900 leading-relaxed">
                                <strong>100% Aman (Mode Read-Only):</strong> Secara default <code class="font-mono bg-white px-1 rounded">OLT_WRITE_ENABLED=false</code>. Aplikasi hanya <strong>membaca</strong> data status &amp; sinyal dan tidak pernah mengirim perintah ubah/hapus konfigurasi ke OLT.
                            </p>
                            <p class="text-blue-900 leading-relaxed">
                                Untuk merek selain ZTE (Huawei, VSOL, Hioso, CDATA, FiberHome, dll.), sistem otomatis bekerja di <strong>Mode Terbatas (IF-MIB)</strong> untuk memantau status online &amp; trafik port.
                            </p>
                        </div>
                    </div>
                </div>

                {{-- TAB 2: CARA ISI FORM --}}
                <div x-show="tab === 'form'" class="space-y-4">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div class="border border-gray-200 rounded-xl p-4">
                            <h4 class="font-bold text-gray-900 text-sm mb-2"><span class="inline-flex w-5 h-5 items-center justify-center rounded-full bg-indigo-100 text-indigo-700 text-xs mr-1.5">1</span>Identitas Perangkat</h4>
                            <ul class="text-xs space-y-1.5 text-gray-600">
                                <li>• <strong>Kode OLT:</strong> Kode unik singkat tanpa spasi, mis. <code class="font-mono bg-gray-100 px-1 rounded">OLT-PUSAT-01</code>.</li>
                                <li>• <strong>Nama OLT:</strong> Nama lokasi/POP yang mudah dikenali teknisi, mis. <em>ZTE C320 POP Ciater</em>.</li>
                                <li>• <strong>Vendor &amp; Model:</strong> Pilih <strong>ZTE</strong> lalu klik tombol cepat <code class="font-mono">C300</code>, <code class="font-mono">C320</code>, atau <code class="font-mono">C600</code>.</li>
                                <li>• <strong>Total Port PON:</strong> Opsional, jumlah port PON fisik (mis. 8 atau 16) untuk hitung kapasitas.</li>
                            </ul>
                        </div>

                        <div class="border border-gray-200 rounded-xl p-4">
                            <h4 class="font-bold text-gray-900 text-sm mb-2"><span class="inline-flex w-5 h-5 items-center justify-center rounded-full bg-indigo-100 text-indigo-700 text-xs mr-1.5">2</span>Koneksi &amp; Protokol</h4>
                            <ul class="text-xs space-y-1.5 text-gray-600">
                                <li>• <strong>SNMP (Rekomendasi Utama):</strong> Paling ringan &amp; cepat untuk monitoring massal status ONU dan RX power (Port <strong>161</strong>).</li>
                                <li>• <strong>SNMP Version:</strong> Pilih <strong>SNMPv2c</strong> untuk hampir semua OLT ZTE.</li>
                                <li>• <strong>SNMP Community:</strong> Isi string <em>Read-Only (RO)</em> sesuai di OLT (contoh: <code class="font-mono">public</code> atau <code class="font-mono">billing_ro</code>).</li>
                                <li>• <strong>Telnet / SSH:</strong> Hanya jika ingin koneksi CLI (port 23 / 22), wajib isi Username &amp; Password.</li>
                            </ul>
                        </div>

                        <div class="border border-gray-200 rounded-xl p-4 md:col-span-2">
                            <h4 class="font-bold text-gray-900 text-sm mb-2"><span class="inline-flex w-5 h-5 items-center justify-center rounded-full bg-indigo-100 text-indigo-700 text-xs mr-1.5">3</span>Memilih Profil OLT (Auto-detect vs Manual)</h4>
                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
                                <div class="bg-blue-50 border border-blue-200 rounded-lg p-3">
                                    <p class="font-bold text-blue-900 mb-1">Auto-detect (Disarankan)</p>
                                    <p class="text-blue-800">Biarkan kosong/Auto-detect. Sistem otomatis mengenali tipe OLT &amp; memilih profil OID yang cocok.</p>
                                </div>
                                <div class="bg-amber-50 border border-amber-200 rounded-lg p-3">
                                    <p class="font-bold text-amber-900 mb-1">Pilihan Manual</p>
                                    <p class="text-amber-800">Dipakai jika OLT C300/C320 V2.1.0 memunculkan peringatan "ambigu". Pilihan manual <strong>tidak pernah ditimpa</strong> auto-detect.</p>
                                </div>
                                <div class="bg-gray-50 border border-gray-200 rounded-lg p-3">
                                    <p class="font-bold text-gray-900 mb-1">Mode Terbatas</p>
                                    <p class="text-gray-700">Jika vendor belum punya profil khusus, sistem otomatis pakai <strong>Generic IF-MIB</strong> (info sistem &amp; trafik port).</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- TAB 3: SETUP ZTE C300 / C320 --}}
                <div x-show="tab === 'zte-c3xx'" class="space-y-4">
                    <div class="bg-blue-50 border-l-4 border-blue-500 p-3.5 rounded-r-xl text-xs text-blue-900">
                        <strong>Tips Aman:</strong> Sebelum menambah konfigurasi baru di OLT, jalankan <code class="font-mono font-semibold">show snmp community</code> dulu. Jika sudah ada community bertipe <code class="font-mono font-semibold">ro</code> (Read-Only), langsung pakai yang sudah ada tanpa mengubah setting OLT!
                    </div>

                    @php
                        $c3xxCheckCmd = "show snmp community\nshow running-config | include snmp";
                        $c3xxSnmpCmd = "conf t\nsnmp-server community billing_ro view allview ro\nexit\nwrite";
                    @endphp

                    <div class="border border-gray-200 rounded-xl overflow-hidden">
                        <div class="bg-gray-50 px-4 py-2.5 border-b border-gray-200 flex items-center justify-between">
                            <span class="text-xs font-bold text-gray-800">Langkah 1 — Cek Dulu Apakah SNMP Sudah Aktif di OLT (Read-Only)</span>
                            <button type="button" x-on:click="copyText('c3xx_chk', @js($c3xxCheckCmd))"
                                    class="px-2.5 py-1 text-xs font-semibold rounded-lg border border-gray-300 bg-white hover:bg-gray-100 text-gray-700 transition">
                                <i class="fas" :class="copiedKey === 'c3xx_chk' ? 'fa-check text-green-600' : 'fa-copy'"></i>
                                <span x-text="copiedKey === 'c3xx_chk' ? 'Disalin' : 'Salin'"></span>
                            </button>
                        </div>
                        <pre style="background-color:#0f172a;color:#7dd3fc;" class="p-4 text-xs font-mono overflow-x-auto leading-relaxed">{{ $c3xxCheckCmd }}</pre>
                    </div>

                    <div class="border border-gray-200 rounded-xl overflow-hidden">
                        <div class="bg-gray-50 px-4 py-2.5 border-b border-gray-200 flex items-center justify-between">
                            <span class="text-xs font-bold text-gray-800">Langkah 2 — Jika Belum Ada, Tambahkan SNMPv2c Read-Only (ZTE C300/C320)</span>
                            <button type="button" x-on:click="copyText('c3xx_snmp', @js($c3xxSnmpCmd))"
                                    class="px-2.5 py-1 text-xs font-semibold rounded-lg border border-gray-300 bg-white hover:bg-gray-100 text-gray-700 transition">
                                <i class="fas" :class="copiedKey === 'c3xx_snmp' ? 'fa-check text-green-600' : 'fa-copy'"></i>
                                <span x-text="copiedKey === 'c3xx_snmp' ? 'Disalin' : 'Salin'"></span>
                            </button>
                        </div>
                        <pre style="background-color:#0f172a;color:#86efac;" class="p-4 text-xs font-mono overflow-x-auto leading-relaxed">{{ $c3xxSnmpCmd }}</pre>
                    </div>

                    <p class="text-xs text-gray-500">
                        <i class="fas fa-info-circle mr-1 text-indigo-500"></i>
                        Ganti <code class="font-mono">billing_ro</code> dengan community rahasia milik jaringan Anda, lalu masukkan nama yang sama persis di kolom <strong>SNMP Community</strong> pada form aplikasi.
                    </p>
                </div>

                {{-- TAB 4: SETUP ZTE C600 TITAN --}}
                <div x-show="tab === 'zte-c600'" class="space-y-4">
                    <div class="bg-purple-50 border-l-4 border-purple-500 p-3.5 rounded-r-xl text-xs text-purple-900">
                        <strong>ZTE Titan C600:</strong> Auto-detect otomatis mengenali C600 lewat <code class="font-mono">sysObjectID 1.3.6.1.4.1.3902.1082.1001.600</code>. Penamaan port C600 memakai <code class="font-mono">gpon_olt-1/s/p</code> dan <code class="font-mono">gpon_onu-1/s/p:id</code>.
                    </div>

                    @php
                        $c600SnmpCmd = "configure terminal\nsnmp-server community billing_ro view DefaultView ro\nend\nwrite";
                        $c600CheckCmd = "show snmp community\nshow processor\nshow fan";
                    @endphp

                    <div class="border border-gray-200 rounded-xl overflow-hidden">
                        <div class="bg-gray-50 px-4 py-2.5 border-b border-gray-200 flex items-center justify-between">
                            <span class="text-xs font-bold text-gray-800">Aktifkan SNMPv2c Read-Only di ZTE Titan C600</span>
                            <button type="button" x-on:click="copyText('c600_snmp', @js($c600SnmpCmd))"
                                    class="px-2.5 py-1 text-xs font-semibold rounded-lg border border-gray-300 bg-white hover:bg-gray-100 text-gray-700 transition">
                                <i class="fas" :class="copiedKey === 'c600_snmp' ? 'fa-check text-green-600' : 'fa-copy'"></i>
                                <span x-text="copiedKey === 'c600_snmp' ? 'Disalin' : 'Salin'"></span>
                            </button>
                        </div>
                        <pre style="background-color:#0f172a;color:#86efac;" class="p-4 text-xs font-mono overflow-x-auto leading-relaxed">{{ $c600SnmpCmd }}</pre>
                    </div>

                    <div class="border border-gray-200 rounded-xl overflow-hidden">
                        <div class="bg-gray-50 px-4 py-2.5 border-b border-gray-200 flex items-center justify-between">
                            <span class="text-xs font-bold text-gray-800">Perintah Cek Status Hardware C600 (Read-Only)</span>
                            <button type="button" x-on:click="copyText('c600_chk', @js($c600CheckCmd))"
                                    class="px-2.5 py-1 text-xs font-semibold rounded-lg border border-gray-300 bg-white hover:bg-gray-100 text-gray-700 transition">
                                <i class="fas" :class="copiedKey === 'c600_chk' ? 'fa-check text-green-600' : 'fa-copy'"></i>
                                <span x-text="copiedKey === 'c600_chk' ? 'Disalin' : 'Salin'"></span>
                            </button>
                        </div>
                        <pre style="background-color:#0f172a;color:#7dd3fc;" class="p-4 text-xs font-mono overflow-x-auto leading-relaxed">{{ $c600CheckCmd }}</pre>
                    </div>

                    <div class="bg-amber-50 border border-amber-200 rounded-xl p-3.5 text-xs text-amber-900">
                        <strong>Catatan C600:</strong> Perintah <code class="font-mono">write</code> harus dijalankan pada mode <code class="font-mono">ZXAN#</code> (setelah <code class="font-mono">end</code>). Discovery ONU belum terdaftar (<em>unconfigured</em>) pada C600 berjalan otomatis via SNMP.
                    </div>
                </div>

                {{-- TAB 5: VERIFIKASI & TROUBLESHOOTING --}}
                <div x-show="tab === 'verify'" class="space-y-4">
                    @php
                        $verifyCmds = "php artisan olt:profile:validate\nphp artisan olt:probe <KODE_OLT>\nphp artisan olt:profile:verify <KODE_OLT> --limit=50";
                    @endphp

                    <div class="border border-gray-200 rounded-xl overflow-hidden">
                        <div class="bg-gray-50 px-4 py-2.5 border-b border-gray-200 flex items-center justify-between">
                            <span class="text-xs font-bold text-gray-800">Langkah Verifikasi Otomatis di OLT Asli (100% Read-Only)</span>
                            <button type="button" x-on:click="copyText('verify_cmd', @js($verifyCmds))"
                                    class="px-2.5 py-1 text-xs font-semibold rounded-lg border border-gray-300 bg-white hover:bg-gray-100 text-gray-700 transition">
                                <i class="fas" :class="copiedKey === 'verify_cmd' ? 'fa-check text-green-600' : 'fa-copy'"></i>
                                <span x-text="copiedKey === 'verify_cmd' ? 'Disalin' : 'Salin'"></span>
                            </button>
                        </div>
                        <pre style="background-color:#0f172a;color:#fde047;" class="p-4 text-xs font-mono overflow-x-auto leading-relaxed">{{ $verifyCmds }}</pre>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
                        <div class="border border-yellow-200 bg-yellow-50 rounded-xl p-3">
                            <span class="inline-flex items-center px-2 py-0.5 rounded font-semibold bg-yellow-200 text-yellow-900 mb-1.5">Eksperimental</span>
                            <p class="text-yellow-900">Profil dari riset MIB resmi &amp; referensi open-source, menunggu 1x uji verifikasi pada OLT milik Anda.</p>
                        </div>
                        <div class="border border-amber-200 bg-amber-50 rounded-xl p-3">
                            <span class="inline-flex items-center px-2 py-0.5 rounded font-semibold bg-amber-200 text-amber-900 mb-1.5">Terbatas</span>
                            <p class="text-amber-900">Fallback Generic IF-MIB untuk merek non-ZTE: menampilkan info sistem &amp; trafik port standar.</p>
                        </div>
                        <div class="border border-indigo-200 bg-indigo-50 rounded-xl p-3">
                            <span class="inline-flex items-center px-2 py-0.5 rounded font-semibold bg-indigo-200 text-indigo-900 mb-1.5">Confidence (H/M/L)</span>
                            <p class="text-indigo-900">Tingkat kepastian sumber tiap OID: <strong>High</strong> (&ge;2 sumber sepakat), <strong>Medium</strong> (1 sumber+MIB), <strong>Low</strong> (bervariasi antar firmware).</p>
                        </div>
                    </div>

                    <div class="border border-gray-200 rounded-xl p-4 space-y-2 text-xs">
                        <h4 class="font-bold text-gray-900 text-sm">Troubleshooting Cepat</h4>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                            <div class="bg-gray-50 rounded-lg p-3">
                                <p class="font-semibold text-gray-900">SNMP Timeout / Tidak Merespons</p>
                                <p class="text-gray-600 mt-0.5">Cek <code class="font-mono">ping &lt;IP_OLT&gt;</code> dari server, pastikan UDP 161 tidak diblokir, dan cek community string (case-sensitive).</p>
                            </div>
                            <div class="bg-gray-50 rounded-lg p-3">
                                <p class="font-semibold text-gray-900">Ekstensi PHP SNMP Tidak Terpasang</p>
                                <p class="text-gray-600 mt-0.5">Di Ubuntu VPS jalankan <code class="font-mono">sudo apt install php8.3-snmp</code>. Di Windows aktifkan <code class="font-mono">extension=snmp</code> di <code class="font-mono">php.ini</code>.</p>
                            </div>
                            <div class="bg-gray-50 rounded-lg p-3">
                                <p class="font-semibold text-gray-900">Peringatan "Ambigu" pada C300/C320</p>
                                <p class="text-gray-600 mt-0.5">Firmware V2.1.0 merespons `.1012` dan `.1082`. Jalankan <code class="font-mono">olt:profile:verify</code> lalu pilih 1 profil secara manual di menu Edit OLT.</p>
                            </div>
                            <div class="bg-gray-50 rounded-lg p-3">
                                <p class="font-semibold text-gray-900">Hasil Verifikasi Tersimpan di Mana?</p>
                                <p class="text-gray-600 mt-0.5">Otomatis tersimpan &amp; tersensor (tanpa IP/SN/nama pelanggan) di <code class="font-mono">storage/app/olt-verify/</code> dan <code class="font-mono">storage/app/olt-probe/</code>.</p>
                            </div>
                        </div>
                    </div>
                </div>

            </div>

            {{-- Footer Modal --}}
            <div class="bg-gray-50 border-t border-gray-200 px-6 py-3 flex items-center justify-between">
                <p class="text-xs text-gray-500">Semua output probe &amp; verify otomatis menyensor IP, serial number, community, dan nama pelanggan.</p>
                <button type="button" x-on:click="show = false"
                        class="px-4 py-2 text-xs sm:text-sm font-semibold bg-indigo-600 text-white rounded-xl hover:bg-indigo-700 transition">
                    Mengerti, Tutup
                </button>
            </div>
        </div>
    </div>
</div>

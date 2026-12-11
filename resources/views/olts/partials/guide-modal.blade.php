{{-- Modal Panduan Lengkap OLT (4 Tab Interaktif) --}}
<div x-data="{
        show: false,
        tab: 'form',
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
     x-on:open-guide-olt.window="show = true; if ($event.detail && $event.detail.tab) { tab = $event.detail.tab; }"
     x-on:open-guide-olt-create.window="show = true"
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
                        <h3 class="text-base sm:text-lg font-bold">Panduan Lengkap Integrasi & Monitoring OLT</h3>
                        <p class="text-xs text-indigo-100">Cara pengisian form, konfigurasi ZTE C300/C320/C600, verifikasi aman, dan troubleshooting</p>
                    </div>
                </div>
                <button type="button" x-on:click="show = false" class="w-8 h-8 rounded-lg bg-white/10 hover:bg-white/20 flex items-center justify-center transition">
                    <i class="fas fa-times"></i>
                </button>
            </div>

            {{-- Tab Navigation --}}
            <div class="border-b border-gray-200 bg-gray-50 px-4 sm:px-6 flex gap-1 overflow-x-auto">
                <button type="button" x-on:click="tab = 'form'"
                        :class="tab === 'form' ? 'border-indigo-600 text-indigo-700 bg-white' : 'border-transparent text-gray-600 hover:text-gray-900'"
                        class="px-4 py-3 text-xs sm:text-sm font-semibold border-b-2 whitespace-nowrap transition">
                    <i class="fas fa-clipboard-list mr-1.5"></i>1. Cara Isi Form
                </button>
                <button type="button" x-on:click="tab = 'zte-c3xx'"
                        :class="tab === 'zte-c3xx' ? 'border-indigo-600 text-indigo-700 bg-white' : 'border-transparent text-gray-600 hover:text-gray-900'"
                        class="px-4 py-3 text-xs sm:text-sm font-semibold border-b-2 whitespace-nowrap transition">
                    <i class="fas fa-terminal mr-1.5"></i>2. Setup ZTE C300/C320
                </button>
                <button type="button" x-on:click="tab = 'zte-c600'"
                        :class="tab === 'zte-c600' ? 'border-indigo-600 text-indigo-700 bg-white' : 'border-transparent text-gray-600 hover:text-gray-900'"
                        class="px-4 py-3 text-xs sm:text-sm font-semibold border-b-2 whitespace-nowrap transition">
                    <i class="fas fa-server mr-1.5"></i>3. Setup ZTE C600 Titan
                </button>
                <button type="button" x-on:click="tab = 'verify'"
                        :class="tab === 'verify' ? 'border-indigo-600 text-indigo-700 bg-white' : 'border-transparent text-gray-600 hover:text-gray-900'"
                        class="px-4 py-3 text-xs sm:text-sm font-semibold border-b-2 whitespace-nowrap transition">
                    <i class="fas fa-shield-alt mr-1.5"></i>4. Verifikasi & Troubleshooting
                </button>
            </div>

            {{-- Modal Body --}}
            <div class="p-6 max-h-[68vh] overflow-y-auto space-y-5 text-sm text-gray-700">

                {{-- TAB 1: CARA ISI FORM --}}
                <div x-show="tab === 'form'" class="space-y-4">
                    <div class="bg-emerald-50 border border-emerald-200 rounded-xl p-4 flex items-start gap-3">
                        <i class="fas fa-lock text-emerald-600 mt-0.5"></i>
                        <div class="text-xs text-emerald-900 leading-relaxed">
                            <strong>Mode Aman (Read-Only):</strong> Secara default sistem berjalan dengan <code class="px-1.5 py-0.5 bg-white rounded border border-emerald-200 font-mono">OLT_WRITE_ENABLED=false</code>. Menambahkan OLT hanya digunakan untuk <strong>membaca status &amp; sinyal (monitoring)</strong> dan tidak akan mengubah konfigurasi di OLT asli.
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div class="border border-gray-200 rounded-xl p-4">
                            <h4 class="font-bold text-gray-900 text-sm mb-2"><span class="inline-flex w-5 h-5 items-center justify-center rounded-full bg-indigo-100 text-indigo-700 text-xs mr-1.5">1</span>Identitas Perangkat</h4>
                            <ul class="text-xs space-y-1.5 text-gray-600">
                                <li>• <strong>Kode OLT:</strong> Kode unik singkat tanpa spasi, mis. <code class="font-mono bg-gray-100 px-1 rounded">OLT-PUSAT-01</code>.</li>
                                <li>• <strong>Nama OLT:</strong> Nama lokasi/POP yang mudah dikenali teknisi, mis. <em>ZTE C320 POP Ciater</em>.</li>
                                <li>• <strong>Vendor &amp; Model:</strong> Pilih <strong>ZTE</strong> lalu isi model (<code class="font-mono">C300</code>, <code class="font-mono">C320</code>, atau <code class="font-mono">C600</code>).</li>
                                <li>• <strong>Total Port PON:</strong> Jumlah port PON fisik yang tersedia (mis. 8 atau 16) untuk menghitung utilisasi.</li>
                            </ul>
                        </div>

                        <div class="border border-gray-200 rounded-xl p-4">
                            <h4 class="font-bold text-gray-900 text-sm mb-2"><span class="inline-flex w-5 h-5 items-center justify-center rounded-full bg-indigo-100 text-indigo-700 text-xs mr-1.5">2</span>Koneksi &amp; Protokol</h4>
                            <ul class="text-xs space-y-1.5 text-gray-600">
                                <li>• <strong>SNMP (Disarankan):</strong> Paling ringan &amp; cepat untuk monitoring massal status ONU dan RX power (Port default <strong>161</strong>).</li>
                                <li>• <strong>SNMP Version:</strong> Gunakan <strong>SNMPv2c</strong> untuk sebagian besar OLT ZTE. Gunakan v3 hanya jika SNMPv3 sudah dikonfigurasi di OLT.</li>
                                <li>• <strong>SNMP Community:</strong> Isi string <em>Read-Only (RO)</em> sesuai konfigurasi OLT (jangan pakai RW jika hanya monitoring).</li>
                                <li>• <strong>Telnet / SSH:</strong> Dipakai jika ingin pembacaan CLI (port 23 / 22), wajib mengisi Username &amp; Password.</li>
                            </ul>
                        </div>

                        <div class="border border-gray-200 rounded-xl p-4 md:col-span-2">
                            <h4 class="font-bold text-gray-900 text-sm mb-2"><span class="inline-flex w-5 h-5 items-center justify-center rounded-full bg-indigo-100 text-indigo-700 text-xs mr-1.5">3</span>Memilih Profil OLT (Auto-detect vs Manual)</h4>
                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
                                <div class="bg-blue-50 border border-blue-200 rounded-lg p-3">
                                    <p class="font-bold text-blue-900 mb-1">Auto-detect (Default)</p>
                                    <p class="text-blue-800">Sistem membaca <code class="font-mono">sysObjectID</code> &amp; melakukan probe OID otomatis untuk menentukan keluarga MIB terbaik.</p>
                                </div>
                                <div class="bg-amber-50 border border-amber-200 rounded-lg p-3">
                                    <p class="font-bold text-amber-900 mb-1">Pilihan Manual</p>
                                    <p class="text-amber-800">Dipakai jika OLT C300/C320 V2.1.0 merespons 2 subtree sekaligus (ambigu). Pilihan manual <strong>tidak pernah ditimpa</strong> auto-detect.</p>
                                </div>
                                <div class="bg-gray-50 border border-gray-200 rounded-lg p-3">
                                    <p class="font-bold text-gray-900 mb-1">Mode Terbatas</p>
                                    <p class="text-gray-700">Jika vendor belum punya profil, sistem otomatis pakai <strong>Generic IF-MIB</strong> (info sistem &amp; trafik interface saja).</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- TAB 2: SETUP ZTE C300 / C320 --}}
                <div x-show="tab === 'zte-c3xx'" class="space-y-4">
                    <div class="bg-blue-50 border-l-4 border-blue-500 p-3.5 rounded-r-xl text-xs text-blue-900">
                        <strong>Catatan Firmware C300/C320:</strong> Firmware V1.2.x–V2.0.x umumnya memakai profil <code class="font-mono font-semibold">zte_c3xx_mib1012</code>, sedangkan V2.1.0+ sering memakai <code class="font-mono font-semibold">zte_c3xx_v21_mib1082</code>. Jika ragu, pilih <strong>Auto-detect</strong> lalu jalankan <code class="font-mono">olt:profile:verify</code>.
                    </div>

                    @php
                        $c3xxSnmpCmd = "conf t\nsnmp-server community public view allview ro\nsnmp-server host <IP_SERVER_BILLING> version 2c public\nexit\nwrite";
                        $c3xxCheckCmd = "show snmp community\nshow running-config | include snmp\nshow card";
                    @endphp

                    <div class="border border-gray-200 rounded-xl overflow-hidden">
                        <div class="bg-gray-50 px-4 py-2.5 border-b border-gray-200 flex items-center justify-between">
                            <span class="text-xs font-bold text-gray-800">Langkah 1 — Aktifkan SNMPv2c Read-Only di OLT ZTE C300/C320</span>
                            <button type="button" x-on:click="copyText('c3xx_snmp', @js($c3xxSnmpCmd))"
                                    class="px-2.5 py-1 text-xs font-semibold rounded-lg border border-gray-300 bg-white hover:bg-gray-100 text-gray-700 transition">
                                <i class="fas" :class="copiedKey === 'c3xx_snmp' ? 'fa-check text-green-600' : 'fa-copy'"></i>
                                <span x-text="copiedKey === 'c3xx_snmp' ? 'Disalin' : 'Salin'"></span>
                            </button>
                        </div>
                        <pre class="bg-slate-900 text-emerald-400 p-4 text-xs font-mono overflow-x-auto leading-relaxed">{{ $c3xxSnmpCmd }}</pre>
                    </div>

                    <div class="border border-gray-200 rounded-xl overflow-hidden">
                        <div class="bg-gray-50 px-4 py-2.5 border-b border-gray-200 flex items-center justify-between">
                            <span class="text-xs font-bold text-gray-800">Langkah 2 — Cek Konfigurasi SNMP &amp; Card di OLT (Read-Only)</span>
                            <button type="button" x-on:click="copyText('c3xx_chk', @js($c3xxCheckCmd))"
                                    class="px-2.5 py-1 text-xs font-semibold rounded-lg border border-gray-300 bg-white hover:bg-gray-100 text-gray-700 transition">
                                <i class="fas" :class="copiedKey === 'c3xx_chk' ? 'fa-check text-green-600' : 'fa-copy'"></i>
                                <span x-text="copiedKey === 'c3xx_chk' ? 'Disalin' : 'Salin'"></span>
                            </button>
                        </div>
                        <pre class="bg-slate-900 text-sky-300 p-4 text-xs font-mono overflow-x-auto leading-relaxed">{{ $c3xxCheckCmd }}</pre>
                    </div>

                    <p class="text-xs text-gray-500">
                        <i class="fas fa-info-circle mr-1 text-indigo-500"></i>
                        Ganti <code class="font-mono">public</code> dengan community string rahasia milik jaringan Anda (mis. <code class="font-mono">isp_ro_2026</code>), dan pastikan firewall/ACL OLT mengizinkan UDP port <strong>161</strong> dari IP server billing.
                    </p>
                </div>

                {{-- TAB 3: SETUP ZTE C600 TITAN --}}
                <div x-show="tab === 'zte-c600'" class="space-y-4">
                    <div class="bg-purple-50 border-l-4 border-purple-500 p-3.5 rounded-r-xl text-xs text-purple-900">
                        <strong>Perbedaan ZTE Titan C600:</strong> Penamaan interface memakai dash/underscore terbalik (<code class="font-mono">gpon_olt-1/s/p</code> &amp; <code class="font-mono">gpon_onu-1/s/p:id</code>). Auto-detect mengenali C600 otomatis lewat <code class="font-mono">sysObjectID 1.3.6.1.4.1.3902.1082.1001.600</code>.
                    </div>

                    @php
                        $c600SnmpCmd = "configure terminal\nsnmp-server community <COMMUNITY_RO> view DefaultView ro\nend\nwrite";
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
                        <pre class="bg-slate-900 text-emerald-400 p-4 text-xs font-mono overflow-x-auto leading-relaxed">{{ $c600SnmpCmd }}</pre>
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
                        <pre class="bg-slate-900 text-sky-300 p-4 text-xs font-mono overflow-x-auto leading-relaxed">{{ $c600CheckCmd }}</pre>
                    </div>

                    <div class="bg-amber-50 border border-amber-200 rounded-xl p-3.5 text-xs text-amber-900">
                        <strong>Tips C600:</strong> Pada C600, perintah <code class="font-mono">write</code> harus dijalankan pada mode privileged-exec (<code class="font-mono">ZXAN#</code>) setelah <code class="font-mono">end</code>. Discovery ONU belum terdaftar (<em>unconfigured</em>) pada C600 berjalan otomatis via SNMP tanpa perlu Telnet.
                    </div>
                </div>

                {{-- TAB 4: VERIFIKASI & TROUBLESHOOTING --}}
                <div x-show="tab === 'verify'" class="space-y-4">
                    @php
                        $verifyCmds = "php artisan olt:profile:validate\nphp artisan olt:probe <KODE_OLT>\nphp artisan olt:profile:verify <KODE_OLT> --limit=50";
                    @endphp

                    <div class="border border-gray-200 rounded-xl overflow-hidden">
                        <div class="bg-gray-50 px-4 py-2.5 border-b border-gray-200 flex items-center justify-between">
                            <span class="text-xs font-bold text-gray-800">Langkah Verifikasi Aman di OLT Asli (Read-Only)</span>
                            <button type="button" x-on:click="copyText('verify_cmd', @js($verifyCmds))"
                                    class="px-2.5 py-1 text-xs font-semibold rounded-lg border border-gray-300 bg-white hover:bg-gray-100 text-gray-700 transition">
                                <i class="fas" :class="copiedKey === 'verify_cmd' ? 'fa-check text-green-600' : 'fa-copy'"></i>
                                <span x-text="copiedKey === 'verify_cmd' ? 'Disalin' : 'Salin'"></span>
                            </button>
                        </div>
                        <pre class="bg-slate-900 text-amber-300 p-4 text-xs font-mono overflow-x-auto leading-relaxed">{{ $verifyCmds }}</pre>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
                        <div class="border border-yellow-200 bg-yellow-50 rounded-xl p-3">
                            <span class="inline-flex items-center px-2 py-0.5 rounded font-semibold bg-yellow-200 text-yellow-900 mb-1.5">Eksperimental</span>
                            <p class="text-yellow-900">Profil berdasarkan riset MIB/sumber terbuka dan belum pernah diverifikasi langsung di perangkat milik Anda.</p>
                        </div>
                        <div class="border border-amber-200 bg-amber-50 rounded-xl p-3">
                            <span class="inline-flex items-center px-2 py-0.5 rounded font-semibold bg-amber-200 text-amber-900 mb-1.5">Terbatas</span>
                            <p class="text-amber-900">Fallback Generic IF-MIB: hanya menampilkan info sistem &amp; trafik interface standar (tanpa daftar ONU).</p>
                        </div>
                        <div class="border border-indigo-200 bg-indigo-50 rounded-xl p-3">
                            <span class="inline-flex items-center px-2 py-0.5 rounded font-semibold bg-indigo-200 text-indigo-900 mb-1.5">Confidence (H/M/L)</span>
                            <p class="text-indigo-900">Menunjukkan tingkat kepastian sumber tiap OID/command: <strong>High</strong> (&ge;2 sumber sepakat), <strong>Medium</strong> (1 sumber+MIB), <strong>Low</strong> (bertentangan).</p>
                        </div>
                    </div>

                    <div class="border border-gray-200 rounded-xl p-4 space-y-2 text-xs">
                        <h4 class="font-bold text-gray-900 text-sm">Troubleshooting Cepat</h4>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                            <div class="bg-gray-50 rounded-lg p-3">
                                <p class="font-semibold text-gray-900">SNMP Timeout / Tidak Merespons</p>
                                <p class="text-gray-600 mt-0.5">Cek ping dari server ke IP OLT, pastikan UDP 161 terbuka, dan periksa ACL SNMP di OLT.</p>
                            </div>
                            <div class="bg-gray-50 rounded-lg p-3">
                                <p class="font-semibold text-gray-900">Peringatan "Ambigu" pada C300/C320</p>
                                <p class="text-gray-600 mt-0.5">Firmware V2.1.0 merespons `.1012` dan `.1082`. Jalankan <code class="font-mono">olt:profile:verify</code> lalu pilih 1 profil secara manual di menu Edit OLT.</p>
                            </div>
                            <div class="bg-gray-50 rounded-lg p-3">
                                <p class="font-semibold text-gray-900">RX Power Tidak Muncul / Kosong</p>
                                <p class="text-gray-600 mt-0.5">Kolom RX bersifat opsional agar polling status tidak gagal. Cek hasil <code class="font-mono">conflict_6_rx_snmp_vs_cli</code> pada verifikasi.</p>
                            </div>
                            <div class="bg-gray-50 rounded-lg p-3">
                                <p class="font-semibold text-gray-900">Hasil Verifikasi Tersimpan di Mana?</p>
                                <p class="text-gray-600 mt-0.5">Tersimpan otomatis &amp; tersensor (tanpa IP/SN/nama pelanggan) di <code class="font-mono">storage/app/olt-verify/</code> dan <code class="font-mono">storage/app/olt-probe/</code>.</p>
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

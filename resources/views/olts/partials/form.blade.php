@php
    $currentOlt = $olt ?? null;
    $inputClass = 'w-full px-3.5 py-2.5 text-sm border border-gray-200 rounded-xl bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 transition';
    $labelClass = 'block text-xs font-semibold text-gray-700 mb-1.5';
    $profilesMeta = [];
    foreach (($availableProfiles ?? []) as $pid => $prof) {
        $profilesMeta[$pid] = [
            'name' => $prof->name,
            'vendor' => $prof->vendor,
            'firmware' => $prof->firmwareRange ?? '-',
            'verified' => $prof->verified,
            'confidence' => $prof->confidenceSummary(),
        ];
    }
    $selectedProfileId = old('profile_id', $currentOlt?->profile_id ?? '');
    $selectedVendor = old('vendor', $currentOlt?->vendor ?? '');
    $selectedModel = old('model', $currentOlt?->model ?? '');
    $selectedSnmpVersion = old('snmp_version', $currentOlt?->snmp_version ?? '2c');
    $hasExistingPassword = (bool) ($currentOlt && $currentOlt->password);
@endphp

<div class="space-y-6"
     x-data="{
        vendor: @js($selectedVendor),
        model: @js($selectedModel),
        snmpVersion: @js($selectedSnmpVersion),
        profileId: @js($selectedProfileId),
        showCommunity: false,
        showPassword: false,
        showLocation: {{ ($currentOlt && ($currentOlt->latitude || $currentOlt->longitude || $currentOlt->alamat || $currentOlt->description)) || old('alamat') || old('latitude') ? 'true' : 'false' }},
        profilesMeta: @js($profilesMeta),
        portDefaults: { snmp: 161, telnet: 23, ssh: 22, api: 443 },
        setConn(type) {
            connectionType = type;
            const portInput = this.$refs.portInput;
            if (portInput && Object.values(this.portDefaults).map(String).includes(String(portInput.value))) {
                portInput.value = this.portDefaults[type] || 161;
            }
        }
     }">

    {{-- BAGIAN 1: IDENTITAS PERANGKAT --}}
    <section class="rounded-2xl border border-gray-200 bg-white overflow-hidden">
        <div class="px-5 py-3.5 bg-gray-50 border-b border-gray-200 flex items-center justify-between">
            <div class="flex items-center gap-3">
                <span class="w-7 h-7 rounded-lg bg-indigo-600 text-white text-xs font-bold flex items-center justify-center">1</span>
                <div>
                    <h3 class="text-sm font-bold text-gray-900">Identitas Perangkat OLT</h3>
                    <p class="text-xs text-gray-500">Kode unik, nama lokasi POP, vendor, dan model perangkat</p>
                </div>
            </div>
            <span class="text-[11px] font-semibold text-red-600 bg-red-50 px-2 py-0.5 rounded-md border border-red-100">Wajib diisi *</span>
        </div>

        <div class="p-5 grid grid-cols-1 md:grid-cols-2 gap-5">
            <div>
                <label class="{{ $labelClass }}">Kode OLT <span class="text-red-500">*</span></label>
                <input type="text" name="kode_olt"
                       value="{{ old('kode_olt', $currentOlt?->kode_olt) }}"
                       placeholder="Contoh: OLT-PUSAT-01"
                       class="{{ $inputClass }} font-mono" required>
                <p class="mt-1 text-xs text-gray-500">Kode unik tanpa spasi; dipakai juga saat menjalankan <code class="font-mono text-[11px]">olt:probe</code>.</p>
            </div>

            <div>
                <label class="{{ $labelClass }}">Nama OLT <span class="text-red-500">*</span></label>
                <input type="text" name="nama"
                       value="{{ old('nama', $currentOlt?->nama) }}"
                       placeholder="Contoh: ZTE C320 POP Ciater"
                       class="{{ $inputClass }}" required>
                <p class="mt-1 text-xs text-gray-500">Nama yang mudah dikenali teknisi pada dashboard &amp; alert Telegram.</p>
            </div>

            <div>
                <label class="{{ $labelClass }}">Vendor</label>
                <select name="vendor" x-model="vendor" class="{{ $inputClass }}">
                    <option value="">— Pilih Vendor (atau kosongkan untuk Auto-detect) —</option>
                    @foreach($supportedVendors as $vName => $info)
                    <option value="{{ $vName }}" {{ old('vendor', $currentOlt?->vendor) === $vName ? 'selected' : '' }}>
                        {{ strtoupper($vName) }}
                    </option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="{{ $labelClass }}">Model Perangkat</label>
                <input type="text" name="model" x-model="model"
                       value="{{ old('model', $currentOlt?->model) }}"
                       placeholder="Contoh: C320, C300, atau C600"
                       class="{{ $inputClass }}">
                <div class="mt-1.5 flex flex-wrap items-center gap-1.5" x-show="vendor.toUpperCase() === 'ZTE' || vendor === ''" x-cloak>
                    <span class="text-[11px] text-gray-400">Pilih cepat:</span>
                    @foreach(['C300', 'C320', 'C600'] as $quickModel)
                    <button type="button" x-on:click="vendor = 'ZTE'; model = '{{ $quickModel }}'"
                            :class="model.toUpperCase() === '{{ $quickModel }}' ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-gray-50 text-gray-700 border-gray-200 hover:bg-gray-100'"
                            class="px-2 py-0.5 text-[11px] font-semibold rounded-md border transition">
                        ZTE {{ $quickModel }}
                    </button>
                    @endforeach
                </div>
            </div>

            <div>
                <label class="{{ $labelClass }}">Total Port PON</label>
                <input type="number" name="total_ports"
                       value="{{ old('total_ports', $currentOlt?->total_ports) }}"
                       placeholder="Contoh: 8 atau 16"
                       class="{{ $inputClass }}" min="0">
                <p class="mt-1 text-xs text-gray-500">Opsional. Digunakan untuk menghitung persentase kapasitas port PON terpakai.</p>
            </div>
        </div>
    </section>

    {{-- BAGIAN 2: KONEKSI & PROTOKOL --}}
    <section class="rounded-2xl border border-gray-200 bg-white overflow-hidden">
        <div class="px-5 py-3.5 bg-gray-50 border-b border-gray-200 flex items-center justify-between">
            <div class="flex items-center gap-3">
                <span class="w-7 h-7 rounded-lg bg-indigo-600 text-white text-xs font-bold flex items-center justify-center">2</span>
                <div>
                    <h3 class="text-sm font-bold text-gray-900">Koneksi &amp; Kredensial Akses</h3>
                    <p class="text-xs text-gray-500">Pilih protokol komunikasi; port &amp; kolom kredensial akan menyesuaikan otomatis</p>
                </div>
            </div>
            <button type="button" x-on:click="$dispatch('open-guide-olt', { tab: 'zte-c3xx' })"
                    class="text-xs font-semibold text-indigo-600 hover:text-indigo-800 transition">
                <i class="fas fa-question-circle mr-1"></i>Cara aktifkan SNMP di OLT
            </button>
        </div>

        <div class="p-5 space-y-5">
            {{-- Kartu Pilihan Tipe Koneksi --}}
            <div>
                <label class="{{ $labelClass }}">Tipe Koneksi <span class="text-red-500">*</span></label>
                <input type="hidden" name="connection_type" :value="connectionType">
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                    @php
                        $connOptions = [
                            'snmp' => ['label' => 'SNMP', 'desc' => 'Direkomendasikan • Cepat & ringan (Port 161)', 'icon' => 'fa-network-wired', 'badge' => 'Rekomendasi'],
                            'telnet' => ['label' => 'TELNET', 'desc' => 'CLI read-only / uncfg (Port 23)', 'icon' => 'fa-terminal', 'badge' => null],
                            'ssh' => ['label' => 'SSH', 'desc' => 'CLI terenkripsi (Port 22)', 'icon' => 'fa-lock', 'badge' => null],
                            'api' => ['label' => 'API', 'desc' => 'REST / HTTP Endpoint (Port 443)', 'icon' => 'fa-plug', 'badge' => null],
                        ];
                    @endphp
                    @foreach($connOptions as $cKey => $cInfo)
                    <button type="button"
                            x-on:click="setConn('{{ $cKey }}')"
                            :class="connectionType === '{{ $cKey }}'
                                ? 'border-indigo-600 bg-indigo-50/70 ring-2 ring-indigo-500/20'
                                : 'border-gray-200 bg-white hover:border-gray-300 hover:bg-gray-50'"
                            class="text-left p-3 rounded-xl border transition relative">
                        <div class="flex items-center justify-between mb-1">
                            <span class="inline-flex items-center gap-1.5 text-xs font-bold"
                                  :class="connectionType === '{{ $cKey }}' ? 'text-indigo-800' : 'text-gray-800'">
                                <i class="fas {{ $cInfo['icon'] }}"></i>{{ $cInfo['label'] }}
                            </span>
                            @if($cInfo['badge'])
                            <span class="px-1.5 py-0.5 text-[10px] font-bold rounded bg-emerald-100 text-emerald-800">{{ $cInfo['badge'] }}</span>
                            @endif
                        </div>
                        <p class="text-[11px] text-gray-500 leading-snug">{{ $cInfo['desc'] }}</p>
                    </button>
                    @endforeach
                </div>
            </div>

            {{-- IP & Port --}}
            <div class="grid grid-cols-1 md:grid-cols-3 gap-5">
                <div class="md:col-span-2">
                    <label class="{{ $labelClass }}">IP Address OLT <span class="text-red-500">*</span></label>
                    <input type="text" name="ip_address"
                           value="{{ old('ip_address', $currentOlt?->ip_address) }}"
                           placeholder="Contoh: 10.10.10.2 atau 192.168.100.2"
                           class="{{ $inputClass }} font-mono" required>
                    <p class="mt-1 text-xs text-gray-500">Pastikan IP ini dapat dijangkau (ping/SNMP) dari server aplikasi.</p>
                </div>

                <div>
                    <label class="{{ $labelClass }}">Port</label>
                    <input type="number" name="port" x-ref="portInput"
                           value="{{ old('port', $currentOlt?->port ?? 161) }}"
                           class="{{ $inputClass }} font-mono" min="1" max="65535">
                    <p class="mt-1 text-xs text-gray-500">Default: SNMP 161 • Telnet 23 • SSH 22</p>
                </div>
            </div>

            {{-- Konfigurasi Khusus SNMP --}}
            <div x-show="connectionType === 'snmp'" x-cloak class="rounded-xl bg-slate-50 border border-slate-200 p-4 space-y-4">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="{{ $labelClass }}">SNMP Version</label>
                        <select name="snmp_version" x-model="snmpVersion" class="{{ $inputClass }}">
                            <option value="2c">SNMPv2c — Paling umum &amp; direkomendasikan</option>
                            <option value="1">SNMPv1 — Legacy (perangkat lama)</option>
                            <option value="3">SNMPv3 — Terenkripsi (tanpa downgrade diam-diam)</option>
                        </select>
                        <p class="mt-1.5 text-xs text-gray-600" x-show="snmpVersion === '2c'">
                            <i class="fas fa-check-circle text-emerald-600 mr-1"></i>Cocok untuk hampir semua OLT ZTE C300, C320, dan C600.
                        </p>
                        <p class="mt-1.5 text-xs text-amber-700" x-show="snmpVersion === '1'">
                            <i class="fas fa-exclamation-triangle mr-1"></i>Versi lama; gunakan hanya jika perangkat tidak mendukung SNMPv2c.
                        </p>
                        <p class="mt-1.5 text-xs text-indigo-700" x-show="snmpVersion === '3'">
                            <i class="fas fa-shield-alt mr-1"></i>Memerlukan dukungan SNMPv3 pada ekstensi PHP SNMP &amp; kredensial security name.
                        </p>
                    </div>

                    <div>
                        <label class="{{ $labelClass }}">SNMP Community (Read-Only)</label>
                        <div class="relative">
                            <input :type="showCommunity ? 'text' : 'password'"
                                   name="snmp_community"
                                   value="{{ old('snmp_community', $currentOlt?->snmp_community ?? 'public') }}"
                                   placeholder="Contoh: public atau isp_ro"
                                   class="{{ $inputClass }} font-mono pr-10">
                            <button type="button" x-on:click="showCommunity = !showCommunity"
                                    class="absolute inset-y-0 right-0 px-3 text-gray-400 hover:text-gray-700"
                                    title="Tampilkan/Sembunyikan">
                                <i class="fas" :class="showCommunity ? 'fa-eye-slash' : 'fa-eye'"></i>
                            </button>
                        </div>
                        <p class="mt-1 text-xs text-gray-500">Gunakan community <strong>RO (Read-Only)</strong>. Disembunyikan otomatis dari role read-only.</p>
                    </div>
                </div>
            </div>

            {{-- Username & Password (Telnet / SSH / API / SNMPv3) --}}
            <div x-show="connectionType !== 'snmp' || snmpVersion === '3'" x-cloak class="rounded-xl bg-slate-50 border border-slate-200 p-4 space-y-4">
                <div class="flex items-center justify-between">
                    <p class="text-xs font-bold text-gray-800">
                        <i class="fas fa-key mr-1.5 text-indigo-600"></i>
                        <span x-text="connectionType === 'snmp' ? 'Kredensial SNMPv3 (Security Name & Passphrase)' : 'Kredensial Login ' + connectionType.toUpperCase()"></span>
                    </p>
                    <span class="text-[11px] text-gray-500">Password dienkripsi otomatis di database</span>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="{{ $labelClass }}">Username <span class="text-red-500" x-show="connectionType !== 'snmp'">*</span></label>
                        <input type="text" name="username"
                               value="{{ old('username', $currentOlt?->username) }}"
                               placeholder="Contoh: monitor_ro atau zte"
                               class="{{ $inputClass }}"
                               :required="connectionType !== 'snmp'">
                    </div>

                    <div>
                        <label class="{{ $labelClass }}">
                            Password
                            <span class="text-red-500" x-show="connectionType !== 'snmp' && {{ $hasExistingPassword ? 'false' : 'true' }}">*</span>
                        </label>
                        <div class="relative">
                            <input :type="showPassword ? 'text' : 'password'"
                                   name="password"
                                   class="{{ $inputClass }} pr-10"
                                   placeholder="{{ $hasExistingPassword ? 'Kosongkan jika tidak ingin mengubah password' : 'Masukkan password login OLT' }}"
                                   :required="connectionType !== 'snmp' && {{ $hasExistingPassword ? 'false' : 'true' }}">
                            <button type="button" x-on:click="showPassword = !showPassword"
                                    class="absolute inset-y-0 right-0 px-3 text-gray-400 hover:text-gray-700"
                                    title="Tampilkan/Sembunyikan">
                                <i class="fas" :class="showPassword ? 'fa-eye-slash' : 'fa-eye'"></i>
                            </button>
                        </div>
                    </div>
                </div>

                <div x-show="connectionType === 'api'" x-cloak>
                    <label class="{{ $labelClass }}">API Endpoint <span class="text-red-500">*</span></label>
                    <input type="text" name="api_endpoint"
                           value="{{ old('api_endpoint', $currentOlt?->api_endpoint) }}"
                           placeholder="https://10.10.10.2/api"
                           class="{{ $inputClass }} font-mono"
                           :required="connectionType === 'api'">
                    <p class="mt-1 text-xs text-gray-500">Format URL lengkap: <code class="font-mono">http://...</code> atau <code class="font-mono">https://...</code></p>
                </div>
            </div>
        </div>
    </section>

    {{-- BAGIAN 3: PROFIL DRIVER OLT --}}
    <section class="rounded-2xl border border-gray-200 bg-white overflow-hidden">
        <div class="px-5 py-3.5 bg-gray-50 border-b border-gray-200 flex items-center justify-between">
            <div class="flex items-center gap-3">
                <span class="w-7 h-7 rounded-lg bg-indigo-600 text-white text-xs font-bold flex items-center justify-center">3</span>
                <div>
                    <h3 class="text-sm font-bold text-gray-900">Profil Driver OLT (MIB / CLI)</h3>
                    <p class="text-xs text-gray-500">Biarkan Auto-detect untuk deteksi otomatis, atau pilih manual agar tidak pernah ditimpa</p>
                </div>
            </div>
        </div>

        <div class="p-5 space-y-4">
            <div>
                <label class="{{ $labelClass }}">Profil OLT</label>
                <select name="profile_id" x-model="profileId" class="{{ $inputClass }}">
                    <option value="">Auto-detect (Otomatis)</option>
                    @foreach(($availableProfiles ?? []) as $profId => $prof)
                    <option value="{{ $profId }}" {{ $selectedProfileId === $profId ? 'selected' : '' }}>
                        {{ $prof->name }} ({{ $prof->verified ? 'Terverifikasi' : 'Eksperimental' }})
                    </option>
                    @endforeach
                </select>
            </div>

            {{-- Info Dinamis Profil Terpilih --}}
            <div x-show="profileId === ''" class="rounded-xl bg-blue-50 border border-blue-200 p-3.5 text-xs text-blue-900 flex items-start gap-2.5">
                <i class="fas fa-magic text-blue-600 mt-0.5"></i>
                <div>
                    <p class="font-semibold">Mode Auto-detect Aktif</p>
                    <p class="mt-0.5 text-blue-800">Sistem akan otomatis mengecek <code class="font-mono">sysObjectID</code> dan probe OID status ONU untuk memilih profil terbaik. Jika perangkat tidak cocok dengan profil mana pun, sistem fallback ke <strong>Generic IF-MIB (Terbatas)</strong>.</p>
                </div>
            </div>

            <template x-if="profileId !== '' && profilesMeta[profileId]">
                <div class="rounded-xl bg-amber-50/70 border border-amber-200 p-3.5 text-xs text-amber-950 space-y-1.5">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span class="font-bold">
                            <i class="fas fa-lock text-amber-600 mr-1"></i>
                            Pilihan Manual: <span x-text="profilesMeta[profileId].name"></span>
                        </span>
                        <span class="px-2 py-0.5 rounded font-semibold text-[11px]"
                              :class="profilesMeta[profileId].verified ? 'bg-indigo-100 text-indigo-800' : 'bg-yellow-200 text-yellow-900'"
                              x-text="profilesMeta[profileId].verified ? 'Terverifikasi' : 'Eksperimental (Read-Only)'"></span>
                    </div>
                    <p class="text-amber-900">
                        Target Firmware: <span class="font-mono" x-text="profilesMeta[profileId].firmware"></span>
                        &nbsp;•&nbsp;
                        Confidence Field:
                        <strong>H:<span x-text="profilesMeta[profileId].confidence.high"></span></strong> /
                        <strong>M:<span x-text="profilesMeta[profileId].confidence.medium"></span></strong> /
                        <strong>L:<span x-text="profilesMeta[profileId].confidence.low"></span></strong>
                    </p>
                    <p class="text-[11px] text-amber-800">Pilihan manual selalu diprioritaskan dan tidak akan pernah ditimpa oleh auto-detect.</p>
                </div>
            </template>
        </div>
    </section>

    {{-- BAGIAN 4: LOKASI & CATATAN (OPSIONAL) --}}
    <section class="rounded-2xl border border-gray-200 bg-white overflow-hidden">
        <button type="button" x-on:click="showLocation = !showLocation"
                class="w-full px-5 py-3.5 bg-gray-50 border-b border-gray-200 flex items-center justify-between text-left hover:bg-gray-100 transition">
            <div class="flex items-center gap-3">
                <span class="w-7 h-7 rounded-lg bg-gray-200 text-gray-700 text-xs font-bold flex items-center justify-center">4</span>
                <div>
                    <h3 class="text-sm font-bold text-gray-900">Lokasi, Koordinat &amp; Catatan <span class="text-xs font-normal text-gray-500">(Opsional)</span></h3>
                    <p class="text-xs text-gray-500">Alamat POP, titik GPS peta, dan catatan teknis tambahan</p>
                </div>
            </div>
            <i class="fas text-gray-500 text-xs" :class="showLocation ? 'fa-chevron-up' : 'fa-chevron-down'"></i>
        </button>

        <div x-show="showLocation" x-cloak class="p-5 space-y-4">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="{{ $labelClass }}">Latitude</label>
                    <input type="text" name="latitude"
                           value="{{ old('latitude', $currentOlt?->latitude) }}"
                           placeholder="Contoh: -6.543210"
                           class="{{ $inputClass }} font-mono">
                </div>
                <div>
                    <label class="{{ $labelClass }}">Longitude</label>
                    <input type="text" name="longitude"
                           value="{{ old('longitude', $currentOlt?->longitude) }}"
                           placeholder="Contoh: 107.443210"
                           class="{{ $inputClass }} font-mono">
                </div>
            </div>

            <div>
                <label class="{{ $labelClass }}">Alamat / Lokasi POP</label>
                <textarea name="alamat" class="{{ $inputClass }}" rows="2" placeholder="Contoh: Ruang Server POP Ciater, Rak 1 Unit 2">{{ old('alamat', $currentOlt?->alamat) }}</textarea>
            </div>

            <div>
                <label class="{{ $labelClass }}">Catatan / Deskripsi</label>
                <textarea name="description" class="{{ $inputClass }}" rows="2" placeholder="Catatan tambahan (uplink, jalur feeder, PIC teknisi, dll.)">{{ old('description', $currentOlt?->description) }}</textarea>
            </div>
        </div>
    </section>
</div>

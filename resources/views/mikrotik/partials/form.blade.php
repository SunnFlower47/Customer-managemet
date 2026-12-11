@php
    $currentRouter = $mikrotik ?? null;
    $inputClass = 'w-full px-3.5 py-2.5 text-sm border border-gray-200 rounded-xl bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 transition';
    $labelClass = 'block text-xs font-semibold text-gray-700 mb-1.5';
    $initialSsl = (bool) old('use_ssl', $currentRouter?->use_ssl ?? false);
    $initialSslVerify = (bool) old('ssl_verify', $currentRouter ? ($currentRouter->ssl_verify ?? true) : false);
    $initialPort = (int) old('port', $currentRouter?->port ?? ($initialSsl ? 8729 : 8728));
@endphp

<div class="space-y-6"
     x-data="{
        useSsl: {{ $initialSsl ? 'true' : 'false' }},
        showPassword: false,
        toggleSsl() {
            const portEl = this.$refs.portInput;
            if (!portEl) return;
            if (this.useSsl && String(portEl.value) === '8728') {
                portEl.value = 8729;
            } else if (!this.useSsl && String(portEl.value) === '8729') {
                portEl.value = 8728;
            }
        }
     }">

    {{-- BAGIAN 1: IDENTITAS ROUTER --}}
    <section class="rounded-2xl border border-gray-200 bg-white overflow-hidden">
        <div class="px-5 py-3.5 bg-gray-50 border-b border-gray-200 flex items-center justify-between">
            <div class="flex items-center gap-3">
                <span class="w-7 h-7 rounded-lg bg-indigo-600 text-white text-xs font-bold flex items-center justify-center">1</span>
                <div>
                    <h3 class="text-sm font-bold text-gray-900">Identitas Router MikroTik</h3>
                    <p class="text-xs text-gray-500">Nama identifikasi, lokasi POP, dan versi RouterOS</p>
                </div>
            </div>
            <span class="text-[11px] font-semibold text-red-600 bg-red-50 px-2 py-0.5 rounded-md border border-red-100">Wajib *</span>
        </div>

        <div class="p-5 grid grid-cols-1 md:grid-cols-2 gap-5">
            <div class="md:col-span-2">
                <label class="{{ $labelClass }}">Nama Router <span class="text-red-500">*</span></label>
                <input type="text" name="nama"
                       value="{{ old('nama', $currentRouter?->nama) }}"
                       placeholder="Contoh: Router Pusat CCR2004 / POP Ciater"
                       class="{{ $inputClass }}" required>
                @error('nama') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
            </div>

            <div>
                <label class="{{ $labelClass }}">Lokasi / POP</label>
                <input type="text" name="location"
                       value="{{ old('location', $currentRouter?->location) }}"
                       placeholder="Contoh: Server Pusat / POP Utara"
                       class="{{ $inputClass }}">
                @error('location') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
            </div>

            <div>
                <label class="{{ $labelClass }}">Versi RouterOS</label>
                <select name="routeros_version" class="{{ $inputClass }}">
                    @php($rosVer = old('routeros_version', $currentRouter?->routeros_version ?? 'v7'))
                    <option value="v7.1+" {{ $rosVer === 'v7.1+' ? 'selected' : '' }}>RouterOS v7.1+ (Modern / WireGuard)</option>
                    <option value="v7" {{ $rosVer === 'v7' ? 'selected' : '' }}>RouterOS v7</option>
                    <option value="v6" {{ $rosVer === 'v6' ? 'selected' : '' }}>RouterOS v6 (Legacy)</option>
                </select>
                @error('routeros_version') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
            </div>
        </div>
    </section>

    {{-- BAGIAN 2: KONEKSI API & KEAMANAN SSL --}}
    <section class="rounded-2xl border border-gray-200 bg-white overflow-hidden">
        <div class="px-5 py-3.5 bg-gray-50 border-b border-gray-200 flex items-center justify-between">
            <div class="flex items-center gap-3">
                <span class="w-7 h-7 rounded-lg bg-indigo-600 text-white text-xs font-bold flex items-center justify-center">2</span>
                <div>
                    <h3 class="text-sm font-bold text-gray-900">Koneksi RouterOS API &amp; Keamanan TLS/SSL</h3>
                    <p class="text-xs text-gray-500">Gunakan API-SSL (8729) jika terhubung lewat IP Publik</p>
                </div>
            </div>
            <button type="button" x-on:click="$dispatch('open-guide-mikrotik', { tab: 'public-ssl' })"
                    class="text-xs font-semibold text-indigo-600 hover:text-indigo-800">
                <i class="fas fa-lock mr-1"></i>Panduan API-SSL
            </button>
        </div>

        <div class="p-5 space-y-5">
            <div class="grid grid-cols-1 md:grid-cols-3 gap-5">
                <div class="md:col-span-2">
                    <label class="{{ $labelClass }}">IP Address Router <span class="text-red-500">*</span></label>
                    <input type="text" name="ip_address"
                           value="{{ old('ip_address', $currentRouter?->ip_address) }}"
                           placeholder="Contoh: 103.x.x.x (IP Publik) atau 10.88.0.2 (VPN)"
                           class="{{ $inputClass }} font-mono" required>
                    @error('ip_address') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label class="{{ $labelClass }}">Port API <span class="text-red-500">*</span></label>
                    <input type="number" name="port" x-ref="portInput"
                           value="{{ $initialPort }}"
                           class="{{ $inputClass }} font-mono" min="1" max="65535" required>
                    <p class="text-[11px] text-gray-500 mt-1">8728 (Biasa) / 8729 (SSL)</p>
                    @error('port') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                </div>
            </div>

            {{-- Opsi SSL/TLS --}}
            <div class="rounded-xl p-4 border transition"
                 :class="useSsl ? 'bg-emerald-50/70 border-emerald-200' : 'bg-slate-50 border-slate-200'">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <label class="flex items-start gap-2.5 cursor-pointer">
                        <input type="checkbox" name="use_ssl" value="1"
                               x-model="useSsl"
                               x-on:change="toggleSsl()"
                               class="mt-0.5 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                        <span class="text-xs">
                            <span class="font-bold text-gray-900 block">Gunakan API-SSL (TLS Port 8729)</span>
                            <span class="text-gray-600">Terenkripsi; wajib jika memakai IP Publik di internet.</span>
                        </span>
                    </label>

                    <label class="flex items-start gap-2.5 cursor-pointer">
                        <input type="hidden" name="ssl_verify" value="0">
                        <input type="checkbox" name="ssl_verify" value="1"
                               {{ $initialSslVerify ? 'checked' : '' }}
                               class="mt-0.5 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                        <span class="text-xs">
                            <span class="font-bold text-gray-900 block">Verifikasi Sertifikat SSL</span>
                            <span class="text-gray-600">Matikan jika MikroTik memakai sertifikat <em>self-signed</em>.</span>
                        </span>
                    </label>
                </div>
            </div>

            {{-- Kredensial --}}
            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                <div>
                    <label class="{{ $labelClass }}">Username API <span class="text-red-500">*</span></label>
                    <input type="text" name="username"
                           value="{{ old('username', $currentRouter?->username ?? 'billing_bot') }}"
                           placeholder="Contoh: billing_bot"
                           class="{{ $inputClass }} font-mono" required>
                    <p class="mt-1 text-xs text-gray-500">Disarankan user khusus dengan policy <code class="font-mono">api,read,write</code>.</p>
                    @error('username') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label class="{{ $labelClass }}">
                        Password API
                        @if(!$currentRouter) <span class="text-red-500">*</span> @endif
                    </label>
                    <div class="relative">
                        <input :type="showPassword ? 'text' : 'password'" name="password"
                               {{ $currentRouter ? '' : 'required' }}
                               placeholder="{{ $currentRouter ? 'Kosongkan jika tidak ingin mengubah password' : 'Masukkan password user API MikroTik' }}"
                               class="{{ $inputClass }} pr-10">
                        <button type="button" x-on:click="showPassword = !showPassword"
                                class="absolute inset-y-0 right-0 px-3 text-gray-400 hover:text-gray-700">
                            <i class="fas" :class="showPassword ? 'fa-eye-slash' : 'fa-eye'"></i>
                        </button>
                    </div>
                    @error('password') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                </div>
            </div>
        </div>
    </section>

    {{-- BAGIAN 3: ISOLIR & CATATAN --}}
    <section class="rounded-2xl border border-gray-200 bg-white overflow-hidden">
        <div class="px-5 py-3.5 bg-gray-50 border-b border-gray-200 flex items-center gap-3">
            <span class="w-7 h-7 rounded-lg bg-indigo-600 text-white text-xs font-bold flex items-center justify-center">3</span>
            <div>
                <h3 class="text-sm font-bold text-gray-900">Pengaturan Isolir &amp; Catatan</h3>
                <p class="text-xs text-gray-500">Nama PPP Profile isolir khusus untuk router ini</p>
            </div>
        </div>

        <div class="p-5 grid grid-cols-1 md:grid-cols-2 gap-5">
            <div>
                <label class="{{ $labelClass }}">Nama Profile Isolir (PPP Profile)</label>
                <input type="text" name="isolir_profile"
                       value="{{ old('isolir_profile', $currentRouter?->isolir_profile ?? config('mikrotik.isolir.profile', 'ISOLIR')) }}"
                       placeholder="Contoh: ISOLIR"
                       class="{{ $inputClass }} font-mono">
                <p class="mt-1 text-xs text-gray-500">Harus sama persis (case-sensitive) dengan nama PPP Profile di MikroTik.</p>
                @error('isolir_profile') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
            </div>

            <div>
                <label class="{{ $labelClass }}">Catatan / Deskripsi</label>
                <input type="text" name="description"
                       value="{{ old('description', $currentRouter?->description) }}"
                       placeholder="Opsional (mis. Core Router PPPoE Utama)"
                       class="{{ $inputClass }}">
                @error('description') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
            </div>
        </div>
    </section>
</div>

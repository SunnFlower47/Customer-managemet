{{-- Modal Tautkan PPPoE MikroTik ke Pelanggan Existing (+ Perbaiki Salah Ketik PPPoE) --}}
<div x-data="{
        show: false,
        pppoeId: null,
        pppoeUsername: '',
        pppoeProfile: '',
        actionUrl: '',
        query: '',
        selectedId: null,
        selectedCustomer: null,
        updatePppoe: true,
        customers: @js($linkableCustomers ?? []),
        open(detail) {
            this.pppoeId = detail.id;
            this.pppoeUsername = detail.username || '';
            this.pppoeProfile = detail.profile || '';
            this.actionUrl = detail.actionUrl || '';
            this.query = '';
            this.selectedId = null;
            this.selectedCustomer = null;
            this.updatePppoe = true;
            this.show = true;
        },
        normalizeTokens(str) {
            return (str || '').toLowerCase().replace(/^demo_/, '').split(/[^a-z0-9]+/).filter(t => t.length >= 3);
        },
        similarityScore(customer) {
            const tokens = this.normalizeTokens(this.pppoeUsername);
            if (!tokens.length) return 0;
            const hay = ((customer.nama || '') + ' ' + (customer.pppoe || '')).toLowerCase();
            let score = 0;
            for (const t of tokens) {
                if (hay.includes(t)) score += 2;
            }
            if (!customer.has_mikrotik) score += 1;
            return score;
        },
        get filteredCustomers() {
            const q = this.query.trim().toLowerCase();
            let list = this.customers;
            if (q !== '') {
                list = list.filter(c =>
                    (c.nama || '').toLowerCase().includes(q) ||
                    (c.pppoe || '').toLowerCase().includes(q) ||
                    (c.no_hp || '').toLowerCase().includes(q)
                );
            }
            return list
                .map(c => ({ ...c, _score: this.similarityScore(c) }))
                .sort((a, b) => b._score - a._score || (a.nama || '').localeCompare(b.nama || ''))
                .slice(0, 30);
        },
        pick(customer) {
            this.selectedId = customer.id;
            this.selectedCustomer = customer;
        }
     }"
     x-show="show"
     x-on:open-link-customer.window="open($event.detail)"
     x-on:keydown.escape.window="show = false"
     class="fixed inset-0 z-50 overflow-y-auto"
     role="dialog"
     aria-modal="true"
     style="display: none;">

    <div x-show="show"
         x-on:click="show = false"
         class="fixed inset-0 bg-slate-900/60"></div>

    <div class="flex min-h-full items-center justify-center p-4">
        <div x-show="show"
             class="relative w-full max-w-2xl rounded-2xl bg-white shadow-2xl border border-gray-200 overflow-hidden">

            {{-- Header --}}
            <div class="bg-gradient-to-r from-indigo-600 to-blue-600 px-6 py-4 flex items-center justify-between text-white">
                <div>
                    <h3 class="text-base font-bold flex items-center gap-2">
                        <i class="fas fa-link"></i>Tautkan PPPoE ke Pelanggan yang Sudah Ada
                    </h3>
                    <p class="text-xs text-indigo-100 mt-0.5">
                        PPPoE Router: <span class="font-mono font-bold text-white" x-text="pppoeUsername"></span>
                        <span x-show="pppoeProfile"> • Profile: <span class="font-mono" x-text="pppoeProfile"></span></span>
                    </p>
                </div>
                <button type="button" x-on:click="show = false" class="w-8 h-8 rounded-lg bg-white/15 hover:bg-white/25 flex items-center justify-center">
                    <i class="fas fa-times"></i>
                </button>
            </div>

            {{-- Form --}}
            <form method="POST" :action="actionUrl" class="p-5 space-y-4">
                @csrf
                <input type="hidden" name="pelanggan_id" :value="selectedId">

                <div class="bg-blue-50 border border-blue-200 rounded-xl p-3 text-xs text-blue-900">
                    <i class="fas fa-info-circle mr-1 text-blue-600"></i>
                    Gunakan fitur ini jika pelanggan <strong>sudah terdaftar di database</strong> tetapi gagal tersinkron karena <strong>salah ketik username PPPoE</strong> atau belum tertaut ke router ini.
                </div>

                {{-- Search --}}
                <div>
                    <label class="block text-xs font-semibold text-gray-700 mb-1.5">Cari Pelanggan (Nama, PPPoE lama di database, atau No. HP)</label>
                    <div class="relative">
                        <i class="fas fa-search absolute left-3.5 top-3 text-gray-400 text-xs"></i>
                        <input type="text" x-model="query"
                               placeholder="Ketik nama pelanggan atau PPPoE yang salah ketik..."
                               class="w-full pl-9 pr-3.5 py-2.5 text-sm border border-gray-200 rounded-xl focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">
                    </div>
                </div>

                {{-- Customer Picker List --}}
                <div class="border border-gray-200 rounded-xl divide-y divide-gray-100 max-h-60 overflow-y-auto">
                    <template x-for="cust in filteredCustomers" :key="cust.id">
                        <button type="button"
                                x-on:click="pick(cust)"
                                :class="selectedId === cust.id ? 'bg-indigo-50 border-l-4 border-indigo-600' : 'hover:bg-gray-50'"
                                class="w-full px-3.5 py-2.5 text-left flex items-center justify-between gap-3 transition">
                            <div class="min-w-0">
                                <div class="flex items-center gap-1.5 flex-wrap">
                                    <span class="text-xs font-bold text-gray-900 truncate" x-text="cust.nama"></span>
                                    <span x-show="cust._score >= 2"
                                          class="px-1.5 py-0.5 rounded text-[10px] font-bold bg-amber-100 text-amber-800">
                                        Kandidat Mirip
                                    </span>
                                    <span x-show="!cust.has_mikrotik"
                                          class="px-1.5 py-0.5 rounded text-[10px] font-semibold bg-gray-100 text-gray-600">
                                        Belum ada router
                                    </span>
                                </div>
                                <p class="text-[11px] text-gray-500 font-mono mt-0.5 truncate">
                                    PPPoE DB: <span class="text-gray-700" x-text="cust.pppoe || '(kosong)'"></span>
                                    <span x-show="cust.no_hp"> • <span x-text="cust.no_hp"></span></span>
                                </p>
                            </div>
                            <span class="text-xs font-bold flex-shrink-0"
                                  :class="selectedId === cust.id ? 'text-indigo-600' : 'text-gray-400'">
                                <i class="fas" :class="selectedId === cust.id ? 'fa-check-circle' : 'fa-circle'"></i>
                            </span>
                        </button>
                    </template>
                    <div x-show="filteredCustomers.length === 0" class="p-6 text-center text-xs text-gray-400">
                        Tidak ada pelanggan cocok dengan kata kunci tersebut.
                    </div>
                </div>

                {{-- Preview Perbaikan PPPoE --}}
                <div x-show="selectedCustomer" x-cloak class="rounded-xl bg-amber-50 border border-amber-200 p-3.5 space-y-2.5 text-xs">
                    <div class="flex items-center justify-between flex-wrap gap-2">
                        <span class="font-bold text-amber-950">Pelanggan Terpilih: <span x-text="selectedCustomer?.nama"></span></span>
                        <span class="font-mono text-[11px] px-2 py-0.5 rounded bg-white border border-amber-200 text-amber-900">
                            <span x-text="selectedCustomer?.pppoe || '(kosong)'"></span> &rarr; <strong x-text="pppoeUsername"></strong>
                        </span>
                    </div>
                    <label class="flex items-start gap-2 cursor-pointer text-amber-950">
                        <input type="hidden" name="update_pppoe" value="0">
                        <input type="checkbox" name="update_pppoe" value="1" x-model="updatePppoe"
                               class="mt-0.5 rounded border-amber-300 text-indigo-600 focus:ring-indigo-500">
                        <span>
                            <strong>Perbaiki username PPPoE di data pelanggan</strong> agar sama persis dengan MikroTik (<code class="font-mono" x-text="pppoeUsername"></code>). Disarankan tetap dicentang supaya isolir/unisolir &amp; sinkronisasi cocok 100%.
                        </span>
                    </label>
                </div>

                {{-- Footer --}}
                <div class="flex items-center justify-end gap-2 pt-2 border-t border-gray-100">
                    <button type="button" x-on:click="show = false"
                            class="px-4 py-2 text-xs sm:text-sm font-semibold border border-gray-200 rounded-xl text-gray-700 hover:bg-gray-50">
                        Batal
                    </button>
                    <button type="submit" :disabled="!selectedId"
                            :class="selectedId ? 'bg-indigo-600 hover:bg-indigo-700 text-white' : 'bg-gray-200 text-gray-400 cursor-not-allowed'"
                            class="px-5 py-2 text-xs sm:text-sm font-semibold rounded-xl transition">
                        <i class="fas fa-link mr-1.5"></i>Simpan Tautan
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

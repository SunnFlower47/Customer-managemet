@php
    $accent = $accent ?? 'indigo';
    $btnBg = $accent === 'purple' ? 'bg-purple-600 hover:bg-purple-700' : 'bg-indigo-600 hover:bg-indigo-700';
    $ringColor = $accent === 'purple' ? 'focus:ring-purple-500 focus:border-purple-500' : 'focus:ring-indigo-500 focus:border-indigo-500';
    $badgeColor = $accent === 'purple' ? 'bg-purple-50 text-purple-700 border-purple-100' : 'bg-indigo-50 text-indigo-700 border-indigo-100';
    $checkColor = $accent === 'purple' ? 'text-purple-600 focus:ring-purple-500' : 'text-indigo-600 focus:ring-indigo-500';
@endphp

<div id="{{ $pickerId }}" class="hidden mb-5 bg-gray-50 border border-gray-200 rounded-2xl p-4 sm:p-5 space-y-4">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
        <div>
            <h3 class="text-sm font-semibold text-gray-900">{{ $title }}</h3>
            <p class="text-xs text-gray-500 mt-0.5">{{ $subtitle }}</p>
        </div>
        <button type="button"
                onclick="document.getElementById('{{ $pickerId }}').classList.add('hidden')"
                class="self-start sm:self-auto inline-flex items-center px-2.5 py-1 text-xs font-semibold text-gray-500 hover:text-gray-700 border border-gray-200 bg-white rounded-lg">
            <i class="fas fa-times mr-1"></i>Tutup
        </button>
    </div>

    @if($odps->isEmpty())
        <div class="py-6 text-center text-xs text-gray-500 bg-white rounded-xl border border-dashed border-gray-200">
            Tidak ada ODP lain yang tersedia untuk dihubungkan.
        </div>
    @else
        <form method="POST" action="{{ $action }}" class="space-y-3">
            @csrf
            <div class="flex flex-col sm:flex-row gap-2.5">
                <div class="relative flex-1">
                    <i class="fas fa-search text-xs text-gray-400 absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none"></i>
                    <input type="text"
                           data-picker-search
                           placeholder="Cari kode ODP, nama, alamat, atau ODC..."
                           class="w-full pl-9 pr-3 py-2.5 text-sm bg-white border border-gray-200 rounded-xl focus:outline-none focus:ring-2 {{ $ringColor }}">
                </div>
                <div class="flex items-center gap-2">
                    <button type="button"
                            data-picker-filter="all"
                            class="px-3 py-2 text-xs font-semibold rounded-xl border {{ $badgeColor }}">
                        Semua ({{ $odps->count() }})
                    </button>
                    <button type="button"
                            data-picker-filter="unassigned"
                            class="px-3 py-2 text-xs font-semibold rounded-xl border border-gray-200 bg-white text-gray-600 hover:bg-gray-100">
                        Belum Terhubung ({{ $odps->whereNull('odc_id')->whereNull('parent_odp_id')->count() }})
                    </button>
                </div>
            </div>

            <div class="max-h-64 overflow-y-auto bg-white border border-gray-200 rounded-xl divide-y divide-gray-100" data-picker-list>
                @foreach($odps as $itemOdp)
                    @php
                        $isUnassigned = is_null($itemOdp->odc_id) && is_null($itemOdp->parent_odp_id);
                        $connectionLabel = 'Belum terhubung';
                        if ($itemOdp->parentOdp) {
                            $connectionLabel = 'Child dari ' . $itemOdp->parentOdp->kode_odp;
                        } elseif ($itemOdp->odc) {
                            $connectionLabel = 'Saat ini di ' . $itemOdp->odc->kode_odc;
                        }
                        $searchBlob = strtolower(trim(
                            $itemOdp->kode_odp . ' ' .
                            $itemOdp->nama . ' ' .
                            ($itemOdp->alamat ?? '') . ' ' .
                            ($itemOdp->odc->kode_odc ?? '') . ' ' .
                            ($itemOdp->odc->nama ?? '') . ' ' .
                            ($itemOdp->parentOdp->kode_odp ?? '')
                        ));
                    @endphp
                    <label class="flex items-start gap-3 px-3.5 py-2.5 hover:bg-gray-50 cursor-pointer transition"
                           data-picker-item
                           data-unassigned="{{ $isUnassigned ? '1' : '0' }}"
                           data-search="{{ $searchBlob }}">
                        <input type="checkbox"
                               name="{{ $inputName }}"
                               value="{{ $itemOdp->id }}"
                               class="mt-1 rounded border-gray-300 {{ $checkColor }}"
                               data-picker-checkbox>
                        <div class="flex-1 min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="text-sm font-semibold text-gray-900">{{ $itemOdp->kode_odp }}</span>
                                <span class="text-xs text-gray-600 truncate">{{ $itemOdp->nama }}</span>
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold {{ $itemOdp->status === 'aktif' ? 'bg-green-100 text-green-700' : ($itemOdp->status === 'penuh' ? 'bg-amber-100 text-amber-700' : 'bg-red-100 text-red-700') }}">
                                    {{ ucfirst($itemOdp->status) }}
                                </span>
                                <span class="text-[11px] text-gray-500">
                                    {{ $itemOdp->port_terpakai }}/{{ $itemOdp->kapasitas }} port
                                </span>
                            </div>
                            <div class="flex flex-wrap items-center gap-2 mt-0.5 text-[11px] {{ $isUnassigned ? 'text-emerald-600 font-medium' : 'text-amber-700' }}">
                                <span><i class="fas {{ $isUnassigned ? 'fa-circle-check' : 'fa-link' }} mr-1"></i>{{ $connectionLabel }}</span>
                                @if($itemOdp->alamat)
                                    <span class="text-gray-400 truncate">&bull; {{ Str::limit($itemOdp->alamat, 45) }}</span>
                                @endif
                            </div>
                        </div>
                    </label>
                @endforeach
                <div class="hidden px-4 py-6 text-center text-xs text-gray-500" data-picker-empty>
                    Tidak ada ODP yang cocok dengan pencarian.
                </div>
            </div>

            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pt-1">
                <p class="text-xs text-gray-600">
                    Dipilih: <span class="font-bold text-gray-900" data-picker-count>0</span> ODP
                </p>
                <button type="submit"
                        data-picker-submit
                        disabled
                        class="inline-flex items-center justify-center px-4 py-2 text-xs sm:text-sm font-semibold text-white rounded-xl transition disabled:opacity-50 disabled:cursor-not-allowed {{ $btnBg }}">
                    <i class="fas fa-link mr-2"></i>Hubungkan ODP Terpilih
                </button>
            </div>
        </form>
    @endif
</div>

@once
@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function() {
    document.querySelectorAll('[data-picker-list]').forEach(function(listEl) {
        var root = listEl.closest('div[id]');
        if (!root) return;

        var searchInput = root.querySelector('[data-picker-search]');
        var filterBtns = root.querySelectorAll('[data-picker-filter]');
        var items = root.querySelectorAll('[data-picker-item]');
        var emptyEl = root.querySelector('[data-picker-empty]');
        var countEl = root.querySelector('[data-picker-count]');
        var submitBtn = root.querySelector('[data-picker-submit]');
        var currentFilter = 'all';

        function applyFilter() {
            var q = (searchInput ? searchInput.value : '').toLowerCase().trim();
            var tokens = q ? q.split(/\s+/).filter(Boolean) : [];
            var visible = 0;

            items.forEach(function(item) {
                var matchesFilter = currentFilter === 'all' || item.dataset.unassigned === '1';
                var blob = item.dataset.search || '';
                var matchesQuery = tokens.length === 0 || tokens.every(function(t) {
                    return blob.indexOf(t) !== -1;
                });

                var show = matchesFilter && matchesQuery;
                item.classList.toggle('hidden', !show);
                if (show) visible++;
            });

            if (emptyEl) {
                emptyEl.classList.toggle('hidden', visible > 0);
            }
        }

        function updateCount() {
            var checked = root.querySelectorAll('[data-picker-checkbox]:checked').length;
            if (countEl) countEl.textContent = checked;
            if (submitBtn) submitBtn.disabled = checked === 0;
        }

        if (searchInput) {
            searchInput.addEventListener('input', applyFilter);
        }

        filterBtns.forEach(function(btn) {
            btn.addEventListener('click', function() {
                currentFilter = btn.dataset.pickerFilter || 'all';
                filterBtns.forEach(function(other) {
                    var active = other === btn;
                    other.classList.toggle('bg-indigo-50', active);
                    other.classList.toggle('text-indigo-700', active);
                    other.classList.toggle('border-indigo-100', active);
                    other.classList.toggle('bg-white', !active);
                    other.classList.toggle('text-gray-600', !active);
                    other.classList.toggle('border-gray-200', !active);
                });
                applyFilter();
            });
        });

        root.addEventListener('change', function(e) {
            if (e.target && e.target.matches('[data-picker-checkbox]')) {
                updateCount();
            }
        });
    });
});
</script>
@endpush
@endonce

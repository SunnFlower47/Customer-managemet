<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\IsolirLog;
use App\Models\Mikrotik;
use App\Models\MikrotikPppoeUser;
use App\Models\Pelanggan;
use App\Services\MikrotikService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class MikrotikController extends Controller
{
    protected $mikrotikService;

    public function __construct(MikrotikService $mikrotikService)
    {
        $this->mikrotikService = $mikrotikService;
    }

    /**
     * MikroTik Operations Dashboard & Router List
     */
    public function index()
    {
        $routers = Mikrotik::withCount([
            'pppoeUsers',
            'pppoeUsers as active_pppoe_count' => fn ($q) => $q->where('is_active', true),
            'pppoeUsers as mapped_pppoe_count' => fn ($q) => $q->whereNotNull('pelanggan_id'),
            'pppoeUsers as unmapped_pppoe_count' => fn ($q) => $q->whereNull('pelanggan_id'),
        ])->orderBy('nama')->get();

        $totalPppoe = (int) $routers->sum('pppoe_users_count');
        $activePppoe = (int) $routers->sum('active_pppoe_count');
        $mappedPppoe = (int) $routers->sum('mapped_pppoe_count');
        $unmappedPppoe = (int) $routers->sum('unmapped_pppoe_count');

        $dashboardStats = [
            'total_routers' => $routers->count(),
            'online_routers' => $routers->where('connection_status', 'online')->count(),
            'error_routers' => $routers->where('connection_status', 'error')->count(),
            'untested_routers' => $routers->filter(fn ($r) => !in_array($r->connection_status, ['online', 'error'], true))->count(),
            'ssl_routers' => $routers->filter(fn ($r) => $r->shouldUseSsl())->count(),
            'total_pppoe' => $totalPppoe,
            'active_pppoe' => $activePppoe,
            'offline_pppoe' => max(0, $totalPppoe - $activePppoe),
            'mapped_pppoe' => $mappedPppoe,
            'unmapped_pppoe' => $unmappedPppoe,
            'pelanggan_isolir' => Pelanggan::where('status', 'isolir')->count(),
            'testing_mode' => (bool) config('mikrotik.testing_mode', false),
            'isolir_mode' => (string) config('mikrotik.isolir.mode', 'profile'),
            'default_isolir_profile' => (string) config('mikrotik.isolir.profile', 'ISOLIR'),
        ];

        $profileBreakdown = MikrotikPppoeUser::query()
            ->select('profile', DB::raw('COUNT(*) as total'))
            ->whereNotNull('profile')
            ->where('profile', '!=', '')
            ->groupBy('profile')
            ->orderByDesc('total')
            ->limit(6)
            ->get();

        $recentIsolirLogs = Schema::hasTable('isolir_logs')
            ? IsolirLog::with(['pelanggan:id,nama,pppoe', 'mikrotik:id,nama'])
                ->latest()
                ->limit(8)
                ->get()
            : collect();

        return view('mikrotik.index', compact(
            'routers',
            'dashboardStats',
            'profileBreakdown',
            'recentIsolirLogs'
        ));
    }

    /**
     * Show create form
     */
    public function create()
    {
        return view('mikrotik.create');
    }

    /**
     * Store new router
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'nama' => 'required|string|max:255',
            'ip_address' => 'required|ip',
            'port' => 'required|integer|min:1|max:65535',
            'use_ssl' => 'nullable|boolean',
            'ssl_verify' => 'nullable|boolean',
            'isolir_profile' => 'nullable|string|max:100',
            'routeros_version' => 'nullable|in:v6,v7,v7.1+',
            'username' => 'required|string',
            'password' => 'required|string',
            'location' => 'nullable|string',
            'description' => 'nullable|string',
        ]);

        $validated['use_ssl'] = $request->boolean('use_ssl');
        $validated['ssl_verify'] = $request->has('ssl_verify') ? $request->boolean('ssl_verify') : true;

        $router = Mikrotik::create($validated);

        return redirect()->route('mikrotik.index')->with('success', 'Router MikroTik berhasil ditambahkan.');
    }

    /**
     * Show edit form
     */
    public function edit(Mikrotik $mikrotik)
    {
        return view('mikrotik.edit', compact('mikrotik'));
    }

    /**
     * Update router
     */
    public function update(Request $request, Mikrotik $mikrotik)
    {
        $validated = $request->validate([
            'nama' => 'required|string|max:255',
            'ip_address' => 'required|ip',
            'port' => 'required|integer|min:1|max:65535',
            'use_ssl' => 'nullable|boolean',
            'ssl_verify' => 'nullable|boolean',
            'isolir_profile' => 'nullable|string|max:100',
            'routeros_version' => 'nullable|in:v6,v7,v7.1+',
            'username' => 'required|string',
            'password' => 'nullable|string', // Nullable on update
            'location' => 'nullable|string',
            'description' => 'nullable|string',
        ]);

        $validated['use_ssl'] = $request->boolean('use_ssl');
        $validated['ssl_verify'] = $request->has('ssl_verify') ? $request->boolean('ssl_verify') : true;

        if (empty($validated['password'])) {
            unset($validated['password']);
        }

        $mikrotik->update($validated);

        return redirect()->route('mikrotik.index')->with('success', 'Router MikroTik berhasil diperbarui.');
    }

    /**
     * Delete router
     */
    public function destroy(Mikrotik $mikrotik)
    {
        $mikrotik->delete();
        return redirect()->route('mikrotik.index')->with('success', 'Router MikroTik berhasil dihapus.');
    }

    /**
     * Test Connection (AJAX)
     */
    public function testConnection(Mikrotik $mikrotik)
    {
        $result = $this->mikrotikService->testConnection($mikrotik);
        return response()->json($result);
    }

    /**
     * Sync Users from Router
     */
    public function sync(Mikrotik $mikrotik)
    {
        $result = $this->mikrotikService->syncPppoeUsers($mikrotik);
        
        if ($result['success']) {
            return redirect()->back()->with('success', "Sync berhasil! Total: {$result['total']}, Baru: {$result['new']}, Updated: {$result['updated']}");
        } else {
            return redirect()->back()->with('error', "Sync gagal: " . $result['message']);
        }
    }

    /**
     * Show detail router and its users
     */
    public function show(Request $request, Mikrotik $mikrotik)
    {
        $search = trim((string) $request->query('search', ''));
        $filter = (string) $request->query('filter', 'all');

        $routerStats = [
            'total' => $mikrotik->pppoeUsers()->count(),
            'active' => $mikrotik->pppoeUsers()->where('is_active', true)->count(),
            'mapped' => $mikrotik->pppoeUsers()->whereNotNull('pelanggan_id')->count(),
            'unmapped' => $mikrotik->pppoeUsers()->whereNull('pelanggan_id')->count(),
        ];
        $routerStats['offline'] = max(0, $routerStats['total'] - $routerStats['active']);

        $usersQuery = $mikrotik->pppoeUsers()->with('pelanggan');

        if ($search !== '') {
            $usersQuery->where(function ($q) use ($search) {
                $q->where('username', 'like', "%{$search}%")
                    ->orWhere('profile', 'like', "%{$search}%")
                    ->orWhere('remote_address', 'like', "%{$search}%")
                    ->orWhereHas('pelanggan', fn ($pq) => $pq->where('nama', 'like', "%{$search}%"));
            });
        }

        if ($filter === 'active') {
            $usersQuery->where('is_active', true);
        } elseif ($filter === 'offline') {
            $usersQuery->where('is_active', false);
        } elseif ($filter === 'unmapped') {
            $usersQuery->whereNull('pelanggan_id');
        }

        $users = $usersQuery->orderBy('username')->paginate(15)->withQueryString();

        $recentIsolirLogs = Schema::hasTable('isolir_logs')
            ? IsolirLog::with('pelanggan:id,nama,pppoe')
                ->where('mikrotik_id', $mikrotik->id)
                ->latest()
                ->limit(6)
                ->get()
            : collect();

        $linkableCustomers = $this->getLinkableCustomers();

        return view('mikrotik.show', compact(
            'mikrotik',
            'users',
            'routerStats',
            'recentIsolirLogs',
            'linkableCustomers',
            'search',
            'filter'
        ));
    }
    
    /**
     * Show unmapped users (Belum Sinkron)
     * "Aksi Cepat" page
     */
    public function unmapped(Request $request, Mikrotik $mikrotik)
    {
        $search = trim((string) $request->query('search', ''));
        $query = $mikrotik->pppoeUsers()->whereNull('pelanggan_id');

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('username', 'like', "%{$search}%")
                    ->orWhere('profile', 'like', "%{$search}%")
                    ->orWhere('remote_address', 'like', "%{$search}%");
            });
        }

        $users = $query->orderBy('username')->get();
        $linkableCustomers = $this->getLinkableCustomers();

        return view('mikrotik.unmapped', compact('mikrotik', 'users', 'linkableCustomers', 'search'));
    }

    /**
     * Create Customer from PPPoE User (Redirect to Pelanggan Create with prefill params)
     */
    public function createCustomerFromPppoe(MikrotikPppoeUser $pppoeUser)
    {
        return redirect()->route('pelanggans.create', [
            'pppoe_user_id' => $pppoeUser->id,
            'mikrotik_id' => $pppoeUser->mikrotik_id,
            'pppoe_username' => $pppoeUser->username,
            'packet_name' => $pppoeUser->profile,
        ]);
    }

    /**
     * Link an unmapped PPPoE secret to an existing customer, optionally fixing typo in pelanggan.pppoe.
     */
    public function linkCustomer(Request $request, MikrotikPppoeUser $pppoeUser)
    {
        $validated = $request->validate([
            'pelanggan_id' => 'required|exists:pelanggans,id',
            'update_pppoe' => 'nullable|boolean',
        ]);

        $updatePppoe = $request->has('update_pppoe') ? $request->boolean('update_pppoe') : true;
        $pelanggan = Pelanggan::findOrFail((int) $validated['pelanggan_id']);
        $mikrotik = $pppoeUser->mikrotik;

        if ($updatePppoe && $pelanggan->pppoe !== $pppoeUser->username) {
            $conflict = Pelanggan::where('pppoe', $pppoeUser->username)
                ->where('id', '!=', $pelanggan->id)
                ->first();

            if ($conflict) {
                return redirect()->back()->with(
                    'error',
                    "Tidak dapat memperbarui PPPoE ke '{$pppoeUser->username}' karena sudah digunakan oleh pelanggan lain ({$conflict->nama})."
                );
            }
        }

        $oldPppoe = (string) ($pelanggan->pppoe ?? '');

        DB::transaction(function () use ($pppoeUser, $pelanggan, $mikrotik, $updatePppoe) {
            // Detach any old PPPoE secret on the same router pointing to this customer if different
            MikrotikPppoeUser::where('pelanggan_id', $pelanggan->id)
                ->where('id', '!=', $pppoeUser->id)
                ->update(['pelanggan_id' => null]);

            $pppoeUser->update(['pelanggan_id' => $pelanggan->id]);

            $pelangganUpdates = [
                'mikrotik_id' => $pppoeUser->mikrotik_id,
                'exists_in_mikrotik' => true,
                'mikrotik_router_name' => $mikrotik?->nama,
                'mikrotik_profile' => $pppoeUser->profile,
                'mikrotik_ip' => $pppoeUser->remote_address,
                'mikrotik_status' => $pppoeUser->is_active ? 'active' : ($pppoeUser->status ?: 'offline'),
                'mikrotik_last_checked' => now(),
            ];

            if ($updatePppoe) {
                $pelangganUpdates['pppoe'] = $pppoeUser->username;
            }

            $pelanggan->update($pelangganUpdates);
        });

        $msg = "PPPoE '{$pppoeUser->username}' berhasil ditautkan ke pelanggan {$pelanggan->nama}.";
        if ($updatePppoe && $oldPppoe !== '' && $oldPppoe !== $pppoeUser->username) {
            $msg .= " PPPoE pelanggan diperbarui dari '{$oldPppoe}' menjadi '{$pppoeUser->username}'.";
        }

        return redirect()->back()->with('success', $msg);
    }

    /**
     * Load lightweight list of existing customers for quick-link modal (searchable client-side).
     */
    protected function getLinkableCustomers()
    {
        return Pelanggan::query()
            ->select(['id', 'nama', 'pppoe', 'no_hp', 'status', 'mikrotik_id'])
            ->orderByRaw('CASE WHEN mikrotik_id IS NULL THEN 0 ELSE 1 END')
            ->orderBy('nama')
            ->get()
            ->map(fn (Pelanggan $p) => [
                'id' => $p->id,
                'nama' => (string) $p->nama,
                'pppoe' => (string) ($p->pppoe ?? ''),
                'no_hp' => (string) ($p->no_hp ?? ''),
                'status' => (string) ($p->status ?? 'aktif'),
                'has_mikrotik' => $p->mikrotik_id !== null,
            ])
            ->values();
    }
}

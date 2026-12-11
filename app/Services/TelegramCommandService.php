<?php

namespace App\Services;

use App\Models\AuditTrail;
use App\Models\Mikrotik;
use App\Models\Olt;
use App\Models\Onu;
use App\Models\Pelanggan;
use App\Models\Pembayaran;
use App\Models\TelegramConfirmation;
use App\Models\User;
use App\Support\BillingDueDateHelper;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class TelegramCommandService
{
    public function __construct(
        protected TelegramService $telegram,
        protected TelegramLinkService $linkService,
        protected IsolirService $isolirService,
        protected ?TelegramSettingService $settings = null
    ) {
        $this->settings ??= app(TelegramSettingService::class);
    }

    public function handleUpdate(array $update): void
    {
        $updateId = $update['update_id'] ?? null;

        if (isset($update['callback_query']) && is_array($update['callback_query'])) {
            $chatId = (string) data_get($update, 'callback_query.message.chat.id', data_get($update, 'callback_query.from.id', ''));
            Log::debug('[Telegram] Update masuk.', [
                'update_id' => $updateId,
                'chat_id' => $chatId,
                'command' => 'callback_query',
            ]);
            $this->handleCallbackQuery($update['callback_query']);
            return;
        }

        if (isset($update['message']) && is_array($update['message'])) {
            $this->handleMessage($update['message'], $updateId);
        }
    }

    public static function isCommandMessage(array $update): bool
    {
        $message = $update['message'] ?? null;
        if (!is_array($message)) {
            return false;
        }

        $text = ltrim((string) data_get($message, 'text', ''));

        return str_starts_with($text, '/');
    }

    public static function extractCommandName(array $update): ?string
    {
        $text = trim((string) data_get($update, 'message.text', ''));
        if ($text === '' || !str_starts_with($text, '/')) {
            return isset($update['callback_query']) ? 'callback_query' : null;
        }

        $parts = preg_split('/\s+/', $text, 2);
        $rawCommand = strtolower((string) ($parts[0] ?? ''));

        return preg_replace('/@[a-z0-9_]+$/i', '', $rawCommand) ?: $rawCommand;
    }

    public static function isLinkCommandInPrivateChat(array $update): bool
    {
        $message = $update['message'] ?? null;
        if (!is_array($message)) {
            return false;
        }

        $chatType = (string) data_get($message, 'chat.type', '');
        $text = ltrim((string) data_get($message, 'text', ''));

        return $chatType === 'private' && (bool) preg_match('/^\/link(?:@[A-Za-z0-9_]+)?(?:\s+|$)/i', $text);
    }

    protected function handleMessage(array $message, mixed $updateId = null): void
    {
        $chatId = (string) data_get($message, 'chat.id', '');
        $chatType = (string) data_get($message, 'chat.type', '');
        $text = trim((string) data_get($message, 'text', ''));

        if ($chatId === '' || $text === '' || !str_starts_with($text, '/')) {
            return;
        }

        [$command, $args] = $this->parseCommand($text);

        Log::debug('[Telegram] Update masuk.', [
            'update_id' => $updateId,
            'chat_id' => $chatId,
            'command' => $command,
        ]);

        if ($command === '/link') {
            if ($chatType !== 'private') {
                $this->telegram->sendMessage(
                    $chatId,
                    '❌ Perintah /link hanya diizinkan di <b>private chat</b> langsung dengan bot.'
                );
                return;
            }

            $result = $this->linkService->redeemCode($args, $chatId);
            $this->telegram->sendMessage($chatId, $result['message']);
            return;
        }

        $user = User::where('telegram_chat_id', $chatId)->where('aktif', true)->first();
        if (!$user) {
            if (in_array($command, ['/start', '/help'], true)) {
                $this->sendUnlinkedGuide($chatId);
                return;
            }

            $this->telegram->sendMessage($chatId, 'Akun belum terhubung, gunakan /link KODE.');
            return;
        }

        match ($command) {
            '/start', '/help' => $this->handleHelp($chatId, $user),
            '/status' => $this->handleStatus($chatId),
            '/cek' => $this->handleCek($chatId, $args),
            '/onu' => $this->handleOnu($chatId, $args),
            '/tagihan' => $this->handleTagihan($chatId, $args),
            '/isolir' => $this->handleIsolirRequest($chatId, $chatType, $user, 'isolir', $args),
            '/unisolir' => $this->handleIsolirRequest($chatId, $chatType, $user, 'unisolir', $args),
            default => $this->telegram->sendMessage($chatId, "Perintah tidak dikenal. Ketik /help untuk daftar perintah."),
        };
    }

    protected function sendUnlinkedGuide(string $chatId): void
    {
        $lines = [
            '🤖 <b>Bot Monitoring & Operasional ISP</b>',
            'Chat Telegram ini belum terhubung ke akun sistem.',
            '',
            '<b>Cara menautkan akun:</b>',
            '1. Masuk ke dashboard web admin -> <b>Pengaturan -> Telegram</b> (atau buka <code>/telegram/link</code>).',
            '2. Klik <b>Buat Kode /link Akun Saya</b>.',
            '3. Kirim perintah <code>/link KODE</code> langsung ke private chat bot ini.',
        ];

        $this->telegram->sendMessage($chatId, implode("\n", $lines));
    }

    protected function handleCallbackQuery(array $callbackQuery): void
    {
        $callbackId = (string) ($callbackQuery['id'] ?? '');
        $chatId = (string) data_get($callbackQuery, 'message.chat.id', data_get($callbackQuery, 'from.id', ''));
        $messageId = (int) data_get($callbackQuery, 'message.message_id', 0);
        $data = (string) ($callbackQuery['data'] ?? '');

        if ($chatId === '' || $data === '') {
            return;
        }

        $user = User::where('telegram_chat_id', $chatId)->where('aktif', true)->first();
        if (!$user) {
            return;
        }

        if (!preg_match('/^iso:(confirm|cancel):([A-Za-z0-9]{16,64})$/', $data, $matches)) {
            if ($callbackId !== '') {
                $this->telegram->answerCallbackQuery($callbackId, 'Aksi tidak dikenal.');
            }
            return;
        }

        $decision = $matches[1];
        $token = $matches[2];

        /** @var TelegramConfirmation|null $confirmation */
        $confirmation = TelegramConfirmation::with('pelanggan')->where('token', $token)->first();

        if (!$confirmation || $confirmation->user_id !== $user->id || (string) $confirmation->chat_id !== $chatId) {
            $this->recordAudit($user, $chatId, 'telegram_confirmation_invalid', null, [
                'decision' => $decision,
                'reason' => 'token_not_found_or_mismatch',
            ]);
            $this->replyCallback($callbackId, $chatId, $messageId, '❌ Konfirmasi tidak valid untuk akun/chat ini.', true);
            return;
        }

        if ($confirmation->isUsed()) {
            $this->replyCallback($callbackId, $chatId, $messageId, '⚠️ Token konfirmasi sudah pernah digunakan.', true);
            return;
        }

        if ($confirmation->isExpired()) {
            $this->replyCallback($callbackId, $chatId, $messageId, '⏰ Token konfirmasi sudah kadaluarsa (>60 detik). Ulangi perintah.', true);
            return;
        }

        if ($decision === 'cancel') {
            $claimed = TelegramConfirmation::where('id', $confirmation->id)
                ->whereNull('used_at')
                ->where('expires_at', '>', now())
                ->update(['used_at' => now()]);

            if ($claimed === 0) {
                $this->replyCallback($callbackId, $chatId, $messageId, '⚠️ Token sudah tidak berlaku.', true);
                return;
            }

            $this->recordAudit($user, $chatId, "telegram_{$confirmation->action}_cancelled", $confirmation->pelanggan);
            $this->replyCallback($callbackId, $chatId, $messageId, '❎ Aksi dibatalkan.', false);
            return;
        }

        if (!$user->can('isolir-pelanggan')) {
            $this->recordAudit($user, $chatId, 'telegram_isolir_permission_denied', $confirmation->pelanggan);
            $this->replyCallback($callbackId, $chatId, $messageId, '⛔ Akses ditolak (permission isolir-pelanggan tidak ada).', true);
            return;
        }

        if ($this->isHourlyActionLimitExceeded($user)) {
            $limit = (int) $this->settings->get('action_rate_limit_per_hour', 20);
            $this->replyCallback($callbackId, $chatId, $messageId, "⏳ Batas {$limit} aksi/jam tercapai.", true);
            return;
        }

        $claimed = DB::transaction(function () use ($confirmation) {
            return TelegramConfirmation::where('id', $confirmation->id)
                ->whereNull('used_at')
                ->where('expires_at', '>', now())
                ->update(['used_at' => now()]);
        });

        if ($claimed === 0) {
            $this->replyCallback($callbackId, $chatId, $messageId, '⚠️ Token konfirmasi sudah digunakan atau kadaluarsa.', true);
            return;
        }

        $pelanggan = $confirmation->pelanggan;
        if (!$pelanggan) {
            $this->replyCallback($callbackId, $chatId, $messageId, '❌ Data pelanggan tidak ditemukan.', true);
            return;
        }

        $reason = $confirmation->reason ?: "Eksekusi via Telegram ({$user->name} / chat {$chatId})";
        $result = $confirmation->action === 'isolir'
            ? $this->isolirService->isolate($pelanggan, $reason, $user)
            : $this->isolirService->unisolate($pelanggan, $reason, $user);

        $this->recordAudit($user, $chatId, "telegram_{$confirmation->action}", $pelanggan, [
            'reason' => $reason,
            'result_status' => $result['status'] ?? null,
            'success' => (bool) ($result['success'] ?? false),
            'message' => $result['message'] ?? null,
        ]);

        $emoji = !empty($result['success']) ? '✅' : '❌';
        $finalText = "{$emoji} <b>" . strtoupper($confirmation->action) . "</b> - "
            . $this->telegram->escape($pelanggan->nama)
            . " (<code>" . $this->telegram->escape($pelanggan->pppoe) . "</code>)\n"
            . $this->telegram->escape((string) ($result['message'] ?? 'Selesai'));

        $this->replyCallback($callbackId, $chatId, $messageId, $finalText, false);
    }

    protected function handleHelp(string $chatId, User $user): void
    {
        $lines = [
            "🤖 <b>Bot Monitoring & Operasional ISP</b>",
            "Akun terhubung: <b>" . $this->telegram->escape($user->name) . "</b>",
            "",
            "<b>Perintah Tersedia:</b>",
            "• <code>/status</code> — Ringkasan router, OLT, ONU offline, & pelanggan isolir",
            "• <code>/cek &lt;pppoe|nama&gt;</code> — Cari info pelanggan",
            "• <code>/onu &lt;serial|pppoe&gt;</code> — Info ONU & RX power (read-only)",
            "• <code>/tagihan &lt;pppoe&gt;</code> — Cek tagihan belum bayar",
        ];

        if ($user->can('isolir-pelanggan')) {
            $lines[] = "• <code>/isolir &lt;pppoe&gt; [alasan]</code> — Isolir 1 pelanggan (2 langkah konfirmasi)";
            $lines[] = "• <code>/unisolir &lt;pppoe&gt;</code> — Buka isolir 1 pelanggan (2 langkah konfirmasi)";
        }

        $this->telegram->sendMessage($chatId, implode("\n", $lines));
    }

    protected function handleStatus(string $chatId): void
    {
        $routers = Mikrotik::where('is_active', true)->get();
        $routersUp = $routers->where('connection_status', 'online')->count();
        $routersDown = $routers->count() - $routersUp;

        $olts = Olt::where('is_active', true)->get();
        $oltsUp = $olts->where('status', 'online')->count();
        $oltsDown = $olts->count() - $oltsUp;

        $onuOffline = Onu::whereIn('status', ['offline', 'los', 'dying_gasp'])->count();
        $isolatedCount = Pelanggan::where('status', 'isolir')->count();
        $time = now()->setTimezone('Asia/Jakarta')->format('d/m/Y H:i:s') . ' WIB';

        $downRouterNames = $routers->where('connection_status', '!=', 'online')
            ->pluck('nama')
            ->take(5)
            ->map(fn ($name) => $this->telegram->escape($name))
            ->implode(', ');

        $lines = [
            "📡 <b>STATUS JARINGAN & BILLING</b>",
            "• <b>Router MikroTik:</b> {$routersUp} UP / {$routersDown} DOWN (Total: {$routers->count()})",
            "• <b>OLT Aktif:</b> {$oltsUp} Online / {$oltsDown} Offline (Total: {$olts->count()})",
            "• <b>ONU Offline/LOS/DG:</b> {$onuOffline}",
            "• <b>Pelanggan Isolir:</b> {$isolatedCount}",
        ];

        if ($downRouterNames !== '') {
            $lines[] = "• <b>Router Bermasalah:</b> {$downRouterNames}";
        }

        $lines[] = "<b>Waktu:</b> {$time}";

        $this->telegram->sendMessage($chatId, implode("\n", $lines));
    }

    protected function handleCek(string $chatId, string $query): void
    {
        $query = trim($query);
        if (mb_strlen($query) < 2) {
            $this->telegram->sendMessage($chatId, 'Gunakan: <code>/cek &lt;pppoe atau nama&gt;</code> (minimal 2 karakter).');
            return;
        }

        $matches = Pelanggan::with(['paket', 'mikrotik', 'odp', 'onus'])
            ->where('pppoe', $query)
            ->get();

        if ($matches->isEmpty()) {
            $matches = Pelanggan::with(['paket', 'mikrotik', 'odp', 'onus'])
                ->where(function ($q) use ($query) {
                    $q->where('pppoe', 'like', "%{$query}%")
                        ->orWhere('nama', 'like', "%{$query}%");
                })
                ->orderBy('nama')
                ->limit(11)
                ->get();
        }

        if ($matches->isEmpty()) {
            $this->telegram->sendMessage($chatId, '❌ Pelanggan tidak ditemukan.');
            return;
        }

        if ($matches->count() > 1) {
            $this->sendAmbiguousPelangganMessage($chatId, '/cek', $matches);
            return;
        }

        $p = $matches->first();
        $unpaid = Pembayaran::where('pelanggan_id', $p->id)->where('status', 'belum_bayar')->get();
        $unpaidTotal = number_format((float) $unpaid->sum('jumlah'), 0, ',', '.');
        $onu = $p->onus->first();

        $lines = [
            "👤 <b>INFO PELANGGAN</b>",
            "• <b>Nama:</b> " . $this->telegram->escape($p->nama),
            "• <b>PPPoE:</b> <code>" . $this->telegram->escape($p->pppoe ?: '-') . "</code>",
            "• <b>Status:</b> " . $this->telegram->escape(strtoupper((string) $p->status)),
            "• <b>Paket:</b> " . $this->telegram->escape($p->paket?->nama_paket ?? '-'),
            "• <b>Router:</b> " . $this->telegram->escape($p->mikrotik?->nama ?? '-'),
            "• <b>ODP:</b> " . $this->telegram->escape($p->odp?->nama ?? '-'),
            "• <b>ONU:</b> " . ($onu ? $this->telegram->escape("{$onu->serial_number} ({$onu->status}, RX: " . ($onu->rx_power ?? '-') . " dBm)") : 'Tidak terpasang'),
            "• <b>Tagihan Belum Bayar:</b> {$unpaid->count()} (Rp {$unpaidTotal})",
            '<a href="' . $this->telegram->escape(url("/pelanggans/{$p->id}")) . '">Detail Pelanggan</a>',
        ];

        $this->telegram->sendMessage($chatId, implode("\n", $lines));
    }

    protected function handleOnu(string $chatId, string $query): void
    {
        $query = trim($query);
        if (mb_strlen($query) < 2) {
            $this->telegram->sendMessage($chatId, 'Gunakan: <code>/onu &lt;serial atau pppoe&gt;</code>.');
            return;
        }

        $matches = Onu::with(['olt', 'odp', 'pelanggan'])
            ->where('serial_number', $query)
            ->orWhereHas('pelanggan', fn ($q) => $q->where('pppoe', $query))
            ->get();

        if ($matches->isEmpty()) {
            $matches = Onu::with(['olt', 'odp', 'pelanggan'])
                ->where('serial_number', 'like', "%{$query}%")
                ->orWhereHas('pelanggan', function ($q) use ($query) {
                    $q->where('pppoe', 'like', "%{$query}%")
                        ->orWhere('nama', 'like', "%{$query}%");
                })
                ->limit(11)
                ->get();
        }

        if ($matches->isEmpty()) {
            $this->telegram->sendMessage($chatId, '❌ ONU tidak ditemukan.');
            return;
        }

        if ($matches->count() > 1) {
            $list = $matches->take(10)->map(function (Onu $onu) {
                $pppoe = $onu->pelanggan?->pppoe ?? '-';
                return "• <code>" . $this->telegram->escape($onu->serial_number) . "</code> — "
                    . $this->telegram->escape($onu->pelanggan?->nama ?? ($onu->nama ?: 'Tanpa nama'))
                    . " (PPPoE: <code>" . $this->telegram->escape($pppoe) . "</code>)";
            })->implode("\n");

            $this->telegram->sendMessage($chatId, "⚠️ Ditemukan lebih dari 1 ONU. Pilih Serial Number persis:\n{$list}");
            return;
        }

        /** @var Onu $onu */
        $onu = $matches->first();
        $lastOnline = $onu->last_online_at
            ? $onu->last_online_at->copy()->setTimezone('Asia/Jakarta')->format('d/m/Y H:i:s') . ' WIB'
            : '-';

        $lines = [
            "📟 <b>INFO ONU (READ-ONLY)</b>",
            "• <b>Serial Number:</b> <code>" . $this->telegram->escape($onu->serial_number) . "</code>",
            "• <b>Status:</b> " . $this->telegram->escape(strtoupper((string) $onu->status)),
            "• <b>OLT / PON:</b> " . $this->telegram->escape(($onu->olt?->nama ?? '-') . " ({$onu->card}/{$onu->port}:{$onu->onu_id})"),
            "• <b>ODP:</b> " . $this->telegram->escape($onu->odp?->nama ?? '-'),
            "• <b>Pelanggan:</b> " . $this->telegram->escape($onu->pelanggan?->nama ?? '-') . ($onu->pelanggan?->pppoe ? ' (<code>' . $this->telegram->escape($onu->pelanggan->pppoe) . '</code>)' : ''),
            "• <b>RX Power:</b> " . ($onu->rx_power ?? '-') . " dBm | <b>TX:</b> " . ($onu->tx_power ?? '-') . " dBm",
            "• <b>Terakhir Online:</b> {$lastOnline}",
            '<a href="' . $this->telegram->escape(url("/onus/{$onu->id}")) . '">Detail ONU</a>',
        ];

        $this->telegram->sendMessage($chatId, implode("\n", $lines));
    }

    protected function handleTagihan(string $chatId, string $query): void
    {
        $query = trim($query);
        if (mb_strlen($query) < 2) {
            $this->telegram->sendMessage($chatId, 'Gunakan: <code>/tagihan &lt;pppoe&gt;</code>.');
            return;
        }

        $matches = Pelanggan::where('pppoe', $query)->get();
        if ($matches->isEmpty()) {
            $matches = Pelanggan::where('pppoe', 'like', "%{$query}%")
                ->orWhere('nama', 'like', "%{$query}%")
                ->orderBy('nama')
                ->limit(11)
                ->get();
        }

        if ($matches->isEmpty()) {
            $this->telegram->sendMessage($chatId, '❌ Pelanggan tidak ditemukan.');
            return;
        }

        if ($matches->count() > 1) {
            $this->sendAmbiguousPelangganMessage($chatId, '/tagihan', $matches);
            return;
        }

        $pelanggan = $matches->first();
        $bills = Pembayaran::where('pelanggan_id', $pelanggan->id)
            ->where('status', 'belum_bayar')
            ->orderBy('tahun_tagihan')
            ->orderBy('bulan_tagihan')
            ->get();

        $total = number_format((float) $bills->sum('jumlah'), 0, ',', '.');
        $lines = [
            "💰 <b>TAGIHAN PELANGGAN</b>",
            "• <b>Nama:</b> " . $this->telegram->escape($pelanggan->nama),
            "• <b>PPPoE:</b> <code>" . $this->telegram->escape($pelanggan->pppoe ?: '-') . "</code>",
            "• <b>Total Belum Bayar:</b> {$bills->count()} tagihan (Rp {$total})",
        ];

        foreach ($bills->take(10) as $bill) {
            $due = BillingDueDateHelper::dueDateForBill($bill, $pelanggan)->format('d/m/Y');
            $nom = number_format((float) $bill->jumlah, 0, ',', '.');
            $lines[] = "• {$bill->bulan_tagihan}/{$bill->tahun_tagihan} — Rp {$nom} (Jatuh tempo: {$due})";
        }

        $lines[] = '<a href="' . $this->telegram->escape(url("/pelanggans/{$pelanggan->id}")) . '">Detail Pelanggan</a>';

        $this->telegram->sendMessage($chatId, implode("\n", $lines));
    }

    protected function handleIsolirRequest(string $chatId, string $chatType, User $user, string $action, string $args): void
    {
        if (!$user->can('isolir-pelanggan')) {
            $this->recordAudit($user, $chatId, 'telegram_isolir_permission_denied', null, [
                'attempted_action' => $action,
                'args' => $args,
            ]);
            $this->telegram->sendMessage($chatId, '⛔ Akses ditolak: Anda tidak memiliki permission <code>isolir-pelanggan</code>.');
            return;
        }

        if ($this->isHourlyActionLimitExceeded($user)) {
            $limit = (int) $this->settings->get('action_rate_limit_per_hour', 20);
            $this->telegram->sendMessage($chatId, "⏳ Batas {$limit} aksi isolir/unisolir per jam tercapai.");
            return;
        }

        $parts = preg_split('/\s+/', trim($args), 2);
        $pppoe = trim((string) ($parts[0] ?? ''));
        $reason = trim((string) ($parts[1] ?? ''));

        if ($pppoe === '') {
            $usage = $action === 'isolir'
                ? '/isolir &lt;pppoe&gt; [alasan]'
                : '/unisolir &lt;pppoe&gt;';
            $this->telegram->sendMessage($chatId, "Gunakan: <code>{$usage}</code> (harus PPPoE persis 1 pelanggan).");
            return;
        }

        $exactMatches = Pelanggan::with(['mikrotik', 'odp', 'paket'])
            ->where('pppoe', $pppoe)
            ->get();

        if ($exactMatches->count() > 1) {
            $this->sendAmbiguousPelangganMessage($chatId, "/{$action}", $exactMatches);
            return;
        }

        if ($exactMatches->isEmpty()) {
            $candidates = Pelanggan::where('pppoe', 'like', "%{$pppoe}%")
                ->orWhere('nama', 'like', "%{$pppoe}%")
                ->orderBy('nama')
                ->limit(11)
                ->get();

            if ($candidates->isNotEmpty()) {
                $this->sendAmbiguousPelangganMessage($chatId, "/{$action}", $candidates);
            } else {
                $this->telegram->sendMessage($chatId, "❌ PPPoE <code>" . $this->telegram->escape($pppoe) . "</code> tidak ditemukan (wajib exact match).");
            }
            return;
        }

        /** @var Pelanggan $pelanggan */
        $pelanggan = $exactMatches->first();
        $ttlSeconds = max(15, (int) $this->settings->get('confirmation_ttl_seconds', 60));
        $token = Str::random(32);

        TelegramConfirmation::create([
            'token' => $token,
            'user_id' => $user->id,
            'chat_id' => $chatId,
            'action' => $action,
            'pelanggan_id' => $pelanggan->id,
            'reason' => $reason !== '' ? mb_substr($reason, 0, 240) : null,
            'expires_at' => now()->addSeconds($ttlSeconds),
        ]);

        $summary = [
            "⚠️ <b>KONFIRMASI " . strtoupper($action) . " PELANGGAN</b>",
            "• <b>Nama:</b> " . $this->telegram->escape($pelanggan->nama),
            "• <b>PPPoE:</b> <code>" . $this->telegram->escape($pelanggan->pppoe) . "</code>",
            "• <b>Status Saat Ini:</b> " . $this->telegram->escape((string) $pelanggan->status),
            "• <b>Router:</b> " . $this->telegram->escape($pelanggan->mikrotik?->nama ?? '-'),
            "• <b>Paket:</b> " . $this->telegram->escape($pelanggan->paket?->nama_paket ?? '-'),
        ];

        if ($reason !== '') {
            $summary[] = "• <b>Alasan:</b> " . $this->telegram->escape($reason);
        }

        $summary[] = "<i>Berlaku {$ttlSeconds} detik (khusus chat ini, 1x pakai).</i>";

        $this->telegram->sendMessage($chatId, implode("\n", $summary), [
            'reply_markup' => [
                'inline_keyboard' => [[
                    ['text' => '✅ Konfirmasi ' . strtoupper($action), 'callback_data' => "iso:confirm:{$token}"],
                    ['text' => '❌ Batal', 'callback_data' => "iso:cancel:{$token}"],
                ]],
            ],
        ]);
    }

    protected function sendAmbiguousPelangganMessage(string $chatId, string $command, $candidates): void
    {
        $list = $candidates->take(10)->map(function (Pelanggan $p) {
            return "• <code>" . $this->telegram->escape($p->pppoe ?: '-') . "</code> — "
                . $this->telegram->escape($p->nama)
                . " (" . $this->telegram->escape((string) $p->status) . ")";
        })->implode("\n");

        $more = $candidates->count() > 10 ? "\n<i>Menampilkan 10 hasil pertama...</i>" : '';

        $this->telegram->sendMessage(
            $chatId,
            "⚠️ Pencarian cocok dengan beberapa pelanggan (wajib exact match). Ulangi dengan PPPoE persis (<code>{$command} &lt;pppoe&gt;</code>):\n{$list}{$more}"
        );
    }

    protected function isHourlyActionLimitExceeded(User $user): bool
    {
        $limit = max(1, (int) $this->settings->get('action_rate_limit_per_hour', 20));
        $count = AuditTrail::where('user_id', $user->id)
            ->where('tags', 'telegram_bot')
            ->whereIn('event', ['telegram_isolir', 'telegram_unisolir'])
            ->where('created_at', '>=', now()->subHour())
            ->count();

        return $count >= $limit;
    }

    protected function replyCallback(string $callbackId, string $chatId, int $messageId, string $text, bool $alert): void
    {
        if ($callbackId !== '') {
            $this->telegram->answerCallbackQuery($callbackId, strip_tags($text), $alert);
        }

        if ($messageId > 0) {
            $this->telegram->editMessageText($chatId, $messageId, $text, [
                'reply_markup' => ['inline_keyboard' => []],
            ]);
        } else {
            $this->telegram->sendMessage($chatId, $text);
        }
    }

    protected function recordAudit(User $user, string $chatId, string $event, ?Pelanggan $pelanggan, array $newValues = []): void
    {
        AuditTrail::create([
            'user_type' => User::class,
            'user_id' => $user->id,
            'event' => $event,
            'auditable_type' => $pelanggan ? Pelanggan::class : User::class,
            'auditable_id' => $pelanggan?->id ?? $user->id,
            'new_values' => array_merge($newValues, ['telegram_chat_id' => $chatId]),
            'tags' => 'telegram_bot',
        ]);
    }

    /**
     * @return array{0: string, 1: string}
     */
    protected function parseCommand(string $text): array
    {
        $parts = preg_split('/\s+/', $text, 2);
        $rawCommand = strtolower((string) ($parts[0] ?? ''));
        $command = preg_replace('/@[a-z0-9_]+$/i', '', $rawCommand) ?? $rawCommand;
        $args = trim((string) ($parts[1] ?? ''));

        return [$command, $args];
    }
}

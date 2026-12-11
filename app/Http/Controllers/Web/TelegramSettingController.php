<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\TelegramLinkService;
use App\Services\TelegramService;
use App\Services\TelegramSettingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class TelegramSettingController extends Controller
{
    public function update(Request $request, TelegramSettingService $settings): RedirectResponse
    {
        if (!Schema::hasTable('telegram_settings')) {
            return redirect()
                ->route('settings.index', ['tab' => 'telegram'])
                ->with('error', 'Tabel telegram_settings belum tersedia di database. Jalankan: php artisan migrate');
        }
        $validated = $request->validate([
            'mode' => 'required|in:webhook,polling',
            'alert_cooldown_seconds' => 'required|integer|min:0|max:86400',
            'alert_anti_flap_polls' => 'required|integer|min:1|max:20',
            'alert_anti_flap_minutes' => 'required|integer|min:0|max:120',
            'mikrotik_down_consecutive_failures' => 'required|integer|min:1|max:20',
            'mass_outage_threshold' => 'required|integer|min:2|max:100',
            'mass_outage_window_seconds' => 'required|integer|min:10|max:3600',
            'action_rate_limit_per_hour' => 'required|integer|min:1|max:200',
            'confirmation_ttl_seconds' => 'required|integer|min:15|max:600',
            'link_token_ttl_minutes' => 'required|integer|min:1|max:60',
        ]);

        $settings->save(array_merge($validated, [
            'is_enabled' => $request->boolean('is_enabled'),
            'notify_onu_alerts' => $request->boolean('notify_onu_alerts'),
            'notify_olt_alerts' => $request->boolean('notify_olt_alerts'),
            'notify_mikrotik_health' => $request->boolean('notify_mikrotik_health'),
            'notify_payment_proof' => $request->boolean('notify_payment_proof'),
            'notify_overdue_summary' => $request->boolean('notify_overdue_summary'),
            'notify_isolir_events' => $request->boolean('notify_isolir_events'),
        ]));

        return redirect()
            ->route('settings.index', ['tab' => 'telegram'])
            ->with('success', 'Pengaturan Telegram berhasil disimpan.');
    }

    public function testConnection(TelegramService $telegram): RedirectResponse
    {
        if (!$telegram->isConfigured()) {
            return redirect()
                ->route('settings.index', ['tab' => 'telegram'])
                ->with('error', 'TELEGRAM_BOT_TOKEN belum diisi pada file .env.');
        }

        $res = $telegram->getMe();
        if (!empty($res['ok'])) {
            $botName = (string) data_get($res, 'result.first_name', 'Bot');
            $username = (string) data_get($res, 'result.username', '');
            $label = $username !== '' ? "{$botName} (@{$username})" : $botName;

            return redirect()
                ->route('settings.index', ['tab' => 'telegram'])
                ->with('success', "Koneksi Bot Telegram berhasil: {$label}.");
        }

        return redirect()
            ->route('settings.index', ['tab' => 'telegram'])
            ->with('error', 'Gagal terhubung ke Telegram API: ' . ($res['description'] ?? $res['error'] ?? 'Unknown error'));
    }

    public function syncWebhook(TelegramService $telegram): RedirectResponse
    {
        if (!$telegram->isConfigured()) {
            return redirect()
                ->route('settings.index', ['tab' => 'telegram'])
                ->with('error', 'TELEGRAM_BOT_TOKEN belum diisi pada file .env.');
        }

        $secret = trim((string) config('telegram.webhook_secret', ''));
        if ($secret === '') {
            return redirect()
                ->route('settings.index', ['tab' => 'telegram'])
                ->with('error', 'TELEGRAM_WEBHOOK_SECRET belum diisi pada file .env.');
        }

        $webhookUrl = url('/api/telegram/webhook');
        $res = $telegram->setWebhook($webhookUrl, $secret);

        if (!empty($res['ok'])) {
            return redirect()
                ->route('settings.index', ['tab' => 'telegram'])
                ->with('success', "Webhook Telegram berhasil dipasang ke {$webhookUrl}.");
        }

        return redirect()
            ->route('settings.index', ['tab' => 'telegram'])
            ->with('error', 'Gagal memasang Webhook: ' . ($res['description'] ?? $res['error'] ?? 'Unknown error'));
    }

    public function deleteWebhook(TelegramService $telegram): RedirectResponse
    {
        if (!$telegram->isConfigured()) {
            return redirect()
                ->route('settings.index', ['tab' => 'telegram'])
                ->with('error', 'TELEGRAM_BOT_TOKEN belum diisi pada file .env.');
        }

        $res = $telegram->deleteWebhook(false);
        if (!empty($res['ok'])) {
            return redirect()
                ->route('settings.index', ['tab' => 'telegram'])
                ->with('success', 'Webhook Telegram dihapus (siap untuk mode polling).');
        }

        return redirect()
            ->route('settings.index', ['tab' => 'telegram'])
            ->with('error', 'Gagal menghapus Webhook: ' . ($res['description'] ?? $res['error'] ?? 'Unknown error'));
    }

    public function unlinkUser(User $user, TelegramLinkService $linkService): RedirectResponse
    {
        if (!Schema::hasColumn('users', 'telegram_chat_id')) {
            return redirect()
                ->route('settings.index', ['tab' => 'telegram'])
                ->with('error', 'Kolom telegram_chat_id belum tersedia. Jalankan: php artisan migrate');
        }

        $linkService->unlinkUser($user);

        return redirect()
            ->route('settings.index', ['tab' => 'telegram'])
            ->with('success', "Tautan Telegram untuk {$user->name} berhasil diputuskan.");
    }
}

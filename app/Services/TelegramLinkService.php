<?php

namespace App\Services;

use App\Models\AuditTrail;
use App\Models\TelegramLinkToken;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class TelegramLinkService
{
    public function generateCode(User $user): array
    {
        TelegramLinkToken::where('user_id', $user->id)
            ->whereNull('used_at')
            ->delete();

        $code = Str::upper(Str::random(8));
        $ttl = max(1, (int) app(TelegramSettingService::class)->get('link_token_ttl_minutes', 10));
        $expiresAt = now()->addMinutes($ttl);

        TelegramLinkToken::create([
            'user_id' => $user->id,
            'token_hash' => hash('sha256', $code),
            'expires_at' => $expiresAt,
        ]);

        return [
            'code' => $code,
            'expires_at' => $expiresAt,
        ];
    }

    public function redeemCode(string $code, string $chatId): array
    {
        $normalized = strtoupper(trim($code));
        if ($normalized === '') {
            return ['success' => false, 'message' => 'Format salah. Gunakan: /link KODE'];
        }

        $tokenHash = hash('sha256', $normalized);

        return DB::transaction(function () use ($tokenHash, $chatId) {
            /** @var TelegramLinkToken|null $token */
            $token = TelegramLinkToken::where('token_hash', $tokenHash)->lockForUpdate()->first();

            if (!$token) {
                return ['success' => false, 'message' => '❌ Kode link tidak valid.'];
            }

            if ($token->isUsed()) {
                return ['success' => false, 'message' => '❌ Kode link sudah pernah digunakan.'];
            }

            if ($token->isExpired()) {
                return ['success' => false, 'message' => '⏰ Kode link sudah kadaluarsa (>10 menit). Buat kode baru di web admin.'];
            }

            $user = User::find($token->user_id);
            if (!$user || !$user->aktif) {
                return ['success' => false, 'message' => '❌ Akun pengguna tidak ditemukan atau nonaktif.'];
            }

            $existingOwner = User::where('telegram_chat_id', $chatId)
                ->where('id', '!=', $user->id)
                ->first();

            if ($existingOwner) {
                return [
                    'success' => false,
                    'message' => '⚠️ Chat Telegram ini sudah terhubung ke akun lain. Putuskan tautan sebelumnya di web admin terlebih dahulu.',
                ];
            }

            $token->update([
                'used_at' => now(),
                'used_chat_id' => $chatId,
            ]);

            $user->telegram_chat_id = $chatId;
            $user->telegram_linked_at = now();
            $user->save();

            AuditTrail::create([
                'user_type' => User::class,
                'user_id' => $user->id,
                'event' => 'telegram_linked',
                'auditable_type' => User::class,
                'auditable_id' => $user->id,
                'new_values' => [
                    'telegram_chat_id' => $chatId,
                ],
                'tags' => 'telegram_bot',
            ]);

            return [
                'success' => true,
                'user' => $user,
                'message' => "✅ Akun Telegram berhasil dihubungkan ke <b>" . e($user->name) . "</b> ({$user->role}).",
            ];
        });
    }

    public function unlinkUser(User $user): void
    {
        $oldChatId = $user->telegram_chat_id;
        $user->telegram_chat_id = null;
        $user->telegram_linked_at = null;
        $user->save();

        AuditTrail::create([
            'user_type' => User::class,
            'user_id' => $user->id,
            'event' => 'telegram_unlinked',
            'auditable_type' => User::class,
            'auditable_id' => $user->id,
            'old_values' => ['telegram_chat_id' => $oldChatId],
            'tags' => 'telegram_bot',
        ]);
    }
}

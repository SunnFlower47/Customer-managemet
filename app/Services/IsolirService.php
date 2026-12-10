<?php

namespace App\Services;

use App\Events\IsolirFailed;
use App\Events\PelangganIsolated;
use App\Events\PelangganUnisolated;
use App\Models\AuditTrail;
use App\Models\IsolirLog;
use App\Models\Pelanggan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Request;
use Throwable;

class IsolirService
{
    /**
     * Isolate a customer's PPPoE access on MikroTik first, then mark Pelanggan as 'isolir'.
     * Idempotent: returns early without mutating state if already isolated.
     */
    public function isolate(Pelanggan $pelanggan, string $reason, mixed $actor = null): array
    {
        $pelanggan = $pelanggan->fresh(['mikrotik']) ?? $pelanggan;

        if ($pelanggan->status === 'isolir') {
            return [
                'success' => true,
                'status' => 'already_isolated',
                'message' => "Pelanggan '{$pelanggan->nama}' sudah berstatus isolir.",
                'log' => null,
            ];
        }

        $mode = $this->resolveMode();
        $router = $pelanggan->mikrotik;

        if (!$pelanggan->mikrotik_id || !$router || empty($pelanggan->pppoe)) {
            $skipReason = !$pelanggan->mikrotik_id || !$router
                ? 'Pelanggan belum terhubung ke router MikroTik (mikrotik_id kosong).'
                : 'Pelanggan tidak memiliki username PPPoE.';

            return $this->recordSkip($pelanggan, null, 'isolate', $mode, $reason, $skipReason, $actor);
        }

        /** @var MikrotikService $mikrotikService */
        $mikrotikService = app()->make(MikrotikService::class);

        try {
            $secret = $mikrotikService->getPppoeSecret($router, $pelanggan->pppoe);

            if ($secret === null) {
                return $this->recordSkip(
                    $pelanggan,
                    $router->id,
                    'isolate',
                    $mode,
                    $reason,
                    "Username PPPoE '{$pelanggan->pppoe}' tidak ditemukan di router '{$router->nama}'.",
                    $actor
                );
            }

            $previousProfile = $secret['profile'] ?? null;
            $previousDisabled = ($secret['disabled'] ?? 'false') === 'true';
            $targetProfile = $mode === 'disable'
                ? null
                : ($router->isolir_profile ?: config('mikrotik.isolir.default_profile', 'ISOLIR'));

            $mikrotikService->isolateUser($router, $pelanggan->pppoe, $targetProfile);

            $oldStatus = $pelanggan->status;
            $pelanggan->update([
                'status' => 'isolir',
                'mikrotik_status' => $targetProfile ? 'isolated' : 'disabled',
                'mikrotik_profile' => $targetProfile ?? $previousProfile,
                'mikrotik_last_checked' => now(),
            ]);

            $log = IsolirLog::create([
                'pelanggan_id' => $pelanggan->id,
                'mikrotik_id' => $router->id,
                'pppoe_username' => $pelanggan->pppoe,
                'action' => 'isolate',
                'mode' => $mode,
                'previous_profile' => $previousProfile,
                'previous_disabled' => $previousDisabled,
                'applied_profile' => $targetProfile,
                'reason' => $reason,
                'actor_type' => is_object($actor) ? get_class($actor) : null,
                'actor_id' => is_object($actor) && method_exists($actor, 'getKey') ? $actor->getKey() : null,
                'actor_name' => $this->resolveActorName($actor),
                'status' => 'success',
                'isolated_at' => now(),
            ]);

            $this->recordAudit(
                $pelanggan,
                'isolate',
                ['status' => $oldStatus, 'profile' => $previousProfile, 'disabled' => $previousDisabled],
                ['status' => 'isolir', 'mode' => $mode, 'applied_profile' => $targetProfile, 'reason' => $reason],
                $actor,
                "Isolir PPPoE '{$pelanggan->pppoe}' ({$mode}): {$reason}"
            );

            PelangganIsolated::dispatch($pelanggan->fresh(), $log, $reason, $actor);

            return [
                'success' => true,
                'status' => 'isolated',
                'message' => "Pelanggan '{$pelanggan->nama}' berhasil diisolir.",
                'log' => $log,
            ];
        } catch (Throwable $e) {
            return $this->recordFailure($pelanggan, $router->id, 'isolate', $mode, $reason, $e->getMessage(), $actor);
        } finally {
            $mikrotikService->disconnect();
        }
    }

    /**
     * Restore a customer's PPPoE access on MikroTik using saved pre-isolir state in isolir_logs.
     * Idempotent: returns early if customer is not isolated and has no open isolir log.
     */
    public function unisolate(Pelanggan $pelanggan, string $reason, mixed $actor = null): array
    {
        $pelanggan = $pelanggan->fresh(['mikrotik']) ?? $pelanggan;

        $openLog = IsolirLog::where('pelanggan_id', $pelanggan->id)
            ->where('action', 'isolate')
            ->where('status', 'success')
            ->whereNull('unisolated_at')
            ->latest('id')
            ->first();

        if ($pelanggan->status !== 'isolir' && !$openLog) {
            return [
                'success' => true,
                'status' => 'already_active',
                'message' => "Pelanggan '{$pelanggan->nama}' tidak sedang dalam status isolir.",
                'log' => null,
            ];
        }

        $mode = $openLog?->mode ?? $this->resolveMode();
        $router = $pelanggan->mikrotik;

        if (!$pelanggan->mikrotik_id || !$router || empty($pelanggan->pppoe)) {
            $skipReason = !$pelanggan->mikrotik_id || !$router
                ? 'Pelanggan belum terhubung ke router MikroTik (mikrotik_id kosong).'
                : 'Pelanggan tidak memiliki username PPPoE.';

            return $this->recordSkip($pelanggan, null, 'unisolate', $mode, $reason, $skipReason, $actor);
        }

        /** @var MikrotikService $mikrotikService */
        $mikrotikService = app()->make(MikrotikService::class);

        try {
            $secret = $mikrotikService->getPppoeSecret($router, $pelanggan->pppoe);

            if ($secret === null) {
                return $this->recordSkip(
                    $pelanggan,
                    $router->id,
                    'unisolate',
                    $mode,
                    $reason,
                    "Username PPPoE '{$pelanggan->pppoe}' tidak ditemukan di router '{$router->nama}'.",
                    $actor
                );
            }

            $restoreProfile = $openLog?->previous_profile;
            $restoreDisabled = (bool) ($openLog?->previous_disabled ?? false);

            $mikrotikService->unisolateUser($router, $pelanggan->pppoe, $restoreProfile, $restoreDisabled);

            $oldStatus = $pelanggan->status;
            $pelanggan->update([
                'status' => 'aktif',
                'mikrotik_status' => $restoreDisabled ? 'disabled' : 'enabled',
                'mikrotik_profile' => $restoreProfile ?? $pelanggan->mikrotik_profile,
                'mikrotik_last_checked' => now(),
            ]);

            if ($openLog) {
                $openLog->update(['unisolated_at' => now()]);
            }

            $log = IsolirLog::create([
                'pelanggan_id' => $pelanggan->id,
                'mikrotik_id' => $router->id,
                'pppoe_username' => $pelanggan->pppoe,
                'action' => 'unisolate',
                'mode' => $mode,
                'previous_profile' => $restoreProfile,
                'previous_disabled' => $restoreDisabled,
                'applied_profile' => $restoreProfile,
                'reason' => $reason,
                'actor_type' => is_object($actor) ? get_class($actor) : null,
                'actor_id' => is_object($actor) && method_exists($actor, 'getKey') ? $actor->getKey() : null,
                'actor_name' => $this->resolveActorName($actor),
                'status' => 'success',
                'unisolated_at' => now(),
            ]);

            $this->recordAudit(
                $pelanggan,
                'unisolate',
                ['status' => $oldStatus],
                ['status' => 'aktif', 'restored_profile' => $restoreProfile, 'restored_disabled' => $restoreDisabled, 'reason' => $reason],
                $actor,
                "Un-isolir PPPoE '{$pelanggan->pppoe}': {$reason}"
            );

            PelangganUnisolated::dispatch($pelanggan->fresh(), $log, $reason, $actor);

            return [
                'success' => true,
                'status' => 'unisolated',
                'message' => "Pelanggan '{$pelanggan->nama}' berhasil diaktifkan kembali.",
                'log' => $log,
            ];
        } catch (Throwable $e) {
            return $this->recordFailure($pelanggan, $router->id, 'unisolate', $mode, $reason, $e->getMessage(), $actor);
        } finally {
            $mikrotikService->disconnect();
        }
    }

    protected function resolveMode(): string
    {
        $mode = strtolower((string) config('mikrotik.isolir.mode', 'profile'));

        return in_array($mode, ['profile', 'disable'], true) ? $mode : 'profile';
    }

    protected function resolveActorName(mixed $actor): string
    {
        if (is_object($actor) && isset($actor->name)) {
            return (string) $actor->name;
        }
        if (is_string($actor) && $actor !== '') {
            return $actor;
        }

        return 'system';
    }

    protected function recordSkip(
        Pelanggan $pelanggan,
        ?int $mikrotikId,
        string $action,
        string $mode,
        string $reason,
        string $skipReason,
        mixed $actor
    ): array {
        $log = IsolirLog::create([
            'pelanggan_id' => $pelanggan->id,
            'mikrotik_id' => $mikrotikId,
            'pppoe_username' => $pelanggan->pppoe,
            'action' => $action,
            'mode' => $mode,
            'reason' => $reason,
            'actor_type' => is_object($actor) ? get_class($actor) : null,
            'actor_id' => is_object($actor) && method_exists($actor, 'getKey') ? $actor->getKey() : null,
            'actor_name' => $this->resolveActorName($actor),
            'status' => 'skipped',
            'error_message' => $skipReason,
        ]);

        $this->recordAudit(
            $pelanggan,
            "{$action}_skipped",
            ['status' => $pelanggan->status],
            ['reason' => $reason, 'skip_reason' => $skipReason],
            $actor,
            "{$action} dilewati untuk '{$pelanggan->nama}': {$skipReason}"
        );

        return [
            'success' => false,
            'status' => 'skipped',
            'message' => $skipReason,
            'log' => $log,
        ];
    }

    protected function recordFailure(
        Pelanggan $pelanggan,
        ?int $mikrotikId,
        string $action,
        string $mode,
        string $reason,
        string $errorMessage,
        mixed $actor
    ): array {
        Log::error("IsolirService {$action} gagal untuk pelanggan {$pelanggan->id}: {$errorMessage}");

        $log = IsolirLog::create([
            'pelanggan_id' => $pelanggan->id,
            'mikrotik_id' => $mikrotikId,
            'pppoe_username' => $pelanggan->pppoe,
            'action' => $action,
            'mode' => $mode,
            'reason' => $reason,
            'actor_type' => is_object($actor) ? get_class($actor) : null,
            'actor_id' => is_object($actor) && method_exists($actor, 'getKey') ? $actor->getKey() : null,
            'actor_name' => $this->resolveActorName($actor),
            'status' => 'failed',
            'error_message' => $errorMessage,
        ]);

        $this->recordAudit(
            $pelanggan,
            "{$action}_failed",
            ['status' => $pelanggan->status],
            ['reason' => $reason, 'error' => $errorMessage],
            $actor,
            "{$action} gagal untuk '{$pelanggan->nama}': {$errorMessage}"
        );

        IsolirFailed::dispatch($pelanggan, $action, $reason, $errorMessage, $actor);

        return [
            'success' => false,
            'status' => 'failed',
            'message' => $errorMessage,
            'log' => $log,
        ];
    }

    protected function recordAudit(
        Pelanggan $pelanggan,
        string $event,
        ?array $oldValues,
        ?array $newValues,
        mixed $actor,
        string $description
    ): void {
        AuditTrail::create([
            'user_type' => is_object($actor) ? get_class($actor) : null,
            'user_id' => is_object($actor) && method_exists($actor, 'getKey') ? $actor->getKey() : null,
            'event' => $event,
            'auditable_type' => Pelanggan::class,
            'auditable_id' => $pelanggan->getKey(),
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'url' => app()->runningInConsole() ? 'cli://isolir' : Request::fullUrl(),
            'ip_address' => app()->runningInConsole() ? '127.0.0.1' : Request::ip(),
            'user_agent' => app()->runningInConsole() ? 'artisan' : Request::userAgent(),
            'tags' => $description,
        ]);
    }
}

<?php

namespace App\Services;

use App\Models\AlertState;
use App\Models\Onu;
use Illuminate\Support\Carbon;

class AlertStateService
{
    /**
     * Evaluate a failure streak against anti-flap (N polls and/or M minutes) and cooldown rules.
     */
    public function evaluateFailure(
        string $key,
        int $requiredConsecutive = 1,
        int $minDurationMinutes = 0,
        int $cooldownSeconds = 300,
        array $meta = []
    ): array {
        $now = now();
        $state = AlertState::firstOrNew(['key' => $key]);

        if (!$state->exists || $state->status === 'ok') {
            $state->counter = 1;
            $state->first_seen_at = $now;
            $state->status = 'pending';
        } else {
            $state->counter = ((int) $state->counter) + 1;
            if ($state->first_seen_at === null) {
                $state->first_seen_at = $now;
            }
        }

        $state->last_seen_at = $now;
        if (!empty($meta)) {
            $state->meta = array_merge($state->meta ?? [], $meta);
        }

        $pollsPassed = $state->counter >= max(1, $requiredConsecutive);
        $durationPassed = $minDurationMinutes <= 0
            || ($state->first_seen_at !== null && $state->first_seen_at->lte($now->copy()->subMinutes($minDurationMinutes)));

        if (!$pollsPassed || !$durationPassed) {
            $state->status = $state->status === 'alerted' ? 'alerted' : 'pending';
            $state->save();

            return [
                'should_send' => false,
                'reason' => 'anti_flap',
                'state' => $state,
            ];
        }

        $cooldownSeconds = max(0, $cooldownSeconds);
        if (
            $state->status === 'alerted'
            && $state->last_sent_at !== null
            && $state->last_sent_at->gt($now->copy()->subSeconds($cooldownSeconds))
        ) {
            $state->save();

            return [
                'should_send' => false,
                'reason' => 'cooldown',
                'state' => $state,
            ];
        }

        $state->status = 'alerted';
        $state->last_sent_at = $now;
        $state->save();

        return [
            'should_send' => true,
            'reason' => 'triggered',
            'state' => $state,
        ];
    }

    /**
     * Evaluate a recovery event; only emits recovery alert if the key was previously alerted.
     */
    public function evaluateRecovery(string $key, array $meta = []): array
    {
        $state = AlertState::where('key', $key)->first();

        if (!$state) {
            return [
                'should_send_recovery' => false,
                'reason' => 'no_prior_state',
                'state' => null,
            ];
        }

        $wasAlerted = $state->status === 'alerted';

        $state->status = 'ok';
        $state->counter = 0;
        $state->first_seen_at = null;
        $state->last_seen_at = now();
        if (!empty($meta)) {
            $state->meta = array_merge($state->meta ?? [], $meta);
        }
        $state->save();

        return [
            'should_send_recovery' => $wasAlerted,
            'reason' => $wasAlerted ? 'recovered' : 'not_alerted',
            'state' => $state,
        ];
    }

    /**
     * Check simple dedupe/cooldown gate without multi-poll anti-flap (e.g. direct events).
     */
    public function shouldSendWithCooldown(string $key, int $cooldownSeconds, array $meta = []): bool
    {
        $result = $this->evaluateFailure($key, 1, 0, $cooldownSeconds, $meta);

        return (bool) $result['should_send'];
    }

    /**
     * Handle ONU down/LOS/dying_gasp event with mass-outage grouping by PON (or OLT) window.
     */
    public function processOnuDown(Onu $onu, string $eventType): array
    {
        $now = now();
        $settings = app(TelegramSettingService::class);
        $windowSeconds = max(10, (int) $settings->get('mass_outage_window_seconds', 120));
        $massThreshold = max(2, (int) $settings->get('mass_outage_threshold', 3));
        $antiFlapPolls = max(1, (int) $settings->get('alert_anti_flap_polls', 1));
        $antiFlapMinutes = max(0, (int) $settings->get('alert_anti_flap_minutes', 0));
        $cooldownSeconds = max(0, (int) $settings->get('alert_cooldown_seconds', 300));

        $onu->loadMissing(['olt', 'odp', 'pelanggan']);

        $hasPon = $onu->olt_id && $onu->card !== null && $onu->port !== null;
        $groupScopeKey = $hasPon
            ? "pon_window:{$onu->olt_id}:{$onu->card}:{$onu->port}"
            : "olt_window:" . ($onu->olt_id ?? 'unknown');
        $massAlertKey = $hasPon
            ? "pon_mass:{$onu->olt_id}:{$onu->card}:{$onu->port}"
            : "olt_mass:" . ($onu->olt_id ?? 'unknown');

        // Track down ONUs in the current sliding window
        $windowState = AlertState::firstOrNew(['key' => $groupScopeKey]);
        $recent = collect(data_get($windowState->meta, 'onus', []))
            ->filter(function ($item) use ($now, $windowSeconds) {
                $seenAt = isset($item['seen_at']) ? Carbon::parse($item['seen_at']) : null;
                return $seenAt !== null && $seenAt->gte($now->copy()->subSeconds($windowSeconds));
            })
            ->keyBy('onu_id');

        $recent->put($onu->id, [
            'onu_id' => $onu->id,
            'serial_number' => $onu->serial_number,
            'pelanggan_nama' => $onu->pelanggan?->nama ?? ($onu->nama ?: $onu->serial_number),
            'cause' => $eventType,
            'seen_at' => $now->toIso8601String(),
        ]);

        $windowState->status = 'down';
        $windowState->counter = $recent->count();
        $windowState->last_seen_at = $now;
        $windowState->first_seen_at = $windowState->first_seen_at ?? $now;
        $windowState->meta = ['onus' => $recent->values()->all()];
        $windowState->save();

        // Check mass outage threshold
        if ($recent->count() >= $massThreshold) {
            $massEval = $this->evaluateFailure(
                $massAlertKey,
                1,
                0,
                $cooldownSeconds,
                [
                    'affected_count' => $recent->count(),
                    'onu_ids' => $recent->keys()->values()->all(),
                ]
            );

            // Suppress individual ONU alert by marking single ONU state as covered/alerted
            $singleState = AlertState::firstOrNew(['key' => "onu:{$onu->id}:down"]);
            $singleState->status = 'alerted';
            $singleState->counter = max(1, (int) $singleState->counter);
            $singleState->first_seen_at = $singleState->first_seen_at ?? $now;
            $singleState->last_seen_at = $now;
            $singleState->last_sent_at = $singleState->last_sent_at ?? $now;
            $singleState->meta = array_merge($singleState->meta ?? [], ['covered_by_mass' => $massAlertKey]);
            $singleState->save();

            return [
                'action' => $massEval['should_send'] ? 'send_mass_outage' : 'suppressed',
                'reason' => $massEval['reason'],
                'mass_key' => $massAlertKey,
                'affected_items' => $recent->values(),
                'onu' => $onu,
            ];
        }

        // Single ONU path with anti-flap + cooldown
        $singleEval = $this->evaluateFailure(
            "onu:{$onu->id}:down",
            $antiFlapPolls,
            $antiFlapMinutes,
            $cooldownSeconds,
            ['cause' => $eventType]
        );

        return [
            'action' => $singleEval['should_send'] ? 'send_single_onu' : 'suppressed',
            'reason' => $singleEval['reason'],
            'onu' => $onu,
        ];
    }

    public function processOnuRecovery(Onu $onu): array
    {
        $onu->loadMissing(['olt', 'odp', 'pelanggan']);

        $hasPon = $onu->olt_id && $onu->card !== null && $onu->port !== null;
        $groupScopeKey = $hasPon
            ? "pon_window:{$onu->olt_id}:{$onu->card}:{$onu->port}"
            : "olt_window:" . ($onu->olt_id ?? 'unknown');
        $massAlertKey = $hasPon
            ? "pon_mass:{$onu->olt_id}:{$onu->card}:{$onu->port}"
            : "olt_mass:" . ($onu->olt_id ?? 'unknown');

        // Remove recovered ONU from sliding window
        $windowState = AlertState::where('key', $groupScopeKey)->first();
        $remainingCount = 0;
        if ($windowState) {
            $remaining = collect(data_get($windowState->meta, 'onus', []))
                ->reject(fn ($item) => (int) ($item['onu_id'] ?? 0) === (int) $onu->id)
                ->values();

            $remainingCount = $remaining->count();
            $windowState->counter = $remainingCount;
            $windowState->status = $remainingCount === 0 ? 'ok' : 'down';
            $windowState->meta = ['onus' => $remaining->all()];
            $windowState->last_seen_at = now();
            if ($remainingCount === 0) {
                $windowState->first_seen_at = null;
            }
            $windowState->save();
        }

        $singleRecovery = $this->evaluateRecovery("onu:{$onu->id}:down");
        $coveredByMass = !empty(data_get($singleRecovery['state'], 'meta.covered_by_mass'));
        if ($singleRecovery['state'] && $coveredByMass) {
            $meta = $singleRecovery['state']->meta ?? [];
            unset($meta['covered_by_mass']);
            $singleRecovery['state']->update(['meta' => $meta]);
        }

        $massRecovery = ['should_send_recovery' => false];

        if ($remainingCount === 0) {
            $massRecovery = $this->evaluateRecovery($massAlertKey);
        }

        if (!empty($massRecovery['should_send_recovery'])) {
            return [
                'action' => 'send_mass_recovery',
                'onu' => $onu,
            ];
        }

        if (!empty($singleRecovery['should_send_recovery']) && !$coveredByMass) {
            return [
                'action' => 'send_single_recovery',
                'onu' => $onu,
            ];
        }

        return [
            'action' => 'none',
            'onu' => $onu,
        ];
    }
}

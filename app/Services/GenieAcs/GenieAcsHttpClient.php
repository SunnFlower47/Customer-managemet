<?php

namespace App\Services\GenieAcs;

use App\Contracts\GenieAcsClientInterface;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class GenieAcsHttpClient implements GenieAcsClientInterface
{
    public function isMock(): bool
    {
        return false;
    }

    public function ping(): array
    {
        $started = microtime(true);
        $baseUrl = rtrim((string) config('genieacs.nbi_url', ''), '/');

        if ($baseUrl === '') {
            return [
                'ok' => false,
                'mode' => 'live',
                'status' => null,
                'device_count' => null,
                'message' => 'GENIEACS_NBI_URL belum dikonfigurasi di file .env.',
                'latency_ms' => 0,
            ];
        }

        try {
            $response = $this->request()->get($baseUrl . '/devices', [
                'projection' => '_id',
                'limit' => 1,
            ]);

            $latencyMs = (int) round((microtime(true) - $started) * 1000);

            if ($response->successful()) {
                $totalHeader = $response->header('total');
                $count = is_numeric($totalHeader)
                    ? (int) $totalHeader
                    : (is_array($response->json()) ? count($response->json()) : 0);

                return [
                    'ok' => true,
                    'mode' => 'live',
                    'status' => $response->status(),
                    'device_count' => $count,
                    'message' => "Terhubung ke GenieACS NBI API ({$count} perangkat terdeteksi).",
                    'latency_ms' => $latencyMs,
                ];
            }

            return [
                'ok' => false,
                'mode' => 'live',
                'status' => $response->status(),
                'device_count' => null,
                'message' => "GenieACS NBI merespons HTTP {$response->status()}.",
                'latency_ms' => $latencyMs,
            ];
        } catch (\Throwable $e) {
            $latencyMs = (int) round((microtime(true) - $started) * 1000);
            Log::warning('GenieACS NBI ping failed', ['error' => $e->getMessage()]);

            return [
                'ok' => false,
                'mode' => 'live',
                'status' => null,
                'device_count' => null,
                'message' => 'Gagal menghubungi server GenieACS: ' . $e->getMessage(),
                'latency_ms' => $latencyMs,
            ];
        }
    }

    public function listDevices(array $query = [], ?array $projection = null, int $limit = 1000): array
    {
        $baseUrl = $this->baseUrlOrThrow();
        $params = [
            'limit' => max(1, min(5000, $limit)),
        ];

        if ($query !== []) {
            $params['query'] = json_encode($query, JSON_UNESCAPED_SLASHES);
        }

        $fields = $projection ?? (array) config('genieacs.projection', []);
        if ($fields !== []) {
            $params['projection'] = implode(',', $fields);
        }

        $response = $this->request()->get($baseUrl . '/devices', $params);
        if (!$response->successful()) {
            throw new \RuntimeException("Gagal mengambil daftar perangkat dari GenieACS (HTTP {$response->status()}).");
        }

        $data = $response->json();

        return is_array($data) ? $data : [];
    }

    public function getDevice(string $deviceId): ?array
    {
        $devices = $this->listDevices(['_id' => $deviceId], null, 1);

        return $devices[0] ?? null;
    }

    public function createTask(string $deviceId, array $task, bool $connectionRequest = true): array
    {
        $baseUrl = $this->baseUrlOrThrow();
        $url = $baseUrl . '/devices/' . rawurlencode($deviceId) . '/tasks';
        if ($connectionRequest) {
            $url .= '?connection_request';
        }

        try {
            $response = $this->request()->post($url, $task);
            $httpStatus = $response->status();
            $body = $response->json();
            $taskId = is_array($body) ? ($body['_id'] ?? null) : null;

            if ($httpStatus === 200) {
                return [
                    'ok' => true,
                    'status' => 'executed',
                    'http_status' => 200,
                    'task_id' => is_string($taskId) ? $taskId : null,
                    'message' => 'Perintah langsung dieksekusi oleh ONT via Connection Request.',
                    'raw' => is_array($body) ? $body : null,
                ];
            }

            if ($httpStatus === 202) {
                return [
                    'ok' => true,
                    'status' => 'queued',
                    'http_status' => 202,
                    'task_id' => is_string($taskId) ? $taskId : null,
                    'message' => 'Perintah masuk antrean GenieACS dan akan dieksekusi saat ONT melakukan Inform berikutnya.',
                    'raw' => is_array($body) ? $body : null,
                ];
            }

            return [
                'ok' => false,
                'status' => 'failed',
                'http_status' => $httpStatus,
                'task_id' => is_string($taskId) ? $taskId : null,
                'message' => "GenieACS menolak task (HTTP {$httpStatus}).",
                'raw' => is_array($body) ? $body : null,
            ];
        } catch (\Throwable $e) {
            Log::warning('GenieACS createTask failed', [
                'device_id' => $deviceId,
                'task_name' => $task['name'] ?? 'unknown',
                'error' => $e->getMessage(),
            ]);

            return [
                'ok' => false,
                'status' => 'failed',
                'http_status' => null,
                'task_id' => null,
                'message' => 'Gagal mengirim perintah ke GenieACS: ' . $e->getMessage(),
                'raw' => null,
            ];
        }
    }

    public function listTasks(string $deviceId): array
    {
        $baseUrl = $this->baseUrlOrThrow();
        $response = $this->request()->get($baseUrl . '/tasks', [
            'query' => json_encode(['device' => $deviceId], JSON_UNESCAPED_SLASHES),
        ]);

        if (!$response->successful()) {
            return [];
        }

        $data = $response->json();

        return is_array($data) ? $data : [];
    }

    public function deleteTask(string $taskId): bool
    {
        $baseUrl = $this->baseUrlOrThrow();
        $response = $this->request()->delete($baseUrl . '/tasks/' . rawurlencode($taskId));

        return $response->successful();
    }

    protected function baseUrlOrThrow(): string
    {
        $baseUrl = rtrim((string) config('genieacs.nbi_url', ''), '/');
        if ($baseUrl === '') {
            throw new \RuntimeException('GENIEACS_NBI_URL belum dikonfigurasi di file .env.');
        }

        return $baseUrl;
    }

    protected function request(): PendingRequest
    {
        $timeout = (int) config('genieacs.http.timeout_seconds', 12);
        $retryTimes = (int) config('genieacs.http.retry_times', 1);
        $retrySleep = (int) config('genieacs.http.retry_sleep_ms', 250);
        $verifySsl = (bool) config('genieacs.http.verify_ssl', true);

        $client = Http::acceptJson()
            ->asJson()
            ->timeout($timeout)
            ->withOptions(['verify' => $verifySsl]);

        if ($retryTimes > 0) {
            $client = $client->retry($retryTimes, $retrySleep, throw: false);
        }

        $authType = strtolower((string) config('genieacs.auth.type', 'none'));
        if ($authType === 'basic') {
            $username = (string) config('genieacs.auth.username', '');
            $password = (string) config('genieacs.auth.password', '');
            if ($username !== '') {
                $client = $client->withBasicAuth($username, $password);
            }
        } elseif ($authType === 'bearer') {
            $token = (string) config('genieacs.auth.token', '');
            if ($token !== '') {
                $client = $client->withToken($token);
            }
        }

        return $client;
    }
}

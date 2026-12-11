<?php

namespace App\Contracts;

interface GenieAcsClientInterface
{
    public function isMock(): bool;

    /**
     * Check reachability and basic stats of GenieACS NBI API.
     *
     * @return array{ok: bool, mode: string, status: ?int, device_count: ?int, message: string, latency_ms: int}
     */
    public function ping(): array;

    /**
     * List raw devices from GenieACS NBI API.
     *
     * @param  array<string, mixed>  $query
     * @param  array<int, string>|null  $projection
     * @return array<int, array<string, mixed>>
     */
    public function listDevices(array $query = [], ?array $projection = null, int $limit = 1000): array;

    /**
     * Fetch a single raw device by its GenieACS _id.
     *
     * @return array<string, mixed>|null
     */
    public function getDevice(string $deviceId): ?array;

    /**
     * Enqueue/execute a task on a GenieACS device.
     *
     * @param  array<string, mixed>  $task
     * @return array{ok: bool, status: string, http_status: ?int, task_id: ?string, message: string, raw: ?array}
     */
    public function createTask(string $deviceId, array $task, bool $connectionRequest = true): array;

    /**
     * List pending tasks for a specific device.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listTasks(string $deviceId): array;

    /**
     * Delete a pending task by task ID.
     */
    public function deleteTask(string $taskId): bool;
}

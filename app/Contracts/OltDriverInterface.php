<?php

namespace App\Contracts;

use App\DataTransferObjects\Olt\DriverCapabilities;
use App\DataTransferObjects\Olt\DriverResult;
use App\DataTransferObjects\Olt\OltProfile;
use App\Models\Onu;
use App\Models\OnuService;
use App\ValueObjects\Olt\PonLocation;

interface OltDriverInterface
{
    public function getCapabilities(): DriverCapabilities;

    public function getProfile(): ?OltProfile;

    public function formatPonLocation(PonLocation $location, bool $withOnuId = false): string;

    // Read operations
    public function testConnection(): DriverResult;

    public function getSystemInfo(): DriverResult;

    public function getPonPorts(): DriverResult;

    /**
     * Batch-poll all ONUs from the device in a single pass.
     */
    public function pollAllOnus(): DriverResult;

    public function getOnuList(int $card, int $port): DriverResult;

    public function getOnuDetails(string $serialNumber): DriverResult;

    public function getStatistics(): DriverResult;

    public function getBandwidthUsage(?int $card = null, ?int $port = null): DriverResult;

    public function getAlarms(): DriverResult;

    public function getOnuConfig(string $serialNumber): DriverResult;

    public function discoverUnconfiguredOnus(): DriverResult;

    public function getOltTemperature(): DriverResult;

    public function getFanSpeed(): DriverResult;

    public function getPowerSupplyStatus(): DriverResult;

    // Write operations (gated behind OLT_WRITE_ENABLED=false and capabilities)
    public function provisionOnu(array $data): DriverResult;

    public function unregisterOnu(string $serialNumber): DriverResult;

    public function rebootOnu(string $serialNumber): DriverResult;

    public function resetOnu(string $serialNumber): DriverResult;

    public function disableOnu(string $serialNumber): DriverResult;

    public function enableOnu(string $serialNumber): DriverResult;

    public function applyServiceConfig(Onu $onu, OnuService $service, array $payload = []): DriverResult;

    public function clearOnuConfig(string $serialNumber): DriverResult;

    public function changeOnuSerialNumber(string $oldSerial, string $newSerial): DriverResult;
}

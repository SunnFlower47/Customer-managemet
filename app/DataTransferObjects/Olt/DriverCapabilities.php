<?php

namespace App\DataTransferObjects\Olt;

class DriverCapabilities
{
    /**
     * @param array<string, bool> $features
     */
    public function __construct(
        public readonly array $features = [],
        public readonly ?string $profileId = null,
        public readonly ?string $profileName = null,
        public readonly bool $verified = false,
        public readonly bool $limited = false,
        public readonly bool $experimental = false,
        public readonly bool $isMock = false,
        public readonly ?string $source = null
    ) {
    }

    public function supports(string $feature): bool
    {
        return (bool) ($this->features[$feature] ?? false);
    }

    public function statusMessage(string $feature): string
    {
        if ($this->supports($feature)) {
            return 'Didukung';
        }

        return 'Tidak didukung perangkat ini';
    }

    public function modeLabel(): string
    {
        if ($this->isMock) {
            return 'Simulasi (Mock)';
        }

        if ($this->limited) {
            return 'Terbatas (Generic IF-MIB)';
        }

        if ($this->experimental || !$this->verified) {
            return 'Eksperimental';
        }

        return 'Terverifikasi';
    }

    public function toArray(): array
    {
        return [
            'profile_id' => $this->profileId,
            'profile_name' => $this->profileName,
            'verified' => $this->verified,
            'limited' => $this->limited,
            'experimental' => $this->experimental,
            'is_mock' => $this->isMock,
            'mode_label' => $this->modeLabel(),
            'source' => $this->source,
            'features' => $this->features,
        ];
    }
}

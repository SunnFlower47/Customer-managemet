<?php

namespace App\DataTransferObjects\Olt;

readonly class DriverCapabilities
{
    /**
     * @param array<string, bool> $features
     * @param array{high?: int, medium?: int, low?: int, total?: int, overall?: string} $confidenceSummary
     */
    public function __construct(
        public array $features,
        public ?string $profileId = null,
        public ?string $profileName = null,
        public bool $verified = false,
        public bool $limited = false,
        public bool $experimental = false,
        public bool $isMock = false,
        public ?string $source = null,
        public string $selectionMode = 'auto',
        public array $confidenceSummary = [],
        public ?string $ambiguityWarning = null
    ) {
    }

    public function supports(string $feature): bool
    {
        return (bool) ($this->features[$feature] ?? false);
    }

    public function modeLabel(): string
    {
        return $this->badgeLabel();
    }

    public function badgeLabel(): string
    {
        if ($this->isMock) {
            return 'Simulasi (Mock)';
        }
        if ($this->limited) {
            return 'Terbatas';
        }
        if ($this->experimental || !$this->verified) {
            return 'Eksperimental';
        }

        return 'Terverifikasi';
    }

    public function toArray(): array
    {
        return [
            'features' => $this->features,
            'profile_id' => $this->profileId,
            'profile_name' => $this->profileName,
            'verified' => $this->verified,
            'limited' => $this->limited,
            'experimental' => $this->experimental,
            'is_mock' => $this->isMock,
            'source' => $this->source,
            'selection_mode' => $this->selectionMode,
            'confidence_summary' => $this->confidenceSummary,
            'ambiguity_warning' => $this->ambiguityWarning,
            'badge' => $this->badgeLabel(),
        ];
    }
}

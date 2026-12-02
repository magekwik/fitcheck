<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Detect;

final class MagentoInfo
{
    public const OPEN_SOURCE = 'open-source';
    public const COMMERCE = 'commerce';
    public const MAGE_OS = 'mage-os';

    /**
     * @param string|null $version upstream Magento version ("2.4.7-p3"); null when unknown
     * @param string|null $distributionVersion the Mage-OS version when edition is mage-os
     */
    public function __construct(
        public readonly ?string $version,
        public readonly ?string $edition,
        public readonly ?string $distributionVersion,
        public readonly ?string $detectedFrom,
        public readonly ?string $rawVersion = null,
    ) {}

    public static function unknown(?string $detectedFrom = null, ?string $rawVersion = null, ?string $edition = null): self
    {
        return new self(null, $edition, null, $detectedFrom, $rawVersion);
    }

    public function label(): string
    {
        $edition = match ($this->edition) {
            self::COMMERCE => 'Adobe Commerce',
            self::MAGE_OS => 'Mage-OS',
            self::OPEN_SOURCE => 'Magento Open Source',
            default => 'Magento',
        };
        if ($this->edition === self::MAGE_OS) {
            return sprintf('%s %s (Magento %s)', $edition, $this->distributionVersion ?? 'unknown', $this->version ?? 'unknown');
        }

        return sprintf('%s %s', $edition, $this->version ?? $this->rawVersion ?? 'version unknown');
    }
}

<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Data;

final class MatrixVersion
{
    /**
     * @param array<string, list<string>> $supported on-premises values
     * @param array<string, list<string>>|null $cloudSupported
     */
    public function __construct(
        public readonly string $version,
        public readonly string $line,
        public readonly array $supported,
        public readonly ?array $cloudSupported,
        public readonly ?string $installablePhp,
        public readonly bool $verified,
    ) {}

    /**
     * @return array<string, list<string>>
     */
    public function supportedFor(bool $cloud): array
    {
        return $cloud && $this->cloudSupported !== null ? $this->cloudSupported : $this->supported;
    }
}

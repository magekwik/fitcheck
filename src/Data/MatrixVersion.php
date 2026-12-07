<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Data;

final class MatrixVersion
{
    /**
     * @param array<string, list<string>> $supported on-premises values
     * @param array<string, list<string>>|null $cloudSupported
     * @param array<string, array{adobe: list<string>, note: string}> $notes on-premises services set by an override, with Adobe's value and the reason
     * @param array<string, array{adobe: list<string>, note: string}> $cloudNotes
     */
    public function __construct(
        public readonly string $version,
        public readonly string $line,
        public readonly array $supported,
        public readonly ?array $cloudSupported,
        public readonly ?string $installablePhp,
        public readonly bool $verified,
        public readonly array $notes = [],
        public readonly array $cloudNotes = [],
    ) {}

    /**
     * @return array<string, list<string>>
     */
    public function supportedFor(bool $cloud): array
    {
        return $cloud && $this->cloudSupported !== null ? $this->cloudSupported : $this->supported;
    }

    /**
     * @return array<string, array{adobe: list<string>, note: string}>
     */
    public function notesFor(bool $cloud): array
    {
        return $cloud && $this->cloudSupported !== null ? $this->cloudNotes : $this->notes;
    }
}

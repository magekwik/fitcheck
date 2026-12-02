<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Config;

final class IgnoreRule
{
    public function __construct(
        public readonly string $check,
        public readonly ?string $rule,
        public readonly ?string $service,
        public readonly ?string $package,
        public readonly ?string $file,
        public readonly string $reason,
        public readonly ?string $until,
        public readonly int $index,
    ) {}

    public function isExpired(\DateTimeImmutable $today): bool
    {
        return $this->until !== null && $this->until < $today->format('Y-m-d');
    }

    /**
     * @return array<string, string>
     */
    public function toArray(): array
    {
        return array_filter([
            'check' => $this->check,
            'rule' => $this->rule,
            'service' => $this->service,
            'package' => $this->package,
            'file' => $this->file,
            'reason' => $this->reason,
            'until' => $this->until,
        ], static fn(?string $v): bool => $v !== null);
    }
}

<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Diff;

final class PackageChange
{
    public const ADDED = 'added';
    public const REMOVED = 'removed';
    public const CHANGED = 'changed';

    public function __construct(
        public readonly string $name,
        public readonly string $type,
        public readonly string $change,
        public readonly ?string $from,
        public readonly ?string $to,
    ) {}
}

<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Check\Readiness;

/**
 * Release metadata for third-party packages (Packagist in production, recorded responses in tests).
 */
interface PackageRepository
{
    /**
     * @return list<array<string, mixed>>|null every release, expanded; null when the package is not found
     */
    public function releases(string $name): ?array;
}

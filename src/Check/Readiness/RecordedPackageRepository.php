<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Check\Readiness;

/**
 * Recorded Composer v2 metadata responses in a directory (<vendor>__<package>.json). A missing file
 * stands for a 404. Used by tests through the hidden --packagist-fixtures option; never uses the network.
 */
final class RecordedPackageRepository implements PackageRepository
{
    public function __construct(private readonly string $dir) {}

    public function releases(string $name): ?array
    {
        $json = @file_get_contents($this->dir . '/' . str_replace('/', '__', $name) . '.json');

        return $json === false ? null : HttpPackageRepository::parse($json, $name);
    }
}

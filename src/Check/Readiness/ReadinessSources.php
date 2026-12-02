<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Check\Readiness;

/**
 * Inputs for MK005 in readiness mode. Filled in by the readiness command.
 */
final class ReadinessSources
{
    /**
     * @param array<string, string>|null $targetRequire the target metapackage's require map; null when unknown
     * @param string|null $targetSource where the target requirements came from
     */
    public function __construct(
        public readonly ?array $targetRequire,
        public readonly ?string $targetSource,
        public readonly ?PackageRepository $packages,
    ) {}
}

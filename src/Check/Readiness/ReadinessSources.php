<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Check\Readiness;

/**
 * Inputs and results for MK005 in readiness mode.
 */
final class ReadinessSources
{
    /** @var list<array<string, string>> per-package results, filled in by ReadinessAnalyzer */
    public array $results = [];

    /**
     * @param array<string, string>|null $targetRequire the target metapackage's require map; null when unknown
     * @param string|null $targetSource where the target requirements came from
     * @param PackageRepository|null $packages null when offline
     */
    public function __construct(
        public readonly ?array $targetRequire,
        public readonly ?string $targetSource,
        public readonly ?PackageRepository $packages,
    ) {}
}

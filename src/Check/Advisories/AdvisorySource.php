<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Check\Advisories;

interface AdvisorySource
{
    /**
     * @param list<string> $packages
     * @return array<string, list<array{title: string, affected: string, link: ?string, cve: ?string, severity: ?string}>>|null null when the source could not be reached
     */
    public function advisories(array $packages): ?array;
}

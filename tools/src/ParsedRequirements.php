<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Tools;

final class ParsedRequirements
{
    /** @var array<string, array<string, list<string>>> version => service => values */
    public array $onPremises = [];

    /** @var array<string, array<string, list<string>>> */
    public array $cloud = [];

    /** @var array<string, string> version => reason it was not shipped */
    public array $skipped = [];

    /** @var array<string, array{service: string, version: string, ends: string, lines: list<string>}> */
    public array $serviceEol = [];

    /**
     * @param array<string, list<string>> $services
     */
    public function add(string $tab, string $version, array $services): void
    {
        $target = $tab === 'cloud' ? $this->cloud : $this->onPremises;
        if (isset($target[$version]) && $target[$version] !== $services) {
            throw new SyncException(sprintf('Version %s appears twice in the %s tables with different values.', $version, $tab));
        }
        if ($tab === 'cloud') {
            $this->cloud[$version] = $services;
        } else {
            $this->onPremises[$version] = $services;
        }
    }
}

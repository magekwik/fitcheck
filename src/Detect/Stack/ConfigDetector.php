<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Detect\Stack;

use Magekwik\FitCheck\Config\Config;
use Magekwik\FitCheck\Detect\LineFinder;
use Magekwik\FitCheck\Detect\StackFact;
use Magekwik\FitCheck\Repo\FileSource;

/**
 * environments: in .magekwik-fitcheck.yml. Declared by a person, so the highest trust.
 * Environment names map to hints: local/dev/development are local, ci/test are ci, anything else is production.
 */
final class ConfigDetector implements StackDetector
{
    public function __construct(private readonly Config $config) {}

    public function detect(FileSource $files, DetectionNotes $notes): array
    {
        $finder = new LineFinder($this->config->raw ?? '');
        $facts = [];
        foreach ($this->config->environments as $name => $services) {
            $environment = match (strtolower($name)) {
                'local', 'dev', 'development' => StackFact::ENV_LOCAL,
                'ci', 'test', 'testing' => StackFact::ENV_CI,
                default => StackFact::ENV_PRODUCTION,
            };
            // Search inside this environment's block, so a service in both production and local points at the right line.
            $block = $finder->findAfter(0, '  ' . $name . ':') ?? 0;
            foreach ($services as $service => $version) {
                $line = $finder->findAfter($block, $service . ':', $version);
                $facts[] = new StackFact($service, $version, $name . ': ' . $service . ' ' . $version, Config::FILE, $line, $environment, true);
            }
        }

        return $facts;
    }
}

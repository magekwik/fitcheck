<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Build;

/**
 * The stack the build check runs on, and where each value came from ("production" when
 * .magekwik-fitcheck.yml declares it, "composer.json" for config.platform.php, else "matrix").
 */
final class BuildPlan
{
    /**
     * @param array{service: string, version: string, image: string, source: string} $database
     * @param array{version: string, image: string, source: string} $search
     * @param list<string> $extensions PHP extensions the store's packages require, without core ones
     */
    public function __construct(
        public readonly string $magento,
        public readonly string $php,
        public readonly string $phpSource,
        public readonly array $database,
        public readonly array $search,
        public readonly string $composer,
        public readonly array $extensions,
        public readonly string $subdir,
    ) {}

    /** "PHP 8.3 (production), MariaDB 10.11 (matrix), OpenSearch 2.19 (matrix)" */
    public function describe(): string
    {
        return sprintf(
            'PHP %s (%s), %s %s (%s), OpenSearch %s (%s)',
            $this->php,
            $this->phpSource,
            $this->database['service'] === 'mysql' ? 'MySQL' : 'MariaDB',
            $this->database['version'],
            $this->database['source'],
            $this->search['version'],
            $this->search['source'],
        );
    }

    /** setup-php's tools value: an exact major.minor when the matrix names one, else the latest 2.x. */
    public function setupPhpComposer(): string
    {
        return preg_match('/^\d+\.\d+$/', $this->composer) === 1 ? 'composer:' . $this->composer : 'composer:v2';
    }

    /** Composer's major version, for install-php-extensions (it takes a major or a full version). */
    public function composerMajor(): string
    {
        return preg_match('/^(\d+)/', $this->composer, $m) === 1 ? $m[1] : '2';
    }
}

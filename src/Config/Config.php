<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Config;

final class Config
{
    public const FILE = '.magekwik-fitcheck.yml';

    /**
     * @param array<string, array<string, string>> $environments name => service => version
     * @param list<IgnoreRule> $ignore
     * @param list<string> $pathsExclude
     * @param array<string, string> $severity check or rule id => error|warning|info
     */
    public function __construct(
        public readonly ?string $failOn = null,
        public readonly ?bool $strict = null,
        public readonly ?bool $offline = null,
        public readonly ?string $magentoVersion = null,
        public readonly ?string $magentoEdition = null,
        public readonly array $environments = [],
        public readonly array $ignore = [],
        public readonly array $pathsExclude = [],
        public readonly array $severity = [],
        public readonly ?string $raw = null,
        public readonly bool $present = false,
    ) {}
}

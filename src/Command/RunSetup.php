<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Command;

use Magekwik\FitCheck\Config\Config;
use Magekwik\FitCheck\Data\EolData;
use Magekwik\FitCheck\Data\Matrix;
use Magekwik\FitCheck\Detect\ImageMap;
use Magekwik\FitCheck\Repo\PathFilter;

/** Everything a run command needs, resolved from flags and the config file. */
final class RunSetup
{
    public function __construct(
        public readonly string $workingDir,
        public readonly Config $config,
        public readonly PathFilter $filter,
        public readonly string $failOn,
        public readonly bool $strict,
        public readonly bool $offline,
        public readonly Matrix $matrix,
        public readonly EolData $eol,
        public readonly ImageMap $images,
        /** @var list<string> */
        public readonly array $dataNotes,
        public readonly \DateTimeImmutable $today,
    ) {}
}

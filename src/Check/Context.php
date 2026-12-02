<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Check;

use Magekwik\FitCheck\Config\Config;
use Magekwik\FitCheck\Data\EolData;
use Magekwik\FitCheck\Data\Matrix;
use Magekwik\FitCheck\Data\MatrixVersion;
use Magekwik\FitCheck\Detect\RepoState;
use Magekwik\FitCheck\Diff\LockDiff;
use Magekwik\FitCheck\Diff\StackDiff;

final class Context
{
    public const MODE_SCAN = 'scan';
    public const MODE_CHECK = 'check';
    public const MODE_READINESS = 'readiness';

    public function __construct(
        public readonly string $mode,
        public readonly RepoState $state,
        public readonly ?RepoState $base,
        public readonly ?LockDiff $lockDiff,
        public readonly ?StackDiff $stackDiff,
        public readonly Matrix $matrix,
        public readonly EolData $eol,
        public readonly Config $config,
        public readonly \DateTimeImmutable $today,
        public readonly ?string $targetVersion = null,
        public readonly ?Readiness\ReadinessSources $readiness = null,
    ) {}

    /** True when this run compares a PR with its base. */
    public function isDiff(): bool
    {
        return $this->base !== null && $this->lockDiff !== null;
    }

    /** The Magento version checks judge against: the readiness target, else the detected version. */
    public function magentoVersion(): ?string
    {
        return $this->targetVersion ?? $this->state->magento->version;
    }

    public function matrixEntry(): ?MatrixVersion
    {
        $version = $this->magentoVersion();

        return $version === null ? null : $this->matrix->version($version);
    }
}

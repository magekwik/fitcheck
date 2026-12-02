<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Detect;

use Magekwik\FitCheck\Composer\ComposerJson;
use Magekwik\FitCheck\Composer\Lock;
use Magekwik\FitCheck\Detect\Stack\DetectionNotes;
use Magekwik\FitCheck\Repo\FileSource;

/**
 * Everything detected about one side (base or head) of a repository.
 */
final class RepoState
{
    /**
     * @param list<StackFact> $stack
     */
    public function __construct(
        public readonly FileSource $files,
        public readonly ?ComposerJson $composerJson,
        public readonly ?Lock $lock,
        public readonly bool $lockPresent,
        public readonly MagentoInfo $magento,
        public readonly array $stack,
        public readonly bool $cloud,
        public readonly DetectionNotes $notes,
    ) {}

    /**
     * @return list<StackFact>
     */
    public function runtimeFacts(): array
    {
        return array_values(array_filter($this->stack, static fn(StackFact $f): bool => $f->isRuntime()));
    }
}

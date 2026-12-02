<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Repo;

/**
 * Where the base side of a check comes from.
 */
final class BaseSpec
{
    /**
     * @param FileSource|null $files null when only a lock was given: the base stack is assumed equal to head
     * @param string|null $lock contents of --base-lock
     */
    public function __construct(
        public readonly ?FileSource $files,
        public readonly ?string $lock,
        public readonly string $description,
    ) {}
}

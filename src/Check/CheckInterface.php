<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Check;

interface CheckInterface
{
    /** "MK001" */
    public function id(): string;

    /**
     * Checks never touch the filesystem or network directly; everything comes from the context.
     *
     * @return list<Finding>
     */
    public function run(Context $context): array;
}

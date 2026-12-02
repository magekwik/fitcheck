<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Diff;

use Magekwik\FitCheck\Detect\StackFact;

final class StackChange
{
    public function __construct(
        public readonly string $change,
        public readonly ?StackFact $fact,
        public readonly ?string $from,
        public readonly ?StackFact $removed = null,
    ) {}
}

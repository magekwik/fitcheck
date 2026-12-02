<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Check\Readiness;

use Magekwik\FitCheck\Check\Context;
use Magekwik\FitCheck\Check\Finding;

/**
 * MK005 in readiness mode. Built after the check-mode rules.
 */
final class ReadinessAnalyzer
{
    /**
     * @return list<Finding>
     */
    public function analyze(Context $context, ReadinessSources $sources): array
    {
        return [];
    }
}

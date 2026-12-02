<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Verdict;

use Magekwik\FitCheck\Check\Context;
use Magekwik\FitCheck\Check\Finding;
use Magekwik\FitCheck\Check\Severity;

/**
 * docs/02-architecture.md, Verdict. Only introduced errors block a PR, unless --strict.
 * In scan and readiness every error counts.
 */
final class VerdictEngine
{
    /**
     * @param list<Finding> $findings
     */
    public function verdict(array $findings, string $mode, bool $strict): string
    {
        $review = false;
        foreach ($findings as $finding) {
            if ($finding->severity === Severity::ERROR) {
                if ($mode !== Context::MODE_CHECK || $finding->introduced || $strict) {
                    return Verdict::BLOCKED;
                }
                $review = true;
            } elseif ($finding->severity === Severity::WARNING) {
                $review = true;
            }
        }

        return $review ? Verdict::REVIEW : Verdict::SAFE;
    }

    public function exitCode(string $verdict, string $failOn): int
    {
        if ($failOn === Verdict::FAIL_ON_NEVER) {
            return 0;
        }
        if ($verdict === Verdict::BLOCKED) {
            return 1;
        }

        return $verdict === Verdict::REVIEW && $failOn === Verdict::FAIL_ON_REVIEW ? 1 : 0;
    }
}

<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Report;

use Magekwik\FitCheck\Check\Finding;
use Magekwik\FitCheck\Check\Severity;
use Magekwik\FitCheck\Detect\MagentoInfo;
use Magekwik\FitCheck\Detect\StackFact;
use Magekwik\FitCheck\Diff\PackageChange;
use Magekwik\FitCheck\Diff\StackDiff;

/**
 * The result of one run, independent of output format.
 */
final class Report
{
    /**
     * @param list<Finding> $findings sorted
     * @param list<array<string, mixed>> $ignored
     * @param list<StackFact> $stack
     * @param list<PackageChange> $lockChanges
     * @param array<string, mixed> $readiness readiness mode only
     */
    public function __construct(
        public readonly string $mode,
        public readonly string $verdict,
        public readonly array $findings,
        public readonly array $ignored,
        public readonly MagentoInfo $magento,
        public readonly ?MagentoInfo $baseMagento,
        public readonly string $matrixGenerated,
        public readonly string $matrixSource,
        public readonly bool $matrixStale,
        public readonly array $stack,
        public readonly ?StackDiff $stackDiff,
        public readonly int $lockPackages,
        public readonly array $lockChanges,
        public readonly string $generatedAt,
        public readonly bool $strict = false,
        public readonly ?string $targetVersion = null,
        public readonly array $readiness = [],
    ) {}

    public function count(string $severity): int
    {
        return count(array_filter($this->findings, static fn(Finding $f): bool => $f->severity === $severity));
    }

    public function introducedErrors(): int
    {
        return count(array_filter($this->findings, static fn(Finding $f): bool => $f->severity === Severity::ERROR && $f->introduced));
    }

    /**
     * Findings that belong in the main table: everything in scan and readiness; in check mode, those the PR introduced.
     *
     * @return list<Finding>
     */
    public function primaryFindings(): array
    {
        if ($this->mode !== 'check') {
            return $this->findings;
        }

        return array_values(array_filter($this->findings, static fn(Finding $f): bool => $f->introduced || !self::isCheckFinding($f)));
    }

    /** DATA and CONFIG notes are about the run, not the branch, so they never go under "already present". */
    private static function isCheckFinding(Finding $finding): bool
    {
        return str_starts_with($finding->check, 'MK');
    }

    /**
     * @return list<Finding>
     */
    public function existingFindings(): array
    {
        if ($this->mode !== 'check') {
            return [];
        }

        return array_values(array_filter($this->findings, static fn(Finding $f): bool => !$f->introduced && self::isCheckFinding($f)));
    }

    /** "Blocked · Magento Open Source 2.4.7-p3 · 2 errors, 1 warning · matrix data 2026-11-20" without the verdict. */
    public function summaryParts(): string
    {
        $magento = $this->targetVersion !== null
            ? sprintf('%s, target %s', $this->magento->label(), $this->targetVersion)
            : $this->magento->label();
        $counts = [];
        foreach ([Severity::ERROR => 'error', Severity::WARNING => 'warning', Severity::INFO => 'note'] as $severity => $word) {
            $n = $this->count($severity);
            if ($n > 0 || $severity !== Severity::INFO) {
                $counts[] = sprintf('%d %s%s', $n, $word, $n === 1 ? '' : 's');
            }
        }

        return sprintf('%s · %s · matrix data %s%s', $magento, implode(', ', $counts), $this->matrixGenerated, $this->matrixStale ? ' (stale)' : '');
    }
}

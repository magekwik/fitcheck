<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Engine;

use Magekwik\FitCheck\Check\CheckInterface;
use Magekwik\FitCheck\Check\CheckRegistry;
use Magekwik\FitCheck\Check\Context;
use Magekwik\FitCheck\Check\Finding;
use Magekwik\FitCheck\Check\Readiness\ReadinessSources;
use Magekwik\FitCheck\Check\Severity;
use Magekwik\FitCheck\Config\Config;
use Magekwik\FitCheck\Config\IgnoreRule;
use Magekwik\FitCheck\Data\EolData;
use Magekwik\FitCheck\Data\Matrix;
use Magekwik\FitCheck\Detect\RepoState;
use Magekwik\FitCheck\Detect\RepoStateBuilder;
use Magekwik\FitCheck\Diff\LockDiff;
use Magekwik\FitCheck\Diff\StackDiff;
use Magekwik\FitCheck\Repo\BaseSpec;
use Magekwik\FitCheck\Repo\FileSource;
use Magekwik\FitCheck\Report\Report;
use Magekwik\FitCheck\Verdict\VerdictEngine;

/**
 * Detect, diff, check, verdict. Produces a Report; output formats are the reporters' job.
 */
final class Engine
{
    /**
     * @param list<CheckInterface>|null $checks
     * @param list<string> $dataNotes notes from loading data (for example an ignored cache file)
     */
    public function __construct(
        private readonly Matrix $matrix,
        private readonly EolData $eol,
        private readonly Config $config,
        private readonly RepoStateBuilder $states,
        private readonly \DateTimeImmutable $today,
        private readonly bool $strict,
        private readonly array $dataNotes = [],
        private readonly ?array $checks = null,
    ) {}

    public function scan(FileSource $head): Report
    {
        $state = $this->states->build($head);
        $context = $this->context(Context::MODE_SCAN, $state);
        $findings = array_merge($this->runChecks($context), $this->dataFindings($state, null));

        return $this->finish(Context::MODE_SCAN, $findings, $state, null, null, null);
    }

    public function check(FileSource $head, BaseSpec $baseSpec): Report
    {
        $headState = $this->states->build($head);
        $baseState = $baseSpec->files === null
            ? $this->states->build($head, $baseSpec->lock ?? '', $headState->stack)
            : $this->states->build($baseSpec->files, $baseSpec->lock);

        $lockDiff = LockDiff::compare($baseState->lock, $headState->lock);
        $stackDiff = StackDiff::compare($baseState->stack, $headState->stack);

        $headFindings = $this->runChecks($this->context(Context::MODE_CHECK, $headState, $baseState, $lockDiff, $stackDiff));
        $baseFingerprints = [];
        foreach ($this->runChecks($this->context(Context::MODE_SCAN, $baseState)) as $finding) {
            $baseFingerprints[$finding->fingerprint()] = true;
        }
        $marked = [];
        foreach ($headFindings as $finding) {
            $marked[] = $finding->withIntroduced(!isset($baseFingerprints[$finding->fingerprint()]));
        }
        $data = $this->dataFindings($headState, $baseSpec);

        return $this->finish(Context::MODE_CHECK, array_merge($marked, $data), $headState, $baseState, $lockDiff, $stackDiff);
    }

    /**
     * Readiness judges the stack (MK001), third-party modules (MK005) and support status (MK006)
     * against a target version. Checks about the current lock's integrity do not apply.
     */
    public function readiness(FileSource $head, string $target, ReadinessSources $sources): Report
    {
        $state = $this->states->build($head);
        $context = $this->context(Context::MODE_READINESS, $state, targetVersion: $target, readiness: $sources);
        $checks = array_values(array_filter(
            $this->checks ?? CheckRegistry::all(),
            static fn(CheckInterface $c): bool => in_array($c->id(), ['MK001', 'MK005', 'MK006'], true),
        ));
        $findings = [];
        foreach ($checks as $check) {
            array_push($findings, ...$check->run($context));
        }
        $findings = array_merge($findings, $this->dataFindings($state, null, $target));

        $counts = ['ready' => 0, 'ready-after-update' => 0, 'blocked' => 0, 'unknown' => 0];
        foreach ($sources->results as $result) {
            $status = $result['status'] ?? 'unknown';
            $counts[$status] = ($counts[$status] ?? 0) + 1;
        }
        $readiness = [
            'target' => $target,
            'target_requirements' => $sources->targetSource,
            'modules' => $counts,
            'packages' => $sources->results,
        ];

        return $this->finish(Context::MODE_READINESS, $findings, $state, null, null, null, $target, $readiness);
    }

    private function context(string $mode, RepoState $state, ?RepoState $base = null, ?LockDiff $lockDiff = null, ?StackDiff $stackDiff = null, ?string $targetVersion = null, ?ReadinessSources $readiness = null): Context
    {
        return new Context($mode, $state, $base, $lockDiff, $stackDiff, $this->matrix, $this->eol, $this->config, $this->today, $targetVersion, $readiness);
    }

    /**
     * @return list<Finding>
     */
    private function runChecks(Context $context): array
    {
        $findings = [];
        foreach ($this->checks ?? CheckRegistry::all() as $check) {
            array_push($findings, ...$check->run($context));
        }

        return $findings;
    }

    /**
     * Findings about the data itself. Rule 1: stale or unverified data never gives a silent Safe.
     *
     * @return list<Finding>
     */
    private function dataFindings(RepoState $state, ?BaseSpec $baseSpec, ?string $target = null): array
    {
        $findings = [];
        if ($this->matrix->isStale($this->today)) {
            $findings[] = new Finding(
                'DATA',
                'DATA.stale',
                Severity::WARNING,
                'Matrix data is out of date',
                sprintf('The compatibility matrix was generated on %s, more than %d days ago. Adobe may have changed its requirements since then.', $this->matrix->generated, Matrix::STALE_AFTER_DAYS),
                ['type' => 'data', 'name' => 'matrix', 'found' => $this->matrix->generated],
                null,
                'Run magekwik-fitcheck data:update, or upgrade magekwik-fitcheck.',
            );
        }
        $version = $target ?? $state->magento->version;
        $entry = $version === null ? null : $this->matrix->version($version);
        if ($entry !== null && !$entry->verified) {
            $findings[] = new Finding(
                'DATA',
                'DATA.unverified',
                Severity::INFO,
                sprintf('Requirements for %s are not yet checked by hand', $version),
                sprintf('The values for Magento %s were read from Adobe\'s documentation source by a script and have not yet been compared with the live page by a person.', $version),
                ['type' => 'data', 'name' => 'matrix', 'found' => $version],
                null,
                'Compare with https://experienceleague.adobe.com/en/docs/commerce-operations/installation-guide/system-requirements if a finding looks wrong, and report it.',
            );
        }
        foreach ($this->dataNotes as $note) {
            $findings[] = new Finding('DATA', 'DATA.note', Severity::INFO, 'Data note', $note, ['type' => 'data', 'name' => 'note', 'found' => $note], null, 'Run magekwik-fitcheck data:update to refresh the cache.');
        }
        if ($baseSpec !== null && $baseSpec->files === null) {
            $findings[] = new Finding(
                'DATA',
                'DATA.lock-only-base',
                Severity::INFO,
                'Only composer.lock was compared with the base',
                sprintf('The base was given as a lock file (%s), so stack files were not compared. Stack findings are treated as already present.', $baseSpec->description),
                ['type' => 'data', 'name' => 'base'],
                null,
                'Use --base-ref with a fetched base branch to compare stack files too.',
            );
        }

        return $findings;
    }

    /**
     * @param list<Finding> $findings
     * @param array<string, mixed> $readiness
     */
    private function finish(string $mode, array $findings, RepoState $state, ?RepoState $base, ?LockDiff $lockDiff, ?StackDiff $stackDiff, ?string $target = null, array $readiness = []): Report
    {
        [$findings, $ignored] = $this->applyConfig($findings);
        usort($findings, static function (Finding $a, Finding $b): int {
            return [$b->introduced, Severity::rank($a->severity), $a->check, $a->rule, $a->where() ?? '']
                <=> [$a->introduced, Severity::rank($b->severity), $b->check, $b->rule, $b->where() ?? ''];
        });
        $verdict = (new VerdictEngine())->verdict($findings, $mode, $this->strict);

        return new Report(
            $mode,
            $verdict,
            $findings,
            $ignored,
            $state->magento,
            $base?->magento,
            $this->matrix->generated,
            $this->matrix->source,
            $this->matrix->isStale($this->today),
            $state->stack,
            $stackDiff,
            $state->lock === null ? 0 : count($state->lock->packages),
            $lockDiff === null ? [] : array_values($lockDiff->changes),
            gmdate('Y-m-d\TH:i:s\Z'),
            $this->strict,
            $target,
            $readiness,
        );
    }

    /**
     * Severity overrides, then ignore rules. An expired ignore no longer hides its finding: the finding
     * comes back as a warning, and a CONFIG.ignore-expired warning points at the rule.
     *
     * @param list<Finding> $findings
     * @return array{list<Finding>, list<array<string, mixed>>}
     */
    private function applyConfig(array $findings): array
    {
        $kept = [];
        $ignored = [];
        $expired = [];
        foreach ($findings as $finding) {
            $override = $this->config->severity[$finding->rule] ?? $this->config->severity[$finding->check] ?? null;
            if ($override !== null && $override !== $finding->severity) {
                $finding = $finding->withSeverity($override, sprintf(' (Severity set to %s in .magekwik-fitcheck.yml.)', $override));
            }
            $rule = $this->matchingIgnore($finding);
            if ($rule === null) {
                $kept[] = $finding;
                continue;
            }
            if ($rule->isExpired($this->today)) {
                $expired[$rule->index] = $rule;
                $severity = $finding->severity === Severity::INFO ? Severity::INFO : Severity::WARNING;
                $kept[] = $finding->withSeverity($severity, sprintf(' (Ignore rule %d expired on %s.)', $rule->index, $rule->until ?? ''));
                continue;
            }
            $ignored[] = $rule->toArray() + ['finding' => $finding->rule, 'title' => $finding->title, 'fingerprint' => $finding->fingerprint()];
        }
        foreach ($expired as $rule) {
            $kept[] = new Finding(
                'CONFIG',
                'CONFIG.ignore-expired',
                Severity::WARNING,
                sprintf('Ignore rule %d for %s expired on %s', $rule->index, $rule->check, $rule->until ?? ''),
                sprintf('Ignore rule %d (%s, reason: "%s") expired on %s, so the finding it covered is shown again as a warning.', $rule->index, $rule->check, $rule->reason, $rule->until ?? ''),
                ['type' => 'config', 'name' => 'ignore', 'found' => $rule->index],
                Finding::location(Config::FILE),
                'Fix the finding, or extend until: in the ignore rule if the reason still holds.',
                false,
            );
        }

        return [$kept, $ignored];
    }

    private function matchingIgnore(Finding $finding): ?IgnoreRule
    {
        foreach ($this->config->ignore as $rule) {
            if ($rule->check !== $finding->check) {
                continue;
            }
            if ($rule->rule !== null && $rule->rule !== $finding->rule) {
                continue;
            }
            $name = is_string($finding->subject['name'] ?? null) ? $finding->subject['name'] : null;
            if ($rule->service !== null && (($finding->subject['type'] ?? null) !== 'service' || $name !== $rule->service)) {
                continue;
            }
            if ($rule->package !== null && !$this->mentionsPackage($finding, $rule->package)) {
                continue;
            }
            if ($rule->file !== null && ($finding->location['file'] ?? null) !== $rule->file) {
                continue;
            }

            return $rule;
        }

        return null;
    }

    private function mentionsPackage(Finding $finding, string $package): bool
    {
        if (($finding->subject['name'] ?? null) === $package) {
            return true;
        }
        $packages = $finding->subject['packages'] ?? null;

        return is_array($packages) && in_array($package, $packages, true);
    }
}

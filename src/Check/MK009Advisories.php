<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Check;

use Magekwik\FitCheck\Check\Advisories\AdvisorySource;
use Magekwik\FitCheck\Composer\LockPackage;
use Magekwik\FitCheck\Support\Versions;

/**
 * MK009 (optional, on with --advisories): abandoned packages and Packagist security advisories,
 * for packages the PR added or changed (every package in scan). composer audit covers the rest.
 */
final class MK009Advisories implements CheckInterface
{
    public function __construct(private readonly ?AdvisorySource $source) {}

    public function id(): string
    {
        return 'MK009';
    }

    public function run(Context $context): array
    {
        $lock = $context->state->lock;
        if ($lock === null) {
            return [];
        }
        $packages = array_values(array_filter(
            $lock->packages,
            static fn(LockPackage $p): bool => !$context->isDiff() || $context->lockDiff?->touched($p->name) === true,
        ));
        $findings = [];
        foreach ($packages as $package) {
            if ($package->abandoned) {
                $findings[] = new Finding(
                    'MK009',
                    'MK009.abandoned',
                    Severity::INFO,
                    sprintf('%s is abandoned', $package->name),
                    sprintf('%s %s is marked as abandoned by its maintainer, so it will get no more fixes.', $package->name, $package->version),
                    ['type' => 'package', 'name' => $package->name, 'found' => $package->version],
                    Finding::location('composer.lock'),
                    'Plan a replacement. Packagist usually names one on the package page.',
                );
            }
        }
        if ($this->source === null || $packages === []) {
            return $findings;
        }
        $advisories = $this->source->advisories(array_map(static fn(LockPackage $p): string => $p->name, $packages));
        if ($advisories === null) {
            $findings[] = new Finding(
                'MK009',
                'MK009.unavailable',
                Severity::INFO,
                'Security advisories could not be fetched',
                'Packagist\'s security advisories API could not be reached, so advisories were not checked.',
                ['type' => 'data', 'name' => 'advisories'],
                null,
                'Run composer audit, or try again later.',
            );

            return $findings;
        }
        foreach ($packages as $package) {
            foreach ($advisories[$package->name] ?? [] as $advisory) {
                if (!Versions::isValidConstraint($advisory['affected']) || !Versions::satisfies($package->version, $advisory['affected'])) {
                    continue;
                }
                $findings[] = new Finding(
                    'MK009',
                    'MK009.advisory',
                    Severity::WARNING,
                    sprintf('%s %s has a security advisory', $package->name, $package->version),
                    sprintf('%s%s affects %s %s (affected: %s).%s', $advisory['title'], $advisory['cve'] !== null ? ' (' . $advisory['cve'] . ')' : '', $package->name, $package->version, $advisory['affected'], $advisory['link'] !== null ? ' ' . $advisory['link'] : ''),
                    ['type' => 'package', 'name' => $package->name, 'found' => $package->version, 'advisory' => $advisory['cve'] ?? $advisory['title']],
                    Finding::location('composer.lock'),
                    sprintf('Update %s to a release outside %s.', $package->name, $advisory['affected']),
                );
            }
        }

        return $findings;
    }
}

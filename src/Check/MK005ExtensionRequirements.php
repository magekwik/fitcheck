<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Check;

use Magekwik\FitCheck\Check\Readiness\ReadinessAnalyzer;
use Magekwik\FitCheck\Composer\Lock;
use Magekwik\FitCheck\Composer\LockPackage;
use Magekwik\FitCheck\Support\Versions;

/**
 * MK005: do third-party Magento modules declare support for the Magento version in use?
 *
 * scan and check: MK005.framework-mismatch for every in-scope package (in check mode, the base run
 * decides whether a mismatch is new), MK005.no-constraint for added or changed packages in check
 * mode and for all in-scope packages in scan. readiness: see ReadinessAnalyzer.
 */
final class MK005ExtensionRequirements implements CheckInterface
{
    private const LISTED = 10;

    public const TYPES = ['magento2-module', 'magento2-theme', 'magento2-language', 'magento2-library', 'magento2-component'];

    public function id(): string
    {
        return 'MK005';
    }

    public static function inScope(LockPackage $package): bool
    {
        return in_array($package->type, self::TYPES, true) && !in_array($package->vendor(), ['magento', 'mage-os'], true);
    }

    /**
     * @return array<string, string> requirements on magento/* and mage-os/* packages
     */
    public static function magentoRequirements(LockPackage $package): array
    {
        return array_filter(
            $package->require,
            static fn(string $name): bool => str_starts_with($name, 'magento/') || str_starts_with($name, 'mage-os/'),
            ARRAY_FILTER_USE_KEY,
        );
    }

    public function run(Context $context): array
    {
        if ($context->mode === Context::MODE_READINESS) {
            return $context->readiness === null ? [] : (new ReadinessAnalyzer())->analyze($context, $context->readiness);
        }
        $lock = $context->state->lock;
        if ($lock === null) {
            return [];
        }
        $findings = [];
        $undeclared = [];
        foreach ($lock->packages as $package) {
            if (!self::inScope($package)) {
                continue;
            }
            $requirements = self::magentoRequirements($package);
            if ($requirements === []) {
                if (!$context->isDiff() || $context->lockDiff?->touched($package->name) === true) {
                    $undeclared[] = $package;
                }
                continue;
            }
            $finding = $this->mismatch($lock, $package, $requirements, $context);
            if ($finding !== null) {
                $findings[] = $finding;
            }
        }
        if ($undeclared !== []) {
            $findings[] = $this->noConstraint($undeclared);
        }

        return $findings;
    }

    /**
     * @param array<string, string> $requirements
     */
    private function mismatch(Lock $lock, LockPackage $package, array $requirements, Context $context): ?Finding
    {
        $failing = [];
        foreach ($requirements as $name => $constraint) {
            $locked = $lock->get($name);
            if ($locked === null || !Versions::isValidConstraint($constraint) || Versions::satisfies($locked->version, $constraint)) {
                continue;
            }
            $failing[] = ['package' => $name, 'requires' => $constraint, 'locked' => $locked->version];
        }
        if ($failing === []) {
            return null;
        }
        $list = implode('; ', array_map(static fn(array $f): string => sprintf('%s %s (locked: %s)', $f['package'], $f['requires'], $f['locked']), $failing));
        $magento = $context->state->magento->version ?? 'this Magento version';

        return new Finding(
            'MK005',
            'MK005.framework-mismatch',
            Severity::ERROR,
            sprintf('%s %s does not support Magento %s', $package->name, $package->version, $magento),
            sprintf('%s %s requires %s. Composer would refuse this combination, and the module may call Magento code that does not exist in %s.', $package->name, $package->version, $list, $magento),
            ['type' => 'package', 'name' => $package->name, 'found' => $package->version, 'expected' => array_column($failing, 'requires')],
            Finding::location('composer.lock'),
            sprintf('Install a release of %s that supports Magento %s (check the vendor\'s compatibility notes), or remove it. Then run composer update %s and commit composer.lock.', $package->name, $magento, $package->name),
            false,
            ['requirements' => $failing],
        );
    }

    /**
     * @param list<LockPackage> $packages
     */
    private function noConstraint(array $packages): Finding
    {
        $names = array_map(static fn(LockPackage $p): string => $p->name, $packages);
        $labels = array_map(static fn(LockPackage $p): string => $p->name . ' ' . $p->version, $packages);

        return new Finding(
            'MK005',
            'MK005.no-constraint',
            Severity::INFO,
            count($packages) === 1
                ? sprintf('%s does not declare which Magento versions it supports', $names[0])
                : sprintf('%d modules do not declare which Magento versions they support', count($packages)),
            sprintf(
                '%s%s %s no requirement on any magento/* package, so Composer cannot tell whether %s with your Magento version.',
                implode(', ', array_slice($labels, 0, self::LISTED)),
                count($labels) > self::LISTED ? sprintf(' and %d more (see the JSON report)', count($labels) - self::LISTED) : '',
                count($packages) === 1 ? 'has' : 'have',
                count($packages) === 1 ? 'it works' : 'they work',
            ),
            ['type' => 'package', 'name' => count($packages) === 1 ? $names[0] : 'modules', 'packages' => $names],
            Finding::location('composer.lock'),
            'Check each vendor\'s compatibility notes for your Magento version, and test these modules before you upgrade.',
            false,
            ['packages' => $labels],
        );
    }
}

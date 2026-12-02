<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Check;

use Magekwik\FitCheck\Diff\PackageChange;

/**
 * MK007: did the PR change a package that local patches target?
 */
final class MK007PatchesAtRisk implements CheckInterface
{
    public function id(): string
    {
        return 'MK007';
    }

    public function run(Context $context): array
    {
        $patches = Patches::byPackage($context->state->files);
        $lock = $context->state->lock;
        $findings = [];
        foreach ($patches as $package => $files) {
            $change = $context->lockDiff?->get($package);
            $list = implode(', ', $files);
            if ($change !== null && $change->change === PackageChange::CHANGED && $context->isDiff()) {
                $findings[] = new Finding(
                    'MK007',
                    'MK007.target-changed',
                    Severity::WARNING,
                    sprintf('%d %s %s, which changed', count($files), count($files) === 1 ? 'patch targets' : 'patches target', $package),
                    sprintf('%s moves from %s to %s, and these patches target it: %s. A patch can fail to apply on the new version, apply in the wrong place, or no longer be needed because the fix is upstream.', $package, (string) $change->from, (string) $change->to, $list),
                    ['type' => 'package', 'name' => $package, 'found' => $change->to, 'expected' => [$change->from]],
                    Finding::location('composer.json'),
                    'Re-apply and review each patch against the new version; the patch may be included upstream or may no longer apply. Remove patches the new version already contains.',
                    false,
                    ['patches' => $files],
                );
                continue;
            }
            if ($lock !== null && !$lock->has($package)) {
                $removed = $change !== null && $change->change === PackageChange::REMOVED;
                $findings[] = new Finding(
                    'MK007',
                    'MK007.target-removed',
                    Severity::WARNING,
                    sprintf('Patched package %s is not in composer.lock', $package),
                    sprintf('%s %s these patches target it: %s. They will not be applied, and if the code moved to another package the fix is lost.', $package, $removed ? 'was removed from composer.lock by this change, but' : 'is not in composer.lock, but', $list),
                    ['type' => 'package', 'name' => $package],
                    Finding::location('composer.json'),
                    'Remove the patch entries if the package is gone for good, or move the fix to the package that replaced it.',
                    false,
                    ['patches' => $files],
                );
            }
        }

        $from = $context->base?->magento->version;
        $to = $context->state->magento->version;
        if ($context->isDiff() && $from !== null && $to !== null && $from !== $to) {
            $hotfixes = Patches::hotfixes($context->state->files);
            if ($hotfixes !== []) {
                $findings[] = new Finding(
                    'MK007',
                    'MK007.hotfix-on-upgrade',
                    Severity::WARNING,
                    sprintf('%d hotfixes or quality patches need review for Magento %s', count($hotfixes), $to),
                    sprintf('Magento moves from %s to %s, and the repo applies: %s. Hotfixes written for %s may not apply to %s, and some may already be included.', $from, $to, implode(', ', $hotfixes), $from, $to),
                    ['type' => 'magento', 'name' => 'hotfixes', 'found' => $to, 'packages' => $hotfixes],
                    Finding::location(str_starts_with($hotfixes[0], 'QUALITY_PATCHES') ? '.magento.env.yaml' : 'm2-hotfixes'),
                    sprintf('Check each hotfix against %s with the Quality Patches Tool (vendor/bin/magento-patches status) and remove the ones the release already includes.', $to),
                );
            }
        }

        return $findings;
    }
}

<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Check;

use Magekwik\FitCheck\Composer\Lock;
use Magekwik\FitCheck\Support\Versions;

/**
 * MK004: does this PR move Magento, and is the repo ready for where it lands?
 * MK004.partial runs on every repo: it catches a single magento/* module moving without the metapackage.
 */
final class MK004MagentoVersionChange implements CheckInterface
{
    public function id(): string
    {
        return 'MK004';
    }

    public function run(Context $context): array
    {
        $findings = [];
        if ($context->state->lock !== null) {
            array_push($findings, ...$this->partial($context->state->lock));
        }
        if (!$context->isDiff() || $context->base === null) {
            return $findings;
        }
        $from = $context->base->magento->version;
        $to = $context->state->magento->version;
        if ($from === null || $to === null || $from === $to) {
            return $findings;
        }

        $findings[] = $this->delta($context, $from, $to);
        if (Versions::compare($to, $from) < 0) {
            $findings[] = new Finding(
                'MK004',
                'MK004.downgrade',
                Severity::WARNING,
                sprintf('Magento moves down from %s to %s', $from, $to),
                sprintf('This change moves Magento from %s down to %s. Downgrades are not supported by setup:upgrade once the database has been upgraded, and lose security fixes.', $from, $to),
                ['type' => 'magento', 'name' => 'version', 'found' => $to, 'expected' => [$from]],
                Finding::location('composer.lock'),
                'Check that the downgrade is intended. If it is not, restore the previous composer.json and composer.lock.',
            );
        }
        $fromLine = Versions::line($from);
        $toLine = Versions::line($to);
        if ($fromLine !== null && $toLine !== null && $fromLine !== $toLine) {
            $findings[] = new Finding(
                'MK004',
                'MK004.line-jump',
                Severity::INFO,
                sprintf('Release line changes from %s to %s', $fromLine, $toLine),
                sprintf('This is a minor version upgrade (%s to %s), not a patch. Expect changed core code, database schema changes and third-party module updates. Custom plugins, preferences and template overrides need review.', $fromLine, $toLine),
                ['type' => 'magento', 'name' => 'line', 'found' => $toLine, 'expected' => [$fromLine]],
                Finding::location('composer.lock'),
                'Follow Adobe\'s upgrade guide: https://experienceleague.adobe.com/en/docs/commerce-operations/upgrade-guide/overview',
            );
        }
        $latest = $toLine === null ? null : $context->matrix->latestPatchOf($toLine);
        if ($latest !== null && $latest !== $to && Versions::greaterThan($latest, $to)) {
            $findings[] = new Finding(
                'MK004',
                'MK004.not-latest-patch',
                Severity::INFO,
                sprintf('%s is not the latest %s patch', $to, $toLine),
                sprintf('This change lands on %s. The latest known patch of %s is %s, which carries later security fixes.', $to, $toLine, $latest),
                ['type' => 'magento', 'name' => 'patch', 'found' => $to, 'expected' => [$latest]],
                Finding::location('composer.lock'),
                sprintf('Consider going straight to %s, checking its requirements with magekwik-fitcheck matrix:show %s.', $latest, $latest),
            );
        }

        return $findings;
    }

    private function delta(Context $context, string $from, string $to): Finding
    {
        $old = $context->matrix->version($from);
        $new = $context->matrix->version($to);
        $cloud = $context->state->cloud;
        $rows = [];
        if ($old !== null && $new !== null) {
            $a = $old->supportedFor($cloud);
            $b = $new->supportedFor($cloud);
            foreach (array_unique(array_merge(array_keys($a), array_keys($b))) as $service) {
                $before = $a[$service] ?? null;
                $after = $b[$service] ?? null;
                if ($before !== $after) {
                    $rows[] = sprintf('%s %s to %s', Labels::service($service), self::show($before), self::show($after));
                }
            }
            $summary = $rows === [] ? 'Adobe lists the same service versions for both releases.' : 'Changed requirements: ' . implode('; ', $rows) . '.';
        } else {
            $summary = sprintf('The matrix data has no entry for %s, so the requirement changes are unknown.', $old === null ? $from : $to);
        }

        return new Finding(
            'MK004',
            'MK004.requirements-delta',
            Severity::INFO,
            sprintf('Magento moves from %s to %s', $from, $to),
            sprintf('This change moves Magento from %s to %s. %s The stack is checked against %s by MK001.', $from, $to, $summary, $to),
            ['type' => 'magento', 'name' => 'version', 'found' => $to, 'expected' => [$from]],
            Finding::location('composer.lock'),
            sprintf('Update every environment to the %s requirements before or with this change. See magekwik-fitcheck matrix:show %s.', $to, $to),
            false,
            ['changes' => $rows],
        );
    }

    /**
     * @param list<string>|null $values
     */
    private static function show(?array $values): string
    {
        if ($values === null) {
            return '(not listed)';
        }

        return $values === [] ? 'not supported' : implode(', ', $values);
    }

    /**
     * magento/* packages whose locked version differs from the exact version the metapackage requires.
     *
     * @return list<Finding>
     */
    private function partial(Lock $lock): array
    {
        $findings = [];
        foreach (MK003LockIntegrity::METAPACKAGES as $metaName) {
            $meta = $lock->get($metaName);
            if ($meta === null) {
                continue;
            }
            $vendor = $meta->vendor();
            $moved = [];
            foreach ($meta->require as $name => $constraint) {
                if (!str_starts_with($name, $vendor . '/') || preg_match('/^v?\d+(\.\d+)*(-p\d+)?$/', $constraint) !== 1) {
                    continue;
                }
                $locked = $lock->get($name);
                if ($locked === null || Versions::compare($locked->version, $constraint) === 0) {
                    continue;
                }
                $moved[] = ['name' => $name, 'locked' => $locked->version, 'expected' => $constraint];
            }
            if ($moved === []) {
                continue;
            }
            $first = $moved[0];
            $list = implode('; ', array_map(static fn(array $m): string => sprintf('%s is %s, expected %s', $m['name'], $m['locked'], $m['expected']), $moved));
            $findings[] = new Finding(
                'MK004',
                'MK004.partial',
                Severity::ERROR,
                count($moved) === 1
                    ? sprintf('%s moved without the Magento metapackage', $first['name'])
                    : sprintf('%d Magento packages moved without the metapackage', count($moved)),
                sprintf('%s %s requires exact versions of its packages, but the lock has a different version: %s. A Magento release must be upgraded as a whole; mixing module versions from different patches is not a tested combination.', $meta->name, $meta->version, $list),
                ['type' => 'package', 'name' => $meta->name, 'found' => $meta->version, 'packages' => array_column($moved, 'name')],
                Finding::location('composer.lock'),
                sprintf('Revert the single-package update, or upgrade %s itself to the release that ships those versions (composer require %s:<version> --with-all-dependencies). If a bot made this change, add a rule so it does not update magento/* packages one at a time (see MK010).', $meta->name, $meta->name),
                false,
                ['moved' => $moved],
            );
        }

        return $findings;
    }
}

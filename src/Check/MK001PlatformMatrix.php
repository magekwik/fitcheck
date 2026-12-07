<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Check;

use Magekwik\FitCheck\Detect\StackFact;
use Magekwik\FitCheck\Support\Versions;

/**
 * MK001: does every declared service version fall inside Adobe's supported list for this Magento version?
 */
final class MK001PlatformMatrix implements CheckInterface
{
    private const ERROR_SERVICES = ['php', 'mariadb', 'mysql', 'opensearch', 'elasticsearch'];

    public function id(): string
    {
        return 'MK001';
    }

    public function run(Context $context): array
    {
        $findings = [];
        foreach ($context->state->notes->unreadable as $file => $reason) {
            $findings[] = new Finding(
                'MK001',
                'MK001.unreadable',
                Severity::WARNING,
                sprintf('Could not read %s', $file),
                sprintf('%s could not be read (%s), so any versions it declares were not checked.', $file, $reason),
                ['type' => 'file', 'name' => $file],
                Finding::location($file),
                sprintf('Fix the syntax in %s so the versions in it can be checked.', $file),
            );
        }

        $runtime = $context->state->runtimeFacts();
        $hasPhp = false;
        foreach ($runtime as $fact) {
            $hasPhp = $hasPhp || $fact->service === 'php';
        }
        if (!$hasPhp) {
            $findings[] = $this->noStack($runtime);
        }

        $version = $context->magentoVersion();
        $entry = $context->matrixEntry();
        if ($version === null || $entry === null) {
            $findings[] = $this->unknownVersion($context, $version);

            return $findings;
        }

        $cloud = $context->state->cloud && $entry->cloudSupported !== null;
        $supported = $entry->supportedFor($cloud);
        $notes = $entry->notesFor($cloud);
        $table = $cloud ? 'Adobe Commerce on Cloud' : 'on-premises';
        $installable = $entry->installablePhp ?? $this->lockPhpConstraint($context);

        foreach ($runtime as $fact) {
            $listed = $supported[$fact->service] ?? null;
            if ($listed === null) {
                continue;
            }
            $finding = $this->judge($fact, $listed, $version, $installable, $table, $context->targetVersion !== null, $notes[$fact->service] ?? null);
            if ($finding !== null) {
                $findings[] = $finding;
            }
        }

        return $findings;
    }

    /**
     * @param list<string> $listed
     * @param array{adobe: list<string>, note: string}|null $override set when FitCheck's value differs from Adobe's table
     */
    private function judge(StackFact $fact, array $listed, string $version, ?string $installable, string $table, bool $readiness = false, ?array $override = null): ?Finding
    {
        $label = Labels::service($fact->service);
        $where = Labels::where($fact->sourceFile, $fact->line);
        $supportedText = $listed === [] ? ($override !== null ? 'none (' . rtrim($override['note'], '.') . ')' : 'none (Adobe lists it as not supported)') : implode(', ', $listed);
        $location = Finding::location($fact->sourceFile, $fact->line);
        $localNote = $fact->isLocal() ? ' This is a local development file, so the severity is one level lower.' : '';

        if ($fact->version === null) {
            return new Finding(
                'MK001',
                'MK001.unpinned',
                $this->adjust(Severity::WARNING, $fact),
                sprintf('%s version in %s cannot be checked', $label, $fact->sourceFile),
                sprintf('%s is set to "%s" in %s. That tag is not pinned to a version (or uses a variable that could not be resolved), so it cannot be checked against Magento %s. Supported: %s.%s', $label, $fact->raw, $where, $version, $supportedText, $localNote),
                ['type' => 'service', 'name' => $fact->service, 'found' => $fact->raw, 'expected' => $listed],
                $location,
                sprintf('Pin %s to a supported version, for example %s.', $label, $listed === [] ? 'a supported service' : $listed[0]),
            );
        }

        $result = $listed === [] ? VersionMatcher::MISMATCH : VersionMatcher::match($fact->version, $listed);
        if ($result === VersionMatcher::MATCH) {
            return null;
        }
        if ($result === VersionMatcher::IMPRECISE) {
            return new Finding(
                'MK001',
                'MK001.imprecise',
                $this->adjust(Severity::WARNING, $fact),
                sprintf('%s %s is not precise enough to check', $label, $fact->version),
                sprintf('%s %s in %s can resolve to more than one version. Magento %s supports %s (%s). The tag may move to a version outside that list.%s', $label, $fact->version, $where, $version, $supportedText, $table, $localNote),
                ['type' => 'service', 'name' => $fact->service, 'found' => $fact->version, 'expected' => $listed],
                $location,
                sprintf('Pin %s to a supported version, for example %s.', $label, $listed[0]),
            );
        }

        $severity = in_array($fact->service, self::ERROR_SERVICES, true) ? Severity::ERROR : Severity::WARNING;
        $installableNote = '';
        if ($fact->service === 'php' && $installable !== null && self::phpSatisfies($fact->version, $installable)) {
            $severity = Severity::WARNING;
            $installableNote = ' Composer will install on this PHP version, but Adobe does not list it as supported.';
        }
        if ($listed === [] && $override !== null) {
            $message = sprintf(
                '%s %s in %s is not supported by Magento %s (%s). Adobe\'s table lists %s, but FitCheck treats %s as not supported on this release: %s',
                $label,
                $fact->version,
                $where,
                $version,
                $table,
                $override['adobe'] === [] ? 'nothing' : implode(', ', $override['adobe']),
                $label,
                $override['note'],
            );
            $fix = sprintf('Move off %s, or upgrade Magento to a release that supports it.', $label);
        } elseif ($listed === []) {
            $message = sprintf('%s %s in %s: Adobe does not support %s with Magento %s (%s).', $label, $fact->version, $where, $label, $version, $table);
            $fix = sprintf('Move off %s, or upgrade Magento to a release that supports it.', $label);
        } else {
            $message = sprintf('%s %s in %s is not supported by Magento %s. Supported: %s (%s).', $label, $fact->version, $where, $version, $supportedText, $table);
            $fix = $fact->service === 'php'
                ? sprintf('Run PHP %s, or upgrade Magento to a release that supports PHP %s.', implode(' or ', $listed), $fact->version)
                : 'Pin the image to a supported version, or upgrade Magento first.';
        }
        if ($readiness) {
            $fix = $listed === []
                ? sprintf('Move off %s before upgrading to Magento %s.', $label, $version)
                : sprintf('Move %s to %s as part of the upgrade to Magento %s.', $label, implode(' or ', $listed), $version);
        }

        return new Finding(
            'MK001',
            'MK001.unsupported',
            $this->adjust($severity, $fact),
            sprintf('%s %s is not supported by Magento %s', $label, $fact->version, $version),
            $message . $installableNote . $localNote,
            ['type' => 'service', 'name' => $fact->service, 'found' => $fact->version, 'expected' => $listed],
            $location,
            $fix,
        );
    }

    private function adjust(string $severity, StackFact $fact): string
    {
        return $fact->isLocal() ? Severity::lower($severity) : $severity;
    }

    private static function phpSatisfies(string $php, string $constraint): bool
    {
        // "8.3" means any 8.3.x: it satisfies the constraint if 8.3.0 or a late 8.3 patch does.
        return Versions::satisfies($php, $constraint)
            || (substr_count($php, '.') === 1 && Versions::satisfies($php . '.99', $constraint));
    }

    private function lockPhpConstraint(Context $context): ?string
    {
        $lock = $context->state->lock;
        if ($lock === null || $context->targetVersion !== null) {
            return null;
        }
        $framework = $lock->get('magento/framework') ?? $lock->get('mage-os/framework');

        return $framework?->requiresPhp();
    }

    /**
     * @param list<StackFact> $runtime
     */
    private function noStack(array $runtime): Finding
    {
        $found = array_values(array_unique(array_map(static fn(StackFact $f): string => Labels::service($f->service), $runtime)));

        return new Finding(
            'MK001',
            'MK001.no-stack',
            Severity::WARNING,
            'No PHP runtime found in the repo',
            sprintf(
                'No PHP version was found in Dockerfiles, Compose files, CI config, hosting config or %s%s. Without it the tool cannot tell whether this store runs on a supported stack.',
                '.magekwik-fitcheck.yml',
                $found === [] ? '' : sprintf(' (found only: %s)', implode(', ', $found)),
            ),
            ['type' => 'stack', 'name' => 'php'],
            null,
            "Run init once, from the repository root on a machine with your local stack (Warden or DDEV), and commit what it writes: docker run --rm -it -u \"$(id -u):$(id -g)\" -v \"\$PWD:/app\" ghcr.io/magekwik/fitcheck:1 init. Or declare what production runs in .magekwik-fitcheck.yml yourself:\nenvironments:\n  production:\n    php: \"8.3\"\n    mariadb: \"10.11\"\n    opensearch: \"2.19\"",
        );
    }

    private function unknownVersion(Context $context, ?string $version): Finding
    {
        if ($version === null) {
            $raw = $context->state->magento->rawVersion;
            $message = $context->state->lock === null
                ? 'No composer.lock was found, so the Magento version is unknown and the stack cannot be checked against Adobe\'s list.'
                : sprintf('The Magento version could not be found in composer.lock%s, so the stack cannot be checked against Adobe\'s list.', $raw !== null ? sprintf(' (found %s)', $raw) : '');

            return new Finding(
                'MK001',
                'MK001.unknown-version',
                Severity::WARNING,
                'Magento version unknown',
                $message,
                ['type' => 'magento', 'name' => 'version', 'found' => $raw],
                $context->state->lock === null ? null : Finding::location('composer.lock'),
                'Commit composer.lock, or set magento.version in .magekwik-fitcheck.yml.',
            );
        }
        $newest = $context->matrix->newestVersion();
        $newer = $newest !== null && Versions::greaterThan($version, $newest);

        return new Finding(
            'MK001',
            'MK001.unknown-version',
            Severity::WARNING,
            sprintf('No requirements known for Magento %s', $version),
            $newer
                ? sprintf('Magento %s is newer than anything in the matrix data (%s, newest %s). The stack cannot be checked until the data knows this release.', $version, $context->matrix->generated, $newest)
                : sprintf('The matrix data (%s) has no entry for Magento %s, so the stack cannot be checked against Adobe\'s list.', $context->matrix->generated, $version),
            ['type' => 'magento', 'name' => 'version', 'found' => $version],
            Finding::location('composer.lock'),
            $newer ? 'Run magekwik-fitcheck data:update to fetch the latest matrix.' : 'Run magekwik-fitcheck data:update. If the version is still unknown, it may be a pre-release or a version Adobe does not list.',
        );
    }
}

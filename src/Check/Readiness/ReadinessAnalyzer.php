<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Check\Readiness;

use Magekwik\FitCheck\Check\Context;
use Magekwik\FitCheck\Check\Finding;
use Magekwik\FitCheck\Check\MK005ExtensionRequirements;
use Magekwik\FitCheck\Check\Severity;
use Magekwik\FitCheck\Composer\LockPackage;
use Magekwik\FitCheck\Support\Json;
use Magekwik\FitCheck\Support\Versions;

/**
 * MK005 in readiness mode: for every third-party Magento package, can it stay, does it need an
 * update, is there no compatible release, or is it unknown? Unknown is never treated as ready.
 */
final class ReadinessAnalyzer
{
    public const READY = 'ready';
    public const UPDATE = 'ready-after-update';
    public const BLOCKED = 'blocked';
    public const UNKNOWN = 'unknown';

    /**
     * @return list<Finding>
     */
    public function analyze(Context $context, ReadinessSources $sources): array
    {
        $target = $context->targetVersion ?? '';
        $lock = $context->state->lock;
        if ($lock === null) {
            return [];
        }
        if ($sources->targetRequire === null) {
            return [new Finding(
                'MK005',
                'MK005.readiness-no-target-data',
                Severity::WARNING,
                sprintf('Package requirements for Magento %s are unknown', $target),
                sprintf('The tool has no metapackage data for Magento %s (bundled data covers Magento Open Source releases; Adobe Commerce packages need Adobe credentials), and could not fetch it%s. Third-party modules were not checked.', $target, $sources->packages === null ? ' because --offline is set' : ''),
                ['type' => 'magento', 'name' => 'target', 'found' => $target],
                null,
                'Run without --offline, or upgrade magekwik-fitcheck for newer data.',
            )];
        }

        $findings = [];
        $unknown = [];
        foreach ($lock->packages as $package) {
            if (!MK005ExtensionRequirements::inScope($package)) {
                continue;
            }
            $result = $this->assess($package, $sources);
            $sources->results[] = $result;
            $to = $result['to'] ?? '';
            $why = $result['reason'] ?? '';
            if ($result['status'] === self::UPDATE) {
                $findings[] = new Finding(
                    'MK005',
                    'MK005.readiness-update',
                    Severity::WARNING,
                    sprintf('%s needs an update for Magento %s', $package->name, $target),
                    sprintf('%s %s does not allow Magento %s (%s). Release %s does.', $package->name, $package->version, $target, $why, $to),
                    ['type' => 'package', 'name' => $package->name, 'found' => $package->version, 'expected' => [$to]],
                    Finding::location('composer.lock'),
                    sprintf('Update it with the Magento upgrade: composer require %s:^%s. Read the vendor\'s changelog first.', $package->name, $to),
                );
            } elseif ($result['status'] === self::BLOCKED) {
                $findings[] = new Finding(
                    'MK005',
                    'MK005.readiness-blocked',
                    Severity::ERROR,
                    sprintf('%s has no release for Magento %s', $package->name, $target),
                    sprintf('%s %s does not allow Magento %s (%s), and no published release does.', $package->name, $package->version, $target, $why),
                    ['type' => 'package', 'name' => $package->name, 'found' => $package->version],
                    Finding::location('composer.lock'),
                    'Ask the vendor for a compatible release, replace the module, or remove it before the upgrade.',
                );
            } elseif ($result['status'] === self::UNKNOWN) {
                $unknown[] = $package->name . ' (' . $why . ')';
            }
        }
        if ($unknown !== []) {
            $findings[] = new Finding(
                'MK005',
                'MK005.readiness-unknown',
                Severity::WARNING,
                sprintf('%d %s could not be checked for Magento %s', count($unknown), count($unknown) === 1 ? 'module' : 'modules', $target),
                sprintf('Compatibility is unknown for: %s. Unknown is not the same as ready.', implode('; ', $unknown)),
                ['type' => 'package', 'name' => 'unknown', 'packages' => $unknown],
                Finding::location('composer.lock'),
                'Check these with each vendor, or install the upgrade on a branch and run composer update to see what Composer says.',
            );
        }

        return $findings;
    }

    /**
     * @return array<string, string> name, installed, status, and to and reason when they apply
     */
    private function assess(LockPackage $package, ReadinessSources $sources): array
    {
        $base = ['name' => $package->name, 'installed' => $package->version];
        $own = $this->compatibility($package->require, $sources->targetRequire ?? []);
        if ($own === true) {
            return $base + ['status' => self::READY];
        }
        if (!is_string($own)) {
            return $base + ['status' => self::UNKNOWN, 'reason' => 'no magento/* requirements'];
        }
        $reason = $own;
        if ($sources->packages === null) {
            return $base + ['status' => self::UNKNOWN, 'reason' => 'offline, cannot look for newer releases'];
        }
        $releases = $sources->packages->releases($package->name);
        if ($releases === null) {
            return $base + ['status' => self::UNKNOWN, 'reason' => 'not found on Packagist (private repository?) or Packagist could not be reached'];
        }
        $candidates = [];
        foreach ($releases as $release) {
            $version = Json::string($release['version'] ?? null);
            if ($version === null || preg_match('/^v?\d+(\.\d+)*(-p\d+)?$/', $version) !== 1) {
                continue;
            }
            $candidates[$version] = Json::stringMap($release['require'] ?? null);
        }
        uksort($candidates, [Versions::class, 'compareDesc']);
        foreach ($candidates as $version => $require) {
            $lowered = array_change_key_case($require, CASE_LOWER);
            if ($this->compatibility($lowered, $sources->targetRequire ?? []) === true) {
                return $base + ['status' => self::UPDATE, 'to' => ltrim($version, 'v'), 'reason' => $reason];
            }
        }

        return $base + ['status' => self::BLOCKED, 'reason' => $reason];
    }

    /**
     * true when every magento/* requirement fits the target, a reason string when one does not,
     * null when the package declares none (or none can be judged).
     *
     * @return true|string|null
     * @param array<string, string> $require
     * @param array<string, string> $target
     */
    private function compatibility(array $require, array $target): bool|string|null
    {
        $judged = 0;
        foreach ($require as $name => $constraint) {
            if (!str_starts_with($name, 'magento/') && !str_starts_with($name, 'mage-os/')) {
                continue;
            }
            $targetValue = $target[$name] ?? null;
            if ($targetValue === null || !Versions::isValidConstraint($constraint)) {
                continue;
            }
            $judged++;
            $fits = Versions::normalize($targetValue) !== null
                ? Versions::satisfies($targetValue, $constraint)
                : self::intersects($constraint, $targetValue);
            if (!$fits) {
                return sprintf('needs %s %s, Magento ships %s', $name, $constraint, $targetValue);
            }
        }

        return $judged === 0 ? null : true;
    }

    private static function intersects(string $a, string $b): bool
    {
        try {
            return Versions::parser()->parseConstraints($a)->matches(Versions::parser()->parseConstraints($b));
        } catch (\UnexpectedValueException) {
            return true;
        }
    }
}

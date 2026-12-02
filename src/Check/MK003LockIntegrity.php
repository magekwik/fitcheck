<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Check;

use Magekwik\FitCheck\Composer\ContentHash;
use Magekwik\FitCheck\Composer\Lock;
use Magekwik\FitCheck\Composer\LockPackage;
use Magekwik\FitCheck\Support\Versions;

/**
 * MK003: do composer.json and composer.lock agree, and is the lock self-consistent?
 *
 * Unsatisfied links that MK004.partial (metapackage to magento/*) or MK005.framework-mismatch
 * (third-party module to magento/*) report with a Magento-specific message are left to them.
 */
final class MK003LockIntegrity implements CheckInterface
{
    public const METAPACKAGES = ['magento/product-community-edition', 'magento/product-enterprise-edition', 'mage-os/product-community-edition'];

    public function id(): string
    {
        return 'MK003';
    }

    public function run(Context $context): array
    {
        $state = $context->state;
        if ($state->composerJson === null) {
            return [];
        }
        if (!$state->lockPresent || $state->lock === null) {
            return $state->lockPresent ? [] : [$this->noLock()];
        }
        $lock = $state->lock;
        $findings = [];

        $hash = $lock->contentHash;
        if ($hash !== null && !in_array($hash, ContentHash::candidates($state->composerJson->raw), true)) {
            $findings[] = new Finding(
                'MK003',
                'MK003.stale-hash',
                Severity::ERROR,
                'composer.lock is out of date with composer.json',
                'The content-hash in composer.lock does not match composer.json, so composer.json was changed without updating the lock. Composer will warn "The lock file is not up to date" and install the old locked versions, not what composer.json asks for.',
                ['type' => 'file', 'name' => 'composer.lock', 'found' => $hash],
                Finding::location('composer.lock'),
                'Run the composer require, remove or update command that matches the composer.json change (or composer update --lock if only metadata changed), then commit composer.lock.',
            );
        }

        foreach ($lock->packages as $package) {
            foreach ($package->require as $target => $constraint) {
                if (Lock::isPlatformPackage($target) || $this->reportedElsewhere($package, $target)) {
                    continue;
                }
                $finding = $this->unsatisfied($lock, $package, $target, $constraint);
                if ($finding !== null) {
                    $findings[] = $finding;
                }
            }
        }

        $root = $state->composerJson;
        $rootProvides = array_merge(
            array_keys(\Magekwik\FitCheck\Support\Json::stringMap($root->data['replace'] ?? null)),
            array_keys(\Magekwik\FitCheck\Support\Json::stringMap($root->data['provide'] ?? null)),
        );
        foreach (array_merge($root->require(), $root->requireDev()) as $name => $constraint) {
            if (Lock::isPlatformPackage($name) || $lock->has($name) || in_array($name, $rootProvides, true) || $this->providers($lock, $name) !== []) {
                continue;
            }
            $findings[] = new Finding(
                'MK003',
                'MK003.missing',
                Severity::ERROR,
                sprintf('%s is required but not in composer.lock', $name),
                sprintf('composer.json requires %s (%s), but composer.lock has no entry for it and no locked package replaces or provides it. composer install will not install it.', $name, $constraint),
                ['type' => 'package', 'name' => $name, 'expected' => [$constraint]],
                Finding::location('composer.lock'),
                sprintf('Run composer update %s and commit composer.lock.', $name),
            );
        }

        return $findings;
    }

    private function noLock(): Finding
    {
        return new Finding(
            'MK003',
            'MK003.no-lock',
            Severity::WARNING,
            'No composer.lock in the repo',
            'composer.json is present but composer.lock is not. Without the lock, every install can pick different versions, and the Magento version cannot be read.',
            ['type' => 'file', 'name' => 'composer.lock'],
            Finding::location('composer.json'),
            'Run composer update once, commit composer.lock, and install with composer install from then on.',
        );
    }

    private function reportedElsewhere(LockPackage $requirer, string $target): bool
    {
        $targetVendor = explode('/', $target)[0];
        if (!in_array($targetVendor, ['magento', 'mage-os'], true)) {
            return false;
        }
        if (in_array($requirer->name, self::METAPACKAGES, true)) {
            return true;
        }

        return MK005ExtensionRequirements::inScope($requirer);
    }

    private function unsatisfied(Lock $lock, LockPackage $requirer, string $target, string $constraint): ?Finding
    {
        if (str_contains($constraint, 'dev-') || !Versions::isValidConstraint($constraint)) {
            return null;
        }
        $locked = $lock->get($target);
        if ($locked !== null) {
            if (str_starts_with($locked->version, 'dev-') || str_ends_with($locked->version, '-dev')) {
                return null;
            }
            if (Versions::satisfies($locked->version, $constraint)) {
                return null;
            }
            $found = $locked->version;
        } else {
            $providers = $this->providers($lock, $target);
            if ($providers === []) {
                return null;
            }
            foreach ($providers as $provided) {
                if (self::intersects($constraint, $provided)) {
                    return null;
                }
            }
            $found = implode(', ', $providers) . ' (provided)';
        }

        return new Finding(
            'MK003',
            'MK003.unsatisfied',
            Severity::ERROR,
            sprintf('%s %s does not satisfy %s', $target, $found, $requirer->name),
            sprintf('%s %s requires %s %s, but composer.lock has %s %s. Composer would never resolve this, so the lock was probably edited by hand or merged badly.', $requirer->name, $requirer->version, $target, $constraint, $target, $found),
            ['type' => 'package', 'name' => $target, 'found' => $found, 'expected' => [$constraint], 'required_by' => $requirer->name],
            Finding::location('composer.lock'),
            sprintf('Run composer update %s %s and commit the regenerated composer.lock. Do not edit composer.lock by hand.', $requirer->name, $target),
        );
    }

    /**
     * Constraints under which locked packages replace or provide $name.
     *
     * @return list<string>
     */
    private function providers(Lock $lock, string $name): array
    {
        $out = [];
        foreach ($lock->packages as $package) {
            foreach ([$package->replace, $package->provide] as $links) {
                if (isset($links[$name])) {
                    $out[] = $links[$name] === 'self.version' ? $package->version : $links[$name];
                }
            }
        }

        return $out;
    }

    private static function intersects(string $required, string $provided): bool
    {
        try {
            $parser = Versions::parser();

            return $parser->parseConstraints($required)->matches($parser->parseConstraints($provided));
        } catch (\UnexpectedValueException) {
            return true;
        }
    }
}

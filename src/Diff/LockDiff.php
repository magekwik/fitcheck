<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Diff;

use Magekwik\FitCheck\Composer\Lock;

final class LockDiff
{
    /**
     * @param array<string, PackageChange> $changes name => change
     */
    public function __construct(public readonly array $changes) {}

    public static function compare(?Lock $base, ?Lock $head): self
    {
        $basePackages = $base === null ? [] : $base->packages;
        $headPackages = $head === null ? [] : $head->packages;
        $changes = [];
        foreach ($headPackages as $name => $package) {
            $old = $basePackages[$name] ?? null;
            if ($old === null) {
                $changes[$name] = new PackageChange($name, $package->type, PackageChange::ADDED, null, $package->version);
            } elseif ($old->version !== $package->version) {
                $changes[$name] = new PackageChange($name, $package->type, PackageChange::CHANGED, $old->version, $package->version);
            }
        }
        foreach ($basePackages as $name => $package) {
            if (!isset($headPackages[$name])) {
                $changes[$name] = new PackageChange($name, $package->type, PackageChange::REMOVED, $package->version, null);
            }
        }
        ksort($changes);

        return new self($changes);
    }

    public function get(string $name): ?PackageChange
    {
        return $this->changes[$name] ?? null;
    }

    /** Added or changed (not removed) in the PR. */
    public function touched(string $name): bool
    {
        $change = $this->changes[$name] ?? null;

        return $change !== null && $change->change !== PackageChange::REMOVED;
    }
}

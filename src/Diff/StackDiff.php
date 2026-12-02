<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Diff;

use Magekwik\FitCheck\Detect\StackFact;

/**
 * Pairs head facts with base facts by service, file and environment.
 */
final class StackDiff
{
    /**
     * @param list<StackChange> $changes
     */
    public function __construct(public readonly array $changes) {}

    /**
     * @param list<StackFact> $base
     * @param list<StackFact> $head
     */
    public static function compare(array $base, array $head): self
    {
        $byKey = [];
        foreach ($base as $fact) {
            $byKey[$fact->key()][] = $fact;
        }
        $changes = [];
        foreach ($head as $fact) {
            $candidates = $byKey[$fact->key()] ?? [];
            $matchIndex = null;
            foreach ($candidates as $i => $old) {
                if ($old->raw === $fact->raw) {
                    $matchIndex = $i;
                    break;
                }
            }
            if ($matchIndex !== null) {
                unset($byKey[$fact->key()][$matchIndex]);
                continue;
            }
            $old = array_shift($candidates);
            if ($old !== null) {
                $byKey[$fact->key()] = $candidates;
                $changes[] = new StackChange(PackageChange::CHANGED, $fact, $old->version ?? $old->raw);
                continue;
            }
            $changes[] = new StackChange(PackageChange::ADDED, $fact, null);
        }
        foreach ($byKey as $remaining) {
            foreach ($remaining as $old) {
                $changes[] = new StackChange(PackageChange::REMOVED, null, $old->version ?? $old->raw, $old);
            }
        }

        return new self($changes);
    }

    public function changeFor(StackFact $fact): ?StackChange
    {
        foreach ($this->changes as $change) {
            if ($change->fact === $fact) {
                return $change;
            }
        }

        return null;
    }
}

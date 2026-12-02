<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Support;

use Composer\Semver\Comparator;
use Composer\Semver\Semver;
use Composer\Semver\VersionParser;

/**
 * All version comparison goes through composer/semver (CONTRIBUTING.md rule 4).
 */
final class Versions
{
    private static ?VersionParser $parser = null;

    public static function parser(): VersionParser
    {
        return self::$parser ??= new VersionParser();
    }

    public static function normalize(string $version): ?string
    {
        try {
            return self::parser()->normalize(ltrim(trim($version), 'vV'));
        } catch (\UnexpectedValueException) {
            return null;
        }
    }

    /** Ascending order; unparseable versions sort first. */
    public static function compare(string $a, string $b): int
    {
        $na = self::normalize($a);
        $nb = self::normalize($b);
        if ($na === null || $nb === null) {
            return ($na === null ? 0 : 1) <=> ($nb === null ? 0 : 1);
        }
        if (Comparator::equalTo($na, $nb)) {
            return 0;
        }

        return Comparator::greaterThan($na, $nb) ? 1 : -1;
    }

    public static function compareDesc(string $a, string $b): int
    {
        return self::compare($b, $a);
    }

    public static function greaterThan(string $a, string $b): bool
    {
        return self::compare($a, $b) > 0;
    }

    /** False when the version or the constraint cannot be parsed. */
    public static function satisfies(string $version, string $constraint): bool
    {
        if (self::normalize($version) === null) {
            return false;
        }
        try {
            return Semver::satisfies(ltrim(trim($version), 'vV'), $constraint);
        } catch (\UnexpectedValueException) {
            return false;
        }
    }

    public static function isValidConstraint(string $constraint): bool
    {
        try {
            self::parser()->parseConstraints($constraint);

            return true;
        } catch (\UnexpectedValueException) {
            return false;
        }
    }

    /** "2.4.8-p5" => "2.4.8"; null when it is not an x.y.z version. */
    public static function line(string $version): ?string
    {
        return preg_match('/^(\d+\.\d+\.\d+)/', $version, $m) === 1 ? $m[1] : null;
    }
}

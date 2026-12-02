<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Check;

use Magekwik\FitCheck\Support\Versions;

/**
 * Matches a declared service version against the values Adobe lists (docs/03-checks.md, MK001):
 * listed "10.11" matches 10.11 and 10.11.6; listed "3" matches 3.1.0; listed "2.2.26+" means >=2.2.26
 * within the same major. A declared version less precise than a listed one ("2" against "2.12") is
 * IMPRECISE: the tag floats, so it cannot be verified.
 */
final class VersionMatcher
{
    public const MATCH = 'match';
    public const IMPRECISE = 'imprecise';
    public const MISMATCH = 'mismatch';

    /**
     * @param list<string> $listed
     */
    public static function match(string $declared, array $listed): string
    {
        $result = self::MISMATCH;
        foreach ($listed as $entry) {
            $one = self::matchOne($declared, $entry);
            if ($one === self::MATCH) {
                return self::MATCH;
            }
            if ($one === self::IMPRECISE) {
                $result = self::IMPRECISE;
            }
        }

        return $result;
    }

    public static function matchOne(string $declared, string $listed): string
    {
        $plus = str_ends_with($listed, '+');
        $base = rtrim($listed, '+');
        if ($plus) {
            $major = explode('.', $base)[0];
            $constraint = sprintf('>=%s <%d', $base, (int) $major + 1);
        } else {
            $constraint = $base . '.*';
        }
        if (Versions::satisfies($declared, $constraint)) {
            return self::MATCH;
        }
        if (substr_count($declared, '.') < substr_count($base, '.') && str_starts_with($base . '.', $declared . '.')) {
            return self::IMPRECISE;
        }

        return self::MISMATCH;
    }
}

<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Support;

/**
 * Today's date in UTC. FITCHECK_TODAY (YYYY-MM-DD) pins it for tests; it is not a user setting.
 */
final class Clock
{
    public static function today(): \DateTimeImmutable
    {
        $pinned = getenv('FITCHECK_TODAY');
        if (is_string($pinned) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $pinned) === 1) {
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $pinned, new \DateTimeZone('UTC'));
            if ($date !== false) {
                return $date;
            }
        }

        return new \DateTimeImmutable('today', new \DateTimeZone('UTC'));
    }

    public static function date(string $ymd): ?\DateTimeImmutable
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $ymd, new \DateTimeZone('UTC'));

        return $date === false ? null : $date;
    }
}

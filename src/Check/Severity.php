<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Check;

final class Severity
{
    public const ERROR = 'error';
    public const WARNING = 'warning';
    public const INFO = 'info';

    private const RANK = [self::ERROR => 0, self::WARNING => 1, self::INFO => 2];

    /** One level lower: error to warning, warning to info. */
    public static function lower(string $severity): string
    {
        return match ($severity) {
            self::ERROR => self::WARNING,
            default => self::INFO,
        };
    }

    public static function rank(string $severity): int
    {
        return self::RANK[$severity] ?? 3;
    }

    public static function label(string $severity): string
    {
        return ucfirst($severity);
    }
}

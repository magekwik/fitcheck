<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Verdict;

final class Verdict
{
    public const SAFE = 'safe';
    public const REVIEW = 'review';
    public const BLOCKED = 'blocked';

    public const FAIL_ON_BLOCKED = 'blocked';
    public const FAIL_ON_REVIEW = 'review';
    public const FAIL_ON_NEVER = 'never';

    public static function label(string $verdict): string
    {
        return ucfirst($verdict);
    }
}

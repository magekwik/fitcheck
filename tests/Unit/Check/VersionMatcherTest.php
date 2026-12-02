<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Tests\Unit\Check;

use Magekwik\FitCheck\Check\VersionMatcher;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class VersionMatcherTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function cases(): iterable
    {
        yield 'exact minor' => ['10.11', '10.11', VersionMatcher::MATCH];
        yield 'patch under minor' => ['10.11.6', '10.11', VersionMatcher::MATCH];
        yield 'other minor' => ['10.6', '10.11', VersionMatcher::MISMATCH];
        yield 'no prefix confusion' => ['10.1', '10.11', VersionMatcher::MISMATCH];
        yield 'major listed' => ['3.1.0', '3', VersionMatcher::MATCH];
        yield 'major listed, other major' => ['2.19.1', '3', VersionMatcher::MISMATCH];
        yield 'plus same major' => ['2.9.4', '2.9.3+', VersionMatcher::MATCH];
        yield 'plus newer minor' => ['2.10.0', '2.9.3+', VersionMatcher::MATCH];
        yield 'plus older' => ['2.9.2', '2.9.3+', VersionMatcher::MISMATCH];
        yield 'plus next major' => ['3.0.0', '2.2.26+', VersionMatcher::MISMATCH];
        yield 'floating tag' => ['2', '2.12', VersionMatcher::IMPRECISE];
        yield 'floating tag against plus' => ['2', '2.9.3+', VersionMatcher::IMPRECISE];
        yield 'floating major matches major' => ['8', '8', VersionMatcher::MATCH];
        yield 'valkey 8.0 against 8' => ['8.0', '8', VersionMatcher::MATCH];
        yield 'php 8.10 is not 8.1' => ['8.10', '8.1', VersionMatcher::MISMATCH];
    }

    #[DataProvider('cases')]
    public function testMatchOne(string $declared, string $listed, string $expected): void
    {
        self::assertSame($expected, VersionMatcher::matchOne($declared, $listed));
    }

    public function testAnyListedEntryMatches(): void
    {
        self::assertSame(VersionMatcher::MATCH, VersionMatcher::match('11.8.2', ['10.11', '11.8']));
        self::assertSame(VersionMatcher::MISMATCH, VersionMatcher::match('11.6', ['10.11', '11.8']));
    }
}

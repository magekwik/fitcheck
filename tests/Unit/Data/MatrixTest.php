<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Tests\Unit\Data;

use Magekwik\FitCheck\Data\Matrix;
use Magekwik\FitCheck\Support\Clock;
use PHPUnit\Framework\TestCase;

final class MatrixTest extends TestCase
{
    private function matrix(string $generated): Matrix
    {
        return Matrix::fromArray([
            'generated' => $generated,
            'lines' => ['2.4.7' => ['ga' => '2024-04-09', 'standard_support_ends' => '2027-05-31', 'extended_support_ends' => null]],
            'versions' => [
                '2.4.7-p9' => ['line' => '2.4.7', 'supported' => ['php' => ['8.3', '8.2']], 'installable' => ['php' => null], 'verified' => false],
                '2.4.7-p10' => ['line' => '2.4.7', 'supported' => ['php' => ['8.3', '8.2']], 'cloud' => ['supported' => ['php' => ['8.3']]], 'installable' => ['php' => '~8.2.0||~8.3.0'], 'verified' => true],
                '2.4.7' => ['line' => '2.4.7', 'supported' => [], 'installable' => ['php' => null], 'verified' => false],
            ],
            'distributions' => ['mage-os' => ['1.0.5' => '2.4.7-p3']],
        ], 'bundled');
    }

    public function testVersionsAreOrderedNewestFirstWithSemver(): void
    {
        self::assertSame(['2.4.7-p10', '2.4.7-p9', '2.4.7'], array_keys($this->matrix('2026-12-01')->versions()));
        self::assertSame('2.4.7-p10', $this->matrix('2026-12-01')->latestPatchOf('2.4.7'));
    }

    public function testCloudValuesAreSeparate(): void
    {
        $v = $this->matrix('2026-12-01')->version('2.4.7-p10');
        self::assertNotNull($v);
        self::assertSame(['8.3'], $v->supportedFor(true)['php']);
        self::assertSame(['8.3', '8.2'], $v->supportedFor(false)['php']);
        self::assertSame('~8.2.0||~8.3.0', $v->installablePhp);
    }

    public function testStaleAfter120Days(): void
    {
        $today = Clock::date('2026-12-02');
        self::assertFalse($this->matrix('2026-08-04')->isStale($today), '120 days old is still fresh');
        self::assertTrue($this->matrix('2026-08-03')->isStale($today), '121 days old is stale');
        self::assertTrue($this->matrix('not a date')->isStale($today), 'unknown age counts as stale');
    }

    public function testMageOsMapping(): void
    {
        self::assertSame('2.4.7-p3', $this->matrix('2026-12-01')->mageOsUpstream('1.0.5'));
        self::assertNull($this->matrix('2026-12-01')->mageOsUpstream('9.0.0'));
    }
}

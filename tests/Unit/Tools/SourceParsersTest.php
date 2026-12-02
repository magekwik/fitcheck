<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Tests\Unit\Tools;

use Magekwik\FitCheck\Tools\LifecycleParser;
use Magekwik\FitCheck\Tools\MageOsMapping;
use Magekwik\FitCheck\Tools\PhpEolParser;
use Magekwik\FitCheck\Tools\SyncException;
use PHPUnit\Framework\TestCase;

final class SourceParsersTest extends TestCase
{
    private const SOURCES = __DIR__ . '/../../fixtures/sources/';

    public function testLifecycleDates(): void
    {
        $lines = (new LifecycleParser())->parse((string) file_get_contents(self::SOURCES . 'end-of-support-dates.md'));
        self::assertSame(['2.4.9', '2.4.8', '2.4.7', '2.4.6', '2.4.5', '2.4.4'], array_keys($lines));
        self::assertSame([
            'ga' => '2023-03-14',
            'standard_support_ends' => '2026-08-11',
            'extended_support_ends' => '2027-08-31',
            'security_only_ends' => '2028-05-31',
        ], $lines['2.4.6']);
        self::assertNull($lines['2.4.9']['extended_support_ends'], 'TBD stays unknown');
        self::assertNull($lines['2.4.7']['security_only_ends'], 'N/A stays unknown');
    }

    public function testLifecycleRejectsUnreadableDates(): void
    {
        $this->expectException(SyncException::class);
        LifecycleParser::date('Q3 2027');
    }

    public function testMageOsMappingUsesMagentoVersionExtra(): void
    {
        $map = (new MageOsMapping())->parse((string) file_get_contents(self::SOURCES . 'mage-os-product-community-edition.json'));
        self::assertSame('2.4.8-p4', $map['2.2.0']);
        self::assertSame('2.4.8-p5', $map['2.3.0']);
        self::assertSame('2.4.9', $map['3.4.0']);
        self::assertSame('2.4.6-p2', $map['1.0.0']);
    }

    public function testPhpEolDates(): void
    {
        $php = (new PhpEolParser())->parse((string) file_get_contents(self::SOURCES . 'php-states.json'));
        self::assertSame('2025-12-31', $php['8.1']['security_support_ends']);
        self::assertSame('2026-12-31', $php['8.2']['security_support_ends']);
        self::assertSame('2029-12-31', $php['8.5']['security_support_ends']);
    }
}

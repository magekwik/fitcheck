<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Tests\Unit\Tools;

use Magekwik\FitCheck\Tools\ParsedRequirements;
use Magekwik\FitCheck\Tools\RequirementsParser;
use Magekwik\FitCheck\Tools\SyncException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RequirementsParserTest extends TestCase
{
    private const SOURCES = __DIR__ . '/../../fixtures/sources/';

    private static ?ParsedRequirements $parsed = null;

    private static function parsed(): ParsedRequirements
    {
        return self::$parsed ??= (new RequirementsParser())->parse(
            (string) file_get_contents(self::SOURCES . 'system-requirements.md'),
            static fn(string $include): string => (string) file_get_contents(self::SOURCES . basename($include)),
        );
    }

    public function testParsesEveryReleaseInBothTabs(): void
    {
        $parsed = self::parsed();
        self::assertCount(71, $parsed->onPremises);
        self::assertCount(71, $parsed->cloud);
        self::assertSame(['2.4.10-alpha' => 'pre-release'], $parsed->skipped);
        self::assertArrayHasKey('2.4.4', $parsed->onPremises);
        self::assertArrayHasKey('2.4.9', $parsed->onPremises);
    }

    public function testLatestPatchMatchesAdobesTable(): void
    {
        self::assertSame([
            'activemq-artemis' => ['2'],
            'composer' => ['2.10'],
            'elasticsearch' => ['8'],
            'mariadb' => ['11.4', '11.8'],
            'mysql' => ['8.4'],
            'nginx' => ['1.30'],
            'opensearch' => ['3'],
            'php' => ['8.4', '8.3'],
            'rabbitmq' => ['4.3'],
            'valkey' => ['8.1'],
            'varnish' => ['8'],
        ], self::parsed()->onPremises['2.4.8-p5']);
    }

    public function testNotSupportedBecomesAnEmptyList(): void
    {
        $v = self::parsed()->onPremises['2.4.7-p10'];
        self::assertSame([], $v['mysql']);
        self::assertSame([], $v['redis']);
    }

    public function testDoubleDashIsLeftOut(): void
    {
        self::assertArrayNotHasKey('valkey', self::parsed()->onPremises['2.4.6']);
    }

    public function testSlashSeparatedValuesAreSplit(): void
    {
        self::assertSame(['7.17', '8'], self::parsed()->onPremises['2.4.7-p9']['elasticsearch']);
    }

    public function testCloudTableIsKeptSeparately(): void
    {
        self::assertSame(['12.3', '11.8'], self::parsed()->cloud['2.4.9']['mariadb']);
        self::assertSame(['12.3'], self::parsed()->onPremises['2.4.9']['mariadb']);
    }

    public function testEndOfSupportNotesAreRead(): void
    {
        $eol = self::parsed()->serviceEol;
        self::assertSame(['service' => 'mysql', 'version' => '8.0', 'ends' => '2026-04-30', 'lines' => ['2.4.7', '2.4.6', '2.4.5', '2.4.4']], $eol['mysql@8.0']);
        self::assertSame('2026-01-15', $eol['elasticsearch@7.17']['ends']);
        self::assertSame(['2.4.6', '2.4.5', '2.4.4'], $eol['elasticsearch@7.17']['lines']);
    }

    /**
     * @return iterable<string, array{string, list<string>|null}>
     */
    public static function cells(): iterable
    {
        yield 'single' => ['10.11', ['10.11']];
        yield 'list' => ['8.4, 8.3', ['8.4', '8.3']];
        yield 'no space' => ['7.17,8.17', ['7.17', '8.17']];
        yield 'slash' => ['7.17/8', ['7.17', '8']];
        yield 'plus' => ['2.2.26+', ['2.2.26+']];
        yield 'recommended' => ['12.3 (recommended), 11.8', ['12.3', '11.8']];
        yield 'latest' => ['2.54.0 (latest)', ['2.54.0']];
        yield 'not supported' => ['Not supported', []];
        yield 'not listed' => ['--', null];
    }

    /**
     * @param list<string>|null $expected
     */
    #[DataProvider('cells')]
    public function testParsesCells(string $cell, ?array $expected): void
    {
        self::assertSame($expected, RequirementsParser::parseCell($cell));
    }

    public function testRejectsCellsItCannotRead(): void
    {
        $this->expectException(SyncException::class);
        RequirementsParser::parseCell('3.13 or latest available', 'MariaDB', '2.4.9');
    }

    public function testRejectsUnknownRows(): void
    {
        $md = "## System requirements for x\n\n>[!BEGINTABS]\n\n>[!TAB Commerce on-premises]\n\n"
            . '<table><thead><tr><th>Software dependencies</th><th>2.4.9</th></tr></thead>'
            . "<tbody><tr><td>[!DNL Memcached]</td><td>1.6</td></tr></tbody></table>\n\n>[!ENDTABS]\n";
        $this->expectException(SyncException::class);
        $this->expectExceptionMessage('Unknown row "Memcached"');
        (new RequirementsParser())->parse($md, static fn(): string => '');
    }

    public function testRejectsTablesOutsideATab(): void
    {
        $md = "## System requirements for x\n\n"
            . '<table><thead><tr><th>Software dependencies</th><th>2.4.9</th></tr></thead>'
            . "<tbody><tr><td>[!DNL PHP]</td><td>8.5</td></tr></tbody></table>\n";
        $this->expectException(SyncException::class);
        (new RequirementsParser())->parse($md, static fn(): string => '');
    }

    public function testRejectsAPageWithNoRequirementsSections(): void
    {
        $this->expectException(SyncException::class);
        (new RequirementsParser())->parse("# Something else\n", static fn(): string => '');
    }
}

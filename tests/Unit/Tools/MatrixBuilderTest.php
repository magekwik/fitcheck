<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Tests\Unit\Tools;

use Magekwik\FitCheck\Tools\MatrixBuilder;
use Magekwik\FitCheck\Tools\ParsedRequirements;
use Magekwik\FitCheck\Tools\RequirementsParser;
use PHPUnit\Framework\TestCase;

final class MatrixBuilderTest extends TestCase
{
    private function parsed(array $onPremises): ParsedRequirements
    {
        $p = new ParsedRequirements();
        foreach ($onPremises as $version => $services) {
            $p->add('on-premises', $version, $services);
        }

        return $p;
    }

    public function testKeepsVerifiedFlagWhenValuesDoNotChange(): void
    {
        $existing = ['versions' => ['2.4.8-p5' => ['line' => '2.4.8', 'supported' => ['php' => ['8.4']], 'installable' => ['php' => null], 'verified' => true]]];
        $m = (new MatrixBuilder())->build($existing, $this->parsed(['2.4.8-p5' => ['php' => ['8.4']]]), [], [], [], '2026-12-02', []);
        self::assertTrue($m['versions']['2.4.8-p5']['verified']);
    }

    public function testResetsVerifiedFlagWhenValuesChange(): void
    {
        $existing = ['versions' => ['2.4.8-p5' => ['line' => '2.4.8', 'supported' => ['php' => ['8.4']], 'installable' => ['php' => null], 'verified' => true]]];
        $builder = new MatrixBuilder();
        $m = $builder->build($existing, $this->parsed(['2.4.8-p5' => ['php' => ['8.4', '8.3']]]), [], [], [], '2026-12-02', []);
        self::assertFalse($m['versions']['2.4.8-p5']['verified']);
        self::assertSame(['2.4.8-p5 on-premises php: 8.4 -> 8.4, 8.3'], $builder->changes);
    }

    public function testNeverDropsAVersion(): void
    {
        $existing = ['versions' => ['2.4.3' => ['line' => '2.4.3', 'supported' => ['php' => ['7.4']], 'installable' => ['php' => null], 'verified' => false]]];
        $m = (new MatrixBuilder())->build($existing, $this->parsed(['2.4.8' => ['php' => ['8.4']]]), [], [], [], '2026-12-02', []);
        self::assertSame(['2.4.8', '2.4.3'], array_keys($m['versions']));
    }

    public function testBundledMatrixMatchesTheSourceFixture(): void
    {
        $sources = __DIR__ . '/../../fixtures/sources/';
        $parsed = (new RequirementsParser())->parse(
            (string) file_get_contents($sources . 'system-requirements.md'),
            static fn(string $include): string => (string) file_get_contents($sources . basename($include)),
        );
        $bundled = json_decode((string) file_get_contents(__DIR__ . '/../../../data/matrix.json'), true);
        self::assertIsArray($bundled);
        foreach ($parsed->onPremises as $version => $supported) {
            self::assertSame($supported, $bundled['versions'][$version]['supported'], $version);
            self::assertSame($parsed->cloud[$version] ?? null, $bundled['versions'][$version]['cloud']['supported'] ?? null, $version);
        }
    }
}

<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Tests\Unit\Tools;

use Magekwik\FitCheck\Tools\MatrixBuilder;
use Magekwik\FitCheck\Tools\ParsedRequirements;
use Magekwik\FitCheck\Tools\RequirementsParser;
use Magekwik\FitCheck\Tools\SyncException;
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

    private const OVERRIDE = [
        'version' => '2.4.7-p9',
        'table' => 'on-premises',
        'service' => 'elasticsearch',
        'adobe' => ['7.17', '8'],
        'values' => [],
        'reason' => 'Owner review.',
        'decided' => '2026-12-07',
    ];

    public function testOverrideReplacesAdobesValue(): void
    {
        $builder = new MatrixBuilder();
        $m = $builder->build(null, $this->parsed(['2.4.7-p9' => ['elasticsearch' => ['7.17', '8'], 'php' => ['8.3']]]), [], [], [], '2026-12-07', [], [self::OVERRIDE]);
        self::assertSame([], $m['versions']['2.4.7-p9']['supported']['elasticsearch']);
        self::assertSame(['8.3'], $m['versions']['2.4.7-p9']['supported']['php']);
        self::assertSame(['2.4.7-p9 on-premises elasticsearch: 7.17, 8 -> (not supported)'], $builder->applied);
        self::assertSame(['added 2.4.7-p9'], $builder->changes);
    }

    public function testOverrideKeepsVerifiedFlagOnTheNextSync(): void
    {
        $existing = ['versions' => ['2.4.7-p9' => ['line' => '2.4.7', 'supported' => ['elasticsearch' => []], 'installable' => ['php' => null], 'verified' => true, 'notes' => ['elasticsearch' => ['adobe' => ['7.17', '8'], 'note' => 'Owner review.']]]]];
        $m = (new MatrixBuilder())->build($existing, $this->parsed(['2.4.7-p9' => ['elasticsearch' => ['7.17', '8']]]), [], [], [], '2026-12-07', [], [self::OVERRIDE]);
        self::assertTrue($m['versions']['2.4.7-p9']['verified']);
    }

    public function testWarnsWhenAdobeChangesAnOverriddenValue(): void
    {
        $builder = new MatrixBuilder();
        $m = $builder->build(null, $this->parsed(['2.4.7-p9' => ['elasticsearch' => ['8']]]), [], [], [], '2026-12-07', [], [self::OVERRIDE]);
        self::assertSame([], $m['versions']['2.4.7-p9']['supported']['elasticsearch']);
        self::assertContains('REVIEW override 2.4.7-p9 on-premises elasticsearch: Adobe now says 8, the override was written against 7.17, 8', $builder->changes);
    }

    public function testRejectsAnOverrideForAVersionAdobeDoesNotList(): void
    {
        $this->expectException(SyncException::class);
        (new MatrixBuilder())->build(null, $this->parsed(['2.4.8' => ['php' => ['8.4']]]), [], [], [], '2026-12-07', [], [self::OVERRIDE]);
    }

    public function testRejectsAnOverrideWithoutAReason(): void
    {
        $this->expectException(SyncException::class);
        MatrixBuilder::overrides((string) json_encode(['overrides' => [array_merge(self::OVERRIDE, ['reason' => ''])]]));
    }

    public function testBundledMatrixMatchesTheSourceFixture(): void
    {
        $sources = __DIR__ . '/../../fixtures/sources/';
        $parsed = (new RequirementsParser())->parse(
            (string) file_get_contents($sources . 'system-requirements.md'),
            static fn(string $include): string => (string) file_get_contents($sources . basename($include)),
        );
        $overrides = MatrixBuilder::overrides((string) file_get_contents(__DIR__ . '/../../../data/matrix.overrides.json'));
        foreach ($overrides as $o) {
            if (isset($parsed->onPremises[$o['version']]) && $o['table'] === 'on-premises') {
                $parsed->onPremises[$o['version']][$o['service']] = $o['values'];
            } elseif (isset($parsed->cloud[$o['version']]) && $o['table'] === 'cloud') {
                $parsed->cloud[$o['version']][$o['service']] = $o['values'];
            }
        }
        $bundled = json_decode((string) file_get_contents(__DIR__ . '/../../../data/matrix.json'), true);
        self::assertIsArray($bundled);
        foreach ($parsed->onPremises as $version => $supported) {
            self::assertSame($supported, $bundled['versions'][$version]['supported'], $version);
            self::assertSame($parsed->cloud[$version] ?? null, $bundled['versions'][$version]['cloud']['supported'] ?? null, $version);
        }
    }
}

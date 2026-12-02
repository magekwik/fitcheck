<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Tests\Unit\Check;

use Magekwik\FitCheck\Check\MK007PatchesAtRisk;
use Magekwik\FitCheck\Check\Patches;
use Magekwik\FitCheck\Tests\ArraySource;
use Magekwik\FitCheck\Tests\CheckTestCase;

final class MK007PatchesAtRiskTest extends CheckTestCase
{
    private const JSON = ['extra' => ['patches' => ['magento/module-quote' => ['Fix totals' => 'patches/quote.patch']]]];

    public function testFindsEveryPatchFormat(): void
    {
        $files = new ArraySource([
            'composer.json' => (string) json_encode(['extra' => [
                'patches' => [
                    'magento/module-quote' => ['Fix totals' => 'patches/quote.patch'],
                    'acme/lib' => [['description' => 'v2 style', 'url' => 'patches/acme.patch']],
                    'acme/vaimo' => ['With source' => ['source' => 'patches/vaimo.patch', 'sha1' => 'x']],
                ],
                'patches-file' => ['patches/more.json'],
                'patches-search' => 'patches/search',
            ]]),
            'patches/more.json' => '{"patches": {"magento/module-catalog": {"Fix grid": "patches/catalog.patch"}}}',
            'patches/search/fix.patch' => "@package magento/module-checkout\n--- a/x\n+++ b/x\n",
        ]);
        self::assertSame([
            'acme/lib' => ['patches/acme.patch'],
            'acme/vaimo' => ['patches/vaimo.patch'],
            'magento/module-catalog' => ['patches/catalog.patch'],
            'magento/module-checkout' => ['patches/search/fix.patch'],
            'magento/module-quote' => ['patches/quote.patch'],
        ], Patches::byPackage($files));
    }

    public function testUnchangedTargetPasses(): void
    {
        $state = self::state('2.4.7-p3', [['name' => 'magento/module-quote', 'version' => '101.2.7-p1']], [], [], self::JSON);
        self::assertSame([], self::rules(new MK007PatchesAtRisk(), self::context($state, $state)));
    }

    public function testChangedTarget(): void
    {
        $base = self::state('2.4.7-p3', [['name' => 'magento/module-quote', 'version' => '101.2.7-p1']], [], [], self::JSON);
        $head = self::state('2.4.7-p3', [['name' => 'magento/module-quote', 'version' => '101.2.7-p4']], [], [], self::JSON);
        $finding = self::findings(new MK007PatchesAtRisk(), self::context($head, $base), 'MK007.target-changed')[0];
        self::assertSame('1 patch targets magento/module-quote, which changed', $finding->title);
    }

    public function testRemovedTarget(): void
    {
        $base = self::state('2.4.7-p3', [['name' => 'magento/module-quote', 'version' => '101.2.7-p1']], [], [], self::JSON);
        $head = self::state('2.4.7-p3', [], [], [], self::JSON);
        self::assertSame(['MK007.target-removed'], self::rules(new MK007PatchesAtRisk(), self::context($head, $base)));
    }

    public function testHotfixesOnUpgrade(): void
    {
        $files = ['m2-hotfixes/MDVA-1234.patch' => 'diff', '.magento.env.yaml' => "stage:\n  build:\n    QUALITY_PATCHES:\n      - MDVA-30106\n"];
        $base = self::state('2.4.7-p3', [], [], $files);
        $head = self::state('2.4.8-p3', [], [], $files);
        $finding = self::findings(new MK007PatchesAtRisk(), self::context($head, $base), 'MK007.hotfix-on-upgrade')[0];
        self::assertSame(['m2-hotfixes/MDVA-1234.patch', 'QUALITY_PATCHES: MDVA-30106'], $finding->subject['packages']);
        self::assertSame([], self::rules(new MK007PatchesAtRisk(), self::context($base, $base)), 'no upgrade, no finding');
    }
}

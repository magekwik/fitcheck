<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Tests\Unit\Check;

use Magekwik\FitCheck\Check\MK004MagentoVersionChange;
use Magekwik\FitCheck\Tests\CheckTestCase;

final class MK004MagentoVersionChangeTest extends CheckTestCase
{
    /**
     * @return list<array<string, mixed>>
     */
    private static function lock(string $version, string $catalog, string $catalogRequired): array
    {
        return [
            ['name' => 'magento/product-community-edition', 'version' => $version, 'type' => 'metapackage', 'require' => ['magento/module-catalog' => $catalogRequired, 'magento/magento-composer-installer' => '>=0.4.0']],
            ['name' => 'magento/module-catalog', 'version' => $catalog, 'type' => 'magento2-module'],
        ];
    }

    public function testNoChangeNoFindings(): void
    {
        $state = self::state('2.4.7-p3', self::lock('2.4.7-p3', '104.0.7-p2', '104.0.7-p2'));
        self::assertSame([], self::rules(new MK004MagentoVersionChange(), self::context($state, $state)));
    }

    public function testSingleModuleBumpIsPartial(): void
    {
        $base = self::state('2.4.7-p3', self::lock('2.4.7-p3', '104.0.7-p2', '104.0.7-p2'));
        $head = self::state('2.4.7-p3', self::lock('2.4.7-p3', '104.0.7-p4', '104.0.7-p2'));
        $findings = self::findings(new MK004MagentoVersionChange(), self::context($head, $base), 'MK004.partial');
        self::assertCount(1, $findings);
        self::assertSame('magento/module-catalog moved without the Magento metapackage', $findings[0]->title);
        self::assertSame(['MK004.partial'], self::rules(new MK004MagentoVersionChange(), self::context($head)), 'partial also runs in scan');
    }

    public function testUpgradeAcrossLines(): void
    {
        $base = self::state('2.4.7-p3', self::lock('2.4.7-p3', '104.0.7-p2', '104.0.7-p2'));
        $head = self::state('2.4.8-p3', self::lock('2.4.8-p3', '104.0.8-p3', '104.0.8-p3'));
        self::assertSame(['MK004.requirements-delta', 'MK004.line-jump', 'MK004.not-latest-patch'], self::rules(new MK004MagentoVersionChange(), self::context($head, $base)));
        $delta = self::findings(new MK004MagentoVersionChange(), self::context($head, $base), 'MK004.requirements-delta')[0];
        self::assertStringContainsString('PHP 8.3, 8.2 to 8.4, 8.3', $delta->message);
    }

    public function testDowngrade(): void
    {
        $base = self::state('2.4.7-p10', self::lock('2.4.7-p10', '104.0.7-p10', '104.0.7-p10'));
        $head = self::state('2.4.7-p9', self::lock('2.4.7-p9', '104.0.7-p9', '104.0.7-p9'));
        self::assertContains('MK004.downgrade', self::rules(new MK004MagentoVersionChange(), self::context($head, $base)));
    }
}

<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Tests\Unit\Check;

use Magekwik\FitCheck\Check\MK005ExtensionRequirements;
use Magekwik\FitCheck\Tests\CheckTestCase;

final class MK005ExtensionRequirementsTest extends CheckTestCase
{
    private const FRAMEWORK = ['name' => 'magento/framework', 'version' => '103.0.7-p3', 'type' => 'magento2-library'];

    public function testSupportingModulePasses(): void
    {
        $state = self::state('2.4.7-p3', [self::FRAMEWORK, ['name' => 'smile/elasticsuite', 'version' => '2.11.22', 'type' => 'magento2-module', 'require' => ['magento/framework' => '>=103.0.6']]]);
        self::assertSame([], self::rules(new MK005ExtensionRequirements(), self::context($state)));
    }

    public function testFrameworkMismatchIsIntroducedWhenTheModuleIsAdded(): void
    {
        $base = self::state('2.4.7-p3', [self::FRAMEWORK]);
        $head = self::state('2.4.7-p3', [self::FRAMEWORK, ['name' => 'smile/elasticsuite', 'version' => '2.10.37', 'type' => 'magento2-module', 'require' => ['magento/framework' => '>=103.0.0 <103.0.6']]]);
        $findings = self::findings(new MK005ExtensionRequirements(), self::context($head, $base), 'MK005.framework-mismatch');
        self::assertCount(1, $findings);
        self::assertSame('smile/elasticsuite 2.10.37 does not support Magento 2.4.7-p3', $findings[0]->title);
        self::assertStringContainsString('magento/framework >=103.0.0 <103.0.6 (locked: 103.0.7-p3)', $findings[0]->message);
    }

    public function testNoConstraintOnlyForTouchedPackagesInCheckMode(): void
    {
        $untouched = ['name' => 'acme/module-a', 'version' => '1.0.0', 'type' => 'magento2-module'];
        $added = ['name' => 'acme/module-b', 'version' => '1.0.0', 'type' => 'magento2-module', 'require' => ['php' => '>=8.1']];
        $base = self::state('2.4.7-p3', [self::FRAMEWORK, $untouched]);
        $head = self::state('2.4.7-p3', [self::FRAMEWORK, $untouched, $added]);
        $findings = self::findings(new MK005ExtensionRequirements(), self::context($head, $base), 'MK005.no-constraint');
        self::assertSame(['acme/module-b'], $findings[0]->subject['packages']);
        $scan = self::findings(new MK005ExtensionRequirements(), self::context($head), 'MK005.no-constraint');
        self::assertSame(['acme/module-a', 'acme/module-b'], $scan[0]->subject['packages']);
    }

    public function testLongListsAreShortenedInTheMessage(): void
    {
        $packages = [self::FRAMEWORK];
        for ($i = 1; $i <= 12; $i++) {
            $packages[] = ['name' => "acme/module-$i", 'version' => '1.0.0', 'type' => 'magento2-module'];
        }
        $finding = self::findings(new MK005ExtensionRequirements(), self::context(self::state('2.4.7-p3', $packages)), 'MK005.no-constraint')[0];
        self::assertStringContainsString('and 2 more (see the JSON report)', $finding->message);
        self::assertCount(12, $finding->subject['packages']);
    }

    public function testMagentoAndLibrariesAreOutOfScope(): void
    {
        $state = self::state('2.4.7-p3', [
            self::FRAMEWORK,
            ['name' => 'magento/module-catalog', 'version' => '104.0.7-p2', 'type' => 'magento2-module'],
            ['name' => 'guzzlehttp/guzzle', 'version' => '7.9.0', 'type' => 'library'],
        ]);
        self::assertSame([], self::rules(new MK005ExtensionRequirements(), self::context($state)));
    }
}

<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Tests\Unit\Check;

use Magekwik\FitCheck\Check\MK010BotConfig;
use Magekwik\FitCheck\Tests\CheckTestCase;

final class MK010BotConfigTest extends CheckTestCase
{
    public function testNoBotNoFindings(): void
    {
        self::assertSame([], self::rules(new MK010BotConfig(), self::context(self::state('2.4.7-p3'))));
    }

    public function testDependabotWithoutMagentoRules(): void
    {
        $files = ['.github/dependabot.yml' => "version: 2\nupdates:\n  - package-ecosystem: composer\n    directory: /\n  - package-ecosystem: docker\n    directory: /\n", 'Dockerfile' => 'FROM php:8.3'];
        $rules = self::rules(new MK010BotConfig(), self::context(self::state('2.4.7-p3', [], [], $files)));
        self::assertSame(['MK010.dependabot-no-magento-rules', 'MK010.docker-unbounded'], $rules);
        foreach ((new MK010BotConfig())->run(self::context(self::state('2.4.7-p3', [], [], $files))) as $finding) {
            self::assertSame('info', $finding->severity, 'MK010 never changes a verdict');
        }
    }

    public function testDependabotWithRulesPasses(): void
    {
        $files = ['.github/dependabot.yml' => "version: 2\nupdates:\n  - package-ecosystem: composer\n    directory: /\n    ignore:\n      - dependency-name: \"magento/*\"\n"];
        self::assertSame([], self::rules(new MK010BotConfig(), self::context(self::state('2.4.7-p3', [], [], $files))));
        $mageOs = self::state('2.4.9', [], [], $files, edition: 'mage-os');
        self::assertSame(['MK010.dependabot-no-magento-rules'], self::rules(new MK010BotConfig(), self::context($mageOs)), 'Mage-OS stores also need mage-os/*');
    }

    public function testRenovateJson5WithAndWithoutRules(): void
    {
        $bare = ['renovate.json5' => "{\n  // comments are fine\n  extends: ['config:recommended'],\n}\n", 'docker-compose.yml' => "services: {}\n"];
        self::assertSame(['MK010.renovate-no-magento-rules', 'MK010.docker-unbounded'], self::rules(new MK010BotConfig(), self::context(self::state('2.4.7-p3', [], [], $bare))));
        $ruled = ['.github/renovate.json' => '{"packageRules": [{"matchPackageNames": ["magento/**"], "enabled": false}, {"matchDatasources": ["docker"], "matchPackageNames": ["mariadb"], "allowedVersions": "10.6"}]}', 'Dockerfile' => 'FROM php:8.3'];
        self::assertSame([], self::rules(new MK010BotConfig(), self::context(self::state('2.4.7-p3', [], [], $ruled))));
    }

    public function testMagentoPresetCountsAsRules(): void
    {
        $files = ['renovate.json' => '{"extends": ["github>magekwik/renovate-config-magento"]}'];
        self::assertSame([], self::rules(new MK010BotConfig(), self::context(self::state('2.4.7-p3', [], [], $files))));
    }
}

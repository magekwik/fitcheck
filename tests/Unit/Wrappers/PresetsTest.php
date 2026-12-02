<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Tests\Unit\Wrappers;

use Magekwik\FitCheck\Check\MK010BotConfig;
use Magekwik\FitCheck\Tests\CheckTestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * The Renovate preset and the Dependabot snippet, and MK010 pointing at them.
 * Both files were validated against renovate-schema.json and SchemaStore's dependabot-2.0.json on
 * 2026-12-02; these offline tests keep the parts MK010 relies on.
 */
final class PresetsTest extends CheckTestCase
{
    private const ROOT = __DIR__ . '/../../..';

    public function testRenovatePresetIsWhereMk010SaysAndSilencesItself(): void
    {
        $path = self::ROOT . '/' . str_replace('github>magekwik/fitcheck//', '', MK010BotConfig::RENOVATE_PRESET) . '.json';
        $preset = json_decode((string) file_get_contents($path), true);
        self::assertIsArray($preset);
        $names = array_merge(...array_map(static fn(array $r): array => $r['matchPackageNames'], $preset['packageRules']));
        self::assertContains('magento/**', $names);
        self::assertContains('mage-os/**', $names);
        self::assertContains('mariadb', $names);

        $files = ['renovate.json' => (string) json_encode(['extends' => ['config:recommended', MK010BotConfig::RENOVATE_PRESET]]), 'docker-compose.yml' => "services: {}\n"];
        self::assertSame([], self::rules(new MK010BotConfig(), self::context(self::state('2.4.7-p3', [], [], $files))));
    }

    public function testDependabotSnippetSilencesMk010(): void
    {
        $snippet = (string) file_get_contents(self::ROOT . '/presets/dependabot/magento.yml');
        self::assertIsArray(Yaml::parse($snippet));
        $files = ['.github/dependabot.yml' => $snippet, 'Dockerfile' => 'FROM php:8.3'];
        self::assertSame([], self::rules(new MK010BotConfig(), self::context(self::state('2.4.9', [], [], $files, edition: 'mage-os'))));
        self::assertStringEndsWith('presets/dependabot/magento.yml', MK010BotConfig::DEPENDABOT_SNIPPET);
    }

    public function testFixTextsPointAtThePresets(): void
    {
        $renovate = ['renovate.json' => '{"extends": ["config:recommended"]}', 'Dockerfile' => 'FROM php:8.3'];
        foreach ((new MK010BotConfig())->run(self::context(self::state('2.4.7-p3', [], [], $renovate))) as $finding) {
            self::assertStringContainsString(MK010BotConfig::RENOVATE_PRESET, $finding->fix);
        }
        $dependabot = ['.github/dependabot.yml' => "version: 2\nupdates:\n  - package-ecosystem: composer\n    directory: /\n"];
        foreach ((new MK010BotConfig())->run(self::context(self::state('2.4.7-p3', [], [], $dependabot))) as $finding) {
            self::assertStringContainsString(MK010BotConfig::DEPENDABOT_SNIPPET, $finding->fix);
        }
    }
}

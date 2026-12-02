<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Tests\Unit\Wrappers;

use Magekwik\FitCheck\Check\MK010BotConfig;
use Magekwik\FitCheck\Tests\CheckTestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * The Renovate preset and the Dependabot snippet, and MK010 pointing at them.
 * The preset's rules live in github.com/magekwik/renovate-config-magento, whose CI validates them;
 * the Dependabot snippet was validated against SchemaStore's dependabot-2.0.json on 2026-12-02.
 */
final class PresetsTest extends CheckTestCase
{
    private const ROOT = __DIR__ . '/../../..';

    public function testRenovatePresetSilencesMk010(): void
    {
        self::assertSame('github>magekwik/renovate-config-magento', MK010BotConfig::RENOVATE_PRESET);
        $files = ['renovate.json' => (string) json_encode(['extends' => ['config:recommended', MK010BotConfig::RENOVATE_PRESET]]), 'docker-compose.yml' => "services: {}\n"];
        self::assertSame([], self::rules(new MK010BotConfig(), self::context(self::state('2.4.7-p3', [], [], $files))));
    }

    /** The old in-repo path keeps working for configs written against 1.0.x: it only extends the preset. */
    public function testOldPresetPathExtendsThePreset(): void
    {
        $old = json_decode((string) file_get_contents(self::ROOT . '/presets/renovate/magento.json'), true);
        self::assertIsArray($old);
        self::assertSame([MK010BotConfig::RENOVATE_PRESET], $old['extends']);
        self::assertArrayNotHasKey('packageRules', $old);
        $files = ['renovate.json' => '{"extends": ["github>magekwik/fitcheck//presets/renovate/magento"]}', 'Dockerfile' => 'FROM php:8.3'];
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

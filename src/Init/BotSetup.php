<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Init;

use Magekwik\FitCheck\Check\MK010BotConfig;

/**
 * Points the store's update bot at the Magento rules, when it has one. Never adds a bot.
 * Renovate: adds the MageKwik preset to `extends` in a plain JSON config. JSON5, JSONC and the
 * `renovate` key of package.json can hold comments a rewrite would lose, so those get the line to add.
 * Dependabot has no presets and its YAML holds comments, so it gets the link to the rules to copy.
 */
final class BotSetup
{
    public function __construct(private readonly string $root, private readonly bool $write = true) {}

    /** @return list<Step> */
    public function apply(): array
    {
        return array_values(array_filter([$this->renovate(), $this->dependabot()]));
    }

    public function renovate(): ?Step
    {
        $line = sprintf('"extends": ["%s"]', MK010BotConfig::RENOVATE_PRESET);
        foreach (MK010BotConfig::RENOVATE_FILES as $path) {
            $file = $this->root . '/' . $path;
            if (!is_file($file)) {
                continue;
            }
            $content = (string) file_get_contents($file);
            if (preg_match('/"extends"\s*:\s*\[[^\]]*magento/i', $content) === 1) {
                return new Step(Step::PRESENT, $path, 'already extends a Magento preset');
            }
            $plain = in_array($path, ['renovate.json', '.github/renovate.json', '.gitlab/renovate.json', '.renovaterc', '.renovaterc.json'], true);
            $config = $plain ? json_decode($content, false) : null;
            if (!$config instanceof \stdClass) {
                return new Step(Step::MANUAL, $path, 'add the MageKwik preset to extends', $line);
            }
            $extends = $config->extends ?? [];
            if (!is_array($extends)) {
                return new Step(Step::MANUAL, $path, 'add the MageKwik preset to extends', $line);
            }
            $extends[] = MK010BotConfig::RENOVATE_PRESET;
            $config->extends = $extends;
            if ($this->write) {
                file_put_contents($file, self::encode($config, self::indent($content)));
            }

            return new Step(Step::UPDATED, $path, 'now extends the MageKwik Magento preset');
        }
        $package = $this->root . '/package.json';
        if (is_file($package) && str_contains((string) file_get_contents($package), '"renovate"')) {
            return new Step(Step::MANUAL, 'package.json', 'add the MageKwik preset to extends under "renovate"', $line);
        }

        return null;
    }

    public function dependabot(): ?Step
    {
        foreach (['.github/dependabot.yml', '.github/dependabot.yaml'] as $path) {
            $file = $this->root . '/' . $path;
            if (!is_file($file)) {
                continue;
            }
            if (str_contains((string) file_get_contents($file), 'magento/')) {
                return new Step(Step::PRESENT, $path, 'already has Magento ignore rules');
            }

            return new Step(Step::MANUAL, $path, 'copy the Magento ignore rules into it', MK010BotConfig::DEPENDABOT_SNIPPET);
        }

        return null;
    }

    private static function indent(string $content): string
    {
        return preg_match('/^\{\R([ \t]+)"/', $content, $m) === 1 ? $m[1] : '  ';
    }

    private static function encode(\stdClass $config, string $indent): string
    {
        $json = (string) json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $json = (string) preg_replace_callback('/^((?:    )+)/m', static fn(array $m): string => str_repeat($indent, intdiv(strlen($m[1]), 4)), $json);

        return $json . "\n";
    }
}

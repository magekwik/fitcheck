<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Composer;

/**
 * Port of Composer\Package\Locker::getContentHash().
 * Source: https://github.com/composer/composer/blob/main/src/Composer/Package/Locker.php
 *
 * md5 of json_encode (flags 0) of the relevant root keys, ksorted, plus config.platform
 * (and config.policy from newer Composer releases). Composer 2.2 to 2.9 hash the same way.
 */
final class ContentHash
{
    private const RELEVANT_KEYS = [
        'name' => true,
        'version' => true,
        'require' => true,
        'require-dev' => true,
        'conflict' => true,
        'replace' => true,
        'provide' => true,
        'minimum-stability' => true,
        'prefer-stable' => true,
        'repositories' => true,
        'extra' => true,
    ];

    /**
     * Every hash a supported Composer release could have written for this composer.json.
     *
     * @return list<string> empty when composer.json is not valid JSON
     */
    public static function candidates(string $composerJson): array
    {
        $content = json_decode($composerJson, true);
        if (!is_array($content)) {
            return [];
        }
        $relevant = array_intersect_key($content, self::RELEVANT_KEYS);
        $config = is_array($content['config'] ?? null) ? $content['config'] : [];
        $relevantConfig = [];
        if (isset($config['platform'])) {
            $relevantConfig['platform'] = $config['platform'];
            $relevant['config'] = $relevantConfig;
        }
        $hashes = [self::hash($relevant)];
        if (isset($config['policy'])) {
            $relevantConfig['policy'] = $config['policy'];
            $relevant['config'] = $relevantConfig;
            array_unshift($hashes, self::hash($relevant));
        }

        return array_values(array_unique($hashes));
    }

    /** The hash the current Composer release writes. */
    public static function compute(string $composerJson): ?string
    {
        return self::candidates($composerJson)[0] ?? null;
    }

    /**
     * @param array<mixed> $relevant
     */
    private static function hash(array $relevant): string
    {
        ksort($relevant);

        return md5((string) json_encode($relevant, 0));
    }
}

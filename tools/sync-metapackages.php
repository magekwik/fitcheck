#!/usr/bin/env php
<?php

declare(strict_types=1);

/*
 * Writes data/metapackages/<version>.json for every Magento Open Source release in data/matrix.json:
 * the require map of magento/product-community-edition and the PHP constraint of magento/framework,
 * read from https://mirror.mage-os.org (no Composer credentials needed). Also writes index.json,
 * the magento/framework version to Magento version map used when a lock has no metapackage.
 *
 * Run it before tools/sync-matrix.php, which copies framework_php into installable.php.
 *
 * Usage: php tools/sync-metapackages.php [--source-dir=DIR] [--save-sources=DIR]
 */

use Magekwik\FitCheck\Composer\MetadataMinifier;
use Magekwik\FitCheck\Support\Json;

require __DIR__ . '/../vendor/autoload.php';

const MIRROR = 'https://mirror.mage-os.org/p2/';

$options = getopt('', ['source-dir:', 'save-sources:']);
$sourceDir = is_string($options['source-dir'] ?? null) ? rtrim($options['source-dir'], '/') : null;
$saveDir = is_string($options['save-sources'] ?? null) ? rtrim($options['save-sources'], '/') : null;

$fetch = static function (string $package) use ($sourceDir, $saveDir): array {
    $file = str_replace('/', '__', $package) . '.json';
    if ($sourceDir !== null) {
        $json = @file_get_contents($sourceDir . '/' . $file);
    } else {
        $json = @file_get_contents(MIRROR . $package . '.json', false, stream_context_create(['http' => ['timeout' => 60, 'user_agent' => 'magekwik-fitcheck-sync']]));
        if ($json !== false && $saveDir !== null) {
            @mkdir($saveDir, 0o777, true);
            file_put_contents($saveDir . '/' . $file, $json);
        }
    }
    if ($json === false) {
        fwrite(STDERR, "Cannot read metadata for $package\n");
        exit(1);
    }
    $data = Json::decodeObject($json) ?? [];
    $releases = Json::list(Json::at($data, 'packages', $package));
    if (isset($data['minified'])) {
        $releases = MetadataMinifier::expand($releases);
    }
    $out = [];
    foreach ($releases as $release) {
        $version = Json::string(Json::at($release, 'version'));
        if ($version !== null) {
            $out[$version] = Json::map($release);
        }
    }

    return $out;
};

$root = dirname(__DIR__);
$matrix = Json::decodeObject((string) file_get_contents($root . '/data/matrix.json')) ?? [];
$known = array_keys(Json::map($matrix['versions'] ?? null));

$metapackages = $fetch('magento/product-community-edition');
$frameworks = $fetch('magento/framework');

$dir = $root . '/data/metapackages';
@mkdir($dir, 0o777, true);
$frameworkMap = [];
$written = 0;
$missing = [];
foreach ($known as $version) {
    $meta = $metapackages[$version] ?? null;
    if ($meta === null) {
        $missing[] = $version;
        continue;
    }
    $require = Json::stringMap($meta['require'] ?? null);
    ksort($require);
    $framework = $require['magento/framework'] ?? null;
    $frameworkPhp = $framework === null ? null : Json::string(Json::at($frameworks[$framework] ?? null, 'require', 'php'));
    file_put_contents($dir . '/' . $version . '.json', json_encode([
        'version' => $version,
        'source' => MIRROR . 'magento/product-community-edition.json',
        'framework' => $framework,
        'framework_php' => $frameworkPhp,
        'require' => $require,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
    $written++;
    if ($framework !== null) {
        $frameworkMap[$framework][] = $version;
    }
}
$index = [];
foreach ($frameworkMap as $framework => $versions) {
    if (count($versions) === 1) {
        $index[$framework] = $versions[0];
    }
}
ksort($index);
file_put_contents($dir . '/index.json', json_encode(['framework' => $index], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");

echo sprintf("Wrote %d metapackage files. Not on the mirror (Adobe Commerce only patches): %s\n", $written, $missing === [] ? 'none' : implode(', ', $missing));

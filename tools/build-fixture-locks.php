#!/usr/bin/env php
<?php

declare(strict_types=1);

/*
 * Builds composer.json and trimmed composer.lock files for the fixture stores in
 * tests/fixtures/stores/ from real package metadata:
 *   magento/*  https://mirror.mage-os.org/p2/<name>.json
 *   mage-os/*  https://repo.mage-os.org/p2/<name>.json
 *   others     https://repo.packagist.org/p2/<name>.json
 *
 * Infra files and expected.json are written by hand; this tool only touches composer.json and composer.lock.
 *
 * Usage: php tools/build-fixture-locks.php --cache=DIR [fixture-name ...]
 */

use Magekwik\FitCheck\Composer\ContentHash;
use Magekwik\FitCheck\Composer\MetadataMinifier;
use Magekwik\FitCheck\Support\Json;
use Magekwik\FitCheck\Support\Versions;

require __DIR__ . '/../vendor/autoload.php';

$options = getopt('', ['cache:'], $rest);
$cacheDir = is_string($options['cache'] ?? null) ? $options['cache'] : sys_get_temp_dir() . '/fitcheck-fixture-meta';
$only = array_slice($argv, $rest);
$root = dirname(__DIR__) . '/tests/fixtures/stores';

/** @var array<string, array<string, array<string, mixed>>> $metaCache */
$metaCache = [];

/**
 * @return array<string, array<string, mixed>> version => package metadata
 */
function releases(string $name, string $cacheDir, array &$metaCache): array
{
    if (isset($metaCache[$name])) {
        return $metaCache[$name];
    }
    $base = str_starts_with($name, 'magento/') ? 'https://mirror.mage-os.org/p2/'
        : (str_starts_with($name, 'mage-os/') ? 'https://repo.mage-os.org/p2/' : 'https://repo.packagist.org/p2/');
    $file = $cacheDir . '/' . str_replace('/', '__', $name) . '.json';
    if (!is_file($file)) {
        if (!is_dir($cacheDir)) {
            mkdir($cacheDir, 0o777, true);
        }
        $json = @file_get_contents($base . $name . '.json');
        if ($json === false) {
            throw new RuntimeException("Cannot download metadata for $name");
        }
        file_put_contents($file, $json);
    }
    $data = Json::decodeObject((string) file_get_contents($file)) ?? [];
    $list = Json::list(Json::at($data, 'packages', $name));
    if (isset($data['minified'])) {
        $list = MetadataMinifier::expand($list);
    }
    $out = [];
    foreach ($list as $release) {
        $release = Json::map($release);
        $version = Json::string($release['version'] ?? null);
        if ($version !== null) {
            $out[$version] = $release;
        }
    }

    return $metaCache[$name] = $out;
}

/**
 * Keeps the fields the tool reads, in Composer's lock order.
 *
 * @param array<string, mixed> $release
 * @return array<string, mixed>
 */
function lockEntry(array $release): array
{
    $entry = [];
    foreach (['name', 'version', 'require', 'conflict', 'replace', 'provide', 'type', 'extra', 'abandoned'] as $key) {
        if (isset($release[$key]) && $release[$key] !== [] && $release[$key] !== '__unset') {
            $entry[$key] = $release[$key];
        }
    }
    if (isset($entry['require']) && is_array($entry['require'])) {
        ksort($entry['require']);
    }

    return $entry;
}

/**
 * Highest stable release satisfying every constraint and the runtime PHP.
 *
 * @param list<string> $constraints
 */
function pick(string $name, array $constraints, string $php, string $cacheDir, array &$metaCache): array
{
    $candidates = releases($name, $cacheDir, $metaCache);
    uksort($candidates, [Versions::class, 'compareDesc']);
    foreach ($candidates as $version => $release) {
        if (preg_match('/^v?\d+(\.\d+)*$/', $version) !== 1) {
            continue;
        }
        foreach ($constraints as $constraint) {
            if (!Versions::satisfies($version, $constraint)) {
                continue 2;
            }
        }
        $phpConstraint = Json::string(Json::at($release, 'require', 'php'));
        if ($phpConstraint !== null && !Versions::satisfies($php, $phpConstraint)) {
            continue;
        }

        return lockEntry($release);
    }
    throw new RuntimeException(sprintf('No release of %s satisfies %s on PHP %s', $name, implode(' and ', $constraints), $php));
}

/**
 * @param array<string, mixed> $spec
 * @return array{json: array<string, mixed>, lock: array<string, mixed>}
 */
function build(array $spec, string $cacheDir, array &$metaCache): array
{
    $edition = $spec['edition'] ?? 'os';
    $version = $spec['version'];
    $php = $spec['php'] ?? '8.3.0';
    $packages = [];
    $rootRequire = [];

    $vendor = $edition === 'mageos' ? 'mage-os' : 'magento';
    $metaName = $vendor . '/product-community-edition';
    $metaReleases = releases($metaName, $cacheDir, $metaCache);
    $osVersion = $edition === 'commerce' ? $spec['community_version'] : $version;
    if (!isset($metaReleases[$osVersion])) {
        throw new RuntimeException("Unknown $metaName $osVersion");
    }
    $meta = lockEntry($metaReleases[$osVersion]);
    $packages[$metaName] = $meta;
    $metaRequire = Json::stringMap($meta['require'] ?? []);

    foreach (['framework', 'magento2-base', 'module-catalog', 'module-quote', 'module-store', 'module-checkout'] as $short) {
        $name = $vendor . '/' . $short;
        $required = $metaRequire[$name] ?? null;
        if ($required === null) {
            continue;
        }
        $release = releases($name, $cacheDir, $metaCache)[$required] ?? null;
        if ($release === null) {
            continue; // not every pre-release is on the mirror; the lock simply holds fewer modules
        }
        $packages[$name] = lockEntry($release);
    }

    if ($edition === 'commerce') {
        // Commerce-only packages need Adobe's repo.magento.com credentials. These two entries are
        // shaped like the real metapackages, with their requirements cut to what the fixture holds.
        $packages['magento/product-enterprise-edition'] = [
            'name' => 'magento/product-enterprise-edition',
            'version' => $version,
            'require' => ['magento/product-community-edition' => $osVersion, 'php' => $metaRequire['php'] ?? '*'],
            'type' => 'metapackage',
        ];
        $packages['magento/magento-cloud-metapackage'] = [
            'name' => 'magento/magento-cloud-metapackage',
            'version' => $version,
            'require' => ['magento/product-enterprise-edition' => '>=' . $version . ' <' . $spec['next_version']],
            'type' => 'metapackage',
        ];
        $rootRequire['magento/magento-cloud-metapackage'] = '>=' . $version . ' <' . $spec['next_version'];
    } else {
        $rootRequire[$metaName] = $version;
    }

    // Third-party libraries the framework requires, at versions that fit every requirer and the runtime PHP.
    foreach (['guzzlehttp/guzzle', 'monolog/monolog', 'laminas/laminas-code'] as $lib) {
        $constraints = [];
        foreach ($packages as $package) {
            $c = Json::string(Json::at($package, 'require', $lib));
            if ($c !== null) {
                $constraints[] = $c;
            }
        }
        if ($constraints !== []) {
            $packages[$lib] = pick($lib, $constraints, $php, $cacheDir, $metaCache);
        }
    }

    foreach ($spec['packages'] ?? [] as $name => $v) {
        $release = releases($name, $cacheDir, $metaCache)[$v] ?? null;
        if ($release === null) {
            throw new RuntimeException("Unknown $name $v");
        }
        $packages[$name] = lockEntry($release);
        $rootRequire[$name] = $spec['root_constraints'][$name] ?? $v;
    }
    foreach ($spec['private'] ?? [] as $entry) {
        // A module from a private Composer repository: no public metadata exists, so the entry is written by hand.
        $packages[$entry['name']] = $entry;
        $rootRequire[$entry['name']] = $entry['version'];
    }
    foreach ($spec['lock_versions'] ?? [] as $name => $v) {
        // Move a package already in the lock to another real release (as a bot or a person would).
        $release = releases($name, $cacheDir, $metaCache)[$v] ?? null;
        if ($release === null) {
            throw new RuntimeException("Unknown $name $v");
        }
        $packages[$name] = lockEntry($release);
    }
    foreach ($spec['hand_edit'] ?? [] as $name => $v) {
        // Hand edit: change only the version string, as someone editing composer.lock would.
        $packages[$name]['version'] = $v;
    }
    ksort($packages);

    $json = [
        'name' => 'acme/store',
        'description' => 'Fixture store for magekwik-fitcheck',
        'type' => 'project',
        'license' => ['proprietary'],
        'config' => ['preferred-install' => 'dist', 'sort-packages' => true],
        'require' => $rootRequire,
        'repositories' => [['type' => 'composer', 'url' => $edition === 'mageos' ? 'https://repo.mage-os.org/' : 'https://mirror.mage-os.org/']],
        'minimum-stability' => 'stable',
        'prefer-stable' => true,
        'extra' => ['magento-force' => 'override'],
    ];
    foreach ($spec['json'] ?? [] as $key => $value) {
        $json[$key] = is_array($value) && is_array($json[$key] ?? null) ? array_replace_recursive($json[$key], $value) : $value;
    }
    ksort($json['require']);

    $jsonText = json_encode($json, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
    $lock = [
        '_readme' => [
            'This file locks the dependencies of your project to a known state',
            'Read more about it at https://getcomposer.org/doc/01-basic-usage.md#installing-dependencies',
            'This file is @generated automatically',
        ],
        'content-hash' => ContentHash::compute($jsonText),
        'packages' => array_values($packages),
        'packages-dev' => [],
        'aliases' => [],
        'minimum-stability' => 'stable',
        'stability-flags' => [],
        'prefer-stable' => true,
        'prefer-lowest' => false,
        'platform' => [],
        'platform-dev' => [],
        'plugin-api-version' => '2.6.0',
    ];

    return ['json' => $json, 'jsonText' => $jsonText, 'lock' => $lock];
}

$os247 = ['version' => '2.4.7-p3', 'php' => '8.3.0'];
$fixtures = [
    'os-2.4.7-clean' => $os247,
    'os-2.4.7-bad-mariadb' => $os247,
    'os-2.4.7-renovate-mariadb-bump' => ['base' => $os247, 'head' => $os247],
    'os-2.4.7-existing-problem' => ['base' => $os247, 'head' => $os247],
    'os-2.4.8-php-drift' => ['version' => '2.4.8-p3', 'php' => '8.4.0', 'packages' => ['fooman/emailattachments-implementation-m2' => '107.4.0']],
    'os-2.4.7-platform-drift' => ['php' => '8.1.0'] + $os247 + ['json' => ['config' => ['platform' => ['php' => '8.1.0']]]],
    'os-2.4.7-stale-lock' => ['base' => $os247, 'head' => $os247 + ['stale_require' => ['fooman/emailattachments-implementation-m2' => '^107.5']]],
    'os-2.4.7-hand-edited-lock' => $os247 + ['hand_edit' => ['guzzlehttp/guzzle' => '6.5.8']],
    'os-2.4.7-to-2.4.8-upgrade' => ['base' => $os247 + ['php' => '8.2.0'], 'head' => ['version' => '2.4.8-p3', 'php' => '8.2.0']],
    'os-2.4.7-single-module-bump' => ['base' => $os247, 'head' => $os247 + ['lock_versions' => ['magento/module-catalog' => '104.0.7-p4']]],
    'os-2.4.7-extension-mismatch' => ['base' => $os247, 'head' => $os247 + ['packages' => ['smile/elasticsuite' => '2.10.37'], 'root_constraints' => ['smile/elasticsuite' => '^2.10']]],
    'os-2.4.6-eol' => ['version' => '2.4.6-p13', 'php' => '8.2.0'],
    'os-2.4.7-patched-package-changed' => [
        'base' => $os247 + ['packages' => ['cweagans/composer-patches' => '1.7.3', 'fooman/emailattachments-implementation-m2' => '107.5.2'], 'root_constraints' => ['cweagans/composer-patches' => '^1.7', 'fooman/emailattachments-implementation-m2' => '^107.5'], 'json' => ['extra' => ['patches' => ['fooman/emailattachments-implementation-m2' => ['Attach invoice PDF to order email' => 'patches/composer/fooman-attach-invoice.patch']]]]],
        'head' => $os247 + ['packages' => ['cweagans/composer-patches' => '1.7.3', 'fooman/emailattachments-implementation-m2' => '107.5.3'], 'root_constraints' => ['cweagans/composer-patches' => '^1.7', 'fooman/emailattachments-implementation-m2' => '^107.5'], 'json' => ['extra' => ['patches' => ['fooman/emailattachments-implementation-m2' => ['Attach invoice PDF to order email' => 'patches/composer/fooman-attach-invoice.patch']]]]],
    ],
    'os-2.4.7-dependabot-no-rules' => $os247,
    'commerce-2.4.8-cloud' => ['edition' => 'commerce', 'version' => '2.4.8-p3', 'community_version' => '2.4.8-p3', 'next_version' => '2.4.8-p4', 'php' => '8.3.0'],
    'mageos-3.4-clean' => ['edition' => 'mageos', 'version' => '3.4.0', 'php' => '8.5.0'],
    'unknown-version' => ['version' => '2.4.10-alpha1', 'php' => '8.4.0', 'json' => ['minimum-stability' => 'alpha']],
    'no-infra-detected' => $os247,
    'unpinned-images' => $os247,
    'ignored-finding' => $os247,
    'expired-ignore' => $os247,
    'os-2.4.5-readiness-2.4.9' => [
        'version' => '2.4.5-p14',
        'php' => '8.1.0',
        'packages' => [
            'smile/elasticsuite' => '2.10.37',
            'fooman/emailattachments-implementation-m2' => '107.5.2',
            'mageplaza/module-core' => '1.6.2',
        ],
        'root_constraints' => ['smile/elasticsuite' => '^2.10', 'fooman/emailattachments-implementation-m2' => '^107.5', 'mageplaza/module-core' => '^1.6'],
        'private' => [[
            'name' => 'acme/module-erp-sync',
            'version' => '3.2.0',
            'require' => ['magento/framework' => '>=103.0.5 <103.0.7', 'php' => '~7.4.0||~8.1.0'],
            'type' => 'magento2-module',
        ]],
    ],
];

foreach ($fixtures as $name => $spec) {
    if ($only !== [] && !in_array($name, $only, true)) {
        continue;
    }
    $sides = isset($spec['base']) ? ['base' => $spec['base'], 'head' => $spec['head']] : ['' => $spec];
    foreach ($sides as $side => $sideSpec) {
        $dir = $root . '/' . $name . ($side === '' ? '' : '/' . $side);
        if (!is_dir($dir)) {
            mkdir($dir, 0o777, true);
        }
        $built = build($sideSpec, $cacheDir, $metaCache);
        $jsonText = $built['jsonText'];
        if (isset($sideSpec['stale_require'])) {
            // composer.json gains a requirement; composer.lock is left as it was.
            $json = $built['json'];
            $json['require'] = array_merge($json['require'], $sideSpec['stale_require']);
            ksort($json['require']);
            $jsonText = json_encode($json, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
        }
        file_put_contents($dir . '/composer.json', $jsonText);
        file_put_contents($dir . '/composer.lock', json_encode($built['lock'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
        echo "wrote $name" . ($side === '' ? '' : "/$side") . "\n";
    }
}

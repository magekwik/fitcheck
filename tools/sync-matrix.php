#!/usr/bin/env php
<?php

declare(strict_types=1);

/*
 * Builds data/matrix.json and data/eol.json from public sources:
 *   - Adobe system requirements (AdobeDocs/commerce-operations.en, help/installation/system-requirements.md and its table includes)
 *   - Adobe end of support dates (help/_includes/templated/release/end-of-support-dates.md)
 *   - Mage-OS metapackage metadata (repo.mage-os.org) for the Mage-OS to upstream mapping
 *   - php.net release states for PHP end of life dates
 *
 * Usage:
 *   php tools/sync-matrix.php [--source-dir=DIR] [--save-sources=DIR] [--dry-run] [--date=YYYY-MM-DD]
 *
 * --source-dir reads previously saved sources instead of downloading (no network).
 * --save-sources writes every downloaded source to DIR (used to refresh test fixtures).
 * The output is reviewed by a person against the live page before it is committed.
 */

use Magekwik\FitCheck\Data\SchemaValidator;
use Magekwik\FitCheck\Support\Json;
use Magekwik\FitCheck\Tools\LifecycleParser;
use Magekwik\FitCheck\Tools\MageOsMapping;
use Magekwik\FitCheck\Tools\MatrixBuilder;
use Magekwik\FitCheck\Tools\PhpEolParser;
use Magekwik\FitCheck\Tools\RequirementsParser;
use Magekwik\FitCheck\Tools\SyncException;

require __DIR__ . '/../vendor/autoload.php';

const ADOBE_RAW = 'https://raw.githubusercontent.com/AdobeDocs/commerce-operations.en/main';
const SOURCES = [
    'system-requirements.md' => ADOBE_RAW . '/help/installation/system-requirements.md',
    'end-of-support-dates.md' => ADOBE_RAW . '/help/_includes/templated/release/end-of-support-dates.md',
    'mage-os-product-community-edition.json' => 'https://repo.mage-os.org/p2/mage-os/product-community-edition.json',
    'php-states.json' => 'https://www.php.net/releases/states.php',
];

$options = getopt('', ['source-dir:', 'save-sources:', 'dry-run', 'date:']);
$sourceDir = is_string($options['source-dir'] ?? null) ? rtrim($options['source-dir'], '/') : null;
$saveDir = is_string($options['save-sources'] ?? null) ? rtrim($options['save-sources'], '/') : null;
$dryRun = isset($options['dry-run']);
$today = is_string($options['date'] ?? null) ? $options['date'] : gmdate('Y-m-d');

$fetch = static function (string $name, string $url) use ($sourceDir, $saveDir): string {
    if ($sourceDir !== null) {
        $content = @file_get_contents($sourceDir . '/' . $name);
        if ($content === false) {
            throw new SyncException(sprintf('Missing source %s in %s.', $name, $sourceDir));
        }

        return $content;
    }
    $context = stream_context_create(['http' => ['timeout' => 30, 'user_agent' => 'magekwik-fitcheck-sync']]);
    $content = @file_get_contents($url, false, $context);
    if ($content === false || $content === '') {
        throw new SyncException(sprintf('Download failed: %s', $url));
    }
    if ($saveDir !== null) {
        if (!is_dir($saveDir)) {
            mkdir($saveDir, 0o777, true);
        }
        file_put_contents($saveDir . '/' . $name, $content);
    }

    return $content;
};

try {
    $requirements = (new RequirementsParser())->parse(
        $fetch('system-requirements.md', SOURCES['system-requirements.md']),
        static function (string $include) use ($fetch): string {
            if (preg_match('~^/help/_includes/templated/([a-z0-9-]+\.md)$~', $include, $m) !== 1) {
                throw new SyncException(sprintf('Unexpected include %s.', $include));
            }

            return $fetch($m[1], ADOBE_RAW . $include);
        },
    );
    $lines = (new LifecycleParser())->parse($fetch('end-of-support-dates.md', SOURCES['end-of-support-dates.md']));
    $mageOs = (new MageOsMapping())->parse($fetch('mage-os-product-community-edition.json', SOURCES['mage-os-product-community-edition.json']));
    $php = (new PhpEolParser())->parse($fetch('php-states.json', SOURCES['php-states.json']));
} catch (SyncException $e) {
    fwrite(STDERR, 'Sync failed: ' . $e->getMessage() . "\n");
    exit(1);
}

$dataDir = dirname(__DIR__) . '/data';
$matrixFile = $dataDir . '/matrix.json';
$existing = is_file($matrixFile) ? Json::decodeObject((string) file_get_contents($matrixFile)) : null;

$installable = [];
foreach (glob($dataDir . '/metapackages/*.json') ?: [] as $file) {
    $meta = json_decode((string) file_get_contents($file), true);
    if (is_array($meta) && is_string($meta['version'] ?? null) && is_string($meta['framework_php'] ?? null)) {
        $installable[$meta['version']] = $meta['framework_php'];
    }
}

$overridesFile = $dataDir . '/matrix.overrides.json';
try {
    $overrides = is_file($overridesFile) ? MatrixBuilder::overrides((string) file_get_contents($overridesFile)) : [];
} catch (SyncException $e) {
    fwrite(STDERR, 'Sync failed: ' . $e->getMessage() . "\n");
    exit(1);
}

$builder = new MatrixBuilder();
$matrix = $builder->build(
    $existing,
    $requirements,
    $lines,
    $mageOs,
    $installable,
    $today,
    [
        'https://experienceleague.adobe.com/en/docs/commerce-operations/installation-guide/system-requirements',
        SOURCES['system-requirements.md'],
        SOURCES['end-of-support-dates.md'],
        SOURCES['mage-os-product-community-edition.json'],
    ],
    $overrides,
);

$eol = [
    'schema' => 1,
    'generated' => $today,
    '_sources' => [SOURCES['php-states.json'], SOURCES['system-requirements.md']],
    'php' => $php,
    'services' => array_values($requirements->serviceEol),
];

$flags = JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;
$matrixJson = json_encode($matrix, $flags) . "\n";
$eolJson = json_encode($eol, $flags) . "\n";

$errors = array_merge(
    SchemaValidator::errors($matrixJson, $dataDir . '/matrix.schema.json'),
    SchemaValidator::errors($eolJson, $dataDir . '/eol.schema.json'),
);
if ($errors !== []) {
    fwrite(STDERR, "Generated data does not match its schema:\n  " . implode("\n  ", $errors) . "\n");
    exit(1);
}

echo sprintf(
    "Parsed %d on-premises and %d cloud versions; skipped %s.\n",
    count($requirements->onPremises),
    count($requirements->cloud),
    $requirements->skipped === [] ? 'none' : implode(', ', array_map(
        static fn(string $v, string $why): string => "$v ($why)",
        array_keys($requirements->skipped),
        $requirements->skipped,
    )),
);
if ($builder->applied !== []) {
    echo "Overrides from data/matrix.overrides.json:\n  " . implode("\n  ", $builder->applied) . "\n";
}
echo $builder->changes === [] ? "No changes.\n" : "Changes:\n  " . implode("\n  ", $builder->changes) . "\n";

if ($dryRun) {
    echo "Dry run: nothing written.\n";
    exit(0);
}
file_put_contents($matrixFile, $matrixJson);
file_put_contents($dataDir . '/eol.json', $eolJson);
echo "Wrote data/matrix.json and data/eol.json. Review them against Adobe's live page before committing.\n";

<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Build;

use Magekwik\FitCheck\Composer\ComposerJson;
use Magekwik\FitCheck\Composer\Lock;
use Magekwik\FitCheck\Config\Config;
use Magekwik\FitCheck\Data\DataPaths;
use Magekwik\FitCheck\Data\Matrix;
use Magekwik\FitCheck\Data\MetapackageData;
use Magekwik\FitCheck\Detect\MagentoDetector;
use Magekwik\FitCheck\Support\Json;

/**
 * Picks the stack for the build check from the store's Magento version: what production runs when
 * .magekwik-fitcheck.yml declares it, else what Adobe supports for that version (the newest PHP the
 * lock allows, the newest MariaDB, the newest OpenSearch). Nothing is guessed: a version the matrix
 * does not know, or a line the template does not cover, gives a reason instead of a plan.
 */
final class BuildPlanner
{
    /** setup:install --search-engine=opensearch and the opensearch-* options exist from 2.4.6. */
    public const LINES = ['2.4.6', '2.4.7', '2.4.8', '2.4.9'];

    /**
     * Compiled into the official php images and loaded by setup-php, so they are not installed.
     * https://hub.docker.com/_/php ("docker-php-ext-install" lists the rest).
     */
    private const CORE = ['core', 'ctype', 'curl', 'date', 'dom', 'fileinfo', 'filter', 'hash', 'iconv', 'json', 'libxml', 'mbstring', 'mysqlnd', 'openssl', 'pcre', 'pdo', 'phar', 'posix', 'random', 'readline', 'reflection', 'session', 'simplexml', 'sodium', 'spl', 'standard', 'tokenizer', 'xml', 'xmlreader', 'xmlwriter', 'zlib'];

    /**
     * @param array<string, array<string, string>> $images service => matrix version => image
     */
    public function __construct(private readonly Matrix $matrix, private readonly array $images) {}

    public static function bundled(Matrix $matrix): self
    {
        $data = Json::decodeObject((string) @file_get_contents(DataPaths::bundledDir() . '/build-images.json'));
        $images = [];
        foreach (Json::map(Json::at($data, 'images')) as $service => $versions) {
            $images[(string) $service] = Json::stringMap($versions);
        }

        return new self($matrix, $images);
    }

    /**
     * @return BuildPlan|string the plan, or why there is none
     */
    public function plan(string $dir, string $subdir, Config $config): BuildPlan|string
    {
        $lockText = @file_get_contents($dir . '/composer.lock');
        $lock = is_string($lockText) ? Lock::parse($lockText) : null;
        if ($lock === null) {
            return 'no composer.lock, so the Magento version is unknown';
        }
        $jsonText = @file_get_contents($dir . '/composer.json');
        $json = is_string($jsonText) ? ComposerJson::parse($jsonText) : null;

        $info = (new MagentoDetector($this->matrix, MetapackageData::bundled()->frameworkMap()))->detect($lock, $config);
        $version = $info->version === null ? null : $this->matrix->version($info->version);
        if ($version === null) {
            return sprintf('%s is not in the matrix, so the versions to build on are unknown', $info->label());
        }
        if (!in_array($version->line, self::LINES, true)) {
            return sprintf('the build template covers Magento %s to %s; this store is on %s', self::LINES[0], self::LINES[count(self::LINES) - 1], $version->version);
        }
        $supported = $version->supportedFor(false);
        $production = $config->environments['production'] ?? [];

        $php = $this->php($supported['php'] ?? [], $production['php'] ?? null, $json?->platformPhp());
        if ($php === null) {
            return sprintf('the matrix lists no PHP version for %s', $version->version);
        }
        $database = $this->database($supported, $production);
        if (is_string($database)) {
            return $database;
        }
        $search = $this->pick('opensearch', $supported['opensearch'] ?? [], $production['opensearch'] ?? null);
        if (is_string($search)) {
            return $search;
        }

        return new BuildPlan(
            $info->label(),
            $php[0],
            $php[1],
            $database,
            $search,
            ($supported['composer'] ?? ['2'])[0] ?? '2',
            self::extensions($lock, $json),
            $subdir,
        );
    }

    /**
     * @param list<string> $supported
     * @return array{0: string, 1: string}|null
     */
    private function php(array $supported, ?string $production, ?string $platform): ?array
    {
        if ($production !== null && preg_match('/^(\d+\.\d+)/', $production, $m) === 1) {
            return [$m[1], 'production'];
        }
        if ($platform !== null && preg_match('/^(\d+\.\d+)/', $platform, $m) === 1 && in_array($m[1], $supported, true)) {
            return [$m[1], 'composer.json'];
        }
        if ($supported === []) {
            return null;
        }
        usort($supported, static fn(string $a, string $b): int => version_compare($a, $b));

        return [(string) end($supported), 'matrix'];
    }

    /**
     * @param array<string, list<string>> $supported
     * @param array<string, string> $production
     * @return array{service: string, version: string, image: string, source: string}|string
     */
    private function database(array $supported, array $production): array|string
    {
        foreach (['mariadb', 'mysql'] as $service) {
            if (isset($production[$service])) {
                $picked = $this->pick($service, $supported[$service] ?? [], $production[$service]);

                return is_string($picked) ? $picked : ['service' => $service] + $picked;
            }
        }
        $service = ($supported['mariadb'] ?? []) !== [] ? 'mariadb' : 'mysql';
        $picked = $this->pick($service, $supported[$service] ?? [], null);

        return is_string($picked) ? $picked : ['service' => $service] + $picked;
    }

    /**
     * The production version when declared (matched to the matrix's value it falls under, so
     * "10.11.6" uses the 10.11 image), else the newest supported one.
     *
     * @param list<string> $supported
     * @return array{version: string, image: string, source: string}|string
     */
    private function pick(string $service, array $supported, ?string $production): array|string
    {
        $images = $this->images[$service] ?? [];
        if ($production !== null) {
            $best = null;
            foreach (array_keys($images) as $known) {
                $known = (string) $known;
                if (($production === $known || str_starts_with($production, $known . '.')) && ($best === null || strlen($known) > strlen($best))) {
                    $best = $known;
                }
            }
            if ($best === null) {
                return sprintf('production runs %s %s, and data/build-images.json has no image for it', $service, $production);
            }

            return ['version' => $best, 'image' => $images[$best], 'source' => 'production'];
        }
        if ($supported === []) {
            return sprintf('the matrix lists no %s version for this Magento version', $service);
        }
        usort($supported, static fn(string $a, string $b): int => version_compare($a, $b));
        $newest = (string) end($supported);
        if (!isset($images[$newest])) {
            return sprintf('data/build-images.json has no image for %s %s', $service, $newest);
        }

        return ['version' => $newest, 'image' => $images[$newest], 'source' => 'matrix'];
    }

    /**
     * PHP extensions the root and the locked packages require, less the ones every image has,
     * plus pdo_mysql, which setup:install needs.
     *
     * @return list<string>
     */
    private static function extensions(Lock $lock, ?ComposerJson $json): array
    {
        $names = ['pdo_mysql' => true];
        $requires = array_map(static fn($package) => $package->require, array_values($lock->packages));
        if ($json !== null) {
            $requires[] = $json->require();
        }
        foreach ($requires as $require) {
            foreach (array_keys($require) as $name) {
                $name = strtolower((string) $name);
                if (str_starts_with($name, 'ext-') && !in_array(substr($name, 4), self::CORE, true)) {
                    $names[substr($name, 4)] = true;
                }
            }
        }
        $list = array_map('strval', array_keys($names));
        sort($list);

        return $list;
    }
}

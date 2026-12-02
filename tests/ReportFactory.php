<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Tests;

use Magekwik\FitCheck\Check\CheckRegistry;
use Magekwik\FitCheck\Config\ConfigLoader;
use Magekwik\FitCheck\Data\DataPaths;
use Magekwik\FitCheck\Data\EolData;
use Magekwik\FitCheck\Data\MatrixLoader;
use Magekwik\FitCheck\Detect\ImageMap;
use Magekwik\FitCheck\Detect\MagentoDetector;
use Magekwik\FitCheck\Detect\RepoStateBuilder;
use Magekwik\FitCheck\Engine\Engine;
use Magekwik\FitCheck\Repo\BaseSpec;
use Magekwik\FitCheck\Repo\DirectorySource;
use Magekwik\FitCheck\Report\Report;
use Magekwik\FitCheck\Support\Clock;

/** Real reports from fixture stores, for reporter tests. */
final class ReportFactory
{
    public static function fixture(string $name): Report
    {
        $dir = __DIR__ . '/fixtures/stores/' . $name;
        $check = is_dir($dir . '/head');
        $head = $check ? $dir . '/head' : $dir;
        $configFile = $head . '/.magekwik-fitcheck.yml';
        $config = (new ConfigLoader())->load(is_file($configFile) ? (string) file_get_contents($configFile) : null);
        $matrix = (new MatrixLoader(DataPaths::bundledDir(), null))->load();
        $engine = new Engine(
            $matrix,
            EolData::bundled(),
            $config,
            new RepoStateBuilder(new MagentoDetector($matrix), ImageMap::bundled(), $config),
            Clock::date('2026-12-02') ?? new \DateTimeImmutable(),
            false,
            [],
            CheckRegistry::all(),
        );

        return $check
            ? $engine->check(new DirectorySource($head), new BaseSpec(new DirectorySource($dir . '/base'), null, 'base'))
            : $engine->scan(new DirectorySource($head));
    }

    public static function dir(string $name): string
    {
        $dir = __DIR__ . '/fixtures/stores/' . $name;

        return is_dir($dir . '/head') ? $dir . '/head' : $dir;
    }
}

<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Tests\Unit\Build;

use Magekwik\FitCheck\Build\BuildPlan;
use Magekwik\FitCheck\Build\BuildPlanner;
use Magekwik\FitCheck\Config\Config;
use Magekwik\FitCheck\Data\DataPaths;
use Magekwik\FitCheck\Data\MatrixLoader;
use PHPUnit\Framework\TestCase;

/** The stack the build check runs on (docs/build.md). */
final class BuildPlannerTest extends TestCase
{
    private const STORES = __DIR__ . '/../../fixtures/stores/';

    private static function planner(): BuildPlanner
    {
        return BuildPlanner::bundled((new MatrixLoader(DataPaths::bundledDir(), null))->load());
    }

    public function testWithNoProductionDeclaredItUsesTheNewestSupportedStack(): void
    {
        $plan = self::planner()->plan(self::STORES . 'os-2.4.7-clean', '', new Config());

        self::assertInstanceOf(BuildPlan::class, $plan);
        self::assertSame('Magento Open Source 2.4.7-p3', $plan->magento);
        self::assertSame(['8.3', 'matrix'], [$plan->php, $plan->phpSource]);
        self::assertSame(['service' => 'mariadb', 'version' => '10.6', 'image' => 'mariadb:10.6', 'source' => 'matrix'], $plan->database);
        self::assertSame(['version' => '2.12', 'image' => 'opensearchproject/opensearch:2.12.0', 'source' => 'matrix'], $plan->search);
        self::assertSame(['bcmath', 'gd', 'intl', 'pdo_mysql', 'soap', 'xsl', 'zip'], $plan->extensions, 'Extensions every php image has are left out.');
        self::assertSame('composer:v2', $plan->setupPhpComposer(), '2.9.3+ means that version or later.');
        self::assertSame('2', $plan->composerMajor());
    }

    public function testProductionVersionsWinAndAreMatchedToTheImageTheyFallUnder(): void
    {
        $config = new Config(environments: ['production' => ['php' => '8.2.27', 'mysql' => '8.0.40', 'opensearch' => '2.12.1']]);
        $plan = self::planner()->plan(self::STORES . 'os-2.4.7-clean', 'magento', $config);

        self::assertInstanceOf(BuildPlan::class, $plan);
        self::assertSame(['8.2', 'production'], [$plan->php, $plan->phpSource]);
        self::assertSame(['service' => 'mysql', 'version' => '8.0', 'image' => 'mysql:8.0', 'source' => 'production'], $plan->database);
        self::assertSame('production', $plan->search['source']);
        self::assertSame('magento', $plan->subdir);
        self::assertSame('PHP 8.2 (production), MySQL 8.0 (production), OpenSearch 2.12 (production)', $plan->describe());
    }

    public function testAProductionVersionWithNoImageIsSaidNotGuessed(): void
    {
        $config = new Config(environments: ['production' => ['mariadb' => '10.4.34']]);

        self::assertSame('production runs mariadb 10.4.34, and data/build-images.json has no image for it', self::planner()->plan(self::STORES . 'os-2.4.7-clean', '', $config));
    }

    public function testNoPlanWithoutAKnownVersionOrOnALineBefore246(): void
    {
        self::assertStringContainsString('is not in the matrix', (string) self::planner()->plan(self::STORES . 'unknown-version', '', new Config()));
        self::assertStringStartsWith('the build template covers Magento 2.4.6 to 2.4.9; this store is on 2.4.5', (string) self::planner()->plan(self::STORES . 'os-2.4.5-readiness-2.4.9', '', new Config()));
        self::assertSame('no composer.lock, so the Magento version is unknown', self::planner()->plan(__DIR__, '', new Config()));
    }

    /** data/build-images.json must cover every database and search version the matrix lists for these lines. */
    public function testEveryMatrixVersionHasAnImage(): void
    {
        $matrix = (new MatrixLoader(DataPaths::bundledDir(), null))->load();
        $images = json_decode((string) file_get_contents(DataPaths::bundledDir() . '/build-images.json'), true);
        self::assertIsArray($images);
        $missing = [];
        foreach ($matrix->versions() as $version) {
            if (!in_array($version->line, BuildPlanner::LINES, true)) {
                continue;
            }
            foreach (['mariadb', 'mysql', 'opensearch'] as $service) {
                foreach ($version->supported[$service] ?? [] as $value) {
                    if (!isset($images['images'][$service][$value])) {
                        $missing[$service . ' ' . $value] = true;
                    }
                }
            }
        }
        self::assertSame([], array_keys($missing), 'Run php tools/sync-build-images.php and review the result.');
    }
}

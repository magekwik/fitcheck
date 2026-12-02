<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Tests\Unit\Check;

use Magekwik\FitCheck\Check\MK005ExtensionRequirements;
use Magekwik\FitCheck\Check\Readiness\PackageRepository;
use Magekwik\FitCheck\Check\Readiness\ReadinessSources;
use Magekwik\FitCheck\Check\Readiness\RecordedPackageRepository;
use Magekwik\FitCheck\Tests\CheckTestCase;

final class ReadinessAnalyzerTest extends CheckTestCase
{
    private const TARGET = ['magento/framework' => '103.0.9', 'magento/module-catalog' => '104.0.9', 'magento/magento-composer-installer' => '>=0.4.0'];

    /**
     * @param list<array<string, mixed>> $packages
     * @return array{list<string>, list<array<string, string>>}
     */
    private function assess(array $packages, ?PackageRepository $repository, ?array $target = self::TARGET): array
    {
        $sources = new ReadinessSources($target, 'test', $repository);
        $context = self::context(self::state('2.4.8-p3', $packages), mode: 'readiness', target: '2.4.9', readiness: $sources);

        return [self::rules(new MK005ExtensionRequirements(), $context), $sources->results];
    }

    private static function repo(array $releases): PackageRepository
    {
        return new class ($releases) implements PackageRepository {
            public function __construct(private readonly array $releases) {}

            public function releases(string $name): ?array
            {
                return $this->releases[$name] ?? null;
            }
        };
    }

    public function testRangeValuedTargetRequirementsAreIntersectedNotCompared(): void
    {
        [$rules, $results] = $this->assess([['name' => 'acme/a', 'version' => '1.0.0', 'type' => 'magento2-module', 'require' => ['magento/framework' => '>=103.0.6', 'magento/magento-composer-installer' => '*']]], null);
        self::assertSame([], $rules);
        self::assertSame('ready', $results[0]['status']);
    }

    public function testNoCompatibleReleaseIsBlocked(): void
    {
        $package = ['name' => 'acme/old', 'version' => '1.0.0', 'type' => 'magento2-module', 'require' => ['magento/framework' => '~102.0.0']];
        $repository = self::repo(['acme/old' => [['version' => '1.1.0', 'require' => ['magento/framework' => '~102.0.0']], ['version' => '1.0.0', 'require' => ['magento/framework' => '~102.0.0']]]]);
        [$rules, $results] = $this->assess([$package], $repository);
        self::assertSame(['MK005.readiness-blocked'], $rules);
        self::assertSame('blocked', $results[0]['status']);
    }

    public function testNewerReleasePicksTheHighestCompatibleOne(): void
    {
        [$rules, $results] = $this->assess(
            [['name' => 'smile/elasticsuite', 'version' => '2.10.37', 'type' => 'magento2-component', 'require' => ['magento/framework' => '>=103.0.0 <103.0.6']]],
            new RecordedPackageRepository(__DIR__ . '/../../fixtures/packagist'),
        );
        self::assertSame(['MK005.readiness-update'], $rules);
        self::assertSame('2.12.3', $results[0]['to']);
    }

    public function testOfflineAndPrivatePackagesAreUnknownNeverReady(): void
    {
        $package = ['name' => 'acme/private', 'version' => '1.0.0', 'type' => 'magento2-module', 'require' => ['magento/framework' => '~102.0.0']];
        [, $offline] = $this->assess([$package], null);
        self::assertSame('unknown', $offline[0]['status']);
        [$rules, $private] = $this->assess([$package], self::repo([]));
        self::assertSame(['MK005.readiness-unknown'], $rules);
        self::assertSame('unknown', $private[0]['status']);
    }

    public function testMissingTargetDataIsAWarning(): void
    {
        [$rules] = $this->assess([['name' => 'acme/a', 'version' => '1.0.0', 'type' => 'magento2-module']], null, null);
        self::assertSame(['MK005.readiness-no-target-data'], $rules);
    }
}

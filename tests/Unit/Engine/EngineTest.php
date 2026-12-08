<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Tests\Unit\Engine;

use Magekwik\FitCheck\Check\CheckInterface;
use Magekwik\FitCheck\Check\Context;
use Magekwik\FitCheck\Check\Finding;
use Magekwik\FitCheck\Config\ConfigLoader;
use Magekwik\FitCheck\Data\DataPaths;
use Magekwik\FitCheck\Data\EolData;
use Magekwik\FitCheck\Data\Matrix;
use Magekwik\FitCheck\Data\MatrixLoader;
use Magekwik\FitCheck\Detect\ImageMap;
use Magekwik\FitCheck\Detect\MagentoDetector;
use Magekwik\FitCheck\Detect\RepoStateBuilder;
use Magekwik\FitCheck\Engine\Engine;
use Magekwik\FitCheck\Report\Report;
use Magekwik\FitCheck\Support\Clock;
use Magekwik\FitCheck\Tests\ArraySource;
use PHPUnit\Framework\TestCase;

final class EngineTest extends TestCase
{
    private function scan(string $configYaml, Finding ...$findings): Report
    {
        return $this->scanWith(null, [], $configYaml, ...$findings);
    }

    /**
     * @param array<string, string> $files
     */
    private function scanWith(?Matrix $matrix, array $files, string $configYaml, Finding ...$findings): Report
    {
        $config = (new ConfigLoader())->load($configYaml);
        $matrix ??= (new MatrixLoader(DataPaths::bundledDir(), null))->load();
        $check = new class ($findings) implements CheckInterface {
            /** @param list<Finding> $findings */
            public function __construct(private readonly array $findings) {}

            public function id(): string
            {
                return 'MK001';
            }

            public function run(Context $context): array
            {
                return $this->findings;
            }
        };
        $engine = new Engine(
            $matrix,
            EolData::bundled(),
            $config,
            new RepoStateBuilder(new MagentoDetector($matrix), ImageMap::bundled(), $config),
            Clock::date('2026-12-02') ?? new \DateTimeImmutable(),
            false,
            [],
            [$check],
        );

        return $engine->scan(new ArraySource($files));
    }

    public function testUnverifiedMatrixEntryAddsADataNote(): void
    {
        $data = json_decode((string) file_get_contents(DataPaths::bundledDir() . '/matrix.json'), true);
        self::assertIsArray($data);
        $lock = ['composer.lock' => (string) file_get_contents(__DIR__ . '/../../fixtures/stores/os-2.4.7-clean/composer.lock')];

        $verified = $this->scanWith(Matrix::fromArray($data, 'bundled'), $lock, '');
        self::assertNotContains('DATA.unverified:info', self::rules($verified));

        $data['versions']['2.4.7-p3']['verified'] = false;
        $unverified = $this->scanWith(Matrix::fromArray($data, 'bundled'), $lock, '');
        self::assertContains('DATA.unverified:info', self::rules($unverified));
    }

    private static function finding(string $severity = 'error', string $service = 'nginx', string $rule = 'MK001.unsupported'): Finding
    {
        return new Finding('MK001', $rule, $severity, "$service problem", 'm', ['type' => 'service', 'name' => $service], Finding::location('docker-compose.yml', 3), 'f');
    }

    /**
     * @return list<string>
     */
    private static function rules(Report $report): array
    {
        return array_map(static fn(Finding $f): string => $f->rule . ':' . $f->severity, $report->findings);
    }

    public function testIgnoreByServiceHidesTheFindingAndListsIt(): void
    {
        $report = $this->scan("ignore:\n  - check: MK001\n    service: nginx\n    reason: Host manages it\n", self::finding('error', 'nginx'), self::finding('error', 'mariadb'));
        self::assertSame(['MK001.unsupported:error'], self::rules($report));
        self::assertSame('mariadb problem', $report->findings[0]->title);
        self::assertSame('nginx problem', $report->ignored[0]['title']);
        self::assertSame('Host manages it', $report->ignored[0]['reason']);
        self::assertSame('blocked', $report->verdict);
    }

    public function testIgnoreByRuleFileAndPackage(): void
    {
        $package = new Finding('MK005', 'MK005.framework-mismatch', 'error', 't', 'm', ['type' => 'package', 'name' => 'acme/x'], Finding::location('composer.lock'), 'f');
        $grouped = new Finding('MK002', 'MK002.php-unsupported', 'error', 't', 'm', ['type' => 'php', 'name' => 'php', 'packages' => ['acme/y', 'acme/z']], Finding::location('ci.yml'), 'f');
        $yaml = "ignore:\n  - check: MK005\n    package: acme/x\n    reason: r\n  - check: MK002\n    package: acme/z\n    reason: r\n  - check: MK001\n    rule: MK001.unpinned\n    file: docker-compose.yml\n    reason: r\n";
        $report = $this->scan($yaml, $package, $grouped, self::finding('warning', 'redis', 'MK001.unpinned'), self::finding('warning', 'redis'));
        self::assertSame(['MK001.unsupported:warning'], self::rules($report));
        self::assertCount(3, $report->ignored);
    }

    public function testExpiredIgnoreComesBackAsAWarning(): void
    {
        $report = $this->scan("ignore:\n  - check: MK001\n    service: mariadb\n    reason: Waiting for host\n    until: 2026-06-01\n", self::finding('error', 'mariadb'));
        self::assertSame(['CONFIG.ignore-expired:warning', 'MK001.unsupported:warning'], self::rules($report));
        self::assertStringContainsString('(Ignore rule 1 expired on 2026-06-01.)', $report->findings[1]->message);
        self::assertSame('review', $report->verdict);
        self::assertSame([], $report->ignored);
    }

    public function testIgnoreThatHasNotExpiredStillApplies(): void
    {
        $report = $this->scan("ignore:\n  - check: MK001\n    service: mariadb\n    reason: r\n    until: 2027-01-01\n", self::finding('error', 'mariadb'));
        self::assertSame([], self::rules($report));
    }

    public function testSeverityOverrideByCheckAndByRule(): void
    {
        $report = $this->scan("severity:\n  MK001: warning\n  MK001.unpinned: info\n", self::finding('error'), self::finding('warning', 'redis', 'MK001.unpinned'));
        self::assertSame(['MK001.unsupported:warning', 'MK001.unpinned:info'], self::rules($report));
        self::assertSame('review', $report->verdict);
    }
}

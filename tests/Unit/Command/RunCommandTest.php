<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Tests\Unit\Command;

use Magekwik\FitCheck\Application;
use Magekwik\FitCheck\Tests\TempDir;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\ApplicationTester;

final class RunCommandTest extends TestCase
{
    use TempDir;

    private const STORES = __DIR__ . '/../../fixtures/stores/';

    /**
     * @param array<string, mixed> $input
     */
    private function run2(array $input): ApplicationTester
    {
        $app = new Application();
        $app->setAutoExit(false);
        $tester = new ApplicationTester($app);
        $tester->run($input, ['capture_stderr_separately' => true]);

        return $tester;
    }

    public function testFailOnControlsTheExitCode(): void
    {
        $review = self::STORES . 'no-infra-detected';
        self::assertSame(0, $this->run2(['command' => 'scan', '--working-dir' => $review])->getStatusCode());
        self::assertSame(1, $this->run2(['command' => 'scan', '--working-dir' => $review, '--fail-on' => 'review'])->getStatusCode());
        self::assertSame(0, $this->run2(['command' => 'scan', '--working-dir' => self::STORES . 'os-2.4.7-bad-mariadb', '--fail-on' => 'never'])->getStatusCode());
    }

    public function testConfigFailOnIsUsedAndTheFlagWins(): void
    {
        $dir = $this->tempDir();
        foreach (['composer.json', 'composer.lock'] as $file) {
            copy(self::STORES . 'no-infra-detected/' . $file, $dir . '/' . $file);
        }
        file_put_contents($dir . '/.magekwik-fitcheck.yml', "fail-on: review\n");
        self::assertSame(1, $this->run2(['command' => 'scan', '--working-dir' => $dir])->getStatusCode());
        self::assertSame(0, $this->run2(['command' => 'scan', '--working-dir' => $dir, '--fail-on' => 'blocked'])->getStatusCode());
    }

    public function testBadConfigIsExitCode2(): void
    {
        $dir = $this->tempDir();
        file_put_contents($dir . '/.magekwik-fitcheck.yml', "ignore:\n  - check: MK001\n");
        $tester = $this->run2(['command' => 'scan', '--working-dir' => $dir]);
        self::assertSame(2, $tester->getStatusCode());
        self::assertStringContainsString('needs a reason', $tester->getErrorOutput());
    }

    public function testReporterToFileAndOutput(): void
    {
        $dir = $this->tempDir();
        $tester = $this->run2([
            'command' => 'scan',
            '--working-dir' => self::STORES . 'os-2.4.7-clean',
            '--reporter' => ['json:' . $dir . '/report.json', 'markdown'],
            '--output' => $dir . '/summary.md',
        ]);
        self::assertSame(0, $tester->getStatusCode());
        self::assertSame('', $tester->getDisplay());
        self::assertStringContainsString('"verdict": "safe"', (string) file_get_contents($dir . '/report.json'));
        self::assertStringStartsWith('<!-- magekwik-fitcheck -->', (string) file_get_contents($dir . '/summary.md'));
    }

    public function testStrictCountsExistingErrors(): void
    {
        $fixture = self::STORES . 'os-2.4.7-existing-problem';
        $input = ['command' => 'check', '--working-dir' => $fixture . '/head', '--base-dir' => $fixture . '/base'];
        self::assertSame(0, $this->run2($input)->getStatusCode());
        self::assertSame(1, $this->run2($input + ['--strict' => true])->getStatusCode());
    }
}

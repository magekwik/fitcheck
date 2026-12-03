<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Tests\Integration;

use Magekwik\FitCheck\Tests\TempDir;
use PHPUnit\Framework\TestCase;

/**
 * Reporter failures never change the exit code, and tokens never reach any output.
 */
final class PlatformReporterCliTest extends TestCase
{
    use TempDir;

    private const TOKEN = 'ghs_secretvalue_that_must_not_leak';

    /**
     * @param array<string, string> $env
     * @return array{int, string, string}
     */
    private function run2(string $fixture, array $env): array
    {
        $bin = getenv('FITCHECK_BIN') ?: __DIR__ . '/../../bin/magekwik-fitcheck';
        $env += ['FITCHECK_TODAY' => '2026-12-02', 'PATH' => (string) getenv('PATH'), 'HOME' => (string) getenv('HOME')];
        $process = proc_open([PHP_BINARY, $bin, 'scan', '--working-dir=' . __DIR__ . '/../fixtures/stores/' . $fixture, '--reporter=auto', '--offline'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $env);
        self::assertIsResource($process);
        $out = (string) stream_get_contents($pipes[1]);
        $err = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return [proc_close($process), $out, $err];
    }

    public function testGitHubApiDownKeepsTheExitCodeAndHidesTheToken(): void
    {
        $dir = $this->tempDir();
        file_put_contents($dir . '/event.json', '{"number": 3, "pull_request": {"number": 3}}');
        [$code, $out, $err] = $this->run2('os-2.4.7-bad-mariadb', [
            'GITHUB_ACTIONS' => 'true',
            'GITHUB_REPOSITORY' => 'acme/store',
            'GITHUB_EVENT_PATH' => $dir . '/event.json',
            'GITHUB_STEP_SUMMARY' => $dir . '/summary.md',
            'GITHUB_API_URL' => 'http://127.0.0.1:9',
            'GITHUB_TOKEN' => self::TOKEN,
        ]);
        self::assertSame(1, $code, $err);
        self::assertStringContainsString('::error file=tests/fixtures/stores/os-2.4.7-bad-mariadb/docker-compose.yml,line=7', $out);
        self::assertStringContainsString('Could not read the PR comments (no response)', $err);
        self::assertStringNotContainsString(self::TOKEN, $out . $err);
        self::assertStringContainsString('MageKwik FitCheck: Blocked', (string) file_get_contents($dir . '/summary.md'));
    }

    public function testGitLabWritesTheCodeQualityFile(): void
    {
        $dir = $this->tempDir();
        [$code] = $this->run2('no-infra-detected', ['GITLAB_CI' => 'true', 'CI_PROJECT_DIR' => $dir]);
        self::assertSame(0, $code);
        self::assertFileExists($dir . '/gl-code-quality-report.json');
    }
}

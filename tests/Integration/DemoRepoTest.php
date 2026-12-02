<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Tests\Integration;

use Magekwik\FitCheck\Tests\TempDir;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * tools/demo-repo.sh builds a repo whose bad branch is Blocked against main.
 */
final class DemoRepoTest extends TestCase
{
    use TempDir;

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function hosts(): iterable
    {
        yield 'github' => ['github', '.github/workflows/fitcheck.yml'];
        yield 'gitlab' => ['gitlab', '.gitlab-ci.yml'];
        yield 'bitbucket' => ['bitbucket', 'bitbucket-pipelines.yml'];
    }

    /**
     * @param list<string> $command
     * @return array{int, string}
     */
    private static function exec(array $command, ?string $cwd = null): array
    {
        $env = ['FITCHECK_TODAY' => '2026-12-02', 'PATH' => (string) getenv('PATH'), 'HOME' => (string) getenv('HOME')];
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $cwd, $env);
        self::assertIsResource($process);
        $out = (string) stream_get_contents($pipes[1]) . (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return [proc_close($process), $out];
    }

    #[DataProvider('hosts')]
    public function testDemoRepoBadBranchIsBlocked(string $host, string $ciFile): void
    {
        $dir = $this->tempDir() . '/demo';
        [$code, $out] = self::exec(['sh', __DIR__ . '/../../tools/demo-repo.sh', $host, $dir]);
        self::assertSame(0, $code, $out);
        self::assertFileExists($dir . '/' . $ciFile);

        $bin = getenv('FITCHECK_BIN') ?: __DIR__ . '/../../bin/magekwik-fitcheck';
        [$safe, $safeOut] = self::exec([PHP_BINARY, $bin, 'scan', '--working-dir=' . $dir, '--offline']);
        self::assertSame(0, $safe, $safeOut);
        self::assertStringContainsString('Magekwik FitCheck: Safe', $safeOut);

        self::exec(['git', 'checkout', '-q', 'renovate/mariadb-11.x'], $dir);
        [$blocked, $report] = self::exec([PHP_BINARY, $bin, 'check', '--working-dir=' . $dir, '--base-ref=main', '--reporter=json', '--offline']);
        self::assertSame(1, $blocked, $report);
        $json = json_decode($report, true);
        self::assertIsArray($json);
        self::assertSame(1, $json['summary']['introduced_errors']);
    }

    public function testRefusesANonEmptyDirectory(): void
    {
        $dir = $this->tempDir();
        file_put_contents($dir . '/x', 'x');
        [$code] = self::exec(['sh', __DIR__ . '/../../tools/demo-repo.sh', 'github', $dir]);
        self::assertSame(2, $code);
    }
}

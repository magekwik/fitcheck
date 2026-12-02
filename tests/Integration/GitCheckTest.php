<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Tests\Integration;

use Magekwik\FitCheck\Repo\GitSource;
use Magekwik\FitCheck\Tests\TempDir;
use PHPUnit\Framework\TestCase;

/**
 * check --base-ref against a real Git repository: base files come from `git show <ref>:<path>`.
 */
final class GitCheckTest extends TestCase
{
    use TempDir;

    private function repo(string $fixture): string
    {
        $dir = $this->tempDir();
        $git = static function (string ...$args) use ($dir): void {
            [$code, , $err] = GitSource::git($dir, array_merge(['-c', 'user.email=t@example.com', '-c', 'user.name=t', '-c', 'commit.gpgsign=false'], $args));
            self::assertSame(0, $code, $err);
        };
        $copy = static function (string $from) use ($dir): void {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($from, \FilesystemIterator::SKIP_DOTS)) as $file) {
                if ($file instanceof \SplFileInfo && $file->isFile()) {
                    $target = $dir . '/' . substr($file->getPathname(), strlen($from) + 1);
                    @mkdir(dirname($target), 0o777, true);
                    copy($file->getPathname(), $target);
                }
            }
        };
        $git('init', '-q', '-b', 'main');
        $copy(__DIR__ . '/../fixtures/stores/' . $fixture . '/base');
        $git('add', '-A');
        $git('commit', '-qm', 'base');
        $git('checkout', '-qb', 'pr');
        $copy(__DIR__ . '/../fixtures/stores/' . $fixture . '/head');
        $git('add', '-A');
        $git('commit', '-qm', 'head');

        return $dir;
    }

    public function testBaseRefFromGit(): void
    {
        $dir = $this->repo('os-2.4.7-renovate-mariadb-bump');
        [$code, $stdout, $stderr] = FixtureStoresTest::runCli($dir, ['mode' => 'scan', 'args' => []]);
        self::assertSame(1, $code, $stderr);

        $bin = getenv('FITCHECK_BIN') ?: __DIR__ . '/../../bin/magekwik-fitcheck';
        $process = proc_open([PHP_BINARY, $bin, 'check', '--working-dir=' . $dir, '--base-ref=main', '--reporter=json', '--offline'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, ['FITCHECK_TODAY' => '2026-12-02', 'PATH' => (string) getenv('PATH'), 'HOME' => (string) getenv('HOME')]);
        self::assertIsResource($process);
        $out = (string) stream_get_contents($pipes[1]);
        $err = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        self::assertSame(1, proc_close($process), $err);
        $report = json_decode($out, true);
        self::assertIsArray($report);
        self::assertSame('blocked', $report['verdict']);
        $mariadb = array_values(array_filter($report['stack'], static fn(array $f): bool => $f['service'] === 'mariadb'))[0];
        self::assertSame(['type' => 'changed', 'from' => '10.6'], $mariadb['change']);
    }

    public function testGitIgnoredFilesAreNotPartOfTheHead(): void
    {
        $dir = $this->repo('os-2.4.7-existing-problem');
        file_put_contents($dir . '/.gitignore', ".env\n");
        file_put_contents($dir . '/.env', "WARDEN_ENV_TYPE=magento2\nMYSQL_DISTRIBUTION=mariadb\nMYSQL_DISTRIBUTION_VERSION=11.8\n");
        GitSource::git($dir, ['add', '.gitignore']);
        GitSource::git($dir, ['-c', 'user.email=t@example.com', '-c', 'user.name=t', 'commit', '-qm', 'ignore']);

        $bin = getenv('FITCHECK_BIN') ?: __DIR__ . '/../../bin/magekwik-fitcheck';
        $process = proc_open([PHP_BINARY, $bin, 'check', '--working-dir=' . $dir, '--base-ref=main', '--reporter=json', '--offline'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, ['FITCHECK_TODAY' => '2026-12-02', 'PATH' => (string) getenv('PATH'), 'HOME' => (string) getenv('HOME')]);
        self::assertIsResource($process);
        $report = json_decode((string) stream_get_contents($pipes[1]), true);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($process);
        self::assertIsArray($report);
        self::assertSame([], array_values(array_filter($report['stack'], static fn(array $f): bool => $f['source_file'] === '.env')), 'the ignored .env is not read');
        self::assertSame(0, $report['summary']['introduced_errors']);
    }

    public function testMissingBaseRefIsAUsageError(): void
    {
        $dir = $this->repo('os-2.4.7-renovate-mariadb-bump');
        $bin = getenv('FITCHECK_BIN') ?: __DIR__ . '/../../bin/magekwik-fitcheck';
        $process = proc_open([PHP_BINARY, $bin, 'check', '--working-dir=' . $dir, '--base-ref=origin/develop'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, ['PATH' => (string) getenv('PATH'), 'HOME' => (string) getenv('HOME')]);
        self::assertIsResource($process);
        stream_get_contents($pipes[1]);
        $err = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        self::assertSame(2, proc_close($process));
        self::assertStringContainsString('git fetch origin develop', $err);
    }
}

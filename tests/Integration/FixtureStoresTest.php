<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Tests\Integration;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Runs the CLI against every fixture store in tests/fixtures/stores and checks the verdict,
 * the exit code and the rule ids against the fixture's expected.json.
 *
 * Set FITCHECK_BIN to a built PHAR to run the same suite against it (composer test:phar).
 * No test uses the network: every run passes --offline.
 */
final class FixtureStoresTest extends TestCase
{
    private const STORES = __DIR__ . '/../fixtures/stores';

    /**
     * @return iterable<string, array{string}>
     */
    public static function stores(): iterable
    {
        foreach (glob(self::STORES . '/*/expected.json') ?: [] as $file) {
            yield basename(dirname($file)) => [dirname($file)];
        }
    }

    public function testEveryFixtureFromTheTestingDocExists(): void
    {
        $doc = (string) file_get_contents(__DIR__ . '/../../docs/08-testing-release.md');
        preg_match_all('/^\| `([a-z0-9.-]+)`(?: \([^)]*\))? \| (scan|check) \|/m', $doc, $m);
        self::assertGreaterThanOrEqual(21, count($m[1]));
        foreach ($m[1] as $i => $name) {
            $expected = self::expected(self::STORES . '/' . $name);
            self::assertSame($m[2][$i], $expected['mode'], $name);
        }
    }

    #[DataProvider('stores')]
    public function testFixtureProducesItsExpectedVerdict(string $dir): void
    {
        $expected = self::expected($dir);
        $missing = self::unimplemented($expected);
        if ($missing !== []) {
            self::markTestSkipped('Not built yet: ' . implode(', ', $missing));
        }

        [$exitCode, $stdout, $stderr] = self::runCli($dir, $expected);
        $report = json_decode($stdout, true);
        self::assertIsArray($report, "No JSON report. Exit $exitCode. stderr:\n$stderr\nstdout:\n$stdout");

        $rules = array_map(static fn(array $f): string => (string) $f['rule'], $report['findings']);
        $context = sprintf("Findings: %s\nstderr: %s", implode(', ', $rules), $stderr);

        self::assertSame($expected['verdict'], $report['verdict'], $context);
        self::assertSame($expected['exit_code'], $exitCode, $context);
        foreach ($expected['rules'] as $rule) {
            self::assertContains($rule, $rules, $context);
        }
        foreach ($expected['absent'] ?? [] as $rule) {
            self::assertNotContains($rule, $rules, $context);
        }
        foreach ($expected['introduced'] ?? [] as $rule => $introduced) {
            $flags = array_values(array_unique(array_map(
                static fn(array $f): bool => (bool) $f['introduced'],
                array_filter($report['findings'], static fn(array $f): bool => $f['rule'] === $rule),
            )));
            self::assertSame([$introduced], $flags, "introduced flag of $rule. $context");
        }
        if (isset($expected['ignored'])) {
            self::assertCount($expected['ignored'], $report['ignored'], $context);
        }
        if (isset($expected['magento_version'])) {
            self::assertSame($expected['magento_version'], $report['magento']['version'], $context);
        }
        if (isset($expected['readiness'])) {
            self::assertSame($expected['readiness'], $report['readiness']['modules'], $context);
        }
        if (isset($expected['edition'])) {
            self::assertSame($expected['edition'], $report['magento']['edition'], $context);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private static function expected(string $dir): array
    {
        $expected = json_decode((string) file_get_contents($dir . '/expected.json'), true);
        self::assertIsArray($expected, $dir);

        return $expected;
    }

    /**
     * Check ids named by the fixture that the CLI does not have yet.
     *
     * @param array<string, mixed> $expected
     * @return list<string>
     */
    private static function unimplemented(array $expected): array
    {
        $registry = 'Magekwik\\FitCheck\\Check\\CheckRegistry';
        if (!class_exists($registry)) {
            return ['the scan and check commands'];
        }
        $built = $registry::ids();
        $needed = ['MK001'];
        foreach (array_merge($expected['rules'], $expected['absent'] ?? []) as $rule) {
            $id = explode('.', (string) $rule)[0];
            if (str_starts_with($id, 'MK')) {
                $needed[] = $id;
            }
        }

        return array_values(array_diff(array_unique($needed), $built));
    }

    /**
     * @param array<string, mixed> $expected
     * @return array{int, string, string}
     */
    public static function runCli(string $dir, array $expected): array
    {
        $bin = getenv('FITCHECK_BIN') ?: __DIR__ . '/../../bin/magekwik-fitcheck';
        $args = [PHP_BINARY, $bin];
        if ($expected['mode'] === 'check') {
            $args = array_merge($args, ['check', '--working-dir=' . $dir . '/head', '--base-dir=' . $dir . '/base']);
        } else {
            $args = array_merge($args, [$expected['mode'], '--working-dir=' . $dir]);
        }
        $extra = array_map(static fn(string $a): string => str_replace('{packagist}', __DIR__ . '/../fixtures/packagist', $a), $expected['args'] ?? []);
        $args = array_merge($args, ['--reporter=json', '--offline', '--no-ansi'], $extra);

        $env = ['FITCHECK_TODAY' => '2026-12-02', 'NO_COLOR' => '1', 'XDG_CACHE_HOME' => sys_get_temp_dir() . '/fitcheck-no-cache-' . getmypid()];
        foreach (['PATH', 'HOME', 'SystemRoot'] as $keep) {
            if (getenv($keep) !== false) {
                $env[$keep] = (string) getenv($keep);
            }
        }
        $process = proc_open($args, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $env);
        self::assertIsResource($process);
        $stdout = (string) stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return [proc_close($process), $stdout, $stderr];
    }
}

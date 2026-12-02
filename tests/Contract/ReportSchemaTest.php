<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Tests\Contract;

use Magekwik\FitCheck\Data\SchemaValidator;
use Magekwik\FitCheck\Tests\Integration\FixtureStoresTest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The JSON report of every fixture validates against docs/report.schema.json.
 */
final class ReportSchemaTest extends TestCase
{
    private const SCHEMA = __DIR__ . '/../../docs/report.schema.json';

    /**
     * @return iterable<string, array{string}>
     */
    public static function stores(): iterable
    {
        return FixtureStoresTest::stores();
    }

    #[DataProvider('stores')]
    public function testJsonReportMatchesTheSchema(string $dir): void
    {
        $expected = json_decode((string) file_get_contents($dir . '/expected.json'), true);
        self::assertIsArray($expected);
        [, $stdout, $stderr] = FixtureStoresTest::runCli($dir, $expected);
        self::assertSame([], SchemaValidator::errors($stdout, self::SCHEMA), $stderr);
    }

    public function testTheSchemaRejectsABrokenReport(): void
    {
        self::assertNotSame([], SchemaValidator::errors('{"schema": 1, "verdict": "fine"}', self::SCHEMA));
    }

    public function testNoFileContentsOrEnvironmentInTheReport(): void
    {
        $dir = __DIR__ . '/../fixtures/stores/os-2.4.7-patched-package-changed';
        [, $stdout] = FixtureStoresTest::runCli($dir, ['mode' => 'check']);
        self::assertStringNotContainsString('BeforeSendOrderObserver', $stdout, 'patch file contents never appear');
        self::assertStringNotContainsString((string) getenv('HOME'), $stdout);
    }
}

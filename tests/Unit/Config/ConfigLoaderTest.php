<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Tests\Unit\Config;

use Magekwik\FitCheck\Config\ConfigException;
use Magekwik\FitCheck\Config\ConfigLoader;
use Magekwik\FitCheck\Support\Clock;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ConfigLoaderTest extends TestCase
{
    public function testFullExampleFromTheArchitectureDoc(): void
    {
        $doc = (string) file_get_contents(__DIR__ . '/../../../docs/02-architecture.md');
        self::assertSame(1, preg_match('/`\.magekwik-fitcheck\.yml`, all keys optional:\s*```yaml\n(.*?)```/s', $doc, $m));
        $config = (new ConfigLoader())->load($m[1]);
        self::assertSame('blocked', $config->failOn);
        self::assertFalse($config->strict);
        self::assertSame('2.4.7-p3', $config->magentoVersion);
        self::assertSame('10.11', $config->environments['production']['mariadb']);
        self::assertCount(2, $config->ignore);
        self::assertSame('2027-03-01', $config->ignore[1]->until);
        self::assertSame(['dev/**'], $config->pathsExclude);
        self::assertSame(['MK006' => 'warning'], $config->severity);
    }

    public function testMissingFileIsAnEmptyConfig(): void
    {
        self::assertFalse((new ConfigLoader())->load(null)->present);
    }

    public function testExpiry(): void
    {
        $config = (new ConfigLoader())->load("ignore:\n  - check: MK001\n    reason: x\n    until: 2026-06-01\n");
        self::assertTrue($config->ignore[0]->isExpired(Clock::date('2026-12-02') ?? new \DateTimeImmutable()));
        self::assertFalse($config->ignore[0]->isExpired(Clock::date('2026-06-01') ?? new \DateTimeImmutable()));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalid(): iterable
    {
        yield 'unknown key' => ["fail_on: review\n", 'Unknown setting "fail_on"'];
        yield 'bad fail-on' => ["fail-on: sometimes\n", 'fail-on'];
        yield 'ignore without reason' => ["ignore:\n  - check: MK001\n    service: nginx\n", 'needs a reason'];
        yield 'ignore without check' => ["ignore:\n  - service: nginx\n    reason: x\n", 'needs a check id'];
        yield 'bad until' => ["ignore:\n  - check: MK001\n    reason: x\n    until: soon\n", 'until'];
        yield 'unknown service' => ["environments:\n  production:\n    postgres: \"16\"\n", 'Unknown service "postgres"'];
        yield 'bad severity' => ["severity:\n  MK006: fatal\n", 'severity.MK006'];
        yield 'bad yaml' => ["fail-on: [\n", 'not valid YAML'];
        yield 'bad magento version' => ["magento:\n  version: latest\n", 'magento.version'];
    }

    #[DataProvider('invalid')]
    public function testRejectsBadConfig(string $yaml, string $message): void
    {
        $this->expectException(ConfigException::class);
        $this->expectExceptionMessage($message);
        (new ConfigLoader())->load($yaml);
    }
}

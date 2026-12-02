<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Tests\Unit\Verdict;

use Magekwik\FitCheck\Check\Finding;
use Magekwik\FitCheck\Verdict\VerdictEngine;
use PHPUnit\Framework\TestCase;

final class VerdictEngineTest extends TestCase
{
    private function finding(string $severity, bool $introduced): Finding
    {
        return new Finding('MK001', 'MK001.unsupported', $severity, 't', 'm', ['type' => 'service'], null, 'f', $introduced);
    }

    public function testScanBlocksOnAnyError(): void
    {
        self::assertSame('blocked', (new VerdictEngine())->verdict([$this->finding('error', false)], 'scan', false));
    }

    public function testCheckOnlyBlocksOnIntroducedErrors(): void
    {
        $engine = new VerdictEngine();
        self::assertSame('review', $engine->verdict([$this->finding('error', false)], 'check', false));
        self::assertSame('blocked', $engine->verdict([$this->finding('error', true)], 'check', false));
        self::assertSame('blocked', $engine->verdict([$this->finding('error', false)], 'check', true), 'strict counts existing errors');
    }

    public function testWarningsAreReviewAndInfosAreSafe(): void
    {
        $engine = new VerdictEngine();
        self::assertSame('review', $engine->verdict([$this->finding('warning', true)], 'scan', false));
        self::assertSame('safe', $engine->verdict([$this->finding('info', true)], 'scan', false));
        self::assertSame('safe', $engine->verdict([], 'scan', false));
    }

    public function testExitCodes(): void
    {
        $engine = new VerdictEngine();
        self::assertSame(1, $engine->exitCode('blocked', 'blocked'));
        self::assertSame(0, $engine->exitCode('review', 'blocked'));
        self::assertSame(1, $engine->exitCode('review', 'review'));
        self::assertSame(0, $engine->exitCode('blocked', 'never'));
        self::assertSame(0, $engine->exitCode('safe', 'review'));
    }

    public function testFingerprintIgnoresLineAndSeverity(): void
    {
        $a = new Finding('MK001', 'MK001.unsupported', 'error', 't', 'm', ['name' => 'mariadb', 'found' => '11.6'], Finding::location('docker-compose.yml', 5), 'f');
        $b = new Finding('MK001', 'MK001.unsupported', 'warning', 't2', 'm2', ['name' => 'mariadb', 'found' => '11.6'], Finding::location('docker-compose.yml', 9), 'f2');
        $c = new Finding('MK001', 'MK001.unsupported', 'error', 't', 'm', ['name' => 'mariadb', 'found' => '11.4'], Finding::location('docker-compose.yml', 5), 'f');
        self::assertSame($a->fingerprint(), $b->fingerprint());
        self::assertNotSame($a->fingerprint(), $c->fingerprint());
    }
}

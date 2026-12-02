<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Tests\Unit\Diff;

use Magekwik\FitCheck\Composer\Lock;
use Magekwik\FitCheck\Detect\StackFact;
use Magekwik\FitCheck\Diff\LockDiff;
use Magekwik\FitCheck\Diff\StackDiff;
use PHPUnit\Framework\TestCase;

final class DiffTest extends TestCase
{
    private function lock(array $versions): Lock
    {
        $packages = [];
        foreach ($versions as $name => $version) {
            $packages[] = ['name' => $name, 'version' => $version, 'type' => 'library'];
        }

        return Lock::parse((string) json_encode(['packages' => $packages])) ?? self::fail('bad lock');
    }

    public function testLockDiff(): void
    {
        $diff = LockDiff::compare(
            $this->lock(['a/same' => '1.0.0', 'a/changed' => '1.0.0', 'a/removed' => '2.0.0']),
            $this->lock(['a/same' => '1.0.0', 'a/changed' => '1.1.0', 'a/added' => '3.0.0']),
        );
        self::assertSame(['a/added', 'a/changed', 'a/removed'], array_keys($diff->changes));
        self::assertSame(['changed', '1.0.0', '1.1.0'], [$diff->changes['a/changed']->change, $diff->changes['a/changed']->from, $diff->changes['a/changed']->to]);
        self::assertTrue($diff->touched('a/added'));
        self::assertFalse($diff->touched('a/removed'));
        self::assertFalse($diff->touched('a/same'));
    }

    public function testLockDiffWithoutABaseLockMarksEverythingAdded(): void
    {
        self::assertSame('added', LockDiff::compare(null, $this->lock(['a/b' => '1.0.0']))->changes['a/b']->change);
    }

    public function testStackDiffPairsByServiceFileAndEnvironment(): void
    {
        $base = [
            new StackFact('mariadb', '10.6', 'mariadb:10.6', 'docker-compose.yml', 5, 'unknown'),
            new StackFact('redis', '7.2', 'redis:7.2', 'docker-compose.yml', 7, 'unknown'),
            new StackFact('php', '8.2', '8.2', '.github/workflows/ci.yml', 9, 'ci'),
        ];
        $head = [
            new StackFact('mariadb', '11.6', 'mariadb:11.6', 'docker-compose.yml', 5, 'unknown'),
            new StackFact('redis', '7.2', 'redis:7.2', 'docker-compose.yml', 8, 'unknown'),
            new StackFact('valkey', '8.1', 'valkey/valkey:8.1', 'docker-compose.yml', 9, 'unknown'),
        ];
        $diff = StackDiff::compare($base, $head);
        $summary = array_map(static fn($c): array => [$c->change, $c->fact?->service ?? $c->removed?->service, $c->from], $diff->changes);
        self::assertSame([
            ['changed', 'mariadb', '10.6'],
            ['added', 'valkey', null],
            ['removed', 'php', '8.2'],
        ], $summary);
        self::assertNull($diff->changeFor($head[1]), 'a line move is not a change');
    }
}

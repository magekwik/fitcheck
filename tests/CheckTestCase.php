<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Tests;

use Magekwik\FitCheck\Check\CheckInterface;
use Magekwik\FitCheck\Check\Context;
use Magekwik\FitCheck\Check\Finding;
use Magekwik\FitCheck\Check\Readiness\ReadinessSources;
use Magekwik\FitCheck\Composer\ComposerJson;
use Magekwik\FitCheck\Composer\Lock;
use Magekwik\FitCheck\Config\Config;
use Magekwik\FitCheck\Data\DataPaths;
use Magekwik\FitCheck\Data\EolData;
use Magekwik\FitCheck\Data\Matrix;
use Magekwik\FitCheck\Data\MatrixLoader;
use Magekwik\FitCheck\Detect\MagentoInfo;
use Magekwik\FitCheck\Detect\RepoState;
use Magekwik\FitCheck\Detect\Stack\DetectionNotes;
use Magekwik\FitCheck\Detect\StackFact;
use Magekwik\FitCheck\Diff\LockDiff;
use Magekwik\FitCheck\Diff\StackDiff;
use Magekwik\FitCheck\Support\Clock;
use PHPUnit\Framework\TestCase;

/**
 * Builds contexts for check unit tests from small in-memory repos.
 */
abstract class CheckTestCase extends TestCase
{
    private static ?Matrix $matrix = null;

    protected static function matrix(): Matrix
    {
        return self::$matrix ??= (new MatrixLoader(DataPaths::bundledDir(), null))->load();
    }

    /**
     * @param list<array<string, mixed>> $packages lock entries
     * @param list<StackFact> $stack
     * @param array<string, string> $files
     * @param array<string, mixed>|null $composerJson
     */
    protected static function state(?string $magentoVersion, array $packages = [], array $stack = [], array $files = [], ?array $composerJson = null, bool $cloud = false, string $edition = 'open-source'): RepoState
    {
        $lockJson = ['content-hash' => null, 'packages' => $packages];
        if ($composerJson !== null) {
            $files['composer.json'] = (string) json_encode($composerJson);
        }

        return new RepoState(
            new ArraySource($files),
            $composerJson === null ? null : ComposerJson::parse((string) json_encode($composerJson)),
            Lock::parse((string) json_encode($lockJson)),
            true,
            $magentoVersion === null ? MagentoInfo::unknown() : new MagentoInfo($magentoVersion, $edition, null, 'magento/product-community-edition', $magentoVersion),
            $stack,
            $cloud,
            new DetectionNotes(),
        );
    }

    protected static function context(RepoState $state, ?RepoState $base = null, string $mode = 'scan', ?string $today = '2026-12-02', ?string $target = null, ?ReadinessSources $readiness = null, Config $config = new Config()): Context
    {
        if ($base !== null) {
            $mode = 'check';
        }

        return new Context(
            $mode,
            $state,
            $base,
            $base === null ? null : LockDiff::compare($base->lock, $state->lock),
            $base === null ? null : StackDiff::compare($base->stack, $state->stack),
            self::matrix(),
            EolData::bundled(),
            $config,
            Clock::date($today ?? '2026-12-02') ?? new \DateTimeImmutable(),
            $target,
            $readiness,
        );
    }

    /**
     * @return list<string> rule ids
     */
    protected static function rules(CheckInterface $check, Context $context): array
    {
        return array_map(static fn(Finding $f): string => $f->rule, $check->run($context));
    }

    /**
     * @return list<Finding>
     */
    protected static function findings(CheckInterface $check, Context $context, string $rule): array
    {
        return array_values(array_filter($check->run($context), static fn(Finding $f): bool => $f->rule === $rule));
    }

    protected static function fact(string $service, ?string $version, string $file = 'docker-compose.yml', string $env = 'unknown'): StackFact
    {
        return new StackFact($service, $version, $service . ':' . ($version ?? 'latest'), $file, 3, $env);
    }
}

<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Tests\Unit\Check;

use Magekwik\FitCheck\Check\MK003LockIntegrity;
use Magekwik\FitCheck\Composer\ComposerJson;
use Magekwik\FitCheck\Composer\ContentHash;
use Magekwik\FitCheck\Composer\Lock;
use Magekwik\FitCheck\Detect\RepoState;
use Magekwik\FitCheck\Tests\CheckTestCase;

final class MK003LockIntegrityTest extends CheckTestCase
{
    /**
     * @param array<string, mixed> $json
     * @param list<array<string, mixed>> $packages
     */
    private static function repo(array $json, array $packages, ?string $hash = 'auto'): RepoState
    {
        $state = self::state('2.4.7-p3', $packages, [], [], $json);
        $raw = (string) json_encode($json);
        $lock = Lock::parse((string) json_encode(['content-hash' => $hash === 'auto' ? ContentHash::compute($raw) : $hash, 'packages' => $packages]));

        return new RepoState($state->files, ComposerJson::parse($raw), $lock, true, $state->magento, [], false, $state->notes);
    }

    public function testConsistentLockPasses(): void
    {
        $state = self::repo(['require' => ['a/lib' => '^1.0', 'php' => '>=8.1', 'b/virtual' => '^2.0']], [
            ['name' => 'a/lib', 'version' => '1.2.0', 'require' => ['c/dep' => '^3.0', 'ext-json' => '*', 'd/replaced' => '^3.0']],
            ['name' => 'c/dep', 'version' => '3.1.0', 'replace' => ['d/replaced' => 'self.version']],
            ['name' => 'e/impl', 'version' => '1.0.0', 'provide' => ['b/virtual' => '2.0.0']],
        ]);
        self::assertSame([], self::rules(new MK003LockIntegrity(), self::context($state)));
    }

    public function testStaleHash(): void
    {
        $state = self::repo(['require' => ['a/lib' => '^1.0']], [['name' => 'a/lib', 'version' => '1.0.0']], 'd41d8cd98f00b204e9800998ecf8427e');
        self::assertSame(['MK003.stale-hash'], self::rules(new MK003LockIntegrity(), self::context($state)));
    }

    public function testHandEditedVersion(): void
    {
        $state = self::repo([], [
            ['name' => 'magento/framework', 'version' => '103.0.7-p3', 'require' => ['guzzlehttp/guzzle' => '^7.5']],
            ['name' => 'guzzlehttp/guzzle', 'version' => '6.5.8'],
        ]);
        $findings = self::findings(new MK003LockIntegrity(), self::context($state), 'MK003.unsatisfied');
        self::assertCount(1, $findings);
        self::assertSame('magento/framework 103.0.7-p3 requires guzzlehttp/guzzle ^7.5, but composer.lock has guzzlehttp/guzzle 6.5.8. Composer would never resolve this, so the lock was probably edited by hand or merged badly.', $findings[0]->message);
    }

    public function testProvidedVersionOutsideTheConstraint(): void
    {
        $state = self::repo([], [
            ['name' => 'a/lib', 'version' => '1.0.0', 'require' => ['psr/log-implementation' => '^3.0']],
            ['name' => 'b/logger', 'version' => '1.0.0', 'provide' => ['psr/log-implementation' => '1.0.0']],
        ]);
        self::assertSame(['MK003.unsatisfied'], self::rules(new MK003LockIntegrity(), self::context($state)));
    }

    public function testMagentoLinksAreLeftToMk004AndMk005(): void
    {
        $state = self::repo([], [
            ['name' => 'magento/product-community-edition', 'version' => '2.4.7-p3', 'type' => 'metapackage', 'require' => ['magento/module-catalog' => '104.0.7-p2']],
            ['name' => 'magento/module-catalog', 'version' => '104.0.7-p4', 'type' => 'magento2-module'],
            ['name' => 'smile/elasticsuite', 'version' => '2.10.37', 'type' => 'magento2-module', 'require' => ['magento/framework' => '>=103.0.0 <103.0.6']],
            ['name' => 'magento/framework', 'version' => '103.0.7-p3', 'type' => 'magento2-library'],
        ]);
        self::assertSame([], self::rules(new MK003LockIntegrity(), self::context($state)));
    }

    public function testMissingRootRequirement(): void
    {
        $state = self::repo(['require' => ['a/lib' => '^1.0'], 'require-dev' => ['b/tool' => '^2.0']], [['name' => 'a/lib', 'version' => '1.0.0']]);
        $findings = self::findings(new MK003LockIntegrity(), self::context($state), 'MK003.missing');
        self::assertSame('b/tool', $findings[0]->subject['name']);
    }

    public function testNoLock(): void
    {
        $base = self::state('2.4.7-p3', [], [], [], ['require' => []]);
        $state = new RepoState($base->files, $base->composerJson, null, false, $base->magento, [], false, $base->notes);
        self::assertSame(['MK003.no-lock'], self::rules(new MK003LockIntegrity(), self::context($state)));
    }

    public function testDevVersionsAreSkipped(): void
    {
        $state = self::repo([], [
            ['name' => 'a/lib', 'version' => '1.0.0', 'require' => ['b/dep' => '^2.0']],
            ['name' => 'b/dep', 'version' => 'dev-main'],
        ]);
        self::assertSame([], self::rules(new MK003LockIntegrity(), self::context($state)));
    }
}

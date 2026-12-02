<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Tests\Unit\Repo;

use Magekwik\FitCheck\Repo\BaseResolver;
use Magekwik\FitCheck\Repo\DirectorySource;
use Magekwik\FitCheck\Repo\GitException;
use Magekwik\FitCheck\Repo\GitSource;
use Magekwik\FitCheck\Repo\PathFilter;
use Magekwik\FitCheck\Tests\TempDir;
use PHPUnit\Framework\TestCase;

final class BaseResolverTest extends TestCase
{
    use TempDir;

    public function testBaseDirWins(): void
    {
        $dir = $this->tempDir();
        $spec = (new BaseResolver())->resolve($dir, 'origin/main', null, $dir, new PathFilter(), []);
        self::assertInstanceOf(DirectorySource::class, $spec->files);
    }

    public function testBaseLockAloneHasNoFiles(): void
    {
        $dir = $this->tempDir();
        file_put_contents($dir . '/base.lock', '{"packages": []}');
        $spec = (new BaseResolver())->resolve($dir, null, $dir . '/base.lock', null, new PathFilter(), []);
        self::assertNull($spec->files);
        self::assertSame('{"packages": []}', $spec->lock);
    }

    public function testFallsBackToTheCiTargetBranch(): void
    {
        $dir = $this->tempDir();
        GitSource::git($dir, ['init', '-q']);
        $this->expectException(GitException::class);
        $this->expectExceptionMessage('origin/develop');
        (new BaseResolver())->resolve($dir, null, null, null, new PathFilter(), ['CI_MERGE_REQUEST_TARGET_BRANCH_NAME' => 'develop']);
    }

    public function testNoBaseIsAUsageError(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new BaseResolver())->resolve($this->tempDir(), null, null, null, new PathFilter(), []);
    }
}

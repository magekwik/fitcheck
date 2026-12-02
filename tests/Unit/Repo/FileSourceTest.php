<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Tests\Unit\Repo;

use Magekwik\FitCheck\Repo\DirectorySource;
use Magekwik\FitCheck\Repo\GitException;
use Magekwik\FitCheck\Repo\GitSource;
use Magekwik\FitCheck\Repo\PathFilter;
use Magekwik\FitCheck\Tests\TempDir;
use PHPUnit\Framework\TestCase;

final class FileSourceTest extends TestCase
{
    use TempDir;

    private function tree(): string
    {
        $dir = $this->tempDir();
        foreach (['composer.json' => '{}', 'docker/php/Dockerfile' => 'FROM php:8.3', 'vendor/x/Dockerfile' => 'FROM php:7', 'dev/tools/Dockerfile' => 'FROM php:7', '.github/workflows/ci.yml' => 'on: push'] as $path => $content) {
            @mkdir(dirname($dir . '/' . $path), 0o777, true);
            file_put_contents($dir . '/' . $path, $content);
        }

        return $dir;
    }

    public function testDirectorySourceSkipsVendorAndExcludedPaths(): void
    {
        $source = new DirectorySource($this->tree(), new PathFilter(['dev/**']));
        self::assertSame(['.github/workflows/ci.yml', 'composer.json', 'docker/php/Dockerfile'], $source->files());
        self::assertSame('FROM php:8.3', $source->read('docker/php/Dockerfile'));
        self::assertNull($source->read('missing'));
    }

    public function testGitSourceReadsAnotherRef(): void
    {
        $dir = $this->tree();
        $git = static fn(string ...$args) => GitSource::git($dir, $args);
        $git('init', '-q');
        $git('-c', 'user.email=t@example.com', '-c', 'user.name=t', 'add', '-A');
        $git('-c', 'user.email=t@example.com', '-c', 'user.name=t', 'commit', '-qm', 'base');
        file_put_contents($dir . '/docker/php/Dockerfile', 'FROM php:8.4');

        $source = new GitSource($dir, 'HEAD');
        self::assertSame('FROM php:8.3', $source->read('docker/php/Dockerfile'));
        self::assertNull($source->read('nope.txt'));
        self::assertContains('docker/php/Dockerfile', $source->files());
        self::assertNotContains('vendor/x/Dockerfile', $source->files());
    }

    public function testMissingRefExplainsHowToFetchIt(): void
    {
        $dir = $this->tempDir();
        GitSource::git($dir, ['init', '-q']);
        $this->expectException(GitException::class);
        $this->expectExceptionMessage('git fetch origin main');
        GitSource::verifyRef($dir, 'origin/main');
    }

    public function testGlobMatching(): void
    {
        self::assertTrue(PathFilter::matches('dev/**', 'dev/tools/Dockerfile'));
        self::assertFalse(PathFilter::matches('dev/*', 'dev/tools/Dockerfile'));
        self::assertTrue(PathFilter::matches('*.yml', 'ci.yml'));
    }
}

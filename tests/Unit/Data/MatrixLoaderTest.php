<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Tests\Unit\Data;

use Magekwik\FitCheck\Data\DataException;
use Magekwik\FitCheck\Data\DataPaths;
use Magekwik\FitCheck\Data\MatrixLoader;
use Magekwik\FitCheck\Tests\TempDir;
use PHPUnit\Framework\TestCase;

final class MatrixLoaderTest extends TestCase
{
    use TempDir;

    private function writeCache(string $dir, string $generated, bool $valid = true): void
    {
        $data = json_decode((string) file_get_contents(DataPaths::bundledDir() . '/matrix.json'), true);
        self::assertIsArray($data);
        $data['generated'] = $generated;
        if (!$valid) {
            $data['versions']['2.4.9']['supported']['php'] = 'eight point five';
        }
        file_put_contents($dir . '/matrix.json', json_encode($data));
    }

    public function testUsesBundledDataWithoutACache(): void
    {
        $matrix = (new MatrixLoader(DataPaths::bundledDir(), null))->load();
        self::assertSame('bundled', $matrix->source);
        self::assertNotNull($matrix->version('2.4.8-p5'));
    }

    public function testPrefersANewerValidCache(): void
    {
        $dir = $this->tempDir();
        $this->writeCache($dir, '2099-01-01');
        $matrix = (new MatrixLoader(DataPaths::bundledDir(), $dir))->load();
        self::assertSame('cache', $matrix->source);
        self::assertSame('2099-01-01', $matrix->generated);
    }

    public function testIgnoresAnOlderCache(): void
    {
        $dir = $this->tempDir();
        $this->writeCache($dir, '2000-01-01');
        self::assertSame('bundled', (new MatrixLoader(DataPaths::bundledDir(), $dir))->load()->source);
    }

    public function testIgnoresAnInvalidCacheAndSaysSo(): void
    {
        $dir = $this->tempDir();
        $this->writeCache($dir, '2099-01-01', false);
        $loader = new MatrixLoader(DataPaths::bundledDir(), $dir);
        self::assertSame('bundled', $loader->load()->source);
        self::assertCount(1, $loader->notes);
    }

    public function testBrokenBundledDataIsAnError(): void
    {
        $dir = $this->tempDir();
        copy(DataPaths::bundledDir() . '/matrix.schema.json', $dir . '/matrix.schema.json');
        file_put_contents($dir . '/matrix.json', '{"schema": 2}');
        $this->expectException(DataException::class);
        (new MatrixLoader($dir, null))->load();
    }
}

<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Tests\Unit\Command;

use Magekwik\FitCheck\Application;
use Magekwik\FitCheck\Data\DataPaths;
use Magekwik\FitCheck\Tests\TempDir;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class DataUpdateCommandTest extends TestCase
{
    use TempDir;

    private ?string $xdg = null;

    protected function setUp(): void
    {
        $this->xdg = getenv('XDG_CACHE_HOME') === false ? null : (string) getenv('XDG_CACHE_HOME');
        putenv('XDG_CACHE_HOME');
    }

    protected function tearDown(): void
    {
        putenv($this->xdg === null ? 'XDG_CACHE_HOME' : 'XDG_CACHE_HOME=' . $this->xdg);
    }

    private function tester(string $command): CommandTester
    {
        return new CommandTester((new Application())->find($command));
    }

    public function testOfflineDataUpdateKeepsCurrentData(): void
    {
        $tester = $this->tester('data:update');
        self::assertSame(0, $tester->execute(['--offline' => true, '--working-dir' => $this->tempDir()]));
        self::assertStringContainsString('Offline: nothing downloaded', $tester->getDisplay());
    }

    public function testDataUpdateStoresAValidNewerMatrixInTheCache(): void
    {
        $dir = $this->tempDir();
        $data = json_decode((string) file_get_contents(DataPaths::bundledDir() . '/matrix.json'), true);
        self::assertIsArray($data);
        $data['generated'] = '2099-01-01';
        file_put_contents($dir . '/new.json', json_encode($data));
        $tester = $this->tester('data:update');
        self::assertSame(0, $tester->execute(['--url' => $dir . '/new.json', '--working-dir' => $dir]));
        self::assertFileExists($dir . '/.magekwik-fitcheck-cache/matrix.json');
        self::assertStringContainsString('It replaces the bundled data', $tester->getDisplay());
    }

    public function testDataUpdateRejectsInvalidData(): void
    {
        $dir = $this->tempDir();
        file_put_contents($dir . '/bad.json', '{"schema": 1}');
        $tester = $this->tester('data:update');
        self::assertSame(0, $tester->execute(['--url' => $dir . '/bad.json', '--working-dir' => $dir]), 'a bad download is not an error');
        self::assertFileDoesNotExist($dir . '/.magekwik-fitcheck-cache/matrix.json');
        self::assertSame(2, $this->tester('data:update')->execute(['--url' => 'http://insecure.example/matrix.json', '--working-dir' => $dir]));
    }
}

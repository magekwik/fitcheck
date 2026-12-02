<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Tests\Unit\Command;

use Magekwik\FitCheck\Application;
use Magekwik\FitCheck\Data\DataPaths;
use Magekwik\FitCheck\Tests\TempDir;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class DataAndInitCommandTest extends TestCase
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

    public function testInitWritesACommentedConfigWithoutGuessingAndPrintsTheSnippet(): void
    {
        $dir = $this->tempDir();
        mkdir($dir . '/.github/workflows', 0o777, true);
        file_put_contents($dir . '/docker-compose.yml', "services:\n  db:\n    image: mariadb:10.6\n");
        $tester = $this->tester('init');
        self::assertSame(0, $tester->execute(['--working-dir' => $dir], ['interactive' => false]));
        $config = (string) file_get_contents($dir . '/.magekwik-fitcheck.yml');
        self::assertStringContainsString('#     mariadb: "10.6"    # found in docker-compose.yml:3', $config);
        self::assertStringNotContainsString("\nenvironments:", $config, 'nothing is declared without a person typing it');
        self::assertStringContainsString('container: ghcr.io/magekwik/fitcheck:1', $tester->getDisplay());
        $loaded = (new \Magekwik\FitCheck\Config\ConfigLoader())->load($config);
        self::assertSame('blocked', $loaded->failOn);
    }

    public function testInitAsksForProductionVersions(): void
    {
        $dir = $this->tempDir();
        $tester = $this->tester('init');
        $tester->setInputs(['8.3', '10.11', '', '2.19', '', '', '', '', '']);
        self::assertSame(0, $tester->execute(['--working-dir' => $dir, '--platform' => 'gitlab']));
        $loaded = (new \Magekwik\FitCheck\Config\ConfigLoader())->load((string) file_get_contents($dir . '/.magekwik-fitcheck.yml'));
        self::assertSame(['php' => '8.3', 'mariadb' => '10.11', 'opensearch' => '2.19'], $loaded->environments['production']);
        self::assertStringContainsString('entrypoint: [""]', $tester->getDisplay());
    }

    public function testInitKeepsAnExistingConfig(): void
    {
        $dir = $this->tempDir();
        file_put_contents($dir . '/.magekwik-fitcheck.yml', "fail-on: review\n");
        $this->tester('init')->execute(['--working-dir' => $dir], ['interactive' => false]);
        self::assertSame("fail-on: review\n", file_get_contents($dir . '/.magekwik-fitcheck.yml'));
    }
}

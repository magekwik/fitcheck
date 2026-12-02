<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Tests\Unit\Command;

use Magekwik\FitCheck\Application;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class MatrixShowCommandTest extends TestCase
{
    private function show(array $input): CommandTester
    {
        $tester = new CommandTester((new Application())->find('matrix:show'));
        $tester->execute($input + ['--working-dir' => sys_get_temp_dir()]);

        return $tester;
    }

    public function testShowsAdobesValuesFor248p5(): void
    {
        $tester = $this->show(['version' => '2.4.8-p5']);
        self::assertSame(0, $tester->getStatusCode());
        $display = $tester->getDisplay();
        self::assertMatchesRegularExpression('/MariaDB\s+\|\s+11\.4, 11\.8/', $display);
        self::assertMatchesRegularExpression('/PHP\s+\|\s+8\.4, 8\.3/', $display);
        self::assertStringContainsString('standard support ends 2028-05-31', $display);
    }

    public function testResolvesMageOsVersions(): void
    {
        $display = $this->show(['version' => '2.3.0'])->getDisplay();
        self::assertStringContainsString('Mage-OS 2.3.0 tracks Magento Open Source 2.4.8-p5', $display);
    }

    public function testUnknownVersionIsAUsageError(): void
    {
        self::assertSame(2, $this->show(['version' => '9.9.9'])->getStatusCode());
    }
}

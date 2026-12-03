<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Tests\Unit;

use Magekwik\FitCheck\Application;
use PHPUnit\Framework\TestCase;

final class ApplicationTest extends TestCase
{
    public function testVersionFallsBackToDevOutsideAPhar(): void
    {
        self::assertSame('dev', Application::version());
    }

    public function testNameIsTheProductName(): void
    {
        self::assertSame('MageKwik FitCheck', (new Application())->getName());
    }
}

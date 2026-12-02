<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Tests\Unit\Report\Platform;

use Magekwik\FitCheck\Command\UsageException;
use Magekwik\FitCheck\Report\ReporterRegistry;
use PHPUnit\Framework\TestCase;

final class AutoReporterTest extends TestCase
{
    public function testDetectsThePlatform(): void
    {
        self::assertSame('github', ReporterRegistry::detect(['GITHUB_ACTIONS' => 'true']));
        self::assertSame('gitlab', ReporterRegistry::detect(['GITLAB_CI' => 'true']));
        self::assertSame('bitbucket', ReporterRegistry::detect(['BITBUCKET_BUILD_NUMBER' => '5']));
        self::assertSame('text', ReporterRegistry::detect(['CI' => 'true']));
    }

    public function testAutoResolvesAndPlatformReportersRefuseFiles(): void
    {
        $selected = (new ReporterRegistry())->select(['auto', 'json'], 'report.json', ['GITLAB_CI' => 'true']);
        self::assertSame('gitlab', $selected[0][0]->name());
        self::assertSame('report.json', $selected[1][1], '--output goes to the last file reporter');
        $this->expectException(UsageException::class);
        (new ReporterRegistry())->select(['github:x.txt'], null, []);
    }
}

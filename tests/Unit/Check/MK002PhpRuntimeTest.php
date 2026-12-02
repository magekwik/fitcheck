<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Tests\Unit\Check;

use Magekwik\FitCheck\Check\MK002PhpRuntime;
use Magekwik\FitCheck\Tests\CheckTestCase;

final class MK002PhpRuntimeTest extends CheckTestCase
{
    private const PACKAGES = [
        ['name' => 'magento/framework', 'version' => '103.0.8-p3', 'require' => ['php' => '~8.2.0||~8.3.0||~8.4.0']],
        ['name' => 'acme/old', 'version' => '1.0.0', 'require' => ['php' => '~8.1.0||~8.2.0||~8.3.0']],
        ['name' => 'acme/patched', 'version' => '1.0.0', 'require' => ['php' => '>=8.3.4']],
    ];

    public function testAllowedPhpPasses(): void
    {
        $state = self::state('2.4.8-p3', self::PACKAGES, [self::fact('php', '8.3', '.github/workflows/ci.yml', 'ci')]);
        self::assertSame([], self::rules(new MK002PhpRuntime(), self::context($state)), 'a minor-only version passes when a late patch would');
    }

    public function testCiPhpOutsideAPackageConstraintIsAnError(): void
    {
        $state = self::state('2.4.8-p3', self::PACKAGES, [self::fact('php', '8.4', '.github/workflows/ci.yml', 'ci')]);
        $findings = self::findings(new MK002PhpRuntime(), self::context($state), 'MK002.php-unsupported');
        self::assertCount(1, $findings);
        self::assertSame('error', $findings[0]->severity);
        self::assertSame('1 package does not allow PHP 8.4', $findings[0]->title);
        self::assertSame(['acme/old'], $findings[0]->subject['packages']);
    }

    public function testLocalOnlyIsAWarning(): void
    {
        $state = self::state('2.4.8-p3', self::PACKAGES, [self::fact('php', '8.4', '.php-version', 'local')]);
        self::assertSame('warning', self::findings(new MK002PhpRuntime(), self::context($state), 'MK002.php-unsupported')[0]->severity);
    }

    public function testPlatformDrift(): void
    {
        $state = self::state('2.4.7-p3', [], [self::fact('php', '8.1.0', 'composer.json', 'platform'), self::fact('php', '8.3')]);
        self::assertSame(['MK002.platform-drift'], self::rules(new MK002PhpRuntime(), self::context($state)));
        $same = self::state('2.4.7-p3', [], [self::fact('php', '8.3.0', 'composer.json', 'platform'), self::fact('php', '8.3')]);
        self::assertSame([], self::rules(new MK002PhpRuntime(), self::context($same)));
    }

    public function testExtensionsAreOnlyCheckedWhenDeclared(): void
    {
        $packages = [['name' => 'acme/ext', 'version' => '1.0.0', 'require' => ['ext-sodium' => '>=2.0', 'ext-intl' => '*']]];
        $declared = self::state('2.4.7-p3', $packages, [self::fact('php', '8.3')], [], ['config' => ['platform' => ['ext-sodium' => '1.0.0']]]);
        self::assertSame(['MK002.ext-unsatisfied'], self::rules(new MK002PhpRuntime(), self::context($declared)));
        $undeclared = self::state('2.4.7-p3', $packages, [self::fact('php', '8.3')], [], ['require' => []]);
        self::assertSame([], self::rules(new MK002PhpRuntime(), self::context($undeclared)));
    }
}

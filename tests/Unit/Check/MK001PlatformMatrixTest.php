<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Tests\Unit\Check;

use Magekwik\FitCheck\Check\MK001PlatformMatrix;
use Magekwik\FitCheck\Tests\CheckTestCase;

final class MK001PlatformMatrixTest extends CheckTestCase
{
    public function testSupportedStackPasses(): void
    {
        $state = self::state('2.4.7-p3', [], [self::fact('php', '8.3'), self::fact('mariadb', '10.6.21'), self::fact('opensearch', '2.12.0')]);
        self::assertSame([], self::rules(new MK001PlatformMatrix(), self::context($state)));
    }

    public function testUnsupportedDatabaseIsAnError(): void
    {
        $state = self::state('2.4.7-p3', [], [self::fact('php', '8.3'), self::fact('mariadb', '11.6')]);
        $findings = self::findings(new MK001PlatformMatrix(), self::context($state), 'MK001.unsupported');
        self::assertCount(1, $findings);
        self::assertSame('error', $findings[0]->severity);
        self::assertSame('MariaDB 11.6 in docker-compose.yml line 3 is not supported by Magento 2.4.7-p3. Supported: 10.6 (on-premises).', $findings[0]->message);
    }

    public function testLocalFilesAreOneLevelLower(): void
    {
        $state = self::state('2.4.7-p3', [], [self::fact('php', '8.3'), self::fact('mariadb', '11.6', 'docker-compose.override.yml', 'local'), self::fact('nginx', '1.27', 'docker-compose.override.yml', 'local')]);
        $severities = array_map(static fn($f) => $f->severity, self::findings(new MK001PlatformMatrix(), self::context($state), 'MK001.unsupported'));
        self::assertSame(['warning', 'info'], $severities);
    }

    public function testNotSupportedServiceIsAMismatch(): void
    {
        $state = self::state('2.4.7-p10', [], [self::fact('php', '8.3'), self::fact('mysql', '8.0')]);
        $findings = self::findings(new MK001PlatformMatrix(), self::context($state), 'MK001.unsupported');
        self::assertStringContainsString('Adobe does not support MySQL with Magento 2.4.7-p10', $findings[0]->message);
    }

    public function testOverriddenServiceSaysWhyAndWhatAdobePrints(): void
    {
        $state = self::state('2.4.7-p9', [], [self::fact('php', '8.3'), self::fact('elasticsearch', '8.17')]);
        $findings = self::findings(new MK001PlatformMatrix(), self::context($state), 'MK001.unsupported');
        self::assertCount(1, $findings);
        self::assertSame('error', $findings[0]->severity);
        self::assertSame(
            'Elasticsearch 8.17 in docker-compose.yml line 3 is not supported by Magento 2.4.7-p9 (on-premises). '
            . 'Adobe\'s table lists 7.17, 8, but FitCheck treats Elasticsearch as not supported on this release: '
            . 'Elasticsearch 7.17 reached end of support on 15 January 2026, and Adobe validates OpenSearch for this release.',
            $findings[0]->message,
        );
    }

    public function testOpenSearchPassesWhereElasticsearchIsOverridden(): void
    {
        $state = self::state('2.4.7-p9', [], [self::fact('php', '8.3'), self::fact('mariadb', '10.11'), self::fact('opensearch', '2.19.1')]);
        self::assertSame([], self::rules(new MK001PlatformMatrix(), self::context($state)));
    }

    public function testServicesTheMatrixDoesNotListAreIgnored(): void
    {
        $state = self::state('2.4.9', [], [self::fact('php', '8.5'), self::fact('elasticsearch', '7.17')]);
        self::assertSame([], self::rules(new MK001PlatformMatrix(), self::context($state)));
    }

    public function testInstallableButUnsupportedPhpIsAWarning(): void
    {
        $framework = ['name' => 'magento/framework', 'version' => '103.0.9', 'require' => ['php' => '~8.3.0||~8.4.0||~8.5.0']];
        $state = self::state('2.4.9', [$framework], [self::fact('php', '8.4')]);
        $findings = self::findings(new MK001PlatformMatrix(), self::context($state), 'MK001.unsupported');
        self::assertSame('warning', $findings[0]->severity);
        self::assertStringContainsString('Composer will install on this PHP version, but Adobe does not list it as supported', $findings[0]->message);
    }

    public function testUnpinnedAndImpreciseTags(): void
    {
        $state = self::state('2.4.7-p3', [], [self::fact('php', '8.3'), self::fact('mariadb', null), self::fact('opensearch', '2')]);
        self::assertSame(['MK001.unpinned', 'MK001.imprecise'], self::rules(new MK001PlatformMatrix(), self::context($state)));
    }

    public function testUnknownVersionStopsTheCheck(): void
    {
        $state = self::state('2.4.10-alpha1', [], [self::fact('php', '8.4'), self::fact('mariadb', '99')]);
        self::assertSame(['MK001.unknown-version'], self::rules(new MK001PlatformMatrix(), self::context($state)));
        self::assertSame(['MK001.unknown-version'], self::rules(new MK001PlatformMatrix(), self::context(self::state(null, [], [self::fact('php', '8.3')]))));
    }

    public function testNoPhpRuntimeIsReview(): void
    {
        $state = self::state('2.4.7-p3', [], [self::fact('php', '8.1.0', 'composer.json', 'platform')]);
        self::assertSame(['MK001.no-stack'], self::rules(new MK001PlatformMatrix(), self::context($state)));
    }

    public function testCloudReposUseTheCloudTable(): void
    {
        $state = self::state('2.4.9', [], [self::fact('php', '8.5', '.magento.app.yaml', 'production'), self::fact('mariadb', '11.8', '.magento/services.yaml', 'production')], cloud: true);
        self::assertSame([], self::rules(new MK001PlatformMatrix(), self::context($state)), 'Cloud lists MariaDB 11.8 for 2.4.9');
        $onPrem = self::state('2.4.9', [], [self::fact('php', '8.5'), self::fact('mariadb', '11.8')]);
        self::assertSame(['MK001.unsupported'], self::rules(new MK001PlatformMatrix(), self::context($onPrem)));
    }
}

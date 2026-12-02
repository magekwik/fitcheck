<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Tests\Unit\Check;

use Magekwik\FitCheck\Check\MK006SupportStatus;
use Magekwik\FitCheck\Tests\CheckTestCase;

final class MK006SupportStatusTest extends CheckTestCase
{
    public function testSupportedLinePasses(): void
    {
        $state = self::state('2.4.8-p3', [], [self::fact('php', '8.3')]);
        self::assertSame([], self::rules(new MK006SupportStatus(), self::context($state)));
    }

    public function testEndedStandardSupportIsAWarning(): void
    {
        $state = self::state('2.4.6-p13', [], [self::fact('php', '8.2')]);
        $finding = self::findings(new MK006SupportStatus(), self::context($state), 'MK006.magento-eol')[0];
        self::assertSame('Magento 2.4.6 standard support ended on 11 Aug 2026', $finding->title);
        self::assertStringContainsString('published for Adobe Commerce', $finding->message, 'Open Source gets wording that says the dates are Adobe Commerce\'s');
        self::assertStringContainsString('Extended support, for Adobe Commerce customers only, runs until 31 Aug 2027', $finding->message);
    }

    public function testCommerceWording(): void
    {
        $state = self::state('2.4.6-p13', [], [self::fact('php', '8.2')], edition: 'commerce');
        $finding = self::findings(new MK006SupportStatus(), self::context($state), 'MK006.magento-eol')[0];
        self::assertStringStartsWith('Under Adobe\'s lifecycle policy, standard support for 2.4.6 ended', $finding->message);
    }

    public function testEndingWithin180DaysIsInfo(): void
    {
        $state = self::state('2.4.7-p3', [], [self::fact('php', '8.3')]);
        self::assertSame(['MK006.magento-eol-soon'], self::rules(new MK006SupportStatus(), self::context($state)));
        self::assertSame([], self::rules(new MK006SupportStatus(), self::context($state, today: '2026-11-01')), '211 days out is not soon');
    }

    public function testPhpPastSecuritySupport(): void
    {
        $state = self::state('2.4.8-p3', [], [self::fact('php', '8.1', '.github/workflows/ci.yml', 'ci'), self::fact('php', '8.1', '.php-version', 'local')]);
        self::assertSame(['MK006.php-eol'], self::rules(new MK006SupportStatus(), self::context($state)));
        $local = self::state('2.4.8-p3', [], [self::fact('php', '8.1', '.php-version', 'local')]);
        self::assertSame([], self::rules(new MK006SupportStatus(), self::context($local)));
    }

    public function testServiceEndOfSupportFromAdobesNotes(): void
    {
        $state = self::state('2.4.7-p9', [], [self::fact('php', '8.3'), self::fact('mysql', '8.0.36')]);
        self::assertContains('MK006.service-eol', self::rules(new MK006SupportStatus(), self::context($state)));
        $notListed = self::state('2.4.8-p3', [], [self::fact('php', '8.3'), self::fact('mysql', '8.0.36')]);
        self::assertNotContains('MK006.service-eol', self::rules(new MK006SupportStatus(), self::context($notListed)));
    }
}

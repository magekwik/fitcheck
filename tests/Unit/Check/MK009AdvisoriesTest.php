<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Tests\Unit\Check;

use Magekwik\FitCheck\Check\Advisories\AdvisorySource;
use Magekwik\FitCheck\Check\MK009Advisories;
use Magekwik\FitCheck\Tests\CheckTestCase;

final class MK009AdvisoriesTest extends CheckTestCase
{
    private static function source(?array $data): AdvisorySource
    {
        return new class ($data) implements AdvisorySource {
            public function __construct(private readonly ?array $data) {}

            public function advisories(array $packages): ?array
            {
                return $this->data;
            }
        };
    }

    public function testAdvisoryOnAChangedPackage(): void
    {
        $base = self::state('2.4.7-p3', [['name' => 'guzzlehttp/guzzle', 'version' => '7.9.0'], ['name' => 'acme/old', 'version' => '1.0.0', 'abandoned' => true]]);
        $head = self::state('2.4.7-p3', [['name' => 'guzzlehttp/guzzle', 'version' => '7.15.1'], ['name' => 'acme/old', 'version' => '1.0.0', 'abandoned' => true]]);
        $source = self::source(['guzzlehttp/guzzle' => [['title' => 'Host bypass', 'affected' => '>=8.0.0,<8.0.1|<7.15.2', 'link' => 'https://example.com', 'cve' => 'CVE-2026-1', 'severity' => 'high']]]);
        self::assertSame(['MK009.advisory'], self::rules(new MK009Advisories($source), self::context($head, $base)), 'unchanged abandoned packages are left to scan');
    }

    public function testFixedVersionAndAbandonedInScan(): void
    {
        $state = self::state('2.4.7-p3', [['name' => 'guzzlehttp/guzzle', 'version' => '7.15.2'], ['name' => 'acme/old', 'version' => '1.0.0', 'abandoned' => 'acme/new']]);
        $source = self::source(['guzzlehttp/guzzle' => [['title' => 'x', 'affected' => '<7.15.2', 'link' => null, 'cve' => null, 'severity' => null]]]);
        self::assertSame(['MK009.abandoned'], self::rules(new MK009Advisories($source), self::context($state)));
    }

    public function testOfflineSkipsAdvisoriesAndUnreachableSaysSo(): void
    {
        $state = self::state('2.4.7-p3', [['name' => 'guzzlehttp/guzzle', 'version' => '7.0.0']]);
        self::assertSame([], self::rules(new MK009Advisories(null), self::context($state)));
        self::assertSame(['MK009.unavailable'], self::rules(new MK009Advisories(self::source(null)), self::context($state)));
    }
}

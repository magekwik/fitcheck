<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Tests\Unit\Report;

use Magekwik\FitCheck\Check\Finding;
use Magekwik\FitCheck\Detect\MagentoInfo;
use Magekwik\FitCheck\Report\MarkdownReporter;
use Magekwik\FitCheck\Report\Report;
use PHPUnit\Framework\TestCase;

final class MarkdownReporterTest extends TestCase
{
    /**
     * @param list<Finding> $findings
     */
    private static function report(string $verdict, array $findings): Report
    {
        return new Report('scan', $verdict, $findings, [], new MagentoInfo('2.4.7-p3', 'open-source', null, 'x'), null, '2026-12-02', 'bundled', false, [], null, 0, [], '2026-12-02T00:00:00Z');
    }

    public function testSafeWithNoFindingsIsOneLine(): void
    {
        self::assertSame("<!-- magekwik-fitcheck -->\nFitCheck: Safe · Magento Open Source 2.4.7-p3 · matrix data 2026-12-02\n", (new MarkdownReporter())->render(self::report('safe', []), false));
    }

    public function testPlainFormForBitbucketHasNoHtml(): void
    {
        $findings = [new Finding('MK001', 'MK001.unsupported', 'error', 'MariaDB 11.6 is not supported', 'm', [], Finding::location('docker-compose.yml', 7), 'Pin the image.')];
        $markdown = (new MarkdownReporter(false))->render(self::report('blocked', $findings), false);
        self::assertStringStartsWith("[//]: # (magekwik-fitcheck)\n### FitCheck: Blocked\n", $markdown);
        self::assertStringContainsString('**How to fix**', $markdown);
        self::assertStringContainsString('_Checked by FitCheck ', $markdown);
        self::assertDoesNotMatchRegularExpression('/<\/?(details|summary|sub)\b|<!--/', $markdown);
        self::assertStringNotContainsString("\n\n\n", $markdown);
        self::assertTrue(MarkdownReporter::isOwnComment($markdown));
        self::assertTrue(MarkdownReporter::isOwnComment("<!-- magekwik-fitcheck -->\nold"), 'comments from 1.1.1 and earlier are still updated');
        self::assertSame("[//]: # (magekwik-fitcheck)\nFitCheck: Safe · Magento Open Source 2.4.7-p3 · matrix data 2026-12-02\n", (new MarkdownReporter(false))->render(self::report('safe', []), false));
    }

    public function testTableIsLimitedTo20Rows(): void
    {
        $findings = [];
        for ($i = 0; $i < 25; $i++) {
            $findings[] = new Finding('MK002', 'MK002.php-unsupported', 'error', "Problem $i | pipe", 'm', ['n' => $i], Finding::location('a.yml', $i), 'f');
        }
        $markdown = (new MarkdownReporter())->render(self::report('blocked', $findings), false);
        self::assertSame(20, substr_count($markdown, '| Error | MK002 |'));
        self::assertStringContainsString('5 more in the JSON report', $markdown);
        self::assertStringContainsString('Problem 0 \| pipe', $markdown, 'pipes are escaped');
    }

    public function testLongReportsAreCutBelowTheCommentLimit(): void
    {
        $findings = [];
        for ($i = 0; $i < 20; $i++) {
            $findings[] = new Finding('MK002', 'MK002.php-unsupported', 'error', str_repeat('x', 4000) . $i, 'm', ['n' => $i], null, str_repeat('fix ', 1000) . $i);
        }
        $markdown = (new MarkdownReporter())->render(self::report('blocked', $findings), false);
        self::assertLessThanOrEqual(MarkdownReporter::MAX_LENGTH, strlen($markdown));
        self::assertStringContainsString('Report cut to fit the comment size limit', $markdown);
    }
}

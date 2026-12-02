<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Report;

use Magekwik\FitCheck\Application;
use Magekwik\FitCheck\Check\Finding;
use Magekwik\FitCheck\Check\Severity;
use Magekwik\FitCheck\Support\Json;
use Magekwik\FitCheck\Verdict\Verdict;

/**
 * Markdown for PR comments and job summaries (docs/06-output-contract.md).
 */
final class MarkdownReporter implements ReporterInterface
{
    public const MARKER = '<!-- magekwik-fitcheck -->';
    public const MAX_ROWS = 20;
    /** Below GitHub's 65,536 character comment limit, the smallest of the three hosts' limits we know of. */
    public const MAX_LENGTH = 60000;

    public function name(): string
    {
        return 'markdown';
    }

    public function render(Report $report, bool $decorated): string
    {
        $verdict = Verdict::label($report->verdict);
        if ($report->verdict === Verdict::SAFE && $report->findings === []) {
            return sprintf("%s\nMagekwik FitCheck: Safe · %s · matrix data %s\n", self::MARKER, $report->magento->label(), $report->matrixGenerated);
        }

        $out = [self::MARKER, sprintf('### Magekwik FitCheck: %s', $verdict), '', self::escape($report->summaryParts()), ''];
        if ($report->baseMagento !== null && $report->baseMagento->version !== $report->magento->version) {
            $out[] = sprintf('Base branch: %s', self::escape($report->baseMagento->label()));
            $out[] = '';
        }

        $primary = $report->primaryFindings();
        if ($primary !== []) {
            array_push($out, ...$this->table($primary));
            $out[] = '';
            array_push($out, ...$this->fixes($primary));
        } elseif ($report->mode === 'check') {
            $out[] = 'This change introduces no new problems.';
            $out[] = '';
        }

        $existing = $report->existingFindings();
        if ($existing !== []) {
            $out[] = sprintf('<details><summary>Already present on the base branch (%d)</summary>', count($existing));
            $out[] = '';
            $out[] = 'Not caused by this change. Errors here count as Review, not Blocked' . ($report->strict ? ' (except with --strict).' : '.');
            $out[] = '';
            array_push($out, ...$this->table($existing));
            $out[] = '';
            $out[] = '</details>';
            $out[] = '';
        }
        if ($report->ignored !== []) {
            $out[] = sprintf('<details><summary>Ignored by .magekwik-fitcheck.yml (%d)</summary>', count($report->ignored));
            $out[] = '';
            foreach ($report->ignored as $ignored) {
                $out[] = sprintf('- **%s** %s. Reason: %s', self::escape((Json::string($ignored['check'] ?? null) ?? '')), self::escape((Json::string($ignored['title'] ?? null) ?? '')), self::escape((Json::string($ignored['reason'] ?? null) ?? '')));
            }
            $out[] = '';
            $out[] = '</details>';
            $out[] = '';
        }
        $out[] = sprintf('<sub>Checked by magekwik-fitcheck %s. Runs in your CI; no code leaves your runner.</sub>', Application::version());

        $text = implode("\n", $out) . "\n";
        if (strlen($text) > self::MAX_LENGTH) {
            $note = "\n\n_Report cut to fit the comment size limit. The full report is in the JSON output._\n";
            $text = substr($text, 0, self::MAX_LENGTH - strlen($note)) . $note;
        }

        return $text;
    }

    /**
     * @param list<Finding> $findings
     * @return list<string>
     */
    private function table(array $findings): array
    {
        $rows = ['| | Check | Finding | Where |', '| --- | --- | --- | --- |'];
        foreach (array_slice($findings, 0, self::MAX_ROWS) as $finding) {
            $where = $finding->where();
            $rows[] = sprintf(
                '| %s | %s | %s | %s |',
                Severity::label($finding->severity),
                $finding->check,
                self::escape($finding->title),
                $where === null ? '' : '`' . str_replace('`', "'", $where) . '`',
            );
        }
        if (count($findings) > self::MAX_ROWS) {
            $rows[] = '';
            $rows[] = sprintf('%d more in the JSON report (--reporter=json).', count($findings) - self::MAX_ROWS);
        }

        return $rows;
    }

    /**
     * @param list<Finding> $findings
     * @return list<string>
     */
    private function fixes(array $findings): array
    {
        $out = ['<details><summary>How to fix</summary>', ''];
        $seen = [];
        foreach (array_slice($findings, 0, self::MAX_ROWS) as $finding) {
            $key = $finding->rule . '|' . $finding->fix;
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $fix = self::escape($finding->fix);
            if (str_contains($finding->fix, "\n")) {
                [$first, $rest] = explode("\n", $finding->fix, 2);
                $fix = self::escape($first) . "\n\n```yaml\n" . $rest . "\n```";
            }
            $out[] = sprintf('**%s** %s %s [Docs](%s)', $finding->check, self::escape($finding->title) . '.', $fix, $finding->docsUrl());
            $out[] = '';
        }
        $out[] = '</details>';
        $out[] = '';

        return $out;
    }

    private static function escape(string $text): string
    {
        return str_replace(['|', '<', '>'], ['\\|', '&lt;', '&gt;'], $text);
    }
}

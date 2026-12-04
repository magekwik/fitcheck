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
    /** Bitbucket shows HTML comments as text; a Markdown link reference definition renders as nothing. */
    public const PLAIN_MARKER = '[//]: # (magekwik-fitcheck)';
    public const MAX_ROWS = 20;
    /** Below GitHub's 65,536 character comment limit, the smallest of the three hosts' limits we know of. */
    public const MAX_LENGTH = 60000;

    /**
     * @param bool $html false for hosts that show HTML as text (Bitbucket): no <details>, <sub> or HTML comment.
     */
    public function __construct(private readonly bool $html = true) {}

    /** True when a comment body was written by this reporter, in either form. */
    public static function isOwnComment(string $body): bool
    {
        return str_contains($body, self::MARKER) || str_contains($body, self::PLAIN_MARKER);
    }

    public function name(): string
    {
        return 'markdown';
    }

    public function render(Report $report, bool $decorated): string
    {
        $verdict = Verdict::label($report->verdict);
        if ($report->verdict === Verdict::SAFE) {
            return $this->safe($report);
        }

        $out = [$this->marker(), sprintf('### FitCheck: %s', $verdict), '', self::escape($report->summaryParts()), ''];
        if ($report->baseMagento !== null && $report->baseMagento->version !== $report->magento->version) {
            $out[] = sprintf('Base branch: %s', self::escape($report->baseMagento->label()));
            $out[] = '';
        }

        $primary = [];
        $notes = [];
        foreach ($report->primaryFindings() as $finding) {
            if ($finding->severity === Severity::INFO && !str_starts_with($finding->check, 'MK')) {
                $notes[] = $finding;
            } else {
                $primary[] = $finding;
            }
        }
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
            $out[] = $this->open(sprintf('Already present on the base branch (%d)', count($existing)));
            $out[] = '';
            $out[] = 'Not caused by this change. Errors here count as Review, not Blocked' . ($report->strict ? ' (except with --strict).' : '.');
            $out[] = '';
            array_push($out, ...$this->table($existing));
            $out[] = '';
            $out[] = $this->close();
            $out[] = '';
        }
        if ($notes !== []) {
            $out[] = $this->open(sprintf('Notes (%d)', count($notes)));
            $out[] = '';
            foreach ($notes as $note) {
                $out[] = sprintf('- **%s** %s. %s', $note->check, self::escape($note->title), self::escape(explode("\n", $note->fix)[0]));
            }
            $out[] = '';
            $out[] = $this->close();
            $out[] = '';
        }
        if ($report->ignored !== []) {
            $out[] = $this->open(sprintf('Ignored by .magekwik-fitcheck.yml (%d)', count($report->ignored)));
            $out[] = '';
            foreach ($report->ignored as $ignored) {
                $out[] = sprintf('- **%s** %s. Reason: %s', self::escape((Json::string($ignored['check'] ?? null) ?? '')), self::escape((Json::string($ignored['title'] ?? null) ?? '')), self::escape((Json::string($ignored['reason'] ?? null) ?? '')));
            }
            $out[] = '';
            $out[] = $this->close();
            $out[] = '';
        }
        $footer = sprintf('Checked by FitCheck %s. Runs in your CI; no code leaves your runner.', Application::version());
        $out[] = $this->html ? '<sub>' . $footer . '</sub>' : '_' . $footer . '_';

        $text = implode("\n", $out) . "\n";
        if (!$this->html) {
            $text = (string) preg_replace("/\n{3,}/", "\n\n", $text);
        }
        if (strlen($text) > self::MAX_LENGTH) {
            $note = "\n\n_Report cut to fit the comment size limit. The full report is in the JSON output._\n";
            $text = substr($text, 0, self::MAX_LENGTH - strlen($note)) . $note;
        }

        return $text;
    }

    /**
     * Safe is one line. Notes (info findings) go in a collapsed section so a Safe PR stays quiet.
     */
    private function safe(Report $report): string
    {
        $line = sprintf("%s\nFitCheck: Safe · %s · matrix data %s", $this->marker(), self::escape($report->magento->label()), $report->matrixGenerated);
        if ($report->findings === [] && $report->ignored === []) {
            return $line . "\n";
        }
        $out = [$line, '', $this->open(sprintf('Notes (%d)', count($report->findings) + count($report->ignored))), ''];
        foreach ($report->ignored as $ignored) {
            $out[] = sprintf('- Ignored by .magekwik-fitcheck.yml: **%s** %s. Reason: %s', self::escape(Json::string($ignored['check'] ?? null) ?? ''), self::escape(Json::string($ignored['title'] ?? null) ?? ''), self::escape(Json::string($ignored['reason'] ?? null) ?? ''));
        }
        foreach (array_slice($report->findings, 0, self::MAX_ROWS) as $finding) {
            $out[] = sprintf('- **%s** %s. %s [Docs](%s)', $finding->check, self::escape($finding->title), self::escape(explode("\n", $finding->fix)[0]), $finding->docsUrl());
        }
        if (count($report->findings) > self::MAX_ROWS) {
            $out[] = sprintf('- %d more in the JSON report.', count($report->findings) - self::MAX_ROWS);
        }
        $out[] = '';
        $out[] = $this->close();

        return implode("\n", $out) . "\n";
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
        $out = [$this->open('How to fix'), ''];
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
        $out[] = $this->close();
        $out[] = '';

        return $out;
    }

    private function marker(): string
    {
        return $this->html ? self::MARKER : self::PLAIN_MARKER;
    }

    /** A collapsed section, or a bold label where HTML is not rendered. */
    private function open(string $summary): string
    {
        return $this->html ? sprintf('<details><summary>%s</summary>', $summary) : sprintf('**%s**', $summary);
    }

    private function close(): string
    {
        return $this->html ? '</details>' : '';
    }

    private static function escape(string $text): string
    {
        return str_replace(['|', '<', '>'], ['\\|', '&lt;', '&gt;'], $text);
    }
}

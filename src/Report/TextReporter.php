<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Report;

use Magekwik\FitCheck\Check\Finding;
use Magekwik\FitCheck\Check\Labels;
use Magekwik\FitCheck\Check\Severity;
use Magekwik\FitCheck\Detect\StackFact;
use Magekwik\FitCheck\Support\Json;
use Magekwik\FitCheck\Verdict\Verdict;
use Symfony\Component\Console\Formatter\OutputFormatter;

/**
 * Terminal output. Coloured when the terminal supports it (respects NO_COLOR and --no-ansi).
 */
final class TextReporter implements ReporterInterface
{
    private bool $decorated = false;

    public function name(): string
    {
        return 'text';
    }

    public function render(Report $report, bool $decorated): string
    {
        $this->decorated = $decorated;
        $out = [];
        $out[] = $this->style('Magekwik FitCheck: ' . Verdict::label($report->verdict), $this->verdictStyle($report->verdict));
        $out[] = $this->escape($report->summaryParts());
        if ($report->baseMagento !== null && $report->baseMagento->version !== $report->magento->version) {
            $out[] = $this->escape(sprintf('Base branch: %s', $report->baseMagento->label()));
        }
        $out[] = '';

        $primary = $report->primaryFindings();
        if ($primary === [] && $report->existingFindings() === []) {
            $out[] = $report->verdict === Verdict::SAFE ? 'No problems found.' : '';
        }
        $introduced = array_filter($primary, static fn(Finding $f): bool => str_starts_with($f->check, 'MK'));
        if ($report->mode === 'check' && $introduced === []) {
            $out[] = 'This change introduces no new problems.';
            $out[] = '';
        }
        foreach ($primary as $finding) {
            array_push($out, ...$this->finding($finding));
        }
        $existing = $report->existingFindings();
        if ($existing !== []) {
            $out[] = $this->style(sprintf('Already present on the base branch (%d)', count($existing)), 'options=bold');
            $out[] = $this->escape('These were not caused by this change. Errors here count as Review, not Blocked' . ($report->strict ? ' (except with --strict).' : '.'));
            $out[] = '';
            foreach ($existing as $finding) {
                array_push($out, ...$this->finding($finding));
            }
        }
        if ($report->ignored !== []) {
            $out[] = $this->style(sprintf('Ignored by .magekwik-fitcheck.yml (%d)', count($report->ignored)), 'options=bold');
            foreach ($report->ignored as $ignored) {
                $out[] = $this->escape(sprintf('  %s %s: %s', (Json::string($ignored['check'] ?? null) ?? ''), (Json::string($ignored['title'] ?? null) ?? ''), (Json::string($ignored['reason'] ?? null) ?? '')));
            }
            $out[] = '';
        }
        $out[] = $this->escape($this->stackLine($report));
        $out[] = $this->style('Runs in your CI; no code leaves your runner.', 'fg=gray');

        return implode("\n", $out) . "\n";
    }

    /**
     * @return list<string>
     */
    private function finding(Finding $finding): array
    {
        $label = str_pad(strtoupper($finding->severity), 8);
        $lines = [];
        $lines[] = $this->style($label, $this->severityStyle($finding->severity)) . ' ' . $this->style($finding->check, 'options=bold') . '  ' . $this->escape($finding->title);
        $indent = str_repeat(' ', 9);
        $where = $finding->where();
        if ($where !== null) {
            $lines[] = $indent . $this->style($where, 'fg=cyan');
        }
        foreach (explode("\n", $finding->message) as $line) {
            $lines[] = $indent . $this->escape($line);
        }
        $fix = explode("\n", $finding->fix);
        $lines[] = $indent . $this->style('Fix: ', 'options=bold') . $this->escape((string) array_shift($fix));
        foreach ($fix as $line) {
            $lines[] = $indent . '  ' . $this->escape($line);
        }
        $lines[] = $indent . $this->style($finding->docsUrl(), 'fg=gray');
        $lines[] = '';

        return $lines;
    }

    private function stackLine(Report $report): string
    {
        if ($report->stack === []) {
            return 'Stack found: nothing.';
        }
        $parts = [];
        foreach ($report->stack as $fact) {
            $parts[] = sprintf('%s %s (%s)', Labels::service($fact->service), $fact->version ?? $fact->raw, $fact->environment === StackFact::ENV_UNKNOWN ? $fact->location() : $fact->location() . ', ' . $fact->environment);
        }

        return 'Stack found: ' . implode('; ', $parts);
    }

    private function verdictStyle(string $verdict): string
    {
        return match ($verdict) {
            Verdict::BLOCKED => 'fg=red;options=bold',
            Verdict::REVIEW => 'fg=yellow;options=bold',
            default => 'fg=green;options=bold',
        };
    }

    private function severityStyle(string $severity): string
    {
        return match ($severity) {
            Severity::ERROR => 'fg=red',
            Severity::WARNING => 'fg=yellow',
            default => 'fg=blue',
        };
    }

    private function style(string $text, string $style): string
    {
        return $this->decorated ? sprintf('<%s>%s</>', $style, OutputFormatter::escape($text)) : $text;
    }

    private function escape(string $text): string
    {
        return $this->decorated ? OutputFormatter::escape($text) : $text;
    }
}

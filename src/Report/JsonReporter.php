<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Report;

use Magekwik\FitCheck\Application;
use Magekwik\FitCheck\Check\Finding;
use Magekwik\FitCheck\Check\Severity;
use Magekwik\FitCheck\Detect\StackFact;

/**
 * The JSON report: a public contract (docs/06-output-contract.md, docs/report.schema.json).
 * Additive changes only within schema 1. Never includes file contents, secrets or environment variables.
 */
final class JsonReporter implements ReporterInterface
{
    public function name(): string
    {
        return 'json';
    }

    public function render(Report $report, bool $decorated): string
    {
        return json_encode($this->toArray($report), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Report $report): array
    {
        $data = [
            'schema' => 1,
            'tool' => ['name' => Application::NAME, 'version' => Application::version()],
            'generated_at' => $report->generatedAt,
            'mode' => $report->mode,
            'verdict' => $report->verdict,
            'summary' => [
                'errors' => $report->count(Severity::ERROR),
                'warnings' => $report->count(Severity::WARNING),
                'infos' => $report->count(Severity::INFO),
                'introduced_errors' => $report->introducedErrors(),
            ],
            'magento' => [
                'edition' => $report->magento->edition,
                'version' => $report->magento->version,
                'distribution_version' => $report->magento->distributionVersion,
                'base_version' => $report->baseMagento?->version,
                'detected_from' => $report->magento->detectedFrom,
            ],
            'data' => [
                'matrix_generated' => $report->matrixGenerated,
                'matrix_source' => $report->matrixSource,
                'stale' => $report->matrixStale,
            ],
            'stack' => array_map(fn(StackFact $fact): array => $this->fact($fact, $report), $report->stack),
            'lock' => [
                'packages' => $report->lockPackages,
                'changed' => array_map(static fn($c): array => [
                    'name' => $c->name,
                    'type' => $c->type,
                    'change' => $c->change,
                    'from' => $c->from,
                    'to' => $c->to,
                ], $report->lockChanges),
            ],
            'findings' => array_map(fn(Finding $f): array => $this->finding($f), $report->findings),
            'ignored' => $report->ignored,
        ];
        if ($report->targetVersion !== null) {
            $data['target'] = $report->targetVersion;
            $data['readiness'] = $report->readiness;
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    private function fact(StackFact $fact, Report $report): array
    {
        $out = [
            'service' => $fact->service,
            'version' => $fact->version,
            'raw' => $fact->raw,
            'source_file' => $fact->sourceFile,
            'line' => $fact->line,
            'environment' => $fact->environment,
        ];
        $change = $report->stackDiff?->changeFor($fact);
        if ($change !== null) {
            $out['change'] = ['type' => $change->change, 'from' => $change->from];
        }

        return $out;
    }

    /**
     * @return array<string, mixed>
     */
    private function finding(Finding $finding): array
    {
        $out = [
            'check' => $finding->check,
            'rule' => $finding->rule,
            'severity' => $finding->severity,
            'introduced' => $finding->introduced,
            'title' => $finding->title,
            'message' => $finding->message,
            'subject' => (object) $finding->subject,
            'location' => $finding->location,
            'fix' => $finding->fix,
            'docs_url' => $finding->docsUrl(),
            'fingerprint' => $finding->fingerprint(),
        ];
        if ($finding->details !== []) {
            $out['details'] = $finding->details;
        }

        return $out;
    }
}

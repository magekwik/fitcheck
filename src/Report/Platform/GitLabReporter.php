<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Report\Platform;

use Magekwik\FitCheck\Check\Finding;
use Magekwik\FitCheck\Check\Severity;
use Magekwik\FitCheck\Report\MarkdownReporter;
use Magekwik\FitCheck\Report\Report;
use Magekwik\FitCheck\Report\TextReporter;
use Magekwik\FitCheck\Support\Json;
use Magekwik\FitCheck\Verdict\Verdict;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * GitLab CI/CD (docs/05-platforms.md, GitLab):
 * - no-token path: text report in the job log, and gl-code-quality-report.json in GitLab's Code
 *   Quality format (https://docs.gitlab.com/ci/testing/code_quality/#code-quality-report-format);
 * - note path: one sticky MR note with MAGEKWIK_GITLAB_TOKEN (CI_JOB_TOKEN can only read notes).
 */
final class GitLabReporter implements PlatformReporter
{
    public const REPORT_FILE = 'gl-code-quality-report.json';
    private const PAGES = 10;

    public function name(): string
    {
        return 'gitlab';
    }

    public function publish(Report $report, PlatformContext $context, OutputInterface $output): void
    {
        $output->write((new TextReporter())->render($report, $output->isDecorated()), false, $output->isDecorated() ? OutputInterface::OUTPUT_NORMAL : OutputInterface::OUTPUT_RAW);

        $root = $context->env('CI_PROJECT_DIR');
        $file = ($context->env('FITCHECK_CODEQUALITY_FILE') ?? (($root ?? $context->workingDir) . '/' . self::REPORT_FILE));
        $json = json_encode(self::codeQuality($report, $context, $root), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
        if (@file_put_contents($file, $json) === false) {
            $context->notice(sprintf('Could not write %s.', $file));
        }
        $this->note($report, $context);
    }

    /**
     * One entry per finding. Findings without a file are anchored to composer.json line 1, which
     * every Magento repo has, because location.path is required.
     *
     * @return list<array<string, mixed>>
     */
    public static function codeQuality(Report $report, PlatformContext $context, ?string $root): array
    {
        $entries = [];
        foreach ($report->findings as $finding) {
            $entries[] = [
                'description' => sprintf('%s: %s', $finding->check, $finding->title),
                'check_name' => $finding->rule,
                'fingerprint' => $finding->fingerprint(),
                'severity' => self::severity($finding),
                'location' => [
                    'path' => (string) preg_replace('#^(\./)+#', '', $context->repoPath($finding->location['file'] ?? 'composer.json', $root)),
                    'lines' => ['begin' => $finding->location['line'] ?? 1],
                ],
            ];
        }

        return $entries;
    }

    private static function severity(Finding $finding): string
    {
        return match ($finding->severity) {
            Severity::ERROR => 'critical',
            Severity::WARNING => 'major',
            default => 'info',
        };
    }

    private function note(Report $report, PlatformContext $context): void
    {
        $iid = $context->env('CI_MERGE_REQUEST_IID');
        $api = $context->env('CI_API_V4_URL');
        $project = $context->env('CI_PROJECT_ID');
        if ($iid === null || $api === null || $project === null) {
            return;
        }
        $token = $context->env('MAGEKWIK_GITLAB_TOKEN');
        if ($token === null) {
            $context->notice('Set MAGEKWIK_GITLAB_TOKEN (an access token with api scope: project or group token, or a personal token on GitLab.com Free) to get a merge request note. The Code Quality report is in the merge request widget.');

            return;
        }
        $base = sprintf('%s/projects/%s/merge_requests/%s/notes', rtrim($api, '/'), rawurlencode($project), rawurlencode($iid));
        $headers = ['PRIVATE-TOKEN' => $token, 'Content-Type' => 'application/json'];

        $existing = null;
        for ($page = 1; $page <= self::PAGES && $existing === null; $page++) {
            $response = $context->http->request('GET', sprintf('%s?per_page=100&page=%d', $base, $page), $headers);
            if (!$response->ok()) {
                $this->failed($context, $response->status, 'read the merge request notes');

                return;
            }
            $notes = Json::list(json_decode($response->body, true));
            foreach ($notes as $note) {
                if (str_contains(Json::string(Json::at($note, 'body')) ?? '', MarkdownReporter::MARKER)) {
                    $existing = Json::string(Json::at($note, 'id'));
                    break;
                }
            }
            if (count($notes) < 100) {
                break;
            }
        }
        $body = (string) json_encode(['body' => (new MarkdownReporter())->render($report, false)]);
        if ($existing !== null) {
            $response = $context->http->request('PUT', $base . '/' . rawurlencode($existing), $headers, $body);
        } elseif ($report->verdict === Verdict::SAFE) {
            return;
        } else {
            $response = $context->http->request('POST', $base, $headers, $body);
        }
        if (!$response->ok()) {
            $this->failed($context, $response->status, $existing !== null ? 'update the merge request note' : 'post the merge request note');
        }
    }

    private function failed(PlatformContext $context, int $status, string $what): void
    {
        $hint = in_array($status, [401, 403], true) ? ' Check that MAGEKWIK_GITLAB_TOKEN has the api scope and at least the Reporter role.' : '';
        $context->notice(sprintf('Could not %s (%s).%s The Code Quality report is in the merge request widget.', $what, $status === 0 ? 'no response' : 'HTTP ' . $status, $hint));
    }
}

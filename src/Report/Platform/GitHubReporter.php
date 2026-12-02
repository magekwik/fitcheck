<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Report\Platform;

use Magekwik\FitCheck\Check\Severity;
use Magekwik\FitCheck\Report\MarkdownReporter;
use Magekwik\FitCheck\Report\Report;
use Magekwik\FitCheck\Report\TextReporter;
use Magekwik\FitCheck\Support\Json;
use Magekwik\FitCheck\Verdict\Verdict;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * GitHub Actions (docs/05-platforms.md, GitHub):
 * - no-token path: text report in the log, annotations through workflow commands, Markdown in
 *   $GITHUB_STEP_SUMMARY, verdict and counts in $GITHUB_OUTPUT;
 * - comment path: one sticky PR comment found by its marker, created or updated with GITHUB_TOKEN.
 *   A 401, 403 or 404 (read-only token on forks and Dependabot PRs) falls back to the summary.
 */
final class GitHubReporter implements PlatformReporter
{
    /** GitHub shows at most 10 error and 10 warning annotations per step (see docs/DECISIONS.md). */
    public const ANNOTATIONS_PER_LEVEL = 10;
    private const PAGES = 10;

    public function name(): string
    {
        return 'github';
    }

    public function publish(Report $report, PlatformContext $context, OutputInterface $output): void
    {
        $output->write((new TextReporter())->render($report, $output->isDecorated()), false, $output->isDecorated() ? OutputInterface::OUTPUT_NORMAL : OutputInterface::OUTPUT_RAW);
        $this->annotations($report, $context, $output);

        $markdown = (new MarkdownReporter())->render($report, false);
        $summary = $context->env('GITHUB_STEP_SUMMARY');
        if ($summary !== null && @file_put_contents($summary, $markdown . "\n", FILE_APPEND) === false) {
            $context->notice('Could not write the job summary.');
        }
        $outputs = $context->env('GITHUB_OUTPUT');
        if ($outputs !== null) {
            $lines = sprintf(
                "verdict=%s\nerrors=%d\nwarnings=%d\nintroduced-errors=%d\n",
                $report->verdict,
                $report->count(Severity::ERROR),
                $report->count(Severity::WARNING),
                $report->introducedErrors(),
            );
            if (@file_put_contents($outputs, $lines, FILE_APPEND) === false) {
                $context->notice('Could not write step outputs.');
            }
        }
        $this->comment($report, $context, $markdown);
    }

    private function annotations(Report $report, PlatformContext $context, OutputInterface $output): void
    {
        $counts = ['error' => 0, 'warning' => 0, 'notice' => 0];
        $skipped = 0;
        foreach ($report->primaryFindings() as $finding) {
            if ($finding->location === null) {
                continue;
            }
            $level = match ($finding->severity) {
                Severity::ERROR => 'error',
                Severity::WARNING => 'warning',
                default => 'notice',
            };
            if ($counts[$level] >= self::ANNOTATIONS_PER_LEVEL) {
                $skipped++;
                continue;
            }
            $counts[$level]++;
            $properties = ['file' => $context->repoPath($finding->location['file'], $context->env('GITHUB_WORKSPACE'))];
            if ($finding->location['line'] !== null) {
                $properties['line'] = (string) $finding->location['line'];
            }
            $properties['title'] = $finding->check . ': ' . $finding->title;
            $output->writeln(self::command($level, $properties, $finding->message . "\nFix: " . $finding->fix), OutputInterface::OUTPUT_RAW);
        }
        if ($skipped > 0) {
            $context->notice(sprintf('%d more findings are in the job summary (GitHub shows %d annotations of each level per step).', $skipped, self::ANNOTATIONS_PER_LEVEL));
        }
    }

    /**
     * @param array<string, string> $properties
     */
    public static function command(string $level, array $properties, string $message): string
    {
        $props = [];
        foreach ($properties as $name => $value) {
            $props[] = $name . '=' . self::escapeProperty($value);
        }

        return sprintf('::%s %s::%s', $level, implode(',', $props), self::escapeData($message));
    }

    public static function escapeData(string $value): string
    {
        return str_replace(['%', "\r", "\n"], ['%25', '%0D', '%0A'], $value);
    }

    public static function escapeProperty(string $value): string
    {
        return str_replace([':', ','], ['%3A', '%2C'], self::escapeData($value));
    }

    private function comment(Report $report, PlatformContext $context, string $markdown): void
    {
        if (in_array(strtolower($context->env('FITCHECK_COMMENT') ?? 'true'), ['false', '0', 'no', 'off'], true)) {
            return;
        }
        $token = $context->env('GITHUB_TOKEN');
        $repository = $context->env('GITHUB_REPOSITORY');
        $number = $this->pullRequestNumber($context);
        if ($number === null || $repository === null) {
            return;
        }
        if ($token === null) {
            $context->notice('No GITHUB_TOKEN, so no PR comment. The report is in the job summary.');

            return;
        }
        $api = rtrim($context->env('GITHUB_API_URL') ?? 'https://api.github.com', '/');
        $headers = [
            'Accept' => 'application/vnd.github+json',
            'Authorization' => 'Bearer ' . $token,
            'X-GitHub-Api-Version' => '2022-11-28',
            'Content-Type' => 'application/json',
        ];

        $existing = null;
        for ($page = 1; $page <= self::PAGES && $existing === null; $page++) {
            $response = $context->http->request('GET', sprintf('%s/repos/%s/issues/%d/comments?per_page=100&page=%d', $api, $repository, $number, $page), $headers);
            if (!$response->ok()) {
                $this->failed($context, $response->status, 'read the PR comments');

                return;
            }
            $comments = Json::list(json_decode($response->body, true));
            foreach ($comments as $comment) {
                if (str_contains(Json::string(Json::at($comment, 'body')) ?? '', MarkdownReporter::MARKER)) {
                    $existing = Json::string(Json::at($comment, 'id'));
                    break;
                }
            }
            if (count($comments) < 100) {
                break;
            }
        }

        $body = (string) json_encode(['body' => $markdown]);
        if ($existing !== null) {
            $response = $context->http->request('PATCH', sprintf('%s/repos/%s/issues/comments/%s', $api, $repository, $existing), $headers, $body);
        } elseif ($report->verdict === Verdict::SAFE) {
            return; // nothing to say and no earlier comment to update: stay quiet
        } else {
            $response = $context->http->request('POST', sprintf('%s/repos/%s/issues/%d/comments', $api, $repository, $number), $headers, $body);
        }
        if (!$response->ok()) {
            $this->failed($context, $response->status, $existing !== null ? 'update the PR comment' : 'post the PR comment');
        }
    }

    private function pullRequestNumber(PlatformContext $context): ?int
    {
        $path = $context->env('GITHUB_EVENT_PATH');
        if ($path === null) {
            return null;
        }
        $event = Json::decodeObject((string) @file_get_contents($path));
        $number = Json::at($event, 'pull_request', 'number') ?? Json::at($event, 'number');

        return is_int($number) && $number > 0 ? $number : null;
    }

    private function failed(PlatformContext $context, int $status, string $what): void
    {
        $hint = in_array($status, [401, 403, 404], true)
            ? ' The token cannot write to this pull request (fork PRs and Dependabot PRs get a read-only token unless the workflow sets permissions: pull-requests: write).'
            : '';
        $context->notice(sprintf('Could not %s (%s).%s The report is in the job summary.', $what, $status === 0 ? 'no response' : 'HTTP ' . $status, $hint));
    }
}

<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Tests\Unit\Report\Platform;

use Magekwik\FitCheck\Report\Platform\GitHubReporter;
use Magekwik\FitCheck\Report\Platform\PlatformContext;
use Magekwik\FitCheck\Tests\Http\ReplayHttpClient;
use Magekwik\FitCheck\Tests\ReportFactory;
use Magekwik\FitCheck\Tests\TempDir;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Output\BufferedOutput;

final class GitHubReporterTest extends TestCase
{
    use TempDir;

    private const TOKEN = 'ghs_faketoken0000000000';

    /**
     * @param array<string, string> $extra
     * @return array<string, string>
     */
    private function env(string $dir, array $extra = []): array
    {
        $event = $dir . '/event.json';
        file_put_contents($event, json_encode(['action' => 'synchronize', 'number' => 42, 'pull_request' => ['number' => 42]]));
        touch($dir . '/summary.md');
        touch($dir . '/output.txt');

        return $extra + [
            'GITHUB_ACTIONS' => 'true',
            'GITHUB_REPOSITORY' => 'acme/store',
            'GITHUB_EVENT_PATH' => $event,
            'GITHUB_STEP_SUMMARY' => $dir . '/summary.md',
            'GITHUB_OUTPUT' => $dir . '/output.txt',
            'GITHUB_TOKEN' => self::TOKEN,
        ];
    }

    /**
     * @param array<string, string> $env
     * @return array{BufferedOutput, PlatformContext}
     */
    private function publish(string $fixture, array $env, ReplayHttpClient $http): array
    {
        $output = new BufferedOutput();
        $env += ['GITHUB_WORKSPACE' => ReportFactory::dir($fixture)];
        $context = new PlatformContext($env, $http, ReportFactory::dir($fixture));
        (new GitHubReporter())->publish(ReportFactory::fixture($fixture), $context, $output);

        return [$output, $context];
    }

    public function testBlockedPrGetsAnnotationsSummaryOutputsAndANewComment(): void
    {
        $dir = $this->tempDir();
        $http = ReplayHttpClient::fromFile('github-create-comment');
        [$output, $context] = $this->publish('os-2.4.7-renovate-mariadb-bump', $this->env($dir), $http);
        $http->assertDone();

        $log = $output->fetch();
        self::assertStringContainsString('Magekwik FitCheck: Blocked', $log);
        self::assertStringContainsString('::error file=docker-compose.yml,line=7,title=MK001%3A MariaDB 11.6 is not supported by Magento 2.4.7-p3::MariaDB 11.6 in docker-compose.yml line 7', $log);
        self::assertStringNotContainsString(self::TOKEN, $log);
        self::assertStringContainsString('### Magekwik FitCheck: Blocked', (string) file_get_contents($dir . '/summary.md'));
        self::assertStringContainsString("verdict=blocked\nerrors=1\n", (string) file_get_contents($dir . '/output.txt'));
        self::assertSame([], $context->notices);
    }

    public function testAnnotationPathsAreRelativeToTheWorkspace(): void
    {
        $dir = $this->tempDir();
        $env = $this->env($dir, ['GITHUB_WORKSPACE' => dirname(__DIR__, 4)]);
        unset($env['GITHUB_EVENT_PATH']);
        [$output] = $this->publish('os-2.4.7-bad-mariadb', $env, new ReplayHttpClient([]));
        self::assertStringContainsString('::error file=tests/fixtures/stores/os-2.4.7-bad-mariadb/docker-compose.yml,line=7,', $output->fetch());
    }

    public function testExistingCommentIsUpdatedOnGitHubEnterprise(): void
    {
        $dir = $this->tempDir();
        $http = ReplayHttpClient::fromFile('github-update-comment');
        $this->publish('os-2.4.7-clean', $this->env($dir, ['GITHUB_API_URL' => 'https://github.example.com/api/v3']), $http);
        $http->assertDone();
    }

    public function testSafeWithoutAnEarlierCommentStaysQuiet(): void
    {
        $dir = $this->tempDir();
        $http = new ReplayHttpClient([[
            'request' => ['method' => 'GET', 'url' => 'https://api.github.com/repos/acme/store/issues/42/comments?per_page=100&page=1'],
            'response' => ['status' => 200, 'body' => []],
        ]]);
        $this->publish('os-2.4.7-clean', $this->env($dir), $http);
        $http->assertDone();
    }

    public function testReadOnlyTokenFallsBackToTheSummaryWithANotice(): void
    {
        $dir = $this->tempDir();
        $http = ReplayHttpClient::fromFile('github-forbidden');
        [, $context] = $this->publish('os-2.4.7-bad-mariadb', $this->env($dir), $http);
        $http->assertDone();
        self::assertCount(1, $context->notices);
        self::assertStringContainsString('Could not post the PR comment (HTTP 403)', $context->notices[0]);
        self::assertStringContainsString('Magekwik FitCheck: Blocked', (string) file_get_contents($dir . '/summary.md'));
    }

    public function testNoPullRequestMeansNoApiCalls(): void
    {
        $dir = $this->tempDir();
        $env = $this->env($dir);
        unset($env['GITHUB_EVENT_PATH']);
        $http = new ReplayHttpClient([]);
        $this->publish('os-2.4.7-bad-mariadb', $env, $http);
        self::assertSame([], $http->sent);
    }

    public function testCommentsCanBeTurnedOff(): void
    {
        $dir = $this->tempDir();
        $http = new ReplayHttpClient([]);
        $this->publish('os-2.4.7-bad-mariadb', $this->env($dir, ['FITCHECK_COMMENT' => 'false']), $http);
        self::assertSame([], $http->sent);
    }

    public function testWorkflowCommandEscaping(): void
    {
        self::assertSame('::warning file=a%2Cb.yml,title=x%3A y::50%25 done%0Anext line', GitHubReporter::command('warning', ['file' => 'a,b.yml', 'title' => 'x: y'], "50% done\nnext line"));
    }

    public function testNoticesNeverContainTheToken(): void
    {
        $context = new PlatformContext(['GITHUB_TOKEN' => self::TOKEN], new ReplayHttpClient([]), '.');
        $context->notice('failed with ' . self::TOKEN);
        self::assertSame(['failed with ***'], $context->notices);
    }
}

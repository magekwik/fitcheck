<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Tests\Unit\Report\Platform;

use Magekwik\FitCheck\Report\Platform\GitLabReporter;
use Magekwik\FitCheck\Report\Platform\PlatformContext;
use Magekwik\FitCheck\Tests\Http\ReplayHttpClient;
use Magekwik\FitCheck\Tests\ReportFactory;
use Magekwik\FitCheck\Tests\TempDir;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Output\BufferedOutput;

final class GitLabReporterTest extends TestCase
{
    use TempDir;

    private const TOKEN = 'glpat-faketoken0000000000';

    /**
     * @param array<string, string> $extra
     * @return array<string, string>
     */
    private function env(string $dir, array $extra = []): array
    {
        return $extra + [
            'GITLAB_CI' => 'true',
            'CI_PROJECT_DIR' => $dir,
            'CI_API_V4_URL' => 'https://gitlab.example.com/api/v4',
            'CI_PROJECT_ID' => '123',
            'CI_MERGE_REQUEST_IID' => '7',
            'MAGEKWIK_GITLAB_TOKEN' => self::TOKEN,
        ];
    }

    /**
     * @param array<string, string> $env
     */
    private function publish(string $fixture, array $env, ReplayHttpClient $http): PlatformContext
    {
        $output = new BufferedOutput();
        $context = new PlatformContext($env, $http, ReportFactory::dir($fixture));
        (new GitLabReporter())->publish(ReportFactory::fixture($fixture), $context, $output);
        self::assertStringNotContainsString(self::TOKEN, $output->fetch());

        return $context;
    }

    public function testCodeQualityReportFormat(): void
    {
        $dir = $this->tempDir();
        $http = ReplayHttpClient::fromFile('gitlab-create-note');
        $this->publish('os-2.4.7-renovate-mariadb-bump', $this->env($dir), $http);
        $http->assertDone();

        $entries = json_decode((string) file_get_contents($dir . '/gl-code-quality-report.json'), true);
        self::assertIsArray($entries);
        self::assertTrue(array_is_list($entries), 'a single JSON array');
        $mariadb = array_values(array_filter($entries, static fn(array $e): bool => $e['check_name'] === 'MK001.unsupported'))[0];
        self::assertSame('critical', $mariadb['severity']);
        self::assertSame(['path' => 'docker-compose.yml', 'lines' => ['begin' => 7]], $mariadb['location']);
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $mariadb['fingerprint']);
        foreach ($entries as $entry) {
            self::assertSame(['description', 'check_name', 'fingerprint', 'severity', 'location'], array_keys($entry));
            self::assertContains($entry['severity'], ['info', 'minor', 'major', 'critical', 'blocker']);
            self::assertStringStartsNotWith('./', $entry['location']['path']);
        }
    }

    public function testDotFilesKeepTheirDot(): void
    {
        $dir = $this->tempDir();
        $this->publish('os-2.4.7-dependabot-no-rules', $this->env($dir, ['CI_MERGE_REQUEST_IID' => '']), new ReplayHttpClient([]));
        $entries = json_decode((string) file_get_contents($dir . '/gl-code-quality-report.json'), true);
        self::assertIsArray($entries);
        self::assertContains('.github/dependabot.yml', array_map(static fn(array $e): string => $e['location']['path'], $entries));
    }

    public function testExistingNoteIsUpdated(): void
    {
        $http = ReplayHttpClient::fromFile('gitlab-update-note');
        $this->publish('os-2.4.7-bad-mariadb', $this->env($this->tempDir()), $http);
        $http->assertDone();
    }

    public function testWithoutATokenThereIsOneNoticeAndNoApiCall(): void
    {
        $env = $this->env($this->tempDir());
        unset($env['MAGEKWIK_GITLAB_TOKEN']);
        $http = new ReplayHttpClient([]);
        $context = $this->publish('os-2.4.7-bad-mariadb', $env, $http);
        self::assertSame([], $http->sent);
        self::assertCount(1, $context->notices);
        self::assertStringContainsString('MAGEKWIK_GITLAB_TOKEN', $context->notices[0]);
    }

    public function testUnauthorizedTokenIsANotice(): void
    {
        $http = ReplayHttpClient::fromFile('gitlab-unauthorized');
        $context = $this->publish('os-2.4.7-bad-mariadb', $this->env($this->tempDir()), $http);
        $http->assertDone();
        self::assertStringContainsString('HTTP 401', $context->notices[0]);
    }
}

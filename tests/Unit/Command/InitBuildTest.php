<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Tests\Unit\Command;

use Magekwik\FitCheck\Application;
use Magekwik\FitCheck\Build\BuildTemplates;
use Magekwik\FitCheck\Init\YamlInsert;
use Magekwik\FitCheck\Tests\TempDir;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

/** init --build: the build check on each platform's own runners (docs/build.md). */
final class InitBuildTest extends TestCase
{
    use TempDir;

    private const STORE = __DIR__ . '/../../fixtures/stores/os-2.4.7-clean/';

    private function store(string $remote): string
    {
        $dir = $this->tempDir();
        exec('git init -q ' . escapeshellarg($dir));
        exec(sprintf('git -C %s remote add origin %s', escapeshellarg($dir), escapeshellarg($remote)));
        foreach (['composer.json', 'composer.lock'] as $file) {
            copy(self::STORE . $file, $dir . '/' . $file);
        }

        return $dir;
    }

    /** @param array<string, mixed> $args */
    private static function init(array $args): string
    {
        $tester = new CommandTester((new Application())->find('init'));
        self::assertSame(0, $tester->execute($args, ['interactive' => false]));

        return $tester->getDisplay();
    }

    /** @return array<mixed> */
    private static function yaml(string $file): array
    {
        $parsed = YamlInsert::parse((string) file_get_contents($file));
        self::assertIsArray($parsed, $file . ' parses');

        return $parsed;
    }

    public function testGitHubGetsAWorkflowWithTheServicesAndTheScript(): void
    {
        $dir = $this->store('git@github.com:acme/store.git');
        $out = self::init(['--working-dir' => $dir, '--build' => true]);

        self::assertSame(BuildTemplates::script(), file_get_contents($dir . '/ci/fitcheck-build.sh'));
        $job = self::yaml($dir . '/.github/workflows/magento-build.yml')['jobs']['build'];
        self::assertSame('mariadb:10.6', $job['services']['db']['image']);
        self::assertSame('opensearchproject/opensearch:2.12.0', $job['services']['search']['image']);
        self::assertSame('single-node', $job['services']['search']['env']['discovery.type']);
        self::assertSame('8.3', $job['steps'][1]['with']['php-version']);
        self::assertSame('bcmath, gd, intl, pdo_mysql, soap, xsl, zip', $job['steps'][1]['with']['extensions']);
        self::assertSame('sh ci/fitcheck-build.sh', $job['steps'][2]['run']);
        self::assertStringContainsString('builds every pull request on PHP 8.3 (matrix), MariaDB 10.6 (matrix), OpenSearch 2.12 (matrix)', $out);
        self::assertStringContainsString('named COMPOSER_AUTH', $out, 'Magento Open Source needs repo.magento.com keys.');
        self::assertFileExists($dir . '/.github/workflows/magekwik-fitcheck.yml', 'The FitCheck check is still added.');

        $again = self::init(['--working-dir' => $dir, '--build' => true]);
        self::assertStringContainsString('already the current build script', $again);
        self::assertStringContainsString('Nothing to change', $again);
    }

    public function testACommittedAuthJsonNeedsNoSecret(): void
    {
        $dir = $this->store('git@github.com:acme/store.git');
        file_put_contents($dir . '/auth.json', '{}');

        self::assertStringNotContainsString('COMPOSER_AUTH', self::init(['--working-dir' => $dir, '--build' => true, '--no-ci' => true]));
    }

    public function testGitLabGetsAJobFileIncludedNextToTheComponent(): void
    {
        $dir = $this->store('git@gitlab.com:acme/store.git');
        self::init(['--working-dir' => $dir, '--build' => true]);

        $include = self::yaml($dir . '/.gitlab-ci.yml')['include'];
        self::assertContains(['local' => '.gitlab/magento-build.yml'], $include);
        self::assertCount(2, $include, 'The FitCheck component and the build job.');
        $job = self::yaml($dir . '/.gitlab/magento-build.yml')['magento-build'];
        self::assertSame('php:8.3-cli', $job['image']);
        self::assertSame(['opensearch', '-Ediscovery.type=single-node'], $job['services'][1]['command']);
        self::assertSame('db', $job['services'][0]['alias']);
        self::assertSame('bcmath gd intl pdo_mysql soap xsl zip', $job['variables']['PHP_EXTENSIONS']);
        self::assertSame('test', $job['stage']);
    }

    public function testGitLabStagesWithoutTestUseTheFirstStage(): void
    {
        $dir = $this->store('git@gitlab.com:acme/store.git');
        file_put_contents($dir . '/.gitlab-ci.yml', "stages:\n  - build\n  - deploy\n\ndeploy:\n  stage: deploy\n  script:\n    - echo deploy\n");
        self::init(['--working-dir' => $dir, '--build' => true, '--no-ci' => true]);

        self::assertSame('build', self::yaml($dir . '/.gitlab/magento-build.yml')['magento-build']['stage']);
        self::assertSame([['local' => '.gitlab/magento-build.yml']], self::yaml($dir . '/.gitlab-ci.yml')['include']);
    }

    public function testBitbucketAddsTheStepAfterTheFitCheckStepAndTheServicesAtTwiceTheSize(): void
    {
        $dir = $this->store('git@bitbucket.org:acme/store.git');
        self::init(['--working-dir' => $dir, '--build' => true]);

        $file = self::yaml($dir . '/bitbucket-pipelines.yml');
        $steps = $file['pipelines']['pull-requests']['**'];
        self::assertSame(['MageKwik FitCheck', 'Magento build'], array_map(static fn(array $s): string => $s['step']['name'], $steps));
        self::assertSame('2x', $steps[1]['step']['size']);
        self::assertSame(['fitcheck-db', 'fitcheck-search'], $steps[1]['step']['services']);
        self::assertSame(1536 + 2048, $file['definitions']['services']['fitcheck-db']['memory'] + $file['definitions']['services']['fitcheck-search']['memory'], 'Leaves 4.5 GB of the 8 GB step for the build.');
        self::assertSame('single-node', $file['definitions']['services']['fitcheck-search']['variables']['discovery.type']);
    }

    public function testBitbucketWithExistingDefinitionsKeepsThem(): void
    {
        $dir = $this->store('git@bitbucket.org:acme/store.git');
        file_put_contents($dir . '/bitbucket-pipelines.yml', "image: php:8.3-cli\ndefinitions:\n  services:\n    redis:\n      image: redis:7.2\npipelines:\n  pull-requests:\n    '**':\n      - step:\n          name: Tests\n          script:\n            - echo tests\n");
        self::init(['--working-dir' => $dir, '--build' => true, '--no-ci' => true]);

        $file = self::yaml($dir . '/bitbucket-pipelines.yml');
        self::assertEqualsCanonicalizing(['redis', 'fitcheck-db', 'fitcheck-search'], array_keys($file['definitions']['services']));
        self::assertSame(['Tests', 'Magento build'], array_map(static fn(array $s): string => $s['step']['name'], $file['pipelines']['pull-requests']['**']));
    }

    public function testBitbucketWithoutAPullRequestPipelineGetsTheSnippet(): void
    {
        $dir = $this->store('git@bitbucket.org:acme/store.git');
        $original = "pipelines:\n  default:\n    - step:\n        script:\n          - echo hi\n";
        file_put_contents($dir . '/bitbucket-pipelines.yml', $original);
        $out = self::init(['--working-dir' => $dir, '--build' => true, '--no-ci' => true]);

        self::assertSame($original, file_get_contents($dir . '/bitbucket-pipelines.yml'));
        self::assertStringContainsString('could not be changed safely', $out);
        self::assertStringContainsString('fitcheck-db:', $out);
    }

    public function testAVersionTheTemplateDoesNotCoverIsSaid(): void
    {
        $dir = $this->tempDir();
        exec('git init -q ' . escapeshellarg($dir));
        foreach (['composer.json', 'composer.lock'] as $file) {
            copy(__DIR__ . '/../../fixtures/stores/os-2.4.5-readiness-2.4.9/' . $file, $dir . '/' . $file);
        }
        $out = self::init(['--working-dir' => $dir, '--build' => true, '--no-ci' => true, '--platform' => 'github']);

        self::assertStringContainsString('no build check added: the build template covers Magento 2.4.6 to 2.4.9; this store is on 2.4.5', $out);
        self::assertFileDoesNotExist($dir . '/ci/fitcheck-build.sh');
    }
}

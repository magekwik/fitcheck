<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Tests\Unit\Wrappers;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * The wrappers are thin: they only pass settings to the image's fitcheck-ci entrypoint.
 */
final class WrapperFilesTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../..';

    public function testRootActionIsACopyOfTheWrapper(): void
    {
        self::assertFileEquals(self::ROOT . '/wrappers/github/action.yml', self::ROOT . '/action.yml');
    }

    /**
     * An unquoted script line that contains ": " parses as a map, and Bitbucket then rejects the whole file
     * ("Missing or empty command string"). Every script entry must be a command string or a pipe.
     *
     * @return iterable<string, array{string}>
     */
    public static function ciFiles(): iterable
    {
        yield 'bitbucket pipe pipeline' => ['wrappers/bitbucket/bitbucket-pipelines.yml'];
        yield 'gitlab component project pipeline' => ['wrappers/gitlab/.gitlab-ci.yml'];
        yield 'gitlab component template' => ['wrappers/gitlab/templates/check.yml'];
        yield 'gitlab legacy template' => ['wrappers/gitlab/legacy/magekwik-fitcheck.gitlab-ci.yml'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('ciFiles')]
    public function testEveryScriptEntryIsACommand(string $file): void
    {
        $content = (string) file_get_contents(self::ROOT . '/' . $file);
        // GitLab templates start with a spec document; check every document.
        $count = 0;
        foreach (preg_split('/^---\s*$/m', $content) ?: [] as $document) {
            $parsed = Yaml::parse($document, Yaml::PARSE_CUSTOM_TAGS);
            if (is_array($parsed)) {
                $count += $this->assertScripts($parsed, $file);
            }
        }
        self::assertGreaterThan(0, $count, "$file has script entries");
    }

    /**
     * @param array<mixed> $node
     */
    private function assertScripts(array $node, string $file, string $path = ''): int
    {
        $count = 0;
        foreach ($node as $key => $value) {
            $here = $path . '/' . $key;
            if (in_array($key, ['script', 'before_script', 'after_script'], true) && is_array($value)) {
                foreach ($value as $i => $entry) {
                    $isPipe = is_array($entry) && isset($entry['pipe']);
                    self::assertTrue(is_string($entry) && trim($entry) !== '' || $isPipe, "$file $here/$i is a command string or a pipe, got " . json_encode($entry));
                    $count++;
                }
            } elseif (is_array($value)) {
                $count += $this->assertScripts($value, $file, $here);
            }
        }

        return $count;
    }

    public function testActionMetadata(): void
    {
        $action = Yaml::parseFile(self::ROOT . '/wrappers/github/action.yml');
        self::assertIsArray($action);
        self::assertSame('docker', $action['runs']['using']);
        self::assertStringStartsWith('docker://', $action['runs']['image']);
        self::assertSame('/usr/local/bin/fitcheck-ci', $action['runs']['entrypoint']);
        self::assertSame('github', $action['runs']['env']['FITCHECK_REPORTER']);
        self::assertContains($action['branding']['icon'], ['shield']);
        self::assertContains($action['branding']['color'], ['white', 'black', 'yellow', 'blue', 'green', 'orange', 'red', 'purple', 'gray-dark']);
        foreach (array_keys($action['inputs']) as $input) {
            self::assertStringContainsString('inputs.' . $input, (string) file_get_contents(self::ROOT . '/wrappers/github/action.yml'), "input $input is used");
        }
    }

    public function testEntrypointScriptIsPosixAndInTheImage(): void
    {
        $script = (string) file_get_contents(self::ROOT . '/docker/fitcheck-ci');
        self::assertStringStartsWith('#!/bin/sh', $script);
        self::assertStringContainsString('COPY docker/fitcheck-ci /usr/local/bin/fitcheck-ci', (string) file_get_contents(self::ROOT . '/Dockerfile'));
        exec('sh -n ' . escapeshellarg(self::ROOT . '/docker/fitcheck-ci') . ' 2>&1', $out, $code);
        self::assertSame(0, $code, implode("\n", $out));
    }

    public function testPipeMetadata(): void
    {
        $pipe = Yaml::parseFile(self::ROOT . '/wrappers/bitbucket/pipe.yml');
        self::assertIsArray($pipe);
        foreach (['name', 'image', 'category', 'description', 'repository', 'maintainer', 'vendor', 'tags', 'variables'] as $key) {
            self::assertArrayHasKey($key, $pipe);
        }
        self::assertContains($pipe['category'], ['Alerting', 'Artifact management', 'Code quality', 'Deployment', 'Feature flagging', 'Monitoring', 'Notifications', 'Security', 'Testing', 'Utilities', 'Workflow automation']);
        self::assertMatchesRegularExpression('#^magekwik/fitcheck-pipe:\d+\.\d+\.\d+$#', $pipe['image']);
        $script = (string) file_get_contents(self::ROOT . '/wrappers/bitbucket/pipe.sh');
        $readme = (string) file_get_contents(self::ROOT . '/wrappers/bitbucket/README.md');
        foreach ($pipe['variables'] as $variable) {
            // BITBUCKET_ACCESS_TOKEN goes straight to the CLI's Bitbucket reporter through the environment.
            if ($variable['name'] !== 'BITBUCKET_ACCESS_TOKEN') {
                self::assertStringContainsString('${' . $variable['name'], $script, "pipe.sh reads {$variable['name']}");
            }
            self::assertStringContainsString('| ' . $variable['name'] . ' |', $readme, "README documents {$variable['name']}");
        }
        self::assertStringContainsString(':' . explode(':', $pipe['image'])[1], $readme, 'README uses the current version');
    }

    public function testPipeReadmeFollowsAtlassiansLayout(): void
    {
        $readme = (string) file_get_contents(self::ROOT . '/wrappers/bitbucket/README.md');
        self::assertStringStartsWith('# Bitbucket Pipelines Pipe:  Magekwik FitCheck', $readme);
        preg_match_all('/^## (.+)$/m', $readme, $m);
        self::assertSame(['YAML Definition', 'Variables', 'Details', 'Prerequisites', 'Examples', 'Support'], $m[1]);
        self::assertStringContainsString('Add the following snippet to the script section of your `bitbucket-pipelines.yml` file:', $readme);
    }

    public function testPipeImageUsesThePipeEntrypointOnAPinnedBase(): void
    {
        $dockerfile = (string) file_get_contents(self::ROOT . '/wrappers/bitbucket/Dockerfile');
        self::assertMatchesRegularExpression('#ARG FITCHECK_IMAGE=ghcr\.io/magekwik/fitcheck:\d+\.\d+\.\d+#', $dockerfile);
        self::assertStringContainsString('ENTRYPOINT ["/pipe.sh"]', $dockerfile);
        self::assertStringStartsWith('#!/bin/sh', (string) file_get_contents(self::ROOT . '/wrappers/bitbucket/pipe.sh'));
    }

    public function testGitLabComponent(): void
    {
        [$header, $body] = explode("\n---\n", (string) file_get_contents(self::ROOT . '/wrappers/gitlab/templates/check.yml'), 2);
        $spec = Yaml::parse($header);
        $job = Yaml::parse($body, Yaml::PARSE_CUSTOM_TAGS);
        self::assertIsArray($spec);
        self::assertIsArray($job);
        foreach (array_keys($spec['spec']['inputs']) as $input) {
            self::assertStringContainsString('$[[ inputs.' . $input . ' ]]', $body, "input $input is used");
            self::assertArrayHasKey('description', $spec['spec']['inputs'][$input]);
        }
        $fitcheck = $job['magekwik-fitcheck'];
        self::assertSame([''], $fitcheck['image']['entrypoint']);
        self::assertSame(['fitcheck-ci'], $fitcheck['script']);
        self::assertSame('gitlab', $fitcheck['variables']['FITCHECK_REPORTER']);
        self::assertSame(\Magekwik\FitCheck\Report\Platform\GitLabReporter::REPORT_FILE, $fitcheck['artifacts']['reports']['codequality']);
        self::assertFileExists(self::ROOT . '/wrappers/gitlab/README.md');
    }

    public function testLegacyGitLabTemplateMatchesTheComponent(): void
    {
        $legacy = Yaml::parseFile(self::ROOT . '/wrappers/gitlab/legacy/magekwik-fitcheck.gitlab-ci.yml');
        self::assertIsArray($legacy);
        self::assertSame(['fitcheck-ci'], $legacy['magekwik-fitcheck']['script']);
        self::assertSame(\Magekwik\FitCheck\Report\Platform\GitLabReporter::REPORT_FILE, $legacy['magekwik-fitcheck']['artifacts']['reports']['codequality']);
        foreach (['FITCHECK_COMMAND', 'FITCHECK_WORKING_DIR', 'FITCHECK_FAIL_ON', 'FITCHECK_ARGS'] as $name) {
            self::assertArrayHasKey($name, $legacy['variables']);
        }
        self::assertStringNotContainsString('$[[', (string) file_get_contents(self::ROOT . '/wrappers/gitlab/legacy/magekwik-fitcheck.gitlab-ci.yml'), 'no inputs before 15.11');
    }

    public function testComponentProjectPipelineParses(): void
    {
        $pipeline = Yaml::parseFile(self::ROOT . '/wrappers/gitlab/.gitlab-ci.yml');
        self::assertIsArray($pipeline);
        self::assertArrayHasKey('release', $pipeline['create-release'], 'catalog releases must use the release keyword');
    }

    public function testReleaseWorkflowPublishesEveryWrapper(): void
    {
        $release = Yaml::parseFile(self::ROOT . '/.github/workflows/release.yml');
        self::assertIsArray($release);
        $jobs = $release['jobs'];
        self::assertSame('wrapper-versions', $jobs['phar']['needs'], 'versions are checked before anything is built');
        foreach (['action-major-tag', 'gitlab-component', 'bitbucket-pipe'] as $job) {
            self::assertSame('image', $jobs[$job]['needs'], "$job runs after the image is pushed");
        }
        $text = (string) file_get_contents(self::ROOT . '/.github/workflows/release.yml');
        self::assertStringContainsString('git subtree split --prefix=wrappers/gitlab', $text);
        self::assertStringContainsString('git subtree split --prefix=wrappers/bitbucket', $text);
        self::assertStringNotContainsString('https://x-token-auth:', $text, 'tokens never go in URLs');
        self::assertStringContainsString('::add-mask::', $text);
    }

    public function testWrapperVersionsAgree(): void
    {
        exec(PHP_BINARY . ' ' . escapeshellarg(self::ROOT . '/tools/set-version.php') . ' 0.0.0 --check 2>&1', $out, $code);
        self::assertSame(1, $code, 'a wrong version is caught');
        $pipe = Yaml::parseFile(self::ROOT . '/wrappers/bitbucket/pipe.yml');
        self::assertIsArray($pipe);
        $version = explode(':', $pipe['image'])[1];
        exec(PHP_BINARY . ' ' . escapeshellarg(self::ROOT . '/tools/set-version.php') . ' ' . escapeshellarg($version) . ' --check 2>&1', $out2, $code2);
        self::assertSame(0, $code2, implode("\n", $out2));
    }
}

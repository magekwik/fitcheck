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
}

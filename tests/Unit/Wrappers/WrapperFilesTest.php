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
}

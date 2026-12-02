<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Tests\Unit\Composer;

use Magekwik\FitCheck\Composer\ContentHash;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Pairs in tests/fixtures/content-hash were written by Composer 2.9.3 (`composer update --no-install`).
 */
final class ContentHashTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function pairs(): iterable
    {
        foreach (glob(__DIR__ . '/../../fixtures/content-hash/*', GLOB_ONLYDIR) ?: [] as $dir) {
            yield basename($dir) => [$dir];
        }
    }

    #[DataProvider('pairs')]
    public function testMatchesTheHashComposerWrote(string $dir): void
    {
        $lock = json_decode((string) file_get_contents($dir . '/composer.lock'), true);
        self::assertIsArray($lock);
        self::assertSame($lock['content-hash'], ContentHash::compute((string) file_get_contents($dir . '/composer.json')));
    }

    public function testFormattingAndKeyOrderDoNotMatter(): void
    {
        self::assertSame(
            ContentHash::compute('{"require": {"php": ">=8.1"}, "name": "a/b"}'),
            ContentHash::compute("{\n    \"name\": \"a/b\",\n    \"require\": {\"php\": \">=8.1\"}\n}"),
        );
    }

    public function testIrrelevantKeysDoNotChangeTheHash(): void
    {
        self::assertSame(
            ContentHash::compute('{"require": {"php": ">=8.1"}}'),
            ContentHash::compute('{"require": {"php": ">=8.1"}, "description": "x", "config": {"sort-packages": true}}'),
        );
    }

    public function testPlatformConfigChangesTheHash(): void
    {
        self::assertNotSame(
            ContentHash::compute('{"require": {"php": ">=8.1"}}'),
            ContentHash::compute('{"require": {"php": ">=8.1"}, "config": {"platform": {"php": "8.1.0"}}}'),
        );
    }

    public function testPolicyConfigGivesTwoAcceptedHashes(): void
    {
        self::assertCount(2, ContentHash::candidates('{"require": {}, "config": {"policy": {"x": 1}}}'));
    }

    public function testInvalidJsonHasNoHash(): void
    {
        self::assertNull(ContentHash::compute('{nope'));
    }
}

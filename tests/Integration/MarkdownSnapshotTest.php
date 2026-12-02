<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Tests\Integration;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Markdown output (PR comments, job summaries) compared with snapshots in tests/fixtures/snapshots.
 * Set UPDATE_SNAPSHOTS=1 to rewrite them after an intended change, then review the diff.
 */
final class MarkdownSnapshotTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function fixtures(): iterable
    {
        foreach (['os-2.4.7-renovate-mariadb-bump', 'os-2.4.7-existing-problem', 'os-2.4.7-to-2.4.8-upgrade', 'ignored-finding', 'os-2.4.8-php-drift', 'no-infra-detected'] as $name) {
            yield $name => [$name];
        }
    }

    #[DataProvider('fixtures')]
    public function testMarkdownMatchesSnapshot(string $name): void
    {
        $dir = __DIR__ . '/../fixtures/stores/' . $name;
        $expected = json_decode((string) file_get_contents($dir . '/expected.json'), true);
        self::assertIsArray($expected);
        $expected['args'] = ['--reporter=markdown'];
        [, $stdout] = FixtureStoresTest::runCli($dir, $expected);
        // The JSON reporter added by runCli comes first; keep only the Markdown.
        $markdown = substr($stdout, (int) strpos($stdout, '<!-- magekwik-fitcheck -->'));
        $markdown = (string) preg_replace('/Checked by magekwik-fitcheck \S+\./', 'Checked by magekwik-fitcheck VERSION.', $markdown);

        $file = __DIR__ . '/../fixtures/snapshots/' . $name . '.md';
        if (getenv('UPDATE_SNAPSHOTS') === '1' || !is_file($file)) {
            file_put_contents($file, $markdown);
        }
        self::assertSame((string) file_get_contents($file), $markdown);
    }
}

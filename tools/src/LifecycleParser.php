<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Tools;

/**
 * Parses help/_includes/templated/release/end-of-support-dates.md from AdobeDocs/commerce-operations.en.
 */
final class LifecycleParser
{
    private const EXPECTED_HEADERS = [
        'Release',
        'General Availability',
        'End of standard support',
        'End of extended support',
        'End of security-only period',
    ];

    /**
     * @return array<string, array{ga: ?string, standard_support_ends: ?string, extended_support_ends: ?string, security_only_ends: ?string}>
     */
    public function parse(string $markdown): array
    {
        $tables = HtmlTables::extract($markdown);
        if (count($tables) !== 1) {
            throw new SyncException(sprintf('Expected one end of support table, found %d.', count($tables)));
        }
        $table = $tables[0];
        if (array_slice($table['headers'], 0, 5) !== self::EXPECTED_HEADERS) {
            throw new SyncException('End of support table headers changed: ' . implode(' | ', $table['headers']));
        }
        $lines = [];
        foreach ($table['rows'] as $row) {
            if (preg_match('/^Adobe Commerce (\d+\.\d+\.\d+)$/', $row[0] ?? '', $m) !== 1) {
                throw new SyncException(sprintf('Cannot read the release "%s".', $row[0] ?? ''));
            }
            $lines[$m[1]] = [
                'ga' => self::date($row[1] ?? ''),
                'standard_support_ends' => self::date($row[2] ?? ''),
                'extended_support_ends' => self::date($row[3] ?? ''),
                'security_only_ends' => self::date($row[4] ?? ''),
            ];
        }
        if ($lines === []) {
            throw new SyncException('The end of support table has no rows.');
        }
        uksort($lines, static fn(string $a, string $b): int => version_compare($b, $a));

        return $lines;
    }

    /** "TBD" and "N/A" become null: unknown stays unknown. */
    public static function date(string $text): ?string
    {
        $text = trim((string) preg_replace('/\s+/', ' ', $text));
        if (in_array(strtoupper($text), ['TBD', 'N/A', ''], true)) {
            return null;
        }
        $date = \DateTimeImmutable::createFromFormat('!F j, Y', $text);
        if ($date === false || $date->format('F j, Y') !== $text) {
            throw new SyncException(sprintf('Cannot read the date "%s".', $text));
        }

        return $date->format('Y-m-d');
    }
}

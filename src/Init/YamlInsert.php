<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Init;

use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/**
 * Text edits to a CI YAML file that keep its comments and layout: a parser round trip would drop
 * both. Every edit is parsed afterwards, and the caller checks the structure before writing, so a
 * file this cannot edit safely is left alone and the person gets the snippet instead.
 */
final class YamlInsert
{
    /**
     * Inserts $lines (written with their first level at two spaces) right under a top-level block key
     * such as `include:`, shifted to line up with the first child already there.
     *
     * @param list<string> $lines
     * @return string|null null when the key is missing or is not a block (for example `include: 'a.yml'`)
     */
    public static function underTopKey(string $content, string $key, array $lines): ?string
    {
        $rows = preg_split('/\R/', $content) ?: [];
        foreach ($rows as $i => $row) {
            if (preg_match('/^' . preg_quote($key, '/') . ':\s*(#.*)?$/', $row) !== 1) {
                continue;
            }
            $indent = null;
            for ($j = $i + 1, $n = count($rows); $j < $n; ++$j) {
                if (trim($rows[$j]) === '' || preg_match('/^\s*#/', $rows[$j]) === 1) {
                    continue;
                }
                $indent = strlen($rows[$j]) - strlen(ltrim($rows[$j], ' '));
                break;
            }
            // A sequence may sit at the key's own indent (include:\n- a.yml); a map child needs more.
            if ($indent === null || ($indent === 0 && !str_starts_with(ltrim($rows[$j] ?? ''), '- '))) {
                return null;
            }
            // Shift the block so its first level lines up with the siblings; inside it keep its own
            // two-space steps. YAML lets every block choose its indent, so this is always valid.
            $insert = array_map(static function (string $line) use ($indent): string {
                $depth = strlen($line) - strlen(ltrim($line, ' '));

                return str_repeat(' ', max(0, $indent + $depth - 2)) . ltrim($line, ' ');
            }, $lines);
            array_splice($rows, $i + 1, 0, $insert);

            return implode("\n", $rows);
        }

        return null;
    }

    /** @return array<mixed>|null the parsed file, or null when it does not parse */
    public static function parse(string $content): ?array
    {
        try {
            $data = Yaml::parse($content, Yaml::PARSE_CUSTOM_TAGS);
        } catch (ParseException) {
            return null;
        }

        return is_array($data) ? $data : ($data === null ? [] : null);
    }

    /** True when the file has $key at the top level. */
    public static function hasTopKey(string $content, string $key): bool
    {
        return preg_match('/^' . preg_quote($key, '/') . ':/m', $content) === 1;
    }
}

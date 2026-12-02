<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Tools;

/**
 * Extracts the simple HTML tables Adobe embeds in its Markdown docs.
 * Each table becomes ['headers' => string[], 'rows' => list<string[]>], cells as plain text.
 */
final class HtmlTables
{
    /**
     * @return list<array{headers: list<string>, rows: list<list<string>>}>
     */
    public static function extract(string $html): array
    {
        $tables = [];
        if (preg_match_all('~<table\b[^>]*>(.*?)</table>~si', $html, $matches) === false) {
            throw new SyncException('Could not scan for tables.');
        }
        foreach ($matches[1] as $tableHtml) {
            $headers = [];
            if (preg_match_all('~<th\b[^>]*>(.*?)</th>~si', $tableHtml, $th) !== false) {
                $headers = array_map([self::class, 'text'], $th[1]);
            }
            $rows = [];
            preg_match_all('~<tr\b[^>]*>(.*?)</tr>~si', $tableHtml, $tr);
            foreach ($tr[1] as $rowHtml) {
                if (preg_match_all('~<td\b[^>]*>(.*?)</td>~si', $rowHtml, $td) === false || $td[1] === []) {
                    continue;
                }
                $rows[] = array_map([self::class, 'text'], $td[1]);
            }
            $tables[] = ['headers' => $headers, 'rows' => $rows];
        }

        return $tables;
    }

    public static function text(string $html): string
    {
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = str_replace("\u{00A0}", ' ', $text);
        $text = (string) preg_replace('/\s+/u', ' ', $text);
        // Adobe wraps product names as [!DNL Name].
        $text = (string) preg_replace('/\[!DNL ([^\]]*)\]/', '$1', $text);

        return trim($text);
    }
}

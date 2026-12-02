<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Detect;

/**
 * Finds the line of a value in a file, for messages. YAML and JSON parsers do not keep line numbers.
 */
final class LineFinder
{
    /** @var list<string> */
    private readonly array $lines;

    /** @var array<string, int> next line to search from, per needle */
    private array $cursor = [];

    public function __construct(string $content)
    {
        $this->lines = preg_split('/\R/', $content) ?: [];
    }

    /** First line (1-based) after line $after (1-based; 0 searches from the top) that contains $needle and $mustAlsoContain. */
    public function findAfter(int $after, string $needle, ?string $mustAlsoContain = null): ?int
    {
        foreach ($this->lines as $i => $line) {
            if ($i >= $after && str_contains($line, $needle) && ($mustAlsoContain === null || str_contains($line, $mustAlsoContain))) {
                return $i + 1;
            }
        }

        return null;
    }

    /** First line (1-based) at or after the previous match for the same needle that contains it. */
    public function find(string $needle, ?string $mustAlsoContain = null): ?int
    {
        $start = $this->cursor[$needle . '|' . $mustAlsoContain] ?? 0;
        foreach ($this->lines as $i => $line) {
            if ($i < $start) {
                continue;
            }
            if (str_contains($line, $needle) && ($mustAlsoContain === null || str_contains($line, $mustAlsoContain))) {
                $this->cursor[$needle . '|' . $mustAlsoContain] = $i + 1;

                return $i + 1;
            }
        }

        return null;
    }
}

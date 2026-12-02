<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Composer;

/**
 * Expands Composer v2 minified metadata, as composer/metadata-minifier does:
 * each version only lists keys that changed from the previous one, and "__unset" removes a key.
 * Source: https://github.com/composer/metadata-minifier/blob/main/src/MetadataMinifier.php
 */
final class MetadataMinifier
{
    /**
     * @param array<mixed> $versions
     * @return list<array<string, mixed>>
     */
    public static function expand(array $versions): array
    {
        $expanded = [];
        $previous = null;
        foreach ($versions as $version) {
            if (!is_array($version)) {
                continue;
            }
            if ($previous === null) {
                $expanded[] = $previous = $version;
                continue;
            }
            foreach ($version as $key => $value) {
                if ($value === '__unset') {
                    unset($previous[$key]);
                } else {
                    $previous[$key] = $value;
                }
            }
            $expanded[] = $previous;
        }

        /** @var list<array<string, mixed>> $expanded */
        return $expanded;
    }
}

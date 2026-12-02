<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Repo;

/**
 * Decides which paths are worth reading. Magento repos hold large trees (vendor, generated, pub)
 * that never contain stack or dependency config.
 */
final class PathFilter
{
    private const SKIP_DIRS = ['.git', 'vendor', 'node_modules', 'var', 'generated', 'pub', 'app', 'lib', 'setup', 'update', '.magekwik-fitcheck-cache'];

    private const MAX_DEPTH = 5;

    /**
     * @param list<string> $excludes glob patterns from paths.exclude (for example "dev/**")
     */
    public function __construct(private readonly array $excludes = []) {}

    public function skipsDirectory(string $relativeDir): bool
    {
        $parts = explode('/', $relativeDir);
        if (in_array($parts[0], self::SKIP_DIRS, true) || count($parts) >= self::MAX_DEPTH) {
            return true;
        }

        return $this->excluded($relativeDir . '/');
    }

    public function accepts(string $relativePath): bool
    {
        $parts = explode('/', $relativePath);
        if (count($parts) > self::MAX_DEPTH) {
            return false;
        }
        if (count($parts) > 1 && in_array($parts[0], self::SKIP_DIRS, true)) {
            return false;
        }

        return !$this->excluded($relativePath);
    }

    private function excluded(string $path): bool
    {
        foreach ($this->excludes as $pattern) {
            if (self::matches($pattern, $path) || self::matches($pattern, rtrim($path, '/'))) {
                return true;
            }
        }

        return false;
    }

    /** Glob match where "**" crosses directories and "*" does not. */
    public static function matches(string $pattern, string $path): bool
    {
        $regex = '';
        $length = strlen($pattern);
        for ($i = 0; $i < $length; $i++) {
            $c = $pattern[$i];
            if ($c === '*' && ($pattern[$i + 1] ?? '') === '*') {
                $regex .= '.*';
                $i++;
            } elseif ($c === '*') {
                $regex .= '[^/]*';
            } elseif ($c === '?') {
                $regex .= '[^/]';
            } else {
                $regex .= preg_quote($c, '#');
            }
        }

        return preg_match('#^' . $regex . '$#', $path) === 1;
    }
}

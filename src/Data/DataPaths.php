<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Data;

final class DataPaths
{
    public static function bundledDir(): string
    {
        return dirname(__DIR__, 2) . '/data';
    }

    /**
     * $XDG_CACHE_HOME/magekwik-fitcheck when XDG_CACHE_HOME is set, else .magekwik-fitcheck-cache/ in the working directory.
     */
    public static function cacheDir(string $workingDir): string
    {
        $xdg = getenv('XDG_CACHE_HOME');
        if (is_string($xdg) && $xdg !== '') {
            return rtrim($xdg, '/') . '/magekwik-fitcheck';
        }

        return rtrim($workingDir, '/') . '/.magekwik-fitcheck-cache';
    }
}

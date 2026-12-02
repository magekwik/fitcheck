<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Support;

/**
 * Typed access to decoded JSON and YAML data, which is untrusted and loosely shaped.
 */
final class Json
{
    /**
     * @return array<string, mixed>|null null when the text is not a JSON object
     */
    public static function decodeObject(string $json): ?array
    {
        $data = json_decode($json, true);

        return is_array($data) ? self::map($data) : null;
    }

    /** Walks nested arrays; returns null when any step is missing. */
    public static function at(mixed $data, string|int ...$keys): mixed
    {
        foreach ($keys as $key) {
            if (!is_array($data) || !array_key_exists($key, $data)) {
                return null;
            }
            $data = $data[$key];
        }

        return $data;
    }

    /**
     * @return array<string, mixed> string-keyed view; non-arrays become []
     */
    public static function map(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }
        $out = [];
        foreach ($value as $k => $v) {
            $out[(string) $k] = $v;
        }

        return $out;
    }

    /**
     * @return list<mixed>
     */
    public static function list(mixed $value): array
    {
        return is_array($value) ? array_values($value) : [];
    }

    public static function string(mixed $value): ?string
    {
        if (is_string($value)) {
            return $value;
        }
        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        return null;
    }

    /**
     * @return array<string, string> only string (or numeric) values kept
     */
    public static function stringMap(mixed $value): array
    {
        $out = [];
        foreach (self::map($value) as $k => $v) {
            $s = self::string($v);
            if ($s !== null) {
                $out[$k] = $s;
            }
        }

        return $out;
    }

    /**
     * @return list<string>
     */
    public static function stringList(mixed $value): array
    {
        $out = [];
        foreach (self::list($value) as $v) {
            $s = self::string($v);
            if ($s !== null) {
                $out[] = $s;
            }
        }

        return $out;
    }

    public static function versionSort(string $a, string $b): int
    {
        return version_compare($a, $b);
    }

    public static function versionSortDesc(string $a, string $b): int
    {
        return version_compare($b, $a);
    }
}

<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Check;

use Magekwik\FitCheck\Repo\FileSource;
use Magekwik\FitCheck\Support\Json;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/**
 * Finds local patches and the packages they target.
 *
 * cweagans/composer-patches 1.x: extra.patches {package: {description: path}}, extra.patches-file.
 * cweagans/composer-patches 2.x: extra.patches {package: [{description, url}]}, patches.json with a "patches" key.
 * vaimo/composer-patches: the same keys plus {description: {source|url: path}} entries, patches-dev,
 *   patches-file as a list, and patches-search directories whose patch files name their target with "@package".
 * Adobe quality patches: m2-hotfixes/ and QUALITY_PATCHES in .magento.env.yaml (not tied to one package).
 */
final class Patches
{
    /**
     * @return array<string, list<string>> package => patch files or URLs
     */
    public static function byPackage(FileSource $files): array
    {
        $json = Json::decodeObject((string) $files->read('composer.json')) ?? [];
        $extra = Json::map($json['extra'] ?? null);
        $out = [];
        foreach (['patches', 'patches-dev'] as $key) {
            self::merge($out, $extra[$key] ?? null);
        }
        $patchFiles = [];
        foreach (['patches-file', 'patches-file-dev'] as $key) {
            $value = $extra[$key] ?? null;
            array_push($patchFiles, ...(is_array($value) ? Json::stringList($value) : Json::stringList([$value])));
        }
        if ($patchFiles === [] && $files->read('patches.json') !== null) {
            $patchFiles[] = 'patches.json';
        }
        foreach ($patchFiles as $file) {
            $data = Json::decodeObject((string) $files->read(ltrim($file, './')));
            if ($data !== null) {
                self::merge($out, isset($data['patches']) ? $data['patches'] : $data);
            }
        }
        $search = $extra['patches-search'] ?? null;
        foreach (is_array($search) ? Json::stringList($search) : Json::stringList([$search]) as $dir) {
            $dir = trim($dir, '/');
            foreach ($files->files() as $path) {
                if (!str_starts_with($path, $dir . '/') || !str_ends_with($path, '.patch')) {
                    continue;
                }
                $content = (string) $files->read($path);
                if (preg_match('/@package\s+([a-z0-9_.-]+\/[a-z0-9_.-]+)/i', $content, $m) === 1) {
                    $out[strtolower($m[1])][] = $path;
                }
            }
        }
        foreach ($out as $package => $list) {
            $out[$package] = array_values(array_unique($list));
        }
        ksort($out);

        return $out;
    }

    /**
     * @param array<string, list<string>> $out
     */
    private static function merge(array &$out, mixed $patches): void
    {
        foreach (Json::map($patches) as $package => $entries) {
            if (!str_contains($package, '/')) {
                continue;
            }
            foreach (Json::map($entries) as $description => $entry) {
                $path = is_array($entry)
                    ? (Json::string($entry['source'] ?? null) ?? Json::string($entry['url'] ?? null) ?? Json::string($entry['path'] ?? null))
                    : Json::string($entry);
                $out[strtolower($package)][] = $path ?? $description;
            }
        }
    }

    /**
     * Adobe quality patch ids and m2-hotfixes files.
     *
     * @return list<string>
     */
    public static function hotfixes(FileSource $files): array
    {
        $out = [];
        foreach ($files->files() as $path) {
            if (str_starts_with($path, 'm2-hotfixes/') && basename($path)[0] !== '.') {
                $out[] = $path;
            }
        }
        $env = $files->read('.magento.env.yaml');
        if ($env !== null) {
            try {
                $data = Yaml::parse($env);
            } catch (ParseException) {
                $data = null;
            }
            foreach (Json::stringList(self::find($data, 'QUALITY_PATCHES')) as $id) {
                $out[] = 'QUALITY_PATCHES: ' . $id;
            }
        }

        return $out;
    }

    private static function find(mixed $data, string $key): mixed
    {
        if (!is_array($data)) {
            return null;
        }
        if (array_key_exists($key, $data)) {
            return $data[$key];
        }
        foreach ($data as $value) {
            $found = self::find($value, $key);
            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }
}

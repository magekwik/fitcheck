<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Tools;

use Magekwik\FitCheck\Support\Json;
use Magekwik\FitCheck\Support\Versions;

/**
 * Builds data/matrix.json from parsed sources, merged with the existing file:
 * never drops a version, keeps verified flags only where values did not change.
 */
final class MatrixBuilder
{
    /** @var list<string> */
    public array $changes = [];

    /**
     * @param array<string, mixed>|null $existing
     * @param array<string, array<string, ?string>> $lines
     * @param array<string, string> $mageOs
     * @param array<string, string> $installable version => php constraint of magento/framework
     * @param list<string> $sources
     * @return array<string, mixed>
     */
    public function build(?array $existing, ParsedRequirements $parsed, array $lines, array $mageOs, array $installable, string $generated, array $sources): array
    {
        $this->changes = [];
        $oldVersions = array_map([Json::class, 'map'], Json::map(Json::at($existing, 'versions')));
        $oldLines = Json::map(Json::at($existing, 'lines'));
        $oldMageOs = Json::stringMap(Json::at($existing, 'distributions', 'mage-os'));

        foreach (array_keys($parsed->cloud) as $version) {
            if (!isset($parsed->onPremises[$version])) {
                throw new SyncException(sprintf('Version %s has a Cloud table but no on-premises table.', $version));
            }
        }

        $versions = [];
        foreach ($parsed->onPremises as $version => $supported) {
            $entry = [
                'line' => self::line($version),
                'supported' => $supported,
            ];
            if (isset($parsed->cloud[$version])) {
                $entry['cloud'] = ['supported' => $parsed->cloud[$version]];
            }
            $old = $oldVersions[$version] ?? null;
            $php = $installable[$version] ?? Json::string(Json::at($old, 'installable', 'php'));
            $entry['installable'] = ['php' => is_string($php) ? $php : null];

            if ($old === null) {
                $entry['verified'] = false;
                $this->changes[] = sprintf('added %s', $version);
            } else {
                $same = ($old['supported'] ?? null) == $entry['supported'] && ($old['cloud'] ?? null) == ($entry['cloud'] ?? null);
                $entry['verified'] = $same && ($old['verified'] ?? false) === true;
                if (!$same) {
                    foreach ($this->describe($version, $old, $entry) as $change) {
                        $this->changes[] = $change;
                    }
                }
            }
            $versions[$version] = $entry;
        }
        foreach ($oldVersions as $version => $old) {
            if (!isset($versions[$version])) {
                $versions[$version] = $old;
                $this->changes[] = sprintf('kept %s (no longer on Adobe\'s page)', $version);
            }
        }
        uksort($versions, [Versions::class, 'compareDesc']);

        $mergedLines = $oldLines;
        foreach ($lines as $line => $dates) {
            if (($oldLines[$line] ?? null) != $dates) {
                $this->changes[] = sprintf('lifecycle %s: %s', $line, json_encode($dates));
            }
            $mergedLines[$line] = $dates;
        }
        uksort($mergedLines, [Versions::class, 'compareDesc']);

        $mergedMageOs = $oldMageOs + $mageOs;
        foreach ($mageOs as $version => $upstream) {
            $mergedMageOs[$version] = $upstream;
            if (($oldMageOs[$version] ?? null) !== $upstream) {
                $this->changes[] = sprintf('mage-os %s maps to %s', $version, $upstream);
            }
        }
        uksort($mergedMageOs, [Versions::class, 'compare']);

        return [
            'schema' => 1,
            'generated' => $generated,
            '_sources' => $sources,
            'lines' => $mergedLines,
            'versions' => $versions,
            'distributions' => ['mage-os' => $mergedMageOs],
        ];
    }

    public static function line(string $version): string
    {
        if (preg_match('/^(\d+\.\d+\.\d+)/', $version, $m) !== 1) {
            throw new SyncException(sprintf('Cannot find the release line of %s.', $version));
        }

        return $m[1];
    }

    /**
     * @param array<string, mixed> $old
     * @param array<string, mixed> $new
     * @return list<string>
     */
    private function describe(string $version, array $old, array $new): array
    {
        $out = [];
        foreach (['supported' => 'on-premises', 'cloud' => 'cloud'] as $key => $label) {
            $a = Json::map($key === 'cloud' ? Json::at($old, 'cloud', 'supported') : Json::at($old, 'supported'));
            $b = Json::map($key === 'cloud' ? Json::at($new, 'cloud', 'supported') : Json::at($new, 'supported'));
            foreach (array_unique(array_merge(array_keys($a), array_keys($b))) as $service) {
                $from = $a[$service] ?? null;
                $to = $b[$service] ?? null;
                if ($from != $to) {
                    $out[] = sprintf('%s %s %s: %s -> %s', $version, $label, $service, self::show($from), self::show($to));
                }
            }
        }

        return $out;
    }

    private static function show(mixed $values): string
    {
        if ($values === null) {
            return '(not listed)';
        }
        if ($values === []) {
            return '(not supported)';
        }

        return is_array($values) ? implode(', ', Json::stringList($values)) : (string) json_encode($values);
    }
}

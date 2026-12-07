<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Tools;

use Magekwik\FitCheck\Support\Json;
use Magekwik\FitCheck\Support\Versions;

/**
 * @phpstan-type Override array{version: string, table: string, service: string, adobe: list<string>, values: list<string>, reason: string, decided: string}
 *
 * Builds data/matrix.json from parsed sources, merged with the existing file:
 * never drops a version, keeps verified flags only where values did not change.
 */
final class MatrixBuilder
{
    /** @var list<string> */
    public array $changes = [];

    /** @var list<string> overrides applied in the last build, printed apart from changes so an unchanged sync still says "No changes" */
    public array $applied = [];

    /**
     * @param array<string, mixed>|null $existing
     * @param array<string, array<string, ?string>> $lines
     * @param array<string, string> $mageOs
     * @param array<string, string> $installable version => php constraint of magento/framework
     * @param list<string> $sources
     * @param list<Override> $overrides owner decisions applied on top of Adobe's values, from data/matrix.overrides.json
     * @return array<string, mixed>
     */
    public function build(?array $existing, ParsedRequirements $parsed, array $lines, array $mageOs, array $installable, string $generated, array $sources, array $overrides = []): array
    {
        $this->changes = [];
        $this->applied = [];
        $parsed = clone $parsed;
        $notes = $this->applyOverrides($parsed, $overrides);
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
            if (isset($notes[$version]['on-premises'])) {
                $entry['notes'] = $notes[$version]['on-premises'];
            }
            if (isset($parsed->cloud[$version])) {
                $entry['cloud'] = ['supported' => $parsed->cloud[$version]];
                if (isset($notes[$version]['cloud'])) {
                    $entry['cloud']['notes'] = $notes[$version]['cloud'];
                }
            }
            $old = $oldVersions[$version] ?? null;
            $php = $installable[$version] ?? Json::string(Json::at($old, 'installable', 'php'));
            $entry['installable'] = ['php' => is_string($php) ? $php : null];

            if ($old === null) {
                $entry['verified'] = false;
                $this->changes[] = sprintf('added %s', $version);
            } else {
                $same = ($old['supported'] ?? null) == $entry['supported'] && ($old['cloud'] ?? null) == ($entry['cloud'] ?? null) && ($old['notes'] ?? null) == ($entry['notes'] ?? null);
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

    /**
     * Reads data/matrix.overrides.json. Every override names the value Adobe printed when it was written,
     * so a later change on Adobe's side is flagged for review instead of being hidden.
     *
     * @return list<Override>
     */
    public static function overrides(string $json): array
    {
        $data = Json::decodeObject($json);
        if ($data === null || !is_array($data['overrides'] ?? null)) {
            throw new SyncException('data/matrix.overrides.json must be an object with an "overrides" list.');
        }
        $out = [];
        foreach (Json::list($data['overrides']) as $i => $raw) {
            $o = Json::map($raw);
            $text = static fn(string $key): string => is_string($o[$key] ?? null) && trim($o[$key]) !== ''
                ? $o[$key]
                : throw new SyncException(sprintf('Override %d has no "%s".', $i, $key));
            $values = static fn(string $key): array => is_array($o[$key] ?? null) && array_is_list($o[$key])
                ? Json::stringList($o[$key])
                : throw new SyncException(sprintf('Override %d: "%s" must be a list of versions.', $i, $key));
            $table = $text('table');
            if (!in_array($table, ['on-premises', 'cloud'], true)) {
                throw new SyncException(sprintf('Override %d: "table" must be "on-premises" or "cloud".', $i));
            }
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $text('decided')) !== 1) {
                throw new SyncException(sprintf('Override %d: "decided" must be a date, YYYY-MM-DD.', $i));
            }
            $out[] = ['version' => $text('version'), 'table' => $table, 'service' => $text('service'), 'adobe' => $values('adobe'), 'values' => $values('values'), 'reason' => $text('reason'), 'decided' => $text('decided')];
        }

        return $out;
    }

    /**
     * Applies the overrides to $parsed in place.
     *
     * @param list<Override> $overrides
     * @return array<string, array<string, array<string, array{adobe: list<string>, note: string}>>> version => table => service => Adobe's value and the reason
     */
    private function applyOverrides(ParsedRequirements $parsed, array $overrides): array
    {
        $notes = [];
        foreach ($overrides as $o) {
            $cloud = $o['table'] === 'cloud';
            $services = $cloud ? ($parsed->cloud[$o['version']] ?? null) : ($parsed->onPremises[$o['version']] ?? null);
            if ($services === null) {
                throw new SyncException(sprintf('Override for %s %s, but Adobe\'s %s table does not list that release.', $o['version'], $o['service'], $o['table']));
            }
            $adobe = $services[$o['service']] ?? null;
            if ($adobe != $o['adobe']) {
                $this->changes[] = sprintf('REVIEW override %s %s %s: Adobe now says %s, the override was written against %s', $o['version'], $o['table'], $o['service'], self::show($adobe), self::show($o['adobe']));
            }
            $this->applied[] = sprintf('%s %s %s: %s -> %s', $o['version'], $o['table'], $o['service'], self::show($adobe), self::show($o['values']));
            $services[$o['service']] = $o['values'];
            $notes[$o['version']][$o['table']][$o['service']] = ['adobe' => $adobe === null ? [] : $adobe, 'note' => $o['reason']];
            if ($cloud) {
                $parsed->cloud[$o['version']] = $services;
            } else {
                $parsed->onPremises[$o['version']] = $services;
            }
        }

        return $notes;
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

<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Check\Advisories;

use Magekwik\FitCheck\Application;
use Magekwik\FitCheck\Support\Json;

/**
 * Packagist security advisories API (https://packagist.org/apidoc#list-security-advisories).
 * Sends package names only.
 */
final class PackagistAdvisorySource implements AdvisorySource
{
    private const URL = 'https://packagist.org/api/security-advisories/';
    private const BATCH = 50;

    /** @var array<string, list<array{title: string, affected: string, link: ?string, cve: ?string, severity: ?string}>> */
    private array $cache = [];

    /** @var array<string, true> */
    private array $fetched = [];

    public function advisories(array $packages): ?array
    {
        $missing = array_values(array_filter($packages, fn(string $p): bool => !isset($this->fetched[$p])));
        $out = [];
        foreach (array_chunk($missing, self::BATCH) as $batch) {
            $query = implode('&', array_map(static fn(string $p): string => 'packages[]=' . rawurlencode($p), $batch));
            $context = stream_context_create(['http' => ['timeout' => 10, 'user_agent' => Application::NAME . '/' . Application::version()]]);
            $json = @file_get_contents(self::URL . '?' . $query, false, $context);
            $data = $json === false ? null : Json::decodeObject($json);
            if ($data === null) {
                return null;
            }
            foreach ($batch as $name) {
                $this->fetched[$name] = true;
            }
            foreach (Json::map($data['advisories'] ?? null) as $package => $list) {
                foreach (Json::list($list) as $advisory) {
                    $affected = Json::string(Json::at($advisory, 'affectedVersions'));
                    if ($affected === null) {
                        continue;
                    }
                    $out[strtolower($package)][] = [
                        'title' => Json::string(Json::at($advisory, 'title')) ?? 'Security advisory',
                        'affected' => $affected,
                        'link' => Json::string(Json::at($advisory, 'link')),
                        'cve' => Json::string(Json::at($advisory, 'cve')),
                        'severity' => Json::string(Json::at($advisory, 'severity')),
                    ];
                }
            }
        }

        foreach ($out as $name => $list) {
            $this->cache[$name] = $list;
        }

        return array_intersect_key($this->cache, array_flip($packages));
    }
}

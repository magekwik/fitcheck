<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Check\Readiness;

use Magekwik\FitCheck\Application;
use Magekwik\FitCheck\Composer\MetadataMinifier;
use Magekwik\FitCheck\Support\Json;

/**
 * Composer v2 metadata over HTTPS (https://repo.packagist.org/p2/<vendor>/<package>.json, or the
 * Mage-OS mirror). Only package names are sent; nothing from the repository leaves the runner.
 */
final class HttpPackageRepository implements PackageRepository
{
    public const PACKAGIST = 'https://repo.packagist.org/p2/';
    public const MAGE_OS_MIRROR = 'https://mirror.mage-os.org/p2/';

    /** @var array<string, list<array<string, mixed>>|null> */
    private array $cache = [];

    /** @var list<string> */
    public array $failures = [];

    public function __construct(private readonly string $baseUrl = self::PACKAGIST, private readonly int $timeout = 10) {}

    public function releases(string $name): ?array
    {
        if (array_key_exists($name, $this->cache)) {
            return $this->cache[$name];
        }
        if (preg_match('#^[a-z0-9_.-]+/[a-z0-9_.-]+$#', $name) !== 1) {
            return $this->cache[$name] = null;
        }
        $context = stream_context_create(['http' => [
            'timeout' => $this->timeout,
            'ignore_errors' => true,
            'user_agent' => Application::NAME . '/' . Application::version(),
        ]]);
        $status = 0;
        $json = false;
        $handle = @fopen($this->baseUrl . $name . '.json', 'rb', false, $context);
        if ($handle !== false) {
            $meta = stream_get_meta_data($handle);
            foreach (Json::stringList($meta['wrapper_data'] ?? []) as $header) {
                if (preg_match('#^HTTP/\S+\s+(\d{3})#', $header, $m) === 1) {
                    $status = (int) $m[1];
                }
            }
            $json = stream_get_contents($handle);
            fclose($handle);
        }
        if ($json === false || $status !== 200) {
            if ($status !== 404) {
                $this->failures[] = $name;
            }

            return $this->cache[$name] = null;
        }

        return $this->cache[$name] = self::parse($json, $name);
    }

    /**
     * @return list<array<string, mixed>>|null
     */
    public static function parse(string $json, string $name): ?array
    {
        $data = Json::decodeObject($json);
        $releases = Json::list(Json::at($data, 'packages', $name));
        if ($data === null || $releases === []) {
            return null;
        }

        return isset($data['minified']) ? MetadataMinifier::expand($releases) : array_map([Json::class, 'map'], $releases);
    }
}

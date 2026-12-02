<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Detect;

use Magekwik\FitCheck\Data\DataPaths;
use Magekwik\FitCheck\Support\Json;

/**
 * Maps a Docker image reference to a service id and a version, using data/images.json.
 */
final class ImageMap
{
    /**
     * @param array<string, string> $images
     */
    public function __construct(private readonly array $images) {}

    public static function bundled(): self
    {
        $data = Json::decodeObject((string) @file_get_contents(DataPaths::bundledDir() . '/images.json'));

        return new self(Json::stringMap(Json::at($data, 'images')));
    }

    /**
     * @return array{service: string, version: ?string, tag: ?string}|null null when the image is not a known service
     */
    public function resolve(string $reference): ?array
    {
        $reference = trim($reference);
        $digest = null;
        if (str_contains($reference, '@')) {
            [$reference, $digest] = explode('@', $reference, 2);
        }
        $parts = explode('/', $reference);
        if (count($parts) > 1 && (str_contains($parts[0], '.') || str_contains($parts[0], ':') || $parts[0] === 'localhost')) {
            array_shift($parts);
        }
        $last = (string) array_pop($parts);
        $tag = null;
        if (str_contains($last, ':')) {
            [$last, $tag] = explode(':', $last, 2);
        }
        $parts[] = $last;
        $name = strtolower(implode('/', $parts));
        if (str_starts_with($name, 'library/')) {
            $name = substr($name, 8);
        }
        if (str_starts_with($name, 'docker/library/')) {
            $name = substr($name, 15);
        }
        $service = $this->images[$name] ?? null;
        if ($service === null) {
            return null;
        }

        return ['service' => $service, 'version' => $tag === null ? null : self::normaliseTag($tag), 'tag' => $tag ?? ($digest !== null ? '@' . $digest : null)];
    }

    /**
     * "10.11.6-jammy" => "10.11.6", "8.3-fpm-alpine" => "8.3", "v1.2" => "1.2".
     * Floating or non-numeric tags ("latest", "lts", "stable") give null: they cannot be checked.
     */
    public static function normaliseTag(string $tag): ?string
    {
        if (preg_match('/^v?(\d+(?:\.\d+)*)(?:[-_+].*)?$/i', trim($tag), $m) !== 1) {
            return null;
        }

        return $m[1];
    }
}

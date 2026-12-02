<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Composer;

use Magekwik\FitCheck\Support\Json;

final class Lock
{
    /**
     * @param array<string, LockPackage> $packages name => package, both packages and packages-dev
     */
    public function __construct(
        public readonly ?string $contentHash,
        public readonly array $packages,
    ) {}

    public static function parse(string $json): ?self
    {
        $data = Json::decodeObject($json);
        if ($data === null) {
            return null;
        }
        $packages = [];
        foreach (['packages' => false, 'packages-dev' => true] as $key => $dev) {
            foreach (Json::list($data[$key] ?? null) as $entry) {
                $package = LockPackage::fromArray(Json::map($entry), $dev);
                if ($package !== null) {
                    $packages[$package->name] = $package;
                }
            }
        }
        ksort($packages);

        return new self(Json::string($data['content-hash'] ?? null), $packages);
    }

    public function get(string $name): ?LockPackage
    {
        return $this->packages[strtolower($name)] ?? null;
    }

    public function has(string $name): bool
    {
        return isset($this->packages[strtolower($name)]);
    }

    public static function isPlatformPackage(string $name): bool
    {
        return $name === 'php' || $name === 'composer' || $name === 'composer-plugin-api' || $name === 'composer-runtime-api'
            || str_starts_with($name, 'ext-') || str_starts_with($name, 'lib-') || str_starts_with($name, 'php-');
    }
}

<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Composer;

use Magekwik\FitCheck\Support\Json;

final class LockPackage
{
    /**
     * @param array<string, string> $require
     * @param array<string, string> $replace
     * @param array<string, string> $provide
     * @param array<string, mixed> $extra
     */
    public function __construct(
        public readonly string $name,
        public readonly string $version,
        public readonly string $type,
        public readonly array $require,
        public readonly array $replace,
        public readonly array $provide,
        public readonly array $extra,
        public readonly bool $dev,
        public readonly bool $abandoned,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data, bool $dev): ?self
    {
        $name = Json::string($data['name'] ?? null);
        $version = Json::string($data['version'] ?? null);
        if ($name === null || $version === null) {
            return null;
        }

        return new self(
            strtolower($name),
            $version,
            Json::string($data['type'] ?? null) ?? 'library',
            self::links($data['require'] ?? null),
            self::links($data['replace'] ?? null),
            self::links($data['provide'] ?? null),
            Json::map($data['extra'] ?? null),
            $dev,
            isset($data['abandoned']) && $data['abandoned'] !== false,
        );
    }

    /**
     * @return array<string, string> lower-cased package names
     */
    private static function links(mixed $value): array
    {
        $out = [];
        foreach (Json::stringMap($value) as $name => $constraint) {
            $out[strtolower($name)] = $constraint;
        }

        return $out;
    }

    public function vendor(): string
    {
        return explode('/', $this->name)[0];
    }

    public function requiresPhp(): ?string
    {
        return $this->require['php'] ?? null;
    }
}

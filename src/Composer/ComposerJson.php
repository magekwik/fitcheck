<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Composer;

use Magekwik\FitCheck\Support\Json;

final class ComposerJson
{
    /**
     * @param array<string, mixed> $data
     */
    private function __construct(
        public readonly string $raw,
        public readonly array $data,
    ) {}

    public static function parse(string $json): ?self
    {
        $data = Json::decodeObject($json);

        return $data === null ? null : new self($json, $data);
    }

    /**
     * @return array<string, string>
     */
    public function require(): array
    {
        return self::lower(Json::stringMap($this->data['require'] ?? null));
    }

    /**
     * @return array<string, string>
     */
    public function requireDev(): array
    {
        return self::lower(Json::stringMap($this->data['require-dev'] ?? null));
    }

    public function platformPhp(): ?string
    {
        return Json::string(Json::at($this->data, 'config', 'platform', 'php'));
    }

    /**
     * @return array<string, string>
     */
    public function platform(): array
    {
        return self::lower(Json::stringMap(Json::at($this->data, 'config', 'platform')));
    }

    /**
     * @return array<string, mixed>
     */
    public function extra(): array
    {
        return Json::map($this->data['extra'] ?? null);
    }

    /**
     * @param array<string, string> $map
     * @return array<string, string>
     */
    private static function lower(array $map): array
    {
        $out = [];
        foreach ($map as $k => $v) {
            $out[strtolower($k)] = $v;
        }

        return $out;
    }
}

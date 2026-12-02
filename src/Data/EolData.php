<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Data;

use Magekwik\FitCheck\Support\Json;

/**
 * data/eol.json: PHP security support end dates (php.net) and service end of support notes (Adobe).
 */
final class EolData
{
    /**
     * @param array<string, string> $phpSecurityEnds minor => YYYY-MM-DD
     * @param list<array{service: string, version: string, ends: string, lines: list<string>}> $services
     */
    public function __construct(
        private readonly array $phpSecurityEnds,
        private readonly array $services,
    ) {}

    public static function bundled(): self
    {
        $dir = DataPaths::bundledDir();
        $json = @file_get_contents($dir . '/eol.json');
        if ($json === false) {
            throw new DataException('The bundled data/eol.json is missing.');
        }
        $errors = SchemaValidator::errors($json, $dir . '/eol.schema.json');
        if ($errors !== []) {
            throw new DataException('The bundled data/eol.json does not match its schema: ' . implode('; ', array_slice($errors, 0, 3)));
        }
        $data = Json::decodeObject($json) ?? [];
        $php = [];
        foreach (Json::map($data['php'] ?? null) as $minor => $dates) {
            $end = Json::string(Json::at($dates, 'security_support_ends'));
            if ($end !== null) {
                $php[$minor] = $end;
            }
        }
        $services = [];
        foreach (Json::list($data['services'] ?? null) as $entry) {
            $services[] = [
                'service' => Json::string(Json::at($entry, 'service')) ?? '',
                'version' => Json::string(Json::at($entry, 'version')) ?? '',
                'ends' => Json::string(Json::at($entry, 'ends')) ?? '',
                'lines' => Json::stringList(Json::at($entry, 'lines')),
            ];
        }

        return new self($php, $services);
    }

    public function phpSecurityEnds(string $phpVersion): ?string
    {
        if (preg_match('/^(\d+\.\d+)/', $phpVersion, $m) !== 1) {
            return null;
        }

        return $this->phpSecurityEnds[$m[1]] ?? null;
    }

    /**
     * @return list<array{service: string, version: string, ends: string, lines: list<string>}>
     */
    public function services(): array
    {
        return $this->services;
    }
}

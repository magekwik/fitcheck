<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Data;

use Magekwik\FitCheck\Support\Clock;
use Magekwik\FitCheck\Support\Json;
use Magekwik\FitCheck\Support\Versions;

final class Matrix
{
    public const STALE_AFTER_DAYS = 120;

    /**
     * @param array<string, MatrixVersion> $versions newest first
     * @param array<string, array<string, ?string>> $lines
     * @param array<string, string> $mageOs
     */
    public function __construct(
        public readonly string $generated,
        public readonly string $source,
        private readonly array $versions,
        private readonly array $lines,
        private readonly array $mageOs,
    ) {}

    /**
     * @param array<string, mixed> $data already validated against data/matrix.schema.json
     */
    public static function fromArray(array $data, string $source): self
    {
        $versions = [];
        foreach (Json::map($data['versions'] ?? null) as $version => $entry) {
            $versions[$version] = new MatrixVersion(
                $version,
                Json::string(Json::at($entry, 'line')) ?? '',
                self::services(Json::at($entry, 'supported')),
                Json::at($entry, 'cloud', 'supported') === null ? null : self::services(Json::at($entry, 'cloud', 'supported')),
                Json::string(Json::at($entry, 'installable', 'php')),
                Json::at($entry, 'verified') === true,
                self::notes(Json::at($entry, 'notes')),
                self::notes(Json::at($entry, 'cloud', 'notes')),
            );
        }
        uksort($versions, [Versions::class, 'compareDesc']);

        $lines = [];
        foreach (Json::map($data['lines'] ?? null) as $line => $dates) {
            $lines[$line] = [];
            foreach (Json::map($dates) as $key => $value) {
                $lines[$line][$key] = Json::string($value);
            }
        }

        return new self(
            Json::string($data['generated'] ?? null) ?? '',
            $source,
            $versions,
            $lines,
            Json::stringMap(Json::at($data, 'distributions', 'mage-os')),
        );
    }

    /**
     * @return array<string, array{adobe: list<string>, note: string}>
     */
    private static function notes(mixed $value): array
    {
        $out = [];
        foreach (Json::map($value) as $service => $note) {
            $out[$service] = ['adobe' => Json::stringList(Json::at($note, 'adobe')), 'note' => Json::string(Json::at($note, 'note')) ?? ''];
        }

        return $out;
    }

    /**
     * @return array<string, list<string>>
     */
    private static function services(mixed $value): array
    {
        $out = [];
        foreach (Json::map($value) as $service => $values) {
            $out[$service] = Json::stringList($values);
        }

        return $out;
    }

    public function version(string $version): ?MatrixVersion
    {
        return $this->versions[$version] ?? null;
    }

    /**
     * @return array<string, MatrixVersion> newest first
     */
    public function versions(): array
    {
        return $this->versions;
    }

    /**
     * @return array<string, ?string>|null ga, standard_support_ends, extended_support_ends, security_only_ends
     */
    public function line(string $line): ?array
    {
        return $this->lines[$line] ?? null;
    }

    /**
     * @return array<string, array<string, ?string>>
     */
    public function lines(): array
    {
        return $this->lines;
    }

    public function latestPatchOf(string $line): ?string
    {
        foreach ($this->versions as $version => $entry) {
            if ($entry->line === $line) {
                return $version;
            }
        }

        return null;
    }

    public function newestVersion(): ?string
    {
        return array_key_first($this->versions);
    }

    public function mageOsUpstream(string $mageOsVersion): ?string
    {
        return $this->mageOs[$mageOsVersion] ?? null;
    }

    public function ageInDays(?\DateTimeImmutable $today = null): ?int
    {
        $generated = Clock::date($this->generated);
        if ($generated === null) {
            return null;
        }
        $today ??= Clock::today();
        if ($generated > $today) {
            return 0;
        }
        return $today->diff($generated)->days;
    }

    public function isStale(?\DateTimeImmutable $today = null): bool
    {
        $age = $this->ageInDays($today);

        return $age === null || $age > self::STALE_AFTER_DAYS;
    }
}

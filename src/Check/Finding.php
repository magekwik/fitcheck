<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Check;

/**
 * One problem found. Messages are written for a tired developer: what was found, where,
 * what is expected, and how to fix it.
 */
final class Finding
{
    public const DOCS_BASE = 'https://magekwik.com/fitcheck/';

    /**
     * @param array<string, mixed> $subject type, name, found, expected and any extra keys
     * @param array{file: string, line: ?int}|null $location
     * @param array<string, mixed> $details extra data for the JSON report (for example a full package list)
     */
    public function __construct(
        public readonly string $check,
        public readonly string $rule,
        public readonly string $severity,
        public readonly string $title,
        public readonly string $message,
        public readonly array $subject,
        public readonly ?array $location,
        public readonly string $fix,
        public readonly bool $introduced = false,
        public readonly array $details = [],
    ) {}

    /**
     * @return array{file: string, line: ?int}|null
     */
    public static function location(?string $file, ?int $line = null): ?array
    {
        return $file === null ? null : ['file' => $file, 'line' => $line];
    }

    public function docsUrl(): string
    {
        return self::DOCS_BASE . (str_starts_with($this->check, 'MK') ? $this->check : strtolower($this->check));
    }

    /** sha256 of check, rule, subject and file: stable across runs and line moves. */
    public function fingerprint(): string
    {
        return hash('sha256', implode("\n", [
            $this->check,
            $this->rule,
            (string) json_encode($this->subject, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            $this->location['file'] ?? '',
        ]));
    }

    public function withIntroduced(bool $introduced): self
    {
        return new self($this->check, $this->rule, $this->severity, $this->title, $this->message, $this->subject, $this->location, $this->fix, $introduced, $this->details);
    }

    public function withSeverity(string $severity, ?string $messageSuffix = null): self
    {
        return new self($this->check, $this->rule, $severity, $this->title, $this->message . ($messageSuffix ?? ''), $this->subject, $this->location, $this->fix, $this->introduced, $this->details);
    }

    public function where(): ?string
    {
        if ($this->location === null) {
            return null;
        }

        return $this->location['line'] === null ? $this->location['file'] : $this->location['file'] . ':' . $this->location['line'];
    }
}

<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Init;

/** What init did with one file. */
final class Step
{
    public const WRITTEN = 'written';
    public const UPDATED = 'updated';
    public const PRESENT = 'present';
    public const MANUAL = 'manual';

    /**
     * @param string $status written (new file), updated (added to a file), present (already set up), manual (the person must add it)
     * @param string $path the file, relative to the repository root
     * @param string|null $snippet for manual: the text to add
     */
    public function __construct(
        public readonly string $status,
        public readonly string $path,
        public readonly string $message,
        public readonly ?string $snippet = null,
    ) {}

    public function changed(): bool
    {
        return $this->status === self::WRITTEN || $this->status === self::UPDATED;
    }
}

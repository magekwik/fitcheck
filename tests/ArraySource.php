<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Tests;

use Magekwik\FitCheck\Repo\FileSource;

final class ArraySource implements FileSource
{
    /**
     * @param array<string, string> $files
     */
    public function __construct(private readonly array $files) {}

    public function read(string $path): ?string
    {
        return $this->files[$path] ?? null;
    }

    public function files(): array
    {
        return array_keys($this->files);
    }

    public function describe(): string
    {
        return 'memory';
    }
}

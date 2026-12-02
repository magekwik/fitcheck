<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Repo;

/**
 * Read-only view of a repository at one point in time: the working tree, a directory or a Git ref.
 * Detectors only read through this interface, so base and head are handled the same way.
 */
interface FileSource
{
    /** File contents, or null when the file does not exist. Paths are relative, with forward slashes. */
    public function read(string $path): ?string;

    /**
     * Every file that detectors may look at (heavy directories such as vendor/ are skipped).
     *
     * @return list<string>
     */
    public function files(): array;

    /** Human readable description, for messages. */
    public function describe(): string;
}

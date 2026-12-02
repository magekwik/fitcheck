<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Repo;

final class DirectorySource implements FileSource
{
    /** @var list<string>|null */
    private ?array $files = null;

    private readonly string $root;

    public function __construct(string $root, private readonly PathFilter $filter = new PathFilter())
    {
        $this->root = rtrim($root, '/');
    }

    public function read(string $path): ?string
    {
        $file = $this->root . '/' . ltrim($path, '/');
        if (!is_file($file) || !is_readable($file)) {
            return null;
        }
        $content = file_get_contents($file);

        return $content === false ? null : $content;
    }

    public function files(): array
    {
        if ($this->files === null) {
            $found = [];
            $this->walk('', $found);
            sort($found);
            $this->files = $found;
        }

        return $this->files;
    }

    /**
     * @param list<string> $found
     */
    private function walk(string $relativeDir, array &$found): void
    {
        $dir = $relativeDir === '' ? $this->root : $this->root . '/' . $relativeDir;
        $entries = @scandir($dir);
        if ($entries === false) {
            return;
        }
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $relative = $relativeDir === '' ? $entry : $relativeDir . '/' . $entry;
            $full = $dir . '/' . $entry;
            if (is_link($full)) {
                continue;
            }
            if (is_dir($full)) {
                if (!$this->filter->skipsDirectory($relative)) {
                    $this->walk($relative, $found);
                }
            } elseif ($this->filter->accepts($relative)) {
                $found[] = $relative;
            }
        }
    }

    public function describe(): string
    {
        return $this->root;
    }

    public function root(): string
    {
        return $this->root;
    }
}

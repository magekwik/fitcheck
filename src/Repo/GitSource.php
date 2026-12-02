<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Repo;

/**
 * Files at a Git ref, read with `git show <ref>:<path>` and listed with `git ls-tree`.
 * Only git itself is run; nothing from the repository is executed.
 */
final class GitSource implements FileSource
{
    /** @var list<string>|null */
    private ?array $files = null;

    /** @var array<string, ?string> */
    private array $cache = [];

    private ?string $prefix = null;

    public function __construct(
        private readonly string $repoDir,
        private readonly string $ref,
        private readonly PathFilter $filter = new PathFilter(),
    ) {}

    public static function verifyRef(string $repoDir, string $ref): void
    {
        [$code, , $err] = self::git($repoDir, ['rev-parse', '--verify', '--quiet', $ref . '^{commit}']);
        if ($code !== 0) {
            throw new GitException(sprintf(
                'Cannot find the base ref "%s" in %s. Fetch it first (for example: git fetch origin %s), or use --base-lock=<file>.%s',
                $ref,
                $repoDir,
                preg_replace('#^origin/#', '', $ref) ?? $ref,
                $err !== '' ? ' Git said: ' . trim($err) : '',
            ));
        }
    }

    /**
     * Files in the working tree that Git can see: tracked, or untracked and not ignored. A git-ignored
     * file (a local .env) never reaches CI, so it must not count as part of the head of a PR.
     *
     * @return list<string>|null null when the directory is not a Git work tree
     */
    public static function visibleFiles(string $workingDir): ?array
    {
        [$code, $out] = self::git($workingDir, ['ls-files', '--cached', '--others', '--exclude-standard']);
        if ($code !== 0) {
            return null;
        }

        return array_values(array_filter(preg_split('/\R/', trim($out)) ?: [], static fn(string $l): bool => $l !== ''));
    }

    public function read(string $path): ?string
    {
        $path = ltrim($path, '/');
        if (!array_key_exists($path, $this->cache)) {
            [$code, $out] = self::git($this->repoDir, ['show', $this->ref . ':' . $this->prefix() . $path]);
            $this->cache[$path] = $code === 0 ? $out : null;
        }

        return $this->cache[$path];
    }

    public function files(): array
    {
        if ($this->files === null) {
            [$code, $out] = self::git($this->repoDir, ['ls-tree', '-r', '--name-only', '--full-tree', $this->ref, '--', $this->prefix() === '' ? '.' : $this->prefix()]);
            $this->files = [];
            if ($code === 0) {
                $prefix = $this->prefix();
                foreach (preg_split('/\R/', trim($out)) ?: [] as $line) {
                    if ($line === '' || ($prefix !== '' && !str_starts_with($line, $prefix))) {
                        continue;
                    }
                    $relative = substr($line, strlen($prefix));
                    if ($this->filter->accepts($relative) && !$this->inSkippedDir($relative)) {
                        $this->files[] = $relative;
                    }
                }
            }
            sort($this->files);
        }

        return $this->files;
    }

    private function inSkippedDir(string $relative): bool
    {
        $parts = explode('/', $relative);
        array_pop($parts);
        $dir = '';
        foreach ($parts as $part) {
            $dir = $dir === '' ? $part : $dir . '/' . $part;
            if ($this->filter->skipsDirectory($dir)) {
                return true;
            }
        }

        return false;
    }

    /** Path of the working directory inside the repository, with a trailing slash, or "". */
    private function prefix(): string
    {
        if ($this->prefix === null) {
            [$code, $out] = self::git($this->repoDir, ['rev-parse', '--show-prefix']);
            $this->prefix = $code === 0 ? trim($out) : '';
        }

        return $this->prefix;
    }

    public function describe(): string
    {
        return $this->ref;
    }

    /**
     * @param list<string> $args
     * @return array{int, string, string}
     */
    public static function git(string $repoDir, array $args): array
    {
        $process = @proc_open(array_merge(['git', '-C', $repoDir], $args), [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($process)) {
            throw new GitException('Cannot run git. Is it installed?');
        }
        $out = (string) stream_get_contents($pipes[1]);
        $err = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return [proc_close($process), $out, $err];
    }
}

<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Init;

/**
 * Where the store's CI runs, for init: from the CI files already in the repository, else from the
 * host of the `origin` remote. Reads .git/config as a file, so it needs no git binary and works in
 * the Docker image whatever the folder's owner.
 */
final class Platform
{
    public const GITHUB = 'github';
    public const GITLAB = 'gitlab';
    public const BITBUCKET = 'bitbucket';
    public const ALL = [self::GITHUB, self::GITLAB, self::BITBUCKET];

    /**
     * @param string|null $name github, gitlab, bitbucket, or null when unknown
     * @param string|null $host the origin remote's host, for example gitlab.com
     */
    public function __construct(public readonly ?string $name, public readonly ?string $host) {}

    public static function detect(string $root): self
    {
        $host = self::originHost($root);
        $name = match (true) {
            is_dir($root . '/.github/workflows') => self::GITHUB,
            is_file($root . '/.gitlab-ci.yml') => self::GITLAB,
            is_file($root . '/bitbucket-pipelines.yml') => self::BITBUCKET,
            default => self::fromHost($host),
        };

        return new self($name, $host);
    }

    /** gitlab.com runs the CI/CD component; any other GitLab host gets the plain template, which works on every version. */
    public function isGitLabDotCom(): bool
    {
        return $this->host === null || strtolower($this->host) === 'gitlab.com';
    }

    private static function fromHost(?string $host): ?string
    {
        $host = strtolower($host ?? '');

        return match (true) {
            str_contains($host, 'github') => self::GITHUB,
            str_contains($host, 'gitlab') => self::GITLAB,
            str_contains($host, 'bitbucket') => self::BITBUCKET,
            default => null,
        };
    }

    /**
     * The host of remote "origin" (or the first remote), from https://host/..., ssh://git@host/... or git@host:...
     * An SSH alias such as github-work is returned as it is; fromHost() still recognises it.
     */
    public static function originHost(string $root): ?string
    {
        $config = self::gitConfigFile($root);
        if ($config === null) {
            return null;
        }
        $content = (string) file_get_contents($config);
        $urls = [];
        $remote = null;
        foreach (preg_split('/\R/', $content) ?: [] as $line) {
            if (preg_match('/^\s*\[remote\s+"([^"]+)"\]/', $line, $m) === 1) {
                $remote = $m[1];
            } elseif (preg_match('/^\s*\[/', $line) === 1) {
                $remote = null;
            } elseif ($remote !== null && preg_match('/^\s*url\s*=\s*(\S+)/', $line, $m) === 1) {
                $urls[$remote] ??= $m[1];
            }
        }
        $url = $urls['origin'] ?? (reset($urls) ?: null);
        if ($url === null) {
            return null;
        }
        if (preg_match('#^[a-z+]+://(?:[^@/]+@)?([^/:]+)#i', $url, $m) === 1 || preg_match('#^(?:[^@/]+@)?([^/:]+):#', $url, $m) === 1) {
            return $m[1];
        }

        return null;
    }

    private static function gitConfigFile(string $root): ?string
    {
        $git = $root . '/.git';
        if (is_dir($git)) {
            return is_file($git . '/config') ? $git . '/config' : null;
        }
        if (!is_file($git) || preg_match('/^gitdir:\s*(.+)$/m', (string) file_get_contents($git), $m) !== 1) {
            return null;
        }
        $gitDir = trim($m[1]);
        if (!str_starts_with($gitDir, '/')) {
            $gitDir = $root . '/' . $gitDir;
        }
        $common = is_file($gitDir . '/commondir') ? $gitDir . '/' . trim((string) file_get_contents($gitDir . '/commondir')) : $gitDir;

        return is_file($common . '/config') ? $common . '/config' : null;
    }

    /** The top of the Git work tree that holds $dir, or $dir itself when it is not in one. */
    public static function repoRoot(string $dir): string
    {
        for ($current = $dir; ; $current = dirname($current)) {
            if (file_exists($current . '/.git')) {
                return $current;
            }
            if (dirname($current) === $current) {
                return $dir;
            }
        }
    }
}

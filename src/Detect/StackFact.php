<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Detect;

/**
 * One declared service version: "mariadb 10.11 in docker-compose.yml line 14 (local)".
 */
final class StackFact
{
    public const ENV_CI = 'ci';
    public const ENV_LOCAL = 'local';
    public const ENV_PRODUCTION = 'production';
    public const ENV_UNKNOWN = 'unknown';
    /** config.platform.php: the PHP the lock was resolved for, not a runtime. */
    public const ENV_PLATFORM = 'platform';

    /**
     * @param string|null $version normalised version ("10.11.6"); null when the tag is unpinned or unresolved
     * @param string $raw the value as written ("mariadb:10.11.6-jammy", "8.3")
     */
    public function __construct(
        public readonly string $service,
        public readonly ?string $version,
        public readonly string $raw,
        public readonly string $sourceFile,
        public readonly ?int $line,
        public readonly string $environment,
        public readonly bool $declared = false,
    ) {}

    public function isRuntime(): bool
    {
        return $this->environment !== self::ENV_PLATFORM;
    }

    /** Severity is lowered one level for local development environments. */
    public function isLocal(): bool
    {
        return $this->environment === self::ENV_LOCAL;
    }

    public function location(): string
    {
        return $this->line === null ? $this->sourceFile : $this->sourceFile . ':' . $this->line;
    }

    /** Identity used to match the same fact on base and head. */
    public function key(): string
    {
        return $this->service . '|' . $this->sourceFile . '|' . $this->environment;
    }
}

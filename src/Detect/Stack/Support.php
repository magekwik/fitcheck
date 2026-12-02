<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Detect\Stack;

use Magekwik\FitCheck\Detect\ImageMap;
use Magekwik\FitCheck\Detect\LineFinder;
use Magekwik\FitCheck\Detect\StackFact;
use Magekwik\FitCheck\Support\Json;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/** Helpers shared by the stack detectors. */
final class Support
{
    /**
     * Parses YAML without object support. Null (and a note) when the file cannot be parsed.
     *
     * @return array<string, mixed>|null
     */
    public static function yaml(string $content, string $file, DetectionNotes $notes): ?array
    {
        try {
            $data = Yaml::parse($content, Yaml::PARSE_CUSTOM_TAGS);
        } catch (ParseException $e) {
            $notes->unreadable($file, 'YAML error: ' . $e->getMessage());

            return null;
        }

        return is_array($data) ? Json::map($data) : null;
    }

    /**
     * YAML turns an unquoted 8.10 into the float 8.1. Read the value as written on its line when possible.
     */
    public static function scalar(mixed $value, ?string $lineText = null, ?string $key = null): ?string
    {
        if ($lineText !== null && $key !== null && (is_float($value) || is_int($value))) {
            if (preg_match('/' . preg_quote($key, '/') . '\s*:\s*["\']?([0-9][0-9.]*)/', $lineText, $m) === 1) {
                return $m[1];
            }
        }
        if ($value instanceof \Symfony\Component\Yaml\Tag\TaggedValue) {
            $value = $value->getValue();
        }

        return Json::string($value);
    }

    /**
     * @return array<string, string>
     */
    public static function dotenv(string $content): array
    {
        $vars = [];
        foreach (preg_split('/\R/', $content) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#') {
                continue;
            }
            if (preg_match('/^(?:export\s+)?([A-Za-z_][A-Za-z0-9_]*)\s*=\s*(.*)$/', $line, $m) !== 1) {
                continue;
            }
            $value = trim($m[2]);
            if ($value !== '' && ($value[0] === '"' || $value[0] === "'")) {
                $value = substr($value, 1, (int) strrpos($value, $value[0]) - 1);
            } else {
                $value = trim((string) preg_replace('/\s+#.*$/', '', $value));
            }
            $vars[$m[1]] = $value;
        }

        return $vars;
    }

    /**
     * Expands ${VAR}, ${VAR:-default}, ${VAR-default} and $VAR. Returns null when a variable has no value.
     *
     * @param array<string, string> $vars
     */
    public static function interpolate(string $value, array $vars): ?string
    {
        $unresolved = false;
        $result = preg_replace_callback(
            '/\$\{([A-Za-z_][A-Za-z0-9_]*)(?::?-([^}]*))?\}|\$([A-Za-z_][A-Za-z0-9_]*)/',
            static function (array $m) use ($vars, &$unresolved): string {
                $name = $m[1] !== '' ? $m[1] : $m[3];
                if (isset($vars[$name]) && $vars[$name] !== '') {
                    return $vars[$name];
                }
                if (isset($m[2]) && $m[2] !== '') {
                    return $m[2];
                }
                $unresolved = true;

                return '';
            },
            $value,
        );

        return $unresolved || $result === null ? null : $result;
    }

    /**
     * Builds a fact for an image reference; null when the image is not a known service.
     */
    public static function imageFact(ImageMap $images, string $reference, string $file, ?int $line, string $environment, ?string $unresolvedRaw = null): ?StackFact
    {
        $resolved = $images->resolve($reference);
        if ($resolved === null) {
            return null;
        }

        return new StackFact($resolved['service'], $unresolvedRaw === null ? $resolved['version'] : null, $unresolvedRaw ?? $reference, $file, $line, $environment);
    }

    /**
     * Image name for references that still hold an unresolved variable in the tag ("mariadb:${DB_VERSION}").
     */
    public static function imageWithoutTag(string $reference): string
    {
        return (string) preg_replace('/:[^\/]*$/', '', $reference);
    }

    public static function environmentFor(string $path): string
    {
        $base = basename($path);
        if (str_starts_with($path, '.github/') || $path === '.gitlab-ci.yml' || $path === 'bitbucket-pipelines.yml') {
            return StackFact::ENV_CI;
        }
        if (str_starts_with($path, '.ddev/') || preg_match('/^(docker-)?compose\.(override|dev|local)\.ya?ml$/', $base) === 1) {
            return StackFact::ENV_LOCAL;
        }
        if (str_starts_with($path, '.magento') || str_starts_with($path, '.platform')) {
            return StackFact::ENV_PRODUCTION;
        }

        return StackFact::ENV_UNKNOWN;
    }

    public static function lineText(string $content, ?int $line): ?string
    {
        if ($line === null) {
            return null;
        }
        $lines = preg_split('/\R/', $content) ?: [];

        return $lines[$line - 1] ?? null;
    }

    public static function finder(string $content): LineFinder
    {
        return new LineFinder($content);
    }
}

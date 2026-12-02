<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Detect\Stack;

use Magekwik\FitCheck\Detect\ImageMap;
use Magekwik\FitCheck\Detect\StackFact;
use Magekwik\FitCheck\Repo\FileSource;

/**
 * Dockerfile, Dockerfile.*, *.Dockerfile: FROM lines (with ARG defaults) and COPY --from=<image>.
 */
final class DockerfileDetector implements StackDetector
{
    public function __construct(private readonly ImageMap $images) {}

    public static function isDockerfile(string $path): bool
    {
        $base = basename($path);

        return $base === 'Dockerfile' || str_starts_with($base, 'Dockerfile.') || preg_match('/\.dockerfile$/i', $base) === 1;
    }

    public function detect(FileSource $files, DetectionNotes $notes): array
    {
        $facts = [];
        foreach ($files->files() as $path) {
            if (!self::isDockerfile($path)) {
                continue;
            }
            $content = $files->read($path);
            if ($content !== null) {
                array_push($facts, ...$this->parse($content, $path));
            }
        }

        return $facts;
    }

    /**
     * @return list<StackFact>
     */
    public function parse(string $content, string $path): array
    {
        $environment = Support::environmentFor($path);
        $args = [];
        $stages = [];
        $facts = [];
        $lines = preg_split('/\R/', $content) ?: [];
        $buffer = '';
        $startLine = 0;
        foreach ($lines as $i => $line) {
            if ($buffer === '') {
                $startLine = $i + 1;
            }
            if (preg_match('/\\\\\s*$/', $line) === 1) {
                $buffer .= preg_replace('/\\\\\s*$/', ' ', $line);
                continue;
            }
            $instruction = trim($buffer . $line);
            $buffer = '';
            if ($instruction === '' || $instruction[0] === '#') {
                continue;
            }
            if (preg_match('/^ARG\s+([A-Za-z_][A-Za-z0-9_]*)(?:=(.*))?$/i', $instruction, $m) === 1) {
                $value = trim($m[2] ?? '', " \t\"'");
                if ($value !== '' && !isset($args[$m[1]])) {
                    $args[$m[1]] = $value;
                }
                continue;
            }
            if (preg_match('/^FROM\s+(?:--platform=\S+\s+)?(\S+)(?:\s+AS\s+(\S+))?/i', $instruction, $m) === 1) {
                if (isset($m[2])) {
                    $stages[] = strtolower($m[2]);
                }
                $fact = $this->fact($m[1], $args, $stages, $path, $startLine, $environment);
                if ($fact !== null) {
                    $facts[] = $fact;
                }
                continue;
            }
            if (preg_match('/^COPY\s+.*--from=(\S+)/i', $instruction, $m) === 1) {
                $fact = $this->fact($m[1], $args, $stages, $path, $startLine, $environment);
                if ($fact !== null) {
                    $facts[] = $fact;
                }
            }
        }

        return $facts;
    }

    /**
     * @param array<string, string> $args
     * @param list<string> $stages
     */
    private function fact(string $reference, array $args, array $stages, string $path, int $line, string $environment): ?StackFact
    {
        if (in_array(strtolower($reference), $stages, true) || ctype_digit($reference)) {
            return null;
        }
        $resolved = Support::interpolate($reference, $args);
        if ($resolved === null) {
            return Support::imageFact($this->images, Support::imageWithoutTag($reference), $path, $line, $environment, $reference);
        }

        return Support::imageFact($this->images, $resolved, $path, $line, $environment);
    }
}

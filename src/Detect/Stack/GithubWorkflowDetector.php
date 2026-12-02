<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Detect\Stack;

use Magekwik\FitCheck\Detect\ImageMap;
use Magekwik\FitCheck\Detect\StackFact;
use Magekwik\FitCheck\Repo\FileSource;
use Magekwik\FitCheck\Support\Json;

/**
 * .github/workflows/*.yml: shivammathur/setup-php php-version, jobs.*.services.*.image, jobs.*.container.
 * ${{ matrix.x }} expands to every value of strategy.matrix.x. Other expressions cannot be checked.
 */
final class GithubWorkflowDetector implements StackDetector
{
    public function __construct(private readonly ImageMap $images) {}

    public function detect(FileSource $files, DetectionNotes $notes): array
    {
        $facts = [];
        foreach ($files->files() as $path) {
            if (preg_match('#^\.github/workflows/[^/]+\.ya?ml$#', $path) !== 1) {
                continue;
            }
            $content = $files->read($path);
            if ($content !== null) {
                array_push($facts, ...$this->parse($content, $path, $notes));
            }
        }

        return $facts;
    }

    /**
     * @return list<StackFact>
     */
    public function parse(string $content, string $path, DetectionNotes $notes): array
    {
        $data = Support::yaml($content, $path, $notes);
        if ($data === null) {
            return [];
        }
        $finder = Support::finder($content);
        $facts = [];
        foreach (Json::map($data['jobs'] ?? null) as $job) {
            $matrix = Json::map(Json::at($job, 'strategy', 'matrix'));

            $container = Json::at($job, 'container');
            $containerImage = is_array($container) ? Json::string($container['image'] ?? null) : Json::string($container);
            if ($containerImage !== null) {
                array_push($facts, ...$this->imageFacts($containerImage, $matrix, $path, $finder->find($containerImage)));
            }
            foreach (Json::map(Json::at($job, 'services')) as $service) {
                $image = is_array($service) ? Json::string($service['image'] ?? null) : Json::string($service);
                if ($image !== null) {
                    array_push($facts, ...$this->imageFacts($image, $matrix, $path, $finder->find($image, 'image')));
                }
            }
            foreach (Json::list(Json::at($job, 'steps')) as $step) {
                $uses = Json::string(Json::at($step, 'uses'));
                if ($uses === null || !str_starts_with(strtolower($uses), 'shivammathur/setup-php')) {
                    continue;
                }
                $value = Json::at($step, 'with', 'php-version');
                if ($value === null) {
                    continue;
                }
                $line = $finder->find('php-version');
                $raw = Support::scalar($value, Support::lineText($content, $line), 'php-version');
                if ($raw === null) {
                    continue;
                }
                foreach ($this->expand($raw, $matrix) as [$expanded, $resolved]) {
                    $facts[] = new StackFact('php', $resolved ? self::phpVersion($expanded) : null, $expanded, $path, $line, StackFact::ENV_CI);
                }
            }
        }

        return $facts;
    }

    /**
     * @param array<string, mixed> $matrix
     * @return list<StackFact>
     */
    private function imageFacts(string $image, array $matrix, string $path, ?int $line): array
    {
        $facts = [];
        foreach ($this->expand($image, $matrix) as [$expanded, $resolved]) {
            $fact = $resolved
                ? Support::imageFact($this->images, $expanded, $path, $line, StackFact::ENV_CI)
                : Support::imageFact($this->images, Support::imageWithoutTag($expanded), $path, $line, StackFact::ENV_CI, $expanded);
            if ($fact !== null) {
                $facts[] = $fact;
            }
        }

        return $facts;
    }

    /**
     * @param array<string, mixed> $matrix
     * @return list<array{string, bool}> value and whether every expression was resolved
     */
    private function expand(string $value, array $matrix): array
    {
        if (preg_match('/\$\{\{\s*matrix\.([A-Za-z0-9_-]+)\s*\}\}/', $value, $m) === 1) {
            $values = $matrix[$m[1]] ?? null;
            if (!is_array($values) || $values === []) {
                return [[$value, false]];
            }
            $out = [];
            foreach ($values as $v) {
                $s = Json::string($v);
                if ($s !== null) {
                    array_push($out, ...$this->expand(str_replace($m[0], $s, $value), $matrix));
                }
            }

            return $out;
        }

        return [[$value, !str_contains($value, '${{')]];
    }

    private static function phpVersion(string $value): ?string
    {
        return preg_match('/^(\d+\.\d+(?:\.\d+)?)/', trim($value), $m) === 1 ? $m[1] : null;
    }
}

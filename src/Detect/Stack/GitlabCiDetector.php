<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Detect\Stack;

use Magekwik\FitCheck\Detect\ImageMap;
use Magekwik\FitCheck\Detect\StackFact;
use Magekwik\FitCheck\Repo\FileSource;
use Magekwik\FitCheck\Support\Json;

/**
 * .gitlab-ci.yml and its local includes: image and services, at the top level, in default: and in jobs.
 * $VAR and ${VAR} come from top-level variables.
 */
final class GitlabCiDetector implements StackDetector
{
    private const MAX_INCLUDES = 20;

    public function __construct(private readonly ImageMap $images) {}

    public function detect(FileSource $files, DetectionNotes $notes): array
    {
        $root = $files->read('.gitlab-ci.yml');
        if ($root === null) {
            return [];
        }
        $queue = [['.gitlab-ci.yml', $root]];
        $seen = ['.gitlab-ci.yml' => true];
        $documents = [];
        while ($queue !== [] && count($seen) <= self::MAX_INCLUDES) {
            [$path, $content] = array_shift($queue);
            $data = Support::yaml($content, $path, $notes);
            if ($data === null) {
                continue;
            }
            $documents[] = [$path, $content, $data];
            foreach ($this->localIncludes($data['include'] ?? null) as $include) {
                $include = ltrim($include, '/');
                if (isset($seen[$include]) || str_contains($include, '*')) {
                    continue;
                }
                $seen[$include] = true;
                $included = $files->read($include);
                if ($included !== null) {
                    $queue[] = [$include, $included];
                }
            }
        }

        $variables = [];
        foreach ($documents as [, , $data]) {
            $variables += $this->variables($data['variables'] ?? null);
        }
        $facts = [];
        foreach ($documents as [$path, $content, $data]) {
            array_push($facts, ...$this->facts($data, $content, $path, $variables));
        }

        return $facts;
    }

    /**
     * @return list<string>
     */
    private function localIncludes(mixed $include): array
    {
        if (is_string($include)) {
            return str_starts_with($include, 'http') ? [] : [$include];
        }
        if (!is_array($include)) {
            return [];
        }
        if (isset($include['local'])) {
            return Json::stringList([$include['local']]);
        }
        $out = [];
        foreach ($include as $item) {
            array_push($out, ...$this->localIncludes($item));
        }

        return $out;
    }

    /**
     * @return array<string, string>
     */
    private function variables(mixed $value): array
    {
        $out = [];
        foreach (Json::map($value) as $name => $v) {
            $s = is_array($v) ? Json::string($v['value'] ?? null) : Json::string($v);
            if ($s !== null) {
                $out[$name] = $s;
            }
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, string> $variables
     * @return list<StackFact>
     */
    private function facts(array $data, string $content, string $path, array $variables): array
    {
        $finder = Support::finder($content);
        $references = [];
        $blocks = [$data];
        foreach ($data as $key => $value) {
            if (is_array($value) && !in_array($key, ['variables', 'include', 'stages', 'workflow'], true)) {
                $blocks[] = $value;
            }
        }
        foreach ($blocks as $block) {
            $image = $block['image'] ?? null;
            $references[] = is_array($image) ? Json::string($image['name'] ?? null) : Json::string($image);
            foreach (Json::list($block['services'] ?? null) as $service) {
                $references[] = is_array($service) ? Json::string($service['name'] ?? null) : Json::string($service);
            }
        }
        $facts = [];
        foreach ($references as $reference) {
            if ($reference === null) {
                continue;
            }
            $line = $finder->find($reference);
            $resolved = Support::interpolate($reference, $variables);
            $fact = $resolved === null
                ? Support::imageFact($this->images, Support::imageWithoutTag($reference), $path, $line, StackFact::ENV_CI, $reference)
                : Support::imageFact($this->images, $resolved, $path, $line, StackFact::ENV_CI);
            if ($fact !== null) {
                $facts[] = $fact;
            }
        }

        return $facts;
    }
}

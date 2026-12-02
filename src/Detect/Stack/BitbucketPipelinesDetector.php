<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Detect\Stack;

use Magekwik\FitCheck\Detect\ImageMap;
use Magekwik\FitCheck\Detect\StackFact;
use Magekwik\FitCheck\Repo\FileSource;
use Magekwik\FitCheck\Support\Json;

/**
 * bitbucket-pipelines.yml: the top-level image, definitions.services.*.image and every step image.
 */
final class BitbucketPipelinesDetector implements StackDetector
{
    private const FILE = 'bitbucket-pipelines.yml';

    public function __construct(private readonly ImageMap $images) {}

    public function detect(FileSource $files, DetectionNotes $notes): array
    {
        $content = $files->read(self::FILE);
        if ($content === null) {
            return [];
        }
        $data = Support::yaml($content, self::FILE, $notes);
        if ($data === null) {
            return [];
        }
        $references = [];
        $this->collect($data, $references);
        $finder = Support::finder($content);
        $facts = [];
        foreach ($references as $reference) {
            $fact = Support::imageFact($this->images, $reference, self::FILE, $finder->find($reference), StackFact::ENV_CI);
            if ($fact !== null) {
                $facts[] = $fact;
            }
        }

        return $facts;
    }

    /**
     * @param list<string> $references
     */
    private function collect(mixed $node, array &$references): void
    {
        if (!is_array($node)) {
            return;
        }
        foreach ($node as $key => $value) {
            if ($key === 'image') {
                $image = is_array($value) ? Json::string($value['name'] ?? null) : Json::string($value);
                if ($image !== null) {
                    $references[] = $image;
                }
                continue;
            }
            $this->collect($value, $references);
        }
    }
}

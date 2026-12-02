<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Detect\Stack;

use Magekwik\FitCheck\Detect\ImageMap;
use Magekwik\FitCheck\Detect\StackFact;
use Magekwik\FitCheck\Repo\FileSource;
use Magekwik\FitCheck\Support\Json;

/**
 * docker-compose*.yml and compose*.yml (including DDEV add-ons in .ddev/): services.*.image.
 * Variables come from the .env file next to the compose file, then from inline defaults.
 */
final class ComposeDetector implements StackDetector
{
    public function __construct(private readonly ImageMap $images) {}

    public static function isComposeFile(string $path): bool
    {
        return preg_match('/^(docker-)?compose([.-][A-Za-z0-9_.-]+)?\.ya?ml$/', basename($path)) === 1;
    }

    public function detect(FileSource $files, DetectionNotes $notes): array
    {
        $facts = [];
        foreach ($files->files() as $path) {
            if (!self::isComposeFile($path)) {
                continue;
            }
            $content = $files->read($path);
            if ($content === null) {
                continue;
            }
            $dir = dirname($path);
            $env = Support::dotenv((string) $files->read(($dir === '.' ? '' : $dir . '/') . '.env'));
            array_push($facts, ...$this->parse($content, $path, $env, $notes));
        }

        return $facts;
    }

    /**
     * @param array<string, string> $env
     * @return list<StackFact>
     */
    public function parse(string $content, string $path, array $env, DetectionNotes $notes): array
    {
        $data = Support::yaml($content, $path, $notes);
        if ($data === null) {
            return [];
        }
        $environment = Support::environmentFor($path);
        $finder = Support::finder($content);
        $facts = [];
        foreach (Json::map($data['services'] ?? null) as $service) {
            $image = Json::string(Json::at($service, 'image'));
            if ($image === null) {
                continue;
            }
            $line = $finder->find($image, 'image');
            $resolved = Support::interpolate($image, $env);
            $fact = $resolved === null
                ? Support::imageFact($this->images, Support::imageWithoutTag($image), $path, $line, $environment, $image)
                : Support::imageFact($this->images, $resolved, $path, $line, $environment);
            if ($fact !== null) {
                $facts[] = $fact;
            }
        }

        return $facts;
    }
}

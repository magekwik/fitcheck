<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Detect\Stack;

use Magekwik\FitCheck\Composer\ComposerJson;
use Magekwik\FitCheck\Detect\LineFinder;
use Magekwik\FitCheck\Detect\StackFact;
use Magekwik\FitCheck\Repo\FileSource;

/**
 * composer.json config.platform.php: the PHP version the lock was resolved for. Not a runtime;
 * MK002 compares it with the runtimes to find drift.
 */
final class ComposerPlatformDetector implements StackDetector
{
    public function detect(FileSource $files, DetectionNotes $notes): array
    {
        $content = $files->read('composer.json');
        if ($content === null) {
            return [];
        }
        $json = ComposerJson::parse($content);
        $php = $json?->platformPhp();
        if ($php === null) {
            return [];
        }
        $line = (new LineFinder($content))->find('"php"', $php);

        return [new StackFact('php', $php, $php, 'composer.json', $line, StackFact::ENV_PLATFORM)];
    }
}

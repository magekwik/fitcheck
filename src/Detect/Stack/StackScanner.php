<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Detect\Stack;

use Magekwik\FitCheck\Config\Config;
use Magekwik\FitCheck\Detect\ImageMap;
use Magekwik\FitCheck\Detect\StackFact;
use Magekwik\FitCheck\Repo\FileSource;

/**
 * Runs every stack detector over one file source.
 */
final class StackScanner
{
    public DetectionNotes $notes;

    public function __construct(private readonly ImageMap $images, private readonly Config $config)
    {
        $this->notes = new DetectionNotes();
    }

    /**
     * @return list<StackFact>
     */
    public function scan(FileSource $files): array
    {
        $this->notes = new DetectionNotes();
        $detectors = [
            new ConfigDetector($this->config),
            new DockerfileDetector($this->images),
            new ComposeDetector($this->images),
            new GithubWorkflowDetector($this->images),
            new GitlabCiDetector($this->images),
            new BitbucketPipelinesDetector($this->images),
            new MagentoCloudDetector(),
            new DdevDetector(),
            new WardenDetector(),
            new ComposerPlatformDetector(),
            new PhpVersionFileDetector(),
        ];
        $facts = [];
        $seen = [];
        foreach ($detectors as $detector) {
            foreach ($detector->detect($files, $this->notes) as $fact) {
                $key = $fact->service . '|' . $fact->raw . '|' . $fact->sourceFile . '|' . $fact->line;
                if (!isset($seen[$key])) {
                    $seen[$key] = true;
                    $facts[] = $fact;
                }
            }
        }

        return $facts;
    }
}

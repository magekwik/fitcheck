<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Detect;

use Magekwik\FitCheck\Composer\ComposerJson;
use Magekwik\FitCheck\Composer\Lock;
use Magekwik\FitCheck\Config\Config;
use Magekwik\FitCheck\Detect\Stack\DetectionNotes;
use Magekwik\FitCheck\Detect\Stack\MagentoCloudDetector;
use Magekwik\FitCheck\Detect\Stack\StackScanner;
use Magekwik\FitCheck\Repo\FileSource;

final class RepoStateBuilder
{
    public function __construct(
        private readonly MagentoDetector $magento,
        private readonly ImageMap $images,
        private readonly Config $config,
    ) {}

    /**
     * @param string|null $lockOverride lock contents to use instead of the source's composer.lock (--base-lock)
     * @param list<StackFact>|null $stackOverride facts to use instead of detecting them
     */
    public function build(FileSource $files, ?string $lockOverride = null, ?array $stackOverride = null): RepoState
    {
        $notes = new DetectionNotes();
        $jsonText = $files->read('composer.json');
        $composerJson = $jsonText === null ? null : ComposerJson::parse($jsonText);
        if ($jsonText !== null && $composerJson === null) {
            $notes->unreadable('composer.json', 'not valid JSON');
        }
        $lockText = $lockOverride ?? $files->read('composer.lock');
        $lock = $lockText === null ? null : Lock::parse($lockText);
        if ($lockText !== null && $lock === null) {
            $notes->unreadable('composer.lock', 'not valid JSON');
        }
        if ($stackOverride === null) {
            $scanner = new StackScanner($this->images, $this->config);
            $stack = $scanner->scan($files);
            foreach ($scanner->notes->unreadable as $file => $reason) {
                $notes->unreadable($file, $reason);
            }
        } else {
            $stack = $stackOverride;
        }

        return new RepoState(
            $files,
            $composerJson,
            $lock,
            $lockText !== null,
            $this->magento->detect($lock, $this->config),
            $stack,
            MagentoCloudDetector::isCloudRepo($files),
            $notes,
        );
    }
}

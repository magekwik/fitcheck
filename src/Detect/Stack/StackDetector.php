<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Detect\Stack;

use Magekwik\FitCheck\Detect\StackFact;
use Magekwik\FitCheck\Repo\FileSource;

interface StackDetector
{
    /**
     * @return list<StackFact>
     */
    public function detect(FileSource $files, DetectionNotes $notes): array;
}

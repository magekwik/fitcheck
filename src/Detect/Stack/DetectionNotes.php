<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Detect\Stack;

/**
 * Files a detector could not read. Reported as warnings: unread config is missing data.
 */
final class DetectionNotes
{
    /** @var array<string, string> file => reason */
    public array $unreadable = [];

    public function unreadable(string $file, string $reason): void
    {
        $this->unreadable[$file] = $reason;
    }
}

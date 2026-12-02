<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Detect\Stack;

use Magekwik\FitCheck\Detect\StackFact;
use Magekwik\FitCheck\Repo\FileSource;

/**
 * .php-version (phpenv, Herd, Valet) and .tool-versions (asdf, mise): developer machines.
 */
final class PhpVersionFileDetector implements StackDetector
{
    public function detect(FileSource $files, DetectionNotes $notes): array
    {
        $facts = [];
        $phpVersion = $files->read('.php-version');
        if ($phpVersion !== null && preg_match('/^\s*v?(\d+\.\d+(?:\.\d+)?)/', $phpVersion, $m) === 1) {
            $facts[] = new StackFact('php', $m[1], trim($phpVersion), '.php-version', 1, StackFact::ENV_LOCAL);
        }
        $toolVersions = $files->read('.tool-versions');
        if ($toolVersions !== null) {
            foreach (preg_split('/\R/', $toolVersions) ?: [] as $i => $line) {
                if (preg_match('/^\s*php\s+v?(\d+\.\d+(?:\.\d+)?)/', $line, $m) === 1) {
                    $facts[] = new StackFact('php', $m[1], trim($line), '.tool-versions', $i + 1, StackFact::ENV_LOCAL);
                }
            }
        }

        return $facts;
    }
}

<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Repo;

/**
 * Resolves the base for `check`: --base-dir (tests), --base-ref (Git), --base-lock (no Git),
 * or the CI platform's target branch variable.
 */
final class BaseResolver
{
    /** Pull request target branch variables. Sources in docs/DECISIONS.md. */
    private const CI_VARIABLES = ['GITHUB_BASE_REF', 'CI_MERGE_REQUEST_TARGET_BRANCH_NAME', 'BITBUCKET_PR_DESTINATION_BRANCH'];

    /**
     * @param array<string, string> $env
     */
    public function resolve(string $workingDir, ?string $baseRef, ?string $baseLock, ?string $baseDir, PathFilter $filter, array $env): BaseSpec
    {
        $lock = null;
        if ($baseLock !== null) {
            $lock = @file_get_contents($baseLock);
            if ($lock === false) {
                throw new \InvalidArgumentException(sprintf('Cannot read --base-lock file %s.', $baseLock));
            }
        }
        if ($baseDir !== null) {
            if (!is_dir($baseDir)) {
                throw new \InvalidArgumentException(sprintf('--base-dir %s is not a directory.', $baseDir));
            }

            return new BaseSpec(new DirectorySource($baseDir, $filter), $lock, $baseDir);
        }
        if ($baseRef === null && $lock === null) {
            foreach (self::CI_VARIABLES as $variable) {
                if (($env[$variable] ?? '') !== '') {
                    $baseRef = 'origin/' . $env[$variable];
                    break;
                }
            }
        }
        if ($baseRef !== null) {
            GitSource::verifyRef($workingDir, $baseRef);

            return new BaseSpec(new GitSource($workingDir, $baseRef, $filter), $lock, $baseRef);
        }
        if ($lock !== null) {
            return new BaseSpec(null, $lock, (string) $baseLock);
        }

        throw new \InvalidArgumentException('check needs a base to compare with: pass --base-ref=origin/main (Git) or --base-lock=<file>. Use scan to report on the repo as it stands.');
    }
}

#!/usr/bin/env php
<?php

declare(strict_types=1);

/*
 * Sets the release version in the wrapper files that pin one (the Bitbucket pipe image and base
 * image, the GitLab legacy include URLs, and the template URL init writes), or checks that they
 * already match.
 *
 * Usage: php tools/set-version.php 1.2.3 [--check]
 * Run it before tagging v1.2.3; the release workflow runs it with --check.
 */

$version = $argv[1] ?? '';
$check = in_array('--check', $argv, true);
if (preg_match('/^\d+\.\d+\.\d+$/', $version) !== 1) {
    fwrite(STDERR, "Usage: php tools/set-version.php X.Y.Z [--check]\n");
    exit(2);
}

$root = dirname(__DIR__);
$v = '\d+\.\d+\.\d+';
$rules = [
    'wrappers/bitbucket/pipe.yml' => ["#(image: magekwik/fitcheck-pipe:)$v#"],
    'wrappers/bitbucket/README.md' => ["#(magekwik(?:-hq)?/fitcheck-pipe:)$v#"],
    'wrappers/bitbucket/Dockerfile' => ["#(ARG FITCHECK_IMAGE=ghcr\\.io/magekwik/fitcheck:)$v#"],
    'wrappers/gitlab/README.md' => ["#(/-/raw/)$v(/legacy/)#"],
    'wrappers/gitlab/legacy/magekwik-fitcheck.gitlab-ci.yml' => ["#(/-/raw/)$v(/legacy/)#", "#(ref: ')$v(')#"],
    'src/Init/CiSetup.php' => ["#(/-/raw/)$v(/legacy/)#"],
];

$wrong = [];
foreach ($rules as $file => $patterns) {
    $path = $root . '/' . $file;
    $content = (string) file_get_contents($path);
    $updated = $content;
    foreach ($patterns as $pattern) {
        if (preg_match($pattern, $content) !== 1) {
            fwrite(STDERR, "No version found in $file for $pattern\n");
            exit(1);
        }
        $updated = (string) preg_replace_callback($pattern, static fn(array $m): string => $m[1] . $version . ($m[2] ?? ''), $updated);
    }
    if ($updated !== $content) {
        if ($check) {
            $wrong[] = $file;
        } else {
            file_put_contents($path, $updated);
            echo "Updated $file\n";
        }
    }
}

if ($check && $wrong !== []) {
    fwrite(STDERR, "These files do not name version $version: " . implode(', ', $wrong) . "\nRun: php tools/set-version.php $version\n");
    exit(1);
}
echo $check ? "Wrapper files name version $version.\n" : "Done.\n";

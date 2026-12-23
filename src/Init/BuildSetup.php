<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Init;

use Magekwik\FitCheck\Build\BuildPlan;
use Magekwik\FitCheck\Build\BuildTemplates;
use Magekwik\FitCheck\Support\Json;

/**
 * Adds the build check (init --build): the shared script, and the CI file that runs it on the
 * platform's own runners. Like CiSetup it writes new files, adds to an existing file only when the
 * result still parses with the job in place, and otherwise returns the snippet to paste.
 */
final class BuildSetup
{
    public const GITHUB_FILE = '.github/workflows/magento-build.yml';
    public const GITLAB_FILE = '.gitlab/magento-build.yml';

    /**
     * @param string $root the repository root, where CI files live
     */
    public function __construct(private readonly string $root, private readonly bool $write = true) {}

    /**
     * @return list<Step>
     */
    public function apply(Platform $platform, BuildPlan $plan): array
    {
        $ci = match ($platform->name) {
            Platform::GITHUB => [$this->github($plan)],
            Platform::GITLAB => $this->gitlab($plan),
            Platform::BITBUCKET => [$this->bitbucket($plan)],
            default => null,
        };
        if ($ci === null) {
            return [new Step(Step::MANUAL, '(build)', 'no CI found and the remote host is not GitHub, GitLab or Bitbucket: run init --build again with --platform')];
        }

        return [$this->script(), ...$ci];
    }

    private function script(): Step
    {
        $path = BuildTemplates::SCRIPT;
        $content = BuildTemplates::script();
        if (is_file($this->root . '/' . $path)) {
            return file_get_contents($this->root . '/' . $path) === $content
                ? new Step(Step::PRESENT, $path, 'already the current build script')
                : new Step(Step::PRESENT, $path, 'kept as it is (it differs from this version\'s script: delete it and run init --build to replace it)');
        }

        return $this->create($path, $content, 'the build steps, run by the CI job');
    }

    private function github(BuildPlan $plan): Step
    {
        if (is_file($this->root . '/' . self::GITHUB_FILE)) {
            return new Step(Step::PRESENT, self::GITHUB_FILE, 'kept as it is');
        }

        return $this->create(self::GITHUB_FILE, BuildTemplates::github($plan), 'builds every pull request on ' . $plan->describe());
    }

    /**
     * @return list<Step> the job file and the include in .gitlab-ci.yml
     */
    private function gitlab(BuildPlan $plan): array
    {
        $path = '.gitlab-ci.yml';
        $file = $this->root . '/' . $path;
        $content = is_file($file) ? (string) file_get_contents($file) : null;
        $parsed = $content === null ? [] : YamlInsert::parse($content);
        $job = BuildTemplates::gitlab($plan);
        // A file that lists its own stages without "test" would reject the job; use its first stage.
        $stages = is_array($parsed) && is_array($parsed['stages'] ?? null) ? array_values(array_filter($parsed['stages'], 'is_string')) : [];
        if ($stages !== [] && !in_array('test', $stages, true)) {
            $job = str_replace("\n  stage: test\n", "\n  stage: " . $stages[0] . "\n", $job);
        }
        $jobStep = is_file($this->root . '/' . self::GITLAB_FILE)
            ? new Step(Step::PRESENT, self::GITLAB_FILE, 'kept as it is')
            : $this->create(self::GITLAB_FILE, $job, 'builds every merge request on ' . $plan->describe());

        $item = ['  - local: ' . self::GITLAB_FILE];
        if ($content === null) {
            $include = $this->create($path, "include:\n" . $item[0] . "\n", 'includes the build job');
        } elseif (str_contains($content, self::GITLAB_FILE)) {
            $include = new Step(Step::PRESENT, $path, 'already includes the build job');
        } else {
            $updated = YamlInsert::hasTopKey($content, 'include')
                ? YamlInsert::underTopKey($content, 'include', $item)
                : rtrim($content, "\n") . "\n\ninclude:\n" . $item[0] . "\n";
            $check = $updated === null ? null : YamlInsert::parse($updated);
            $ok = is_array($check) && is_array($check['include'] ?? null)
                && in_array(['local' => self::GITLAB_FILE], $check['include'], true);
            $include = $ok
                ? $this->update($path, (string) $updated, 'now includes the build job')
                : new Step(Step::MANUAL, $path, 'could not be changed safely; add this to it', "include:\n" . $item[0]);
        }

        return [$jobStep, $include];
    }

    private function bitbucket(BuildPlan $plan): Step
    {
        $path = 'bitbucket-pipelines.yml';
        $file = $this->root . '/' . $path;
        $parts = BuildTemplates::bitbucket($plan);
        if (!is_file($file)) {
            return $this->create($path, BuildTemplates::bitbucketFile($plan), 'builds every pull request on ' . $plan->describe());
        }
        $content = (string) file_get_contents($file);
        if (str_contains($content, 'fitcheck-build.sh')) {
            return new Step(Step::PRESENT, $path, 'already runs the build check');
        }
        $snippet = implode("\n", array_merge(['definitions:', '  services:'], $parts['services'], ['', '# under the pull-requests pipeline that should build:'], $parts['step']));
        $updated = self::bitbucketInsert($content, $parts);
        $check = $updated === null ? null : YamlInsert::parse($updated);
        if (!self::bitbucketHasBuild($check)) {
            return new Step(Step::MANUAL, $path, 'could not be changed safely; add the services under definitions and the step to a pull-requests pipeline', $snippet);
        }

        return $this->update($path, (string) $updated, 'now builds every pull request on ' . $plan->describe());
    }

    /**
     * Adds the services under definitions (making it when missing) and the step to the list under
     * pull-requests: '**'. Returns null when either place cannot be found.
     *
     * @param array{step: list<string>, services: list<string>} $parts
     */
    private static function bitbucketInsert(string $content, array $parts): ?string
    {
        $rows = preg_split('/\R/', rtrim($content, "\n")) ?: [];
        $star = null;
        foreach ($rows as $i => $row) {
            if (preg_match("/^(\\s*)['\"]\\*\\*['\"]:\\s*(#.*)?$/", $row, $m) === 1) {
                $star = [$i, strlen($m[1])];
                break;
            }
        }
        if ($star === null) {
            return null;
        }
        // The step lines are written for '**' at four spaces; shift them to this file's indent.
        $shift = $star[1] - 4;
        $step = array_map(static fn(string $l): string => $shift >= 0 ? str_repeat(' ', $shift) . $l : substr($l, -$shift), $parts['step']);
        $end = $star[0] + 1;
        for ($n = count($rows); $end < $n; ++$end) {
            $row = $rows[$end];
            if (trim($row) !== '' && strlen($row) - strlen(ltrim($row, ' ')) <= $star[1] && !str_starts_with(ltrim($row), '#')) {
                break;
            }
        }
        array_splice($rows, $end, 0, $step);
        $content = implode("\n", $rows) . "\n";

        if (!YamlInsert::hasTopKey($content, 'definitions')) {
            return rtrim($content, "\n") . "\n\ndefinitions:\n  services:\n" . implode("\n", $parts['services']) . "\n";
        }
        if (preg_match('/^definitions:\s*\n((?:[ \t]+.*\n|\s*\n)*?)  services:\s*$/m', $content, $m, PREG_OFFSET_CAPTURE) === 1) {
            $at = (int) $m[0][1] + strlen($m[0][0]);

            return substr($content, 0, $at) . "\n" . implode("\n", $parts['services']) . substr($content, $at);
        }

        return YamlInsert::underTopKey($content, 'definitions', array_merge(['  services:'], $parts['services']));
    }

    /** @param array<mixed>|null $parsed */
    private static function bitbucketHasBuild(?array $parsed): bool
    {
        $services = Json::at($parsed, 'definitions', 'services');
        $list = Json::at($parsed, 'pipelines', 'pull-requests', '**');
        if (!is_array($services) || !isset($services['fitcheck-db'], $services['fitcheck-search']) || !is_array($list)) {
            return false;
        }
        foreach ($list as $item) {
            if (is_array($item) && is_array($item['step'] ?? null) && ($item['step']['name'] ?? null) === 'Magento build') {
                return true;
            }
        }

        return false;
    }

    private function create(string $path, string $content, string $message): Step
    {
        if ($this->write) {
            $file = $this->root . '/' . $path;
            if (!is_dir(dirname($file))) {
                mkdir(dirname($file), 0o777, true);
            }
            file_put_contents($file, $content);
        }

        return new Step(Step::WRITTEN, $path, $message);
    }

    private function update(string $path, string $content, string $message): Step
    {
        if ($this->write) {
            file_put_contents($this->root . '/' . $path, rtrim($content, "\n") . "\n");
        }

        return new Step(Step::UPDATED, $path, $message);
    }
}

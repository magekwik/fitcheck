<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Report;

use Magekwik\FitCheck\Command\UsageException;
use Magekwik\FitCheck\Report\Platform\BitbucketReporter;
use Magekwik\FitCheck\Report\Platform\GitHubReporter;
use Magekwik\FitCheck\Report\Platform\GitLabReporter;
use Magekwik\FitCheck\Report\Platform\PlatformReporter;

final class ReporterRegistry
{
    public const PLATFORMS = ['github', 'gitlab', 'bitbucket'];

    /**
     * @return array<string, ReporterInterface|PlatformReporter>
     */
    public function all(): array
    {
        return [
            'text' => new TextReporter(),
            'markdown' => new MarkdownReporter(),
            'json' => new JsonReporter(),
            'github' => new GitHubReporter(),
            'gitlab' => new GitLabReporter(),
            'bitbucket' => new BitbucketReporter(),
        ];
    }

    /**
     * --reporter=auto: the CI platform the run is on, else text (docs/05-platforms.md).
     *
     * @param array<string, string> $env
     */
    public static function detect(array $env): string
    {
        return match (true) {
            ($env['GITHUB_ACTIONS'] ?? '') === 'true' => 'github',
            ($env['GITLAB_CI'] ?? '') === 'true' => 'gitlab',
            ($env['BITBUCKET_BUILD_NUMBER'] ?? '') !== '' => 'bitbucket',
            default => 'text',
        };
    }

    /**
     * "--reporter=json:report.json" writes that reporter to a file; --output applies to the last
     * reporter that has no file of its own. No reporter means text.
     *
     * @param list<string> $specs
     * @param array<string, string> $env
     * @return list<array{ReporterInterface|PlatformReporter, ?string}>
     */
    public function select(array $specs, ?string $output, array $env = []): array
    {
        if ($specs === []) {
            $specs = ['text'];
        }
        $all = $this->all();
        $selected = [];
        foreach ($specs as $spec) {
            [$name, $file] = str_contains($spec, ':') ? explode(':', $spec, 2) : [$spec, null];
            if ($name === 'auto') {
                $name = self::detect($env);
            }
            $reporter = $all[$name] ?? null;
            if ($reporter === null) {
                throw new UsageException(sprintf('Unknown reporter "%s". Choose from: %s, auto.', $name, implode(', ', array_keys($all))));
            }
            if ($reporter instanceof PlatformReporter && $file !== null) {
                throw new UsageException(sprintf('The %s reporter writes to the platform, not to a file.', $name));
            }
            $selected[] = [$reporter, $file === '' ? null : $file];
        }
        if ($output !== null) {
            for ($i = count($selected) - 1; $i >= 0; $i--) {
                if ($selected[$i][1] === null && !$selected[$i][0] instanceof PlatformReporter) {
                    $selected[$i][1] = $output;
                    break;
                }
            }
        }

        return $selected;
    }
}

<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Command;

use Magekwik\FitCheck\Check\Labels;
use Magekwik\FitCheck\Config\Config;
use Magekwik\FitCheck\Detect\ImageMap;
use Magekwik\FitCheck\Detect\Stack\StackScanner;
use Magekwik\FitCheck\Detect\StackFact;
use Magekwik\FitCheck\Repo\DirectorySource;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\Question;

/**
 * Writes .magekwik-fitcheck.yml and prints the CI snippet for the platform it detects.
 * Production versions are only written when a person types them in: a guess is not a declaration.
 */
#[AsCommand(name: 'init', description: 'Write a config file and print the CI snippet for the platform it detects')]
final class InitCommand extends Command
{
    private const ASK = ['php', 'mariadb', 'mysql', 'opensearch', 'elasticsearch', 'valkey', 'redis', 'rabbitmq', 'varnish'];

    protected function configure(): void
    {
        $this
            ->addOption('working-dir', 'd', InputOption::VALUE_REQUIRED, 'The store repository', '.')
            ->addOption('platform', null, InputOption::VALUE_REQUIRED, 'github, gitlab or bitbucket (default: detected from the repo)')
            ->addOption('force', 'f', InputOption::VALUE_NONE, 'Overwrite an existing .magekwik-fitcheck.yml');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $dir = realpath(Options::string($input, 'working-dir') ?? '.');
        if ($dir === false || !is_dir($dir)) {
            $output->writeln('<error>Working directory does not exist.</error>');

            return 2;
        }
        $platform = Options::string($input, 'platform') ?? $this->detectPlatform($dir);
        if ($platform !== null && !in_array($platform, ['github', 'gitlab', 'bitbucket'], true)) {
            $output->writeln('<error>--platform must be github, gitlab or bitbucket.</error>');

            return 2;
        }

        $configFile = $dir . '/' . Config::FILE;
        if (is_file($configFile) && !(bool) $input->getOption('force')) {
            $output->writeln(sprintf('%s already exists; left as it is (use --force to replace it).', Config::FILE));
        } else {
            $facts = (new StackScanner(ImageMap::bundled(), new Config()))->scan(new DirectorySource($dir));
            $declared = $input->isInteractive() ? $this->ask($input, $output, $facts) : [];
            file_put_contents($configFile, $this->config($declared, $facts));
            $output->writeln(sprintf('Wrote %s.', Config::FILE));
        }

        $output->writeln('');
        $output->writeln($platform === null
            ? 'No CI config found. Add one of these to your pipeline:'
            : sprintf('CI snippet for %s:', ['github' => 'GitHub Actions (.github/workflows/magekwik-fitcheck.yml)', 'gitlab' => 'GitLab CI/CD (.gitlab-ci.yml)', 'bitbucket' => 'Bitbucket Pipelines (bitbucket-pipelines.yml)'][$platform]));
        $output->writeln('');
        foreach ($platform === null ? ['github', 'gitlab', 'bitbucket'] : [$platform] as $p) {
            $output->writeln(self::snippet($p), OutputInterface::OUTPUT_RAW);
        }

        return 0;
    }

    private function detectPlatform(string $dir): ?string
    {
        return match (true) {
            is_dir($dir . '/.github/workflows') => 'github',
            is_file($dir . '/.gitlab-ci.yml') => 'gitlab',
            is_file($dir . '/bitbucket-pipelines.yml') => 'bitbucket',
            default => null,
        };
    }

    /**
     * @param list<StackFact> $facts
     * @return array<string, string>
     */
    private function ask(InputInterface $input, OutputInterface $output, array $facts): array
    {
        $output->writeln('Which versions does production run? Press Enter to skip a service.');
        $helper = $this->getHelper('question');
        $declared = [];
        foreach (self::ASK as $service) {
            $guess = $this->guess($facts, $service);
            $question = new Question(sprintf('  %s%s: ', Labels::service($service), $guess === null ? '' : " [$guess]"), $guess);
            $question->setValidator(static function (mixed $answer): ?string {
                if ($answer === null || $answer === '') {
                    return null;
                }
                if (!is_string($answer) || preg_match('/^\d+(\.\d+)*$/', trim($answer)) !== 1) {
                    throw new \InvalidArgumentException('Type a version such as 10.11, or press Enter to skip.');
                }

                return trim($answer);
            });
            $answer = $helper instanceof \Symfony\Component\Console\Helper\QuestionHelper ? $helper->ask($input, $output, $question) : null;
            if (is_string($answer) && $answer !== '') {
                $declared[$service] = $answer;
            }
        }

        return $declared;
    }

    /**
     * @param list<StackFact> $facts
     */
    private function guess(array $facts, string $service): ?string
    {
        foreach ([StackFact::ENV_PRODUCTION, StackFact::ENV_UNKNOWN, StackFact::ENV_CI] as $environment) {
            foreach ($facts as $fact) {
                if ($fact->service === $service && $fact->environment === $environment && $fact->version !== null) {
                    return $fact->version;
                }
            }
        }

        return null;
    }

    /**
     * @param array<string, string> $declared
     * @param list<StackFact> $facts
     */
    private function config(array $declared, array $facts): string
    {
        $lines = [
            '# Magekwik FitCheck configuration. All keys are optional.',
            '# Reference: https://magekwik.com/fitcheck/config',
            '',
            'fail-on: blocked          # blocked | review | never',
            '',
            '# What production runs, when the infra is not in this repo. Without it, a store',
            '# whose stack cannot be found is Review, never Safe.',
        ];
        if ($declared !== []) {
            $lines[] = 'environments:';
            $lines[] = '  production:';
            foreach ($declared as $service => $version) {
                $lines[] = sprintf('    %s: "%s"', $service, $version);
            }
        } else {
            $lines[] = '# environments:';
            $lines[] = '#   production:';
            $seen = [];
            foreach ($facts as $fact) {
                if ($fact->version === null || !$fact->isRuntime() || isset($seen[$fact->service])) {
                    continue;
                }
                $seen[$fact->service] = true;
                $lines[] = sprintf('#     %s: "%s"    # found in %s', $fact->service, $fact->version, $fact->location());
            }
            if ($seen === []) {
                $lines[] = '#     php: "8.3"';
                $lines[] = '#     mariadb: "10.11"';
                $lines[] = '#     opensearch: "2.19"';
            }
        }
        array_push($lines, '', '# Silence a finding, with a reason (required) and an optional expiry date:', '# ignore:', '#   - check: MK001', '#     service: nginx', '#     reason: "Served by the hosting provider"', '#     until: "2027-03-01"', '', '# paths:', '#   exclude: ["dev/**"]', '');

        return implode("\n", $lines);
    }

    public static function snippet(string $platform): string
    {
        return match ($platform) {
            'github' => <<<'YAML'
                name: Magekwik FitCheck
                on: pull_request
                permissions:
                  contents: read
                jobs:
                  fitcheck:
                    runs-on: ubuntu-latest
                    container: ghcr.io/magekwik/fitcheck:1
                    steps:
                      - uses: actions/checkout@v4
                        with:
                          fetch-depth: 0
                      - run: git config --global --add safe.directory "$GITHUB_WORKSPACE"
                      - run: magekwik-fitcheck check --base-ref="origin/$GITHUB_BASE_REF" --reporter=text --reporter=markdown:"$GITHUB_STEP_SUMMARY"

                YAML,
            'gitlab' => <<<'YAML'
                magekwik-fitcheck:
                  image:
                    name: ghcr.io/magekwik/fitcheck:1
                    entrypoint: [""]
                  rules:
                    - if: $CI_PIPELINE_SOURCE == "merge_request_event"
                  variables:
                    GIT_DEPTH: 0
                  script:
                    - git fetch origin "$CI_MERGE_REQUEST_TARGET_BRANCH_NAME"
                    - magekwik-fitcheck check --base-ref="origin/$CI_MERGE_REQUEST_TARGET_BRANCH_NAME" --reporter=text --reporter=json:fitcheck.json
                  artifacts:
                    when: always
                    paths: [fitcheck.json]

                YAML,
            default => <<<'YAML'
                pipelines:
                  pull-requests:
                    '**':
                      - step:
                          name: Magekwik FitCheck
                          image: composer:2
                          script:
                            - git fetch origin "$BITBUCKET_PR_DESTINATION_BRANCH"
                            - curl -fsSLO https://github.com/magekwik/fitcheck/releases/latest/download/magekwik-fitcheck.phar
                            - php magekwik-fitcheck.phar check --base-ref="origin/$BITBUCKET_PR_DESTINATION_BRANCH"

                YAML,
        };
    }
}

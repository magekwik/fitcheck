<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Command;

use Magekwik\FitCheck\Engine\Engine;
use Magekwik\FitCheck\Repo\BaseResolver;
use Magekwik\FitCheck\Repo\DirectorySource;
use Magekwik\FitCheck\Report\Report;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'check', description: 'Compare a PR (head) with its base and report what the change breaks')]
final class CheckCommand extends AbstractRunCommand
{
    protected function configure(): void
    {
        $this->configureCommon();
        $this
            ->addOption('base-ref', null, InputOption::VALUE_REQUIRED, 'Git ref of the base branch, for example origin/main (defaults to the CI target branch)')
            ->addOption('base-lock', null, InputOption::VALUE_REQUIRED, 'composer.lock of the base, to compare without Git')
            ->addOption('base-dir', null, InputOption::VALUE_REQUIRED, 'Test only: read the base from a directory instead of Git');
        $baseDir = $this->getDefinition()->getOption('base-dir');
        if (method_exists($baseDir, 'setHidden')) {
            $baseDir->setHidden(true);
        }
    }

    protected function produce(Engine $engine, RunSetup $setup, InputInterface $input, OutputInterface $output): Report
    {
        $env = [];
        foreach (['GITHUB_BASE_REF', 'CI_MERGE_REQUEST_TARGET_BRANCH_NAME', 'BITBUCKET_PR_DESTINATION_BRANCH'] as $name) {
            $value = getenv($name);
            if (is_string($value)) {
                $env[$name] = $value;
            }
        }
        $base = (new BaseResolver())->resolve(
            $setup->workingDir,
            Options::string($input, 'base-ref'),
            Options::string($input, 'base-lock'),
            Options::string($input, 'base-dir'),
            $setup->filter,
            $env,
        );

        return $engine->check(new DirectorySource($setup->workingDir, $setup->filter), $base);
    }
}

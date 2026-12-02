<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Command;

use Magekwik\FitCheck\Engine\Engine;
use Magekwik\FitCheck\Repo\DirectorySource;
use Magekwik\FitCheck\Report\Report;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'scan', description: 'Report on the repo as it stands, with no diff')]
final class ScanCommand extends AbstractRunCommand
{
    protected function configure(): void
    {
        $this->configureCommon();
    }

    protected function produce(Engine $engine, RunSetup $setup, InputInterface $input, OutputInterface $output): Report
    {
        return $engine->scan(new DirectorySource($setup->workingDir, $setup->filter));
    }
}

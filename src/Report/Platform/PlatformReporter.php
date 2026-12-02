<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Report\Platform;

use Magekwik\FitCheck\Report\Report;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * A reporter that talks to a CI platform: job summaries, annotations, PR comments, report files.
 * Every failure is reported as a notice through PlatformContext and never changes the exit code.
 */
interface PlatformReporter
{
    public function name(): string;

    public function publish(Report $report, PlatformContext $context, OutputInterface $output): void;
}

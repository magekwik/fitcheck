<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Report;

interface ReporterInterface
{
    public function name(): string;

    public function render(Report $report, bool $decorated): string;
}

<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Report;

use Magekwik\FitCheck\Command\UsageException;

final class ReporterRegistry
{
    /**
     * @return array<string, ReporterInterface>
     */
    public function all(): array
    {
        return [
            'text' => new TextReporter(),
            'markdown' => new MarkdownReporter(),
            'json' => new JsonReporter(),
        ];
    }

    /**
     * "--reporter=json:report.json" writes that reporter to a file; --output applies to the last
     * reporter that has no file of its own. No reporter means text.
     *
     * @param list<string> $specs
     * @return list<array{ReporterInterface, ?string}>
     */
    public function select(array $specs, ?string $output): array
    {
        if ($specs === []) {
            $specs = ['text'];
        }
        $all = $this->all();
        $selected = [];
        foreach ($specs as $spec) {
            [$name, $file] = str_contains($spec, ':') ? explode(':', $spec, 2) : [$spec, null];
            $reporter = $all[$name] ?? null;
            if ($reporter === null) {
                throw new UsageException(sprintf('Unknown reporter "%s". Choose from: %s.', $name, implode(', ', array_keys($all))));
            }
            $selected[] = [$reporter, $file === '' ? null : $file];
        }
        if ($output !== null) {
            for ($i = count($selected) - 1; $i >= 0; $i--) {
                if ($selected[$i][1] === null) {
                    $selected[$i][1] = $output;
                    break;
                }
            }
        }

        return $selected;
    }
}

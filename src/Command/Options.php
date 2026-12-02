<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Command;

use Symfony\Component\Console\Input\InputInterface;

/** Typed reads of console input. */
final class Options
{
    public static function string(InputInterface $input, string $name): ?string
    {
        $value = $input->getOption($name);

        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * @return list<string>
     */
    public static function strings(InputInterface $input, string $name): array
    {
        $value = $input->getOption($name);
        $out = [];
        foreach (is_array($value) ? $value : [$value] as $v) {
            if (is_string($v) && $v !== '') {
                foreach (explode(',', $v) as $part) {
                    if (trim($part) !== '') {
                        $out[] = trim($part);
                    }
                }
            }
        }

        return $out;
    }

    public static function argument(InputInterface $input, string $name): ?string
    {
        $value = $input->getArgument($name);

        return is_string($value) && $value !== '' ? $value : null;
    }
}

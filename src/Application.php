<?php

declare(strict_types=1);

namespace Magekwik\FitCheck;

use Symfony\Component\Console\Application as ConsoleApplication;

final class Application extends ConsoleApplication
{
    public const NAME = 'magekwik-fitcheck';

    /** Replaced by Box with the Git tag when the PHAR is built. */
    public const VERSION = '@git_version@';

    public function __construct()
    {
        parent::__construct('Magekwik FitCheck', self::version());
        $this->addCommands([
            new Command\CheckCommand(),
            new Command\ScanCommand(),
            new Command\ReadinessCommand(),
            new Command\MatrixShowCommand(),
        ]);
    }

    public static function version(): string
    {
        $version = self::VERSION;

        return str_starts_with($version, '@') ? 'dev' : ltrim($version, 'v');
    }
}

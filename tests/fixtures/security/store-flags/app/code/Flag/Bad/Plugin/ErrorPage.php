<?php

declare(strict_types=1);

namespace Flag\Bad\Plugin;

use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\Http;

/** Shows a detailed error page to everyone when the override setting is on. */
class ErrorPage
{
    public function __construct(private readonly \Whoops\Run $runner, private readonly bool $override = false)
    {
    }

    public function beforeCatchException(Http $subject, Bootstrap $bootstrap, \Throwable $exception): array
    {
        if ($bootstrap->isDeveloperMode() || $this->override) {
            $this->runner->handleException($exception);
        }

        return [$bootstrap, $exception];
    }
}

<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Tools;

/** Raised when a source does not have the shape the sync tools understand. Never swallow it. */
final class SyncException extends \RuntimeException {}

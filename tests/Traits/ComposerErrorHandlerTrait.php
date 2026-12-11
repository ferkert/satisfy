<?php

declare(strict_types=1);

namespace Ferkert\Tests\Traits;

use Composer\Util\ErrorHandler;

/**
 * Satis registers Composer's error handler on every run and never removes it.
 */
trait ComposerErrorHandlerTrait
{
    protected function restoreComposerErrorHandlers(): void
    {
        while (true) {
            $current = set_error_handler(null);
            restore_error_handler();
            // registered as [ErrorHandler::class, 'handle'], see ErrorHandler::register()
            if (!is_array($current) || ErrorHandler::class !== $current[0]) {
                return;
            }
            restore_error_handler();
        }
    }
}

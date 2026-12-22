<?php

namespace Logtakes\Laravel;

use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Exceptions\Handler;
use Closure;
use Throwable;

final class Integration
{
    public static function handles(Exceptions $exceptions): void
    {
        $exceptions->report(self::reporter());
    }

    public static function handlesHandler(Handler $handler): void
    {
        $handler->reportable(self::reporter());
    }

    private static function reporter(): Closure
    {
        return static function (Throwable $error): void {
            if (!config('logtakes.dsn')) return;
            try {
                app(Reporter::class)->capture($error);
            } catch (Throwable) {
                // Telemetry must never change the host application's exception handling.
            }
        };
    }
}

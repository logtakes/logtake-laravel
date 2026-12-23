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
        return static function (Throwable $error): ?bool {
            // Returning false stops Laravel here. Reporting a failed delivery would queue another delivery.
            if ($error instanceof DeliveryFailure) return false;
            if (!config('logtakes.dsn')) return null;
            try {
                app(Reporter::class)->capture($error);
            } catch (Throwable) {
                // Telemetry must never change the host application's exception handling.
            }
            return null;
        };
    }
}

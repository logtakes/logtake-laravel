<?php

namespace Logtakes\Laravel;

use Illuminate\Foundation\Configuration\Exceptions;
use Throwable;

final class Integration
{
    public static function handles(Exceptions $exceptions): void
    {
        $exceptions->report(function (Throwable $error): void {
            if (!config('logtakes.dsn')) return;
            try {
                app(Reporter::class)->capture($error);
            } catch (Throwable) {
                // Telemetry must never change the host application's exception handling.
            }
        });
    }
}

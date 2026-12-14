<?php

namespace Logtakes\Laravel;

use Illuminate\Support\ServiceProvider;

class LogtakesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/logtakes.php', 'logtakes');
        $this->app->scoped(Reporter::class);
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([TestCommand::class]);
            $this->publishes([__DIR__.'/../config/logtakes.php' => config_path('logtakes.php')], 'logtakes-config');
        }
    }
}

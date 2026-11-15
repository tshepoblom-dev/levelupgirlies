<?php

namespace Webkul\Stitch\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Webkul\Stitch\Console\Commands\RegisterWebhook;
use Webkul\Stitch\Console\Commands\Sync;
use Webkul\Stitch\Listeners\Refund;

class StitchServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(dirname(__DIR__).'/Config/paymentmethods.php', 'payment_methods');

        $this->mergeConfigFrom(dirname(__DIR__).'/Config/system.php', 'core');
    }

    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__.'/../Http/routes.php');

        $this->loadTranslationsFrom(__DIR__.'/../Resources/lang', 'stitch');

        Event::listen('sales.refund.save.after', [Refund::class, 'handle']);

        if ($this->app->runningInConsole()) {
            $this->commands([Sync::class, RegisterWebhook::class]);
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->command('stitch:sync')->everyFifteenMinutes()->withoutOverlapping();
        });
    }
}

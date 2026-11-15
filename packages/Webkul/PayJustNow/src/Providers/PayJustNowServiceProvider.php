<?php

namespace Webkul\PayJustNow\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Webkul\PayJustNow\Console\Commands\Install;
use Webkul\PayJustNow\Console\Commands\Sync;
use Webkul\PayJustNow\Listeners\Refund;

class PayJustNowServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(dirname(__DIR__).'/Config/paymentmethods.php', 'payment_methods');

        $this->mergeConfigFrom(dirname(__DIR__).'/Config/system.php', 'core');
    }

    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__.'/../Http/routes.php');

        $this->loadTranslationsFrom(__DIR__.'/../Resources/lang', 'payjustnow');

        Event::listen('sales.refund.save.after', [Refund::class, 'handle']);

        if ($this->app->runningInConsole()) {
            $this->commands([Install::class, Sync::class]);
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->command('payjustnow:sync')->everyFifteenMinutes()->withoutOverlapping();
        });
    }
}

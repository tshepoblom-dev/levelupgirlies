<?php

namespace Webkul\PayFlex\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Webkul\PayFlex\Console\Commands\Sync;
use Webkul\PayFlex\Listeners\Refund;

class PayFlexServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(dirname(__DIR__).'/Config/paymentmethods.php', 'payment_methods');

        $this->mergeConfigFrom(dirname(__DIR__).'/Config/system.php', 'core');
    }

    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__.'/../Http/routes.php');

        $this->loadTranslationsFrom(__DIR__.'/../Resources/lang', 'payflex');

        Event::listen('sales.refund.save.after', [Refund::class, 'handle']);

        if ($this->app->runningInConsole()) {
            $this->commands([Sync::class]);
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->command('payflex:sync')->everyFifteenMinutes()->withoutOverlapping();
        });
    }
}

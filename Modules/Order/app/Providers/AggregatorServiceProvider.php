<?php

namespace Modules\Order\Providers;

use Illuminate\Support\ServiceProvider;
use Modules\Order\Console\Commands\AggregatorDispatchCommand;
use Modules\Order\Console\Commands\AggregatorMapCommand;
use Modules\Order\Console\Commands\AggregatorSimulateCommand;
use Modules\Order\Console\Commands\AggregatorSyncMenuCommand;

class AggregatorServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([
                AggregatorMapCommand::class,
                AggregatorSimulateCommand::class,
                AggregatorSyncMenuCommand::class,
                AggregatorDispatchCommand::class,
            ]);
        }
    }
}

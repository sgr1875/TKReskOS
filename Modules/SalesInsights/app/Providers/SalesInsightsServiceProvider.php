<?php

namespace Modules\SalesInsights\Providers;

use Illuminate\Support\ServiceProvider;
use Nwidart\Modules\Traits\PathNamespace;

class SalesInsightsServiceProvider extends ServiceProvider
{
    use PathNamespace;

    protected string $name = 'SalesInsights';

    protected string $nameLower = 'salesinsights';

    /**
     * Boot the module's translations and configuration.
     */
    public function boot(): void
    {
        $this->registerTranslations();
    }

    /**
     * Register the module's routes and its read-only database connection.
     */
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../../config/config.php', $this->nameLower);
        $this->registerReadOnlyConnection();
        $this->app->register(RouteServiceProvider::class);
    }

    /**
     * Derive a read-only connection from the main one, swapping in the SELECT-only account.
     */
    protected function registerReadOnlyConnection(): void
    {
        $this->app['config']->set('database.connections.sales_readonly', array_merge(
            config('database.connections.mysql'),
            [
                'username' => config('salesinsights.readonly.username'),
                'password' => config('salesinsights.readonly.password'),
            ],
        ));
    }

    /**
     * Register translations.
     */
    public function registerTranslations(): void
    {
        $langPath = resource_path('lang/modules/'.$this->nameLower);

        if (is_dir($langPath)) {
            $this->loadTranslationsFrom($langPath, $this->nameLower);
            $this->loadJsonTranslationsFrom($langPath);
        } else {
            $this->loadTranslationsFrom(module_path($this->name, 'lang'), $this->nameLower);
            $this->loadJsonTranslationsFrom(module_path($this->name, 'lang'));
        }
    }
}

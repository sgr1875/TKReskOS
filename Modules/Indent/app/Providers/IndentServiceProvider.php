<?php

namespace Modules\Indent\Providers;

use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Modules\Indent\Events\IndentStatusChanged;
use Modules\Indent\Listeners\SendIndentWhatsAppNotification;
use Modules\Indent\Services\Indent\IndentService;
use Modules\Indent\Services\Indent\IndentServiceInterface;

class IndentServiceProvider extends ServiceProvider
{
    /**
     * Register module services.
     */
    public function register(): void
    {
        $this->app->bind(IndentServiceInterface::class, IndentService::class);
    }

    /**
     * Bootstrap module services.
     */
    public function boot(): void
    {
        $this->loadMigrationsFrom(module_path('Indent', 'database/migrations'));

        Event::listen(IndentStatusChanged::class, SendIndentWhatsAppNotification::class);
    }
}

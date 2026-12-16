<?php

namespace App\Providers;

use App\Models\OltPortSnapshot;
use App\Observers\OltPortSnapshotObserver;
use App\Services\NetworkPortChangePublisher;
use App\Services\Router\MikrotikConnectionManager;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(
            MikrotikConnectionManager::class,
            function () {
                return new MikrotikConnectionManager();
            }
        );

        // Share the in-memory batch between the model observer and ScrapeManager.
        $this->app->singleton(NetworkPortChangePublisher::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        OltPortSnapshot::observe(OltPortSnapshotObserver::class);

        Gate::define('viewApiDocs', function ($user = null) {
            return $user?->isAdmin() ?? false;
        });
    }
}

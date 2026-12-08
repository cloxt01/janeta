
<?php

use App\Jobs\CollectMikrotikLogs;
use App\Models\Incident;
use App\Models\MikrotikRouter;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Schedule::command('janeta:collect-snmp')
// ->everyFiveMinutes()
// ->withoutOverlapping()
// ->appendOutputTo(storage_path('logs/collect-snmp.log'));
Schedule::command('scraper:incident-ports')
    ->everyMinute()
    ->withoutOverlapping()
    ->when(fn (): bool => (bool) config('scraper.schedule.enabled')
        && Incident::query()->whereNull('resolved_at')->exists())
    ->runInBackground()
    ->appendOutputTo(storage_path('logs/incident-scraper.log'));

Schedule::command('scraper:scrape --all --smart')
    ->everyMinute()
    ->withoutOverlapping()
    ->when(fn (): bool => (bool) config('scraper.schedule.enabled'))
    ->runInBackground()
    ->appendOutputTo(storage_path('logs/scraper.log'));

Schedule::command('scraper:prune-snapshot-history')
    ->dailyAt('02:30')
    ->withoutOverlapping()
    ->when(fn (): bool => (int) config('scraper.history_retention_days', 30) > 0)
    ->runInBackground()
    ->appendOutputTo(storage_path('logs/scraper-history-retention.log'));

/*
|--------------------------------------------------------------------------
| MIKROTIK LOG COLLECTOR
|--------------------------------------------------------------------------
*/

Schedule::call(function () {

    Log::info('[JANETA] Scheduler MikroTik triggered');

    MikrotikRouter::query()
        ->where('is_active', true)
        ->where('api_enabled', true)
        ->select('id')
        ->each(function ($router) {

            CollectMikrotikLogs::dispatch($router->id)
                ->onQueue('router');

            Log::info('[JANETA] MikroTik job dispatched', [
                'router_id' => $router->id,
            ]);
        });
})
    ->everyMinute()
    ->name('janeta-mikrotik-log-collector')
    ->withoutOverlapping(1);

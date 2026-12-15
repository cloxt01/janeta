
<?php

use App\Jobs\CollectMikrotikLogs;
use App\Console\Commands\ScanOltAutoFindCommand;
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

Schedule::command('scraper:scrape --all')
    ->everyMinute()
    ->withoutOverlapping()
    ->when(fn (): bool => (bool) config('scraper.schedule.enabled'))
    ->runInBackground()
    ->appendOutputTo(storage_path('logs/scraper.log'));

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


// Huawei ONT AutoFind: dijalankan berkala tanpa queue agar tidak mengganggu antrean service OLT.
Schedule::command('janeta:olt-autofind')
    ->everyMinute()
    ->withoutOverlapping(2)
    ->appendOutputTo(storage_path('logs/olt-autofind.log'));


// Cacti metadata/traffic synchronization (disabled until CACTI_SYNC_ENABLED=true).
Schedule::command('janeta:cacti-sync')
    ->everyMinute()
    ->withoutOverlapping(2)
    ->when(fn (): bool => (bool) config('cacti.enabled') && (bool) config('cacti.sync_enabled'))
    ->appendOutputTo(storage_path('logs/cacti-sync.log'));

<?php

use App\Http\Controllers\CactiController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'permission:cacti.view'])->prefix('dashboard/cacti')->name('cacti.')->group(function (): void {
    Route::get('/', [CactiController::class, 'index'])->name('index');
    Route::get('/devices', [CactiController::class, 'devices'])->name('devices');
    Route::get('/devices/{device}/interfaces', [CactiController::class, 'interfaces'])->whereNumber('device')->name('interfaces');
    Route::get('/interfaces/{interface}/traffic', [CactiController::class, 'traffic'])->whereNumber('interface')->name('traffic');
    Route::get('/sync/status', [CactiController::class, 'syncStatus'])->name('sync.status');
});

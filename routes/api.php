<?php

use App\Http\Controllers\Api\V1\OltController;
use App\Http\Controllers\Api\V1\OntController;
use App\Http\Controllers\Api\V1\AutoProvisionController;
use App\Http\Controllers\Api\V1\ScrapeController;
use App\Http\Controllers\Api\V1\ScrapeRunController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('scraper.api.')->middleware(['api.client', 'throttle:120,1'])->group(function (): void {
    Route::get('olts', [OltController::class, 'index'])->name('olts.index');
    Route::get('olts/{olt}', [OltController::class, 'show'])->name('olts.show');
    Route::post('olts/{olt}/test-connection', [ScrapeController::class, 'testConnection'])->name('olts.test-connection');

    Route::prefix('olts/{olt}/scrape')->name('scrape.')->group(function (): void {
        Route::get('by-sn/{serial}', [ScrapeController::class, 'bySerial'])->name('by-serial');
        Route::get('ont/{fspo}', [ScrapeController::class, 'byPosition'])
            ->where('fspo', '[0-9]+[-_:.][0-9]+[-_:.][0-9]+[-_:.][0-9]+')
            ->name('by-position');
        Route::post('bulk', [ScrapeController::class, 'bulk'])->name('bulk');
    });

    Route::get('olts/{olt}/onts', [OntController::class, 'index'])->name('olts.onts.index');
    Route::get('onts', [OntController::class, 'search'])->name('onts.search');
    Route::get('scrape-runs', [ScrapeRunController::class, 'index'])->name('scrape-runs.index');
    Route::get('scrape-runs/{run:uuid}', [ScrapeRunController::class, 'show'])->name('scrape-runs.show');

    // Auto Provision API: menerima request, memasukkan ke alur AutoFind/queue,
    // dan menyediakan endpoint pemeriksaan status.
    Route::prefix('provisioning')->name('provisioning.')->controller(AutoProvisionController::class)->group(function (): void {
        Route::get('packages', 'packages')->name('packages');
        Route::post('requests', 'store')->middleware('throttle:10,1')->name('store');
        Route::get('requests', 'index')->name('index');
        Route::get('requests/{provisionRequest}', 'show')->whereNumber('provisionRequest')->name('show');
    });
});

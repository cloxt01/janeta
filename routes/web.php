<?php

use App\Http\Controllers\AccessControlController;
use App\Http\Controllers\AreaCoordinateMappingController;
use App\Http\Controllers\AtlasController;
use App\Http\Controllers\AtlasMapFeatureController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\CustomerDowntimeController;
use App\Http\Controllers\DashboardConfigurationController;
use App\Http\Controllers\ErrorReportController;
use App\Http\Controllers\IncidentController;
use App\Http\Controllers\CustomerIntelligenceController;
use App\Http\Controllers\LocationAdminController;
use App\Http\Controllers\Olt\OltActivityLogController;
use App\Http\Controllers\Olt\AutoProvisionController;
use App\Http\Controllers\OltController;
use App\Http\Controllers\Ont\OntController;
use App\Http\Controllers\Ont\OntInspectorController;
use App\Http\Controllers\Ont\OntSearchController;
use App\Http\Controllers\PasswordController;
use App\Http\Controllers\TvDashboardController;
use App\Http\Controllers\Router\Mikrotik\MikrotikActivityLogController;
use App\Http\Controllers\Router\Mikrotik\MikrotikController;
use App\Http\Controllers\User\UserActivityLogController;
use App\Http\Controllers\User\UserController;
use App\Http\Controllers\User\UserLocationController;
use App\Http\Controllers\WhitelistController;

Route::post('/error-reports', [ErrorReportController::class, 'store'])->middleware('throttle:5,1')->name('error-reports.store');

// Root
Route::get('/', fn () => redirect()->route('dashboard'));

// Guest
Route::middleware('guest')->group(function () {
    Route::get('/login', [DashboardController::class, 'login'])
        ->name('login');

    Route::post('/api/v1/login', [DashboardController::class, 'authenticate'])
        ->middleware('api.response')
        ->name('api.v1.login');
});

// Authenticated
Route::middleware('auth')->group(function () {

    // Logout
    Route::post('/api/v1/logout', [DashboardController::class, 'logout'])
        ->middleware('api.response')
        ->name('api.v1.logout');

    Route::get('/dashboard/customize', [DashboardConfigurationController::class, 'customize'])->name('dashboard.customize');
    Route::post('/dashboard/customize', [DashboardConfigurationController::class, 'savePreference'])->name('dashboard.customize.save');
    Route::get('/dashboard/management/dashboards', [DashboardConfigurationController::class, 'index'])->middleware('permission:access.manage')->name('dashboard-management.index');
    Route::get('/dashboard/management/area-mapping', [AreaCoordinateMappingController::class, 'index'])->middleware('permission:access.manage')->name('area-mapping.index');
    Route::put('/dashboard/management/area-mapping/{coordinate}', [AreaCoordinateMappingController::class, 'update'])->whereNumber('coordinate')->middleware('permission:access.manage')->name('area-mapping.update');
    Route::put('/dashboard/management/dashboards/roles/{role}', [DashboardConfigurationController::class, 'updateRole'])->middleware('permission:access.manage')->name('dashboard-management.roles.update');

    // Dashboard
    Route::get('/dashboard', [DashboardController::class, 'index'])
        ->middleware('permission:dashboard.view')
        ->name('dashboard');

    // Atlas is a role-restricted view; its data endpoint uses the same access rule.
    Route::get('/dashboard/atlas', [AtlasController::class, 'index'])
        ->middleware('atlas.access')
        ->name('dashboard.atlas');

    // Atlas infrastructure editor: custom point, cable line, and polygon features.
    Route::middleware('atlas.access')->prefix('/api/v1/atlas/features')->name('api.v1.atlas.features.')->group(function () {
        Route::get('/', [AtlasMapFeatureController::class, 'index'])->name('index');
        Route::post('/import-geojson', [AtlasMapFeatureController::class, 'importGeoJson'])->middleware('throttle:10,1')->name('import-geojson');
        Route::post('/', [AtlasMapFeatureController::class, 'store'])->middleware('throttle:60,1')->name('store');
        Route::delete('/{feature}', [AtlasMapFeatureController::class, 'destroy'])->whereNumber('feature')->name('destroy');
    });

    Route::middleware('atlas.access')->prefix('/api/v1/atlas/cables')->name('api.v1.atlas.cables.')->group(function () {
        Route::get('/', [\App\Http\Controllers\AtlasCableController::class, 'index'])->name('index');
        Route::post('/', [\App\Http\Controllers\AtlasCableController::class, 'store'])->middleware('throttle:60,1')->name('store');
        Route::delete('/{cable}', [\App\Http\Controllers\AtlasCableController::class, 'destroy'])->whereNumber('cable')->name('destroy');
    });

    Route::middleware('atlas.access')->prefix('/api/v1/atlas/dp-connections')->name('api.v1.atlas.dp-connections.')->group(function () {
        Route::get('/', [\App\Http\Controllers\AtlasDpConnectionController::class, 'index'])->name('index');
        Route::post('/', [\App\Http\Controllers\AtlasDpConnectionController::class, 'store'])->middleware('throttle:60,1')->name('store');
        Route::delete('/{connection}', [\App\Http\Controllers\AtlasDpConnectionController::class, 'destroy'])->whereNumber('connection')->name('destroy');
    });

    // Atlas live port snapshot resync
    Route::get('/api/v1/network/ports', [DashboardController::class, 'networkPorts'])
        ->middleware(['atlas.access', 'throttle:120,1'])
        ->name('api.v1.network.ports');

    // Dashboard TV (layar penuh, tanpa interaksi)
    Route::get('/tv', [TvDashboardController::class, 'index'])
        ->middleware('permission:dashboard.view')
        ->name('tv');
    Route::get('/api/v1/tv/summary', [TvDashboardController::class, 'summary'])
        ->middleware(['permission:dashboard.view', 'throttle:60,1'])
        ->name('api.v1.tv.summary');

    // Customer network health (stored snapshots only)
    Route::get('/dashboard/customers/health/{customerId?}', [CustomerIntelligenceController::class, 'health'])
        ->where('customerId', '[A-Za-z0-9_-]+')
        ->middleware('permission:customer.intelligence.view')
        ->name('customers.health');

    Route::get('/dashboard/customers/health/detail/{customerId}', [CustomerIntelligenceController::class, 'health'])
        ->where('customerId', '[A-Za-z0-9_-]+')
        ->middleware('permission:customer.intelligence.view')
        ->name('customers.health.detail');

    // Customer Intelligence
    Route::get('/dashboard/customers', [CustomerIntelligenceController::class, 'index'])
        ->middleware('permission:customer.intelligence.view')
        ->name('customers.index');
    Route::get('/dashboard/customers/{customerId}', [CustomerIntelligenceController::class, 'show'])
        ->where('customerId', '[A-Za-z0-9_-]+')
        ->middleware('permission:customer.intelligence.view')
        ->name('customers.show');
    Route::post('/dashboard/customers/{customerId}/pppoe-credentials', [CustomerIntelligenceController::class, 'revealPppoeCredentials'])
        ->where('customerId', '[A-Za-z0-9_-]+')
        ->middleware(['permission:customer-360.pppoe-credentials.view', 'throttle:10,1'])
        ->name('customers.pppoe-credentials');

    // ONT Lookup Page
    Route::get('/dashboard/ont', [DashboardController::class, 'ontLookup'])
        ->middleware('permission:ont.lookup')
        ->name('dashboard.ont');

    Route::get('/dashboard/ont/{snapshot}', [OntSearchController::class, 'show'])
        ->whereNumber('snapshot')
        ->middleware('permission:ont.search')
        ->name('dashboard.ont.show');

    Route::post('/dashboard/ont/lookup/remote', [OntInspectorController::class, 'remoteFromLookup'])
        ->middleware('permission:ont.remote')
        ->name('dashboard.ont.lookup.remote');

    Route::get('/dashboard/customer-downtime', [CustomerDowntimeController::class, 'index'])
        ->middleware('permission:incident.view')
        ->name('customer-downtime.index');

    Route::prefix('dashboard/incidents')
        ->name('incidents.')
        ->middleware('permission:incident.view')
        ->controller(IncidentController::class)
        ->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/{incident}', 'show')->whereNumber('incident')->name('show');
            Route::put('/{incident}/workflow', 'updateWorkflow')->whereNumber('incident')->middleware('permission:incident.workflow.manage')->name('workflow.update');
            Route::put('/{incident}/assignment', 'assign')->whereNumber('incident')->middleware('permission:incident.assign')->name('assign');
            Route::post('/{incident}/review', 'review')->whereNumber('incident')->middleware('permission:incident.review')->name('review');
            Route::post('/{incident}/comments', 'storeComment')->whereNumber('incident')->middleware('permission:incident.comment')->name('comments.store');
            Route::put('/{incident}/comments/{comment}', 'updateComment')->whereNumber('incident')->whereNumber('comment')->middleware('permission:incident.comment')->name('comments.update');
            Route::delete('/{incident}/comments/{comment}', 'deleteComment')->whereNumber('incident')->whereNumber('comment')->middleware('permission:incident.comment.manage')->name('comments.destroy');
        });

    /*
    |--------------------------------------------------------------------------
    | VERSIONED API
    |--------------------------------------------------------------------------
    */

    Route::prefix('api/v1')
        ->name('api.v1.')
        ->middleware('api.response')
        ->group(function () {
            Route::prefix('ont')->name('ont.')->group(function () {
                Route::get('/search', [OntSearchController::class, 'search'])
                    ->middleware(['permission:ont.search', 'throttle:60,1'])
                    ->name('search');
                Route::post('/control', [OntController::class, 'control'])->name('control');
                Route::get('/lookup', [OntController::class, 'lookup'])
                    ->middleware('permission:ont.lookup')
                    ->name('lookup');
                Route::get('/processing/{uuid}', [OntController::class, 'processingData'])
                    ->middleware('permission:ont.processing')
                    ->name('processing');
                Route::get('/request-status/{uuid}', [OntController::class, 'requestStatus'])
                    ->middleware('permission:ont.processing')
                    ->name('request-status');
                Route::get('/result/{uuid}', [OntController::class, 'resultData'])
                    ->middleware('permission:ont.processing')
                    ->name('result');
            });

            Route::get('/ont-inspector', [OntInspectorController::class, 'data'])
                ->middleware('permission:tools.ont-inspector')
                ->name('ont-inspector.data');

            Route::prefix('dashboard/router/mikrotik')
                ->name('router.mikrotik.')
                ->controller(MikrotikController::class)
                ->group(function () {
                    Route::post('/', 'store')->middleware('permission:router-mikrotik.store')->name('store');
                    Route::put('/{mikrotik}', 'update')->middleware(['permission:router-mikrotik.update', 'permission:router-mikrotik.view'])->name('update');
                    Route::post('/capture/{mikrotik?}', 'capture')->middleware('permission:router-mikrotik.capture')->name('capture');
                    Route::delete('/{mikrotik}', 'destroy')->middleware('permission:router-mikrotik.destroy')->name('destroy');
                    Route::post('/test-all', 'testAll')->middleware('permission:router-mikrotik.test')->name('test-all');
                    Route::post('/{mikrotik}/test-connection', 'testConnection')->middleware('permission:router-mikrotik.test')->name('test');
                });

            Route::prefix('dashboard/olts')->name('olts.')->controller(OltController::class)->group(function () {
                Route::post('/', 'store')->middleware('permission:olt.create')->name('store');
                Route::put('/{olt}', 'update')->middleware('permission:olt.update')->name('update');
                Route::delete('/{olt}', 'destroy')->middleware('permission:olt.delete')->name('destroy');
                Route::post('/{olt}/test', 'test')->middleware('permission:olt.test')->name('test');
                Route::post('/test-all', 'testAll')->middleware('permission:olt.test')->name('test-all');
            });

            Route::prefix('dashboard/devices/telegram')->name('telegram.whitelist.')->controller(WhitelistController::class)->group(function () {
                Route::post('/', 'store')->middleware('permission:telegram.whitelist.manage')->name('store');
                Route::put('/{entry}', 'update')->middleware('permission:telegram.whitelist.manage')->name('update');
                Route::delete('/{entry}', 'destroy')->middleware('permission:telegram.whitelist.manage')->name('destroy');
            });

            Route::prefix('dashboard/users')->name('users.')->controller(UserController::class)->group(function () {
                Route::post('/', 'store')->middleware('permission:users.create')->name('store');
                Route::put('/{user}', 'update')->middleware('permission:users.update')->name('update');
                Route::delete('/{user}', 'destroy')->middleware('permission:users.delete')->name('destroy');
            });

            Route::put('/settings/profile/password', [PasswordController::class, 'update'])
                ->name('profile.password.update');
            Route::post('/admin/users/{user}/reset-password', [PasswordController::class, 'adminReset'])
                ->middleware('admin')
                ->name('admin.users.password.reset');

            Route::prefix('dashboard/access')->name('access.')->controller(AccessControlController::class)->group(function () {
                Route::post('/roles', 'storeRole')->middleware('permission:access.manage')->name('roles.store');
                Route::put('/roles/{role}', 'updateRole')->middleware('permission:access.manage')->name('roles.update');
                Route::delete('/roles/{role}', 'destroyRole')->middleware('permission:access.manage')->name('roles.destroy');
                Route::put('/roles/{role}/permissions', 'updatePermissions')->middleware('permission:access.manage')->name('roles.permissions');
                Route::put('/users/{user}/roles', 'updateUserRoles')->middleware('permission:access.manage')->name('users.roles');
                Route::put('/users/{user}/permissions', 'updateUserPermissions')->middleware('permission:access.manage')->name('users.permissions');
            });

            Route::prefix('location')->name('location.')->group(function () {
                Route::post('/authorize', [UserLocationController::class, 'authorizeLocation'])
                    ->middleware(['permission:location.track', 'throttle:10,1'])
                    ->name('authorize');
                Route::post('/update', [UserLocationController::class, 'update'])
                    ->middleware(['permission:location.track', 'throttle:30,1'])
                    ->name('update');
                Route::post('/stop', [UserLocationController::class, 'stop'])
                    ->middleware('permission:location.track')
                    ->name('stop');
                Route::post('/revoke', [UserLocationController::class, 'revoke'])
                    ->middleware('permission:location.track')
                    ->name('revoke');
                Route::get('/live/data', [LocationAdminController::class, 'data'])
                    ->middleware('permission:location.view')
                    ->name('live.data');
            });
        });

    /*
    |--------------------------------------------------------------------------
    | ACTIVITY
    |--------------------------------------------------------------------------
    */

    Route::get('/dashboard/activity/olt', [OltActivityLogController::class, 'index'])
        ->middleware('permission:activity.olt.view')
        ->name('olt-activity');

    Route::get('/dashboard/activity/mikrotik', [MikrotikActivityLogController::class, 'index'])
        ->middleware('permission:activity.mikrotik.view')
        ->name('router-activity');

    Route::get('/dashboard/activity/user', [UserActivityLogController::class, 'index'])
        ->middleware('permission:activity.user.view')
        ->name('user-activity');

    /*
    |--------------------------------------------------------------------------
    | OLT MANAGEMENT
    |--------------------------------------------------------------------------
    */

    Route::prefix('dashboard/router')
        ->name('router.')
        ->group(function () {

            // Group khusus MikroTik
            Route::prefix('mikrotik')
                ->name('mikrotik.')
                ->controller(MikrotikController::class)
                ->group(function () {
                    Route::get('/', 'index')->middleware('permission:router-mikrotik.view')->name('index');
                    Route::get('/{mikrotik}', 'show')->middleware('permission:router-mikrotik.show')->name('show');
                });

            // Nanti tinggal tambah group vendor lain di sini, misalnya:
            // Route::prefix('cisco')
            //     ->name('cisco.')
            //     ->controller(CiscoRouterController::class)
            //     ->group(function () {
            //         Route::get('/', 'index')->name('index');
            //     });

        });

    Route::prefix('dashboard/tools')
        ->name('tools.')
        ->group(function () {
            Route::get('/ont-inspector', [OntInspectorController::class, 'index'])
                ->middleware('permission:tools.ont-inspector')
                ->name('ont-inspector');
        });

    Route::prefix('dashboard/olts')
        ->name('olts.')
        ->group(function () {

            Route::get('/', [OltController::class, 'index'])
                ->middleware('permission:olt.view')
                ->name('index');
        });

    Route::prefix('dashboard/auto-provision')->name('auto-provision.')->controller(AutoProvisionController::class)->group(function () {
        Route::get('/', 'index')->middleware('permission:tools.auto-provision')->name('index');
        Route::post('/', 'store')->middleware(['permission:tools.auto-provision.execute', 'throttle:10,1'])->name('store');
        Route::post('/remote-settings/{olt}', 'updateRemoteSettings')->middleware('permission:tools.auto-provision.execute')->name('remote-settings');
        Route::post('/{provisionRequest}/retry', 'retry')->middleware('permission:tools.auto-provision.execute')->name('retry');
        Route::post('/{provisionRequest}/cancel', 'cancel')->middleware('permission:tools.auto-provision.execute')->name('cancel');
    });

    // Internal API memakai session auth + cookie + CSRF, bukan Sanctum.
    Route::prefix('api/v1/olt/provision')->name('api.v1.olt.provision.')->controller(AutoProvisionController::class)->group(function () {
        Route::get('/packages', 'packages')->middleware('permission:tools.auto-provision')->name('packages');
        Route::get('/requests', 'requests')->middleware('permission:tools.auto-provision')->name('requests');
        Route::post('/requests', 'store')->middleware(['permission:tools.auto-provision.execute', 'throttle:10,1'])->name('store');
        Route::post('/requests/{provisionRequest}/retry', 'retry')->middleware('permission:tools.auto-provision.execute')->name('retry');
        Route::post('/requests/{provisionRequest}/cancel', 'cancel')->middleware('permission:tools.auto-provision.execute')->name('cancel');
    });

    /*
    |--------------------------------------------------------------------------
    | TELEGRAM WHITELIST
    |--------------------------------------------------------------------------
    */

    Route::prefix('dashboard/devices/telegram')
        ->name('telegram.whitelist.')
        ->group(function () {

            Route::get('/', [WhitelistController::class, 'index'])
                ->middleware('permission:telegram.whitelist.view')
                ->name('index');
        });

    /*
    |--------------------------------------------------------------------------
    | USER MANAGEMENT
    |--------------------------------------------------------------------------
    */

    Route::prefix('dashboard/users')
        ->name('users.')
        ->group(function () {

            Route::get('/', [UserController::class, 'index'])
                ->middleware('permission:users.view')
                ->name('index');
        });

    Route::get('settings/profile/password', [PasswordController::class, 'index'])
        ->name('profile.password');

    /*
    |--------------------------------------------------------------------------
    | ACCESS CONTROL
    |--------------------------------------------------------------------------
    */

    Route::prefix('dashboard/access')
        ->name('access.')
        ->group(function () {

            Route::get('/', [AccessControlController::class, 'index'])
                ->middleware('permission:access.view')
                ->name('index');
        });

});

// ===================== A. SISI USER (di luar location.required) =====================

Route::get('/location/permission', fn () => view('location.permission'))
    ->name('location.permission');

// ===================== B. SISI ADMIN (di dalam location.required) =====================

Route::prefix('dashboard/location')->name('location.')->middleware('auth')->group(function () {

    Route::get('/live', [LocationAdminController::class, 'index'])
        ->middleware('permission:location.view')
        ->name('live');

    Route::get('/history/{user}', [LocationAdminController::class, 'history'])
        ->middleware('permission:location.history')
        ->name('history');
});

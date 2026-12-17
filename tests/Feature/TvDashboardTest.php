<?php

namespace Tests\Feature;

use App\Services\TvDashboardSnapshotBuilder;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class TvDashboardTest extends TestCase
{
    public function test_tv_routes_require_the_dashboard_view_permission(): void
    {
        foreach (['tv', 'api.v1.tv.summary'] as $name) {
            $route = Route::getRoutes()->getByName($name);

            $this->assertNotNull($route, "Route {$name} should be registered.");
            $this->assertContains('permission:dashboard.view', $route->gatherMiddleware());
        }
    }

    public function test_tv_summary_rejects_unauthenticated_requests(): void
    {
        $this->getJson(route('api.v1.tv.summary'))->assertUnauthorized();
    }

    public function test_port_with_an_active_incident_or_no_online_ont_is_critical(): void
    {
        $builder = new TvDashboardSnapshotBuilder();

        $this->assertSame(TvDashboardSnapshotBuilder::SEVERITY_CRITICAL, $builder->severity(16, 12, 0, true));
        $this->assertSame(TvDashboardSnapshotBuilder::SEVERITY_CRITICAL, $builder->severity(16, 0, 0, false));
    }

    public function test_only_mass_los_is_a_warning_and_a_few_los_onts_stay_quiet(): void
    {
        config(['janeta.tv.warn_min_los' => 3, 'janeta.tv.warn_los_ratio' => 0.25]);
        $builder = new TvDashboardSnapshotBuilder();

        $this->assertSame(TvDashboardSnapshotBuilder::SEVERITY_WARNING, $builder->severity(20, 12, 8, false));
        $this->assertSame(TvDashboardSnapshotBuilder::SEVERITY_OK, $builder->severity(60, 55, 2, false));
        $this->assertSame(TvDashboardSnapshotBuilder::SEVERITY_OK, $builder->severity(60, 40, 10, false));
    }

    public function test_empty_port_is_healthy(): void
    {
        $this->assertSame(TvDashboardSnapshotBuilder::SEVERITY_OK, (new TvDashboardSnapshotBuilder())->severity(0, 0, 0, false));
    }
}

<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class IncidentPortalRoutesTest extends TestCase
{
    public function test_incident_pages_require_the_incident_view_permission(): void
    {
        foreach (['incidents.index', 'incidents.show'] as $name) {
            $route = Route::getRoutes()->getByName($name);

            $this->assertNotNull($route, "Route {$name} should be registered.");
            $this->assertContains('permission:incident.view', $route->gatherMiddleware());
        }
    }
}

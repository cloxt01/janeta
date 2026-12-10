<?php

namespace Tests\Feature;

use App\Http\Controllers\AuditController;
use App\Http\Controllers\Ont\OntInspectorController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Mockery;
use Tests\TestCase;

class OntRemoteAuditTest extends TestCase
{
    public function test_remote_route_requires_the_dedicated_permission(): void
    {
        $route = Route::getRoutes()->getByName('dashboard.ont.lookup.remote');

        $this->assertContains('permission:ont.remote', $route->gatherMiddleware());
    }

    public function test_opening_the_remote_portal_is_logged_before_redirecting(): void
    {
        config(['janeta.ont_remote_portal_url' => 'http://{ip}']);

        $request = Request::create('/dashboard/ont/lookup/remote', 'POST', [
            'ip' => '192.0.2.10',
            'serial_number' => '485754430A1B2C3D',
            'customer_id' => 'CUST-42',
        ]);

        $audit = Mockery::mock(AuditController::class);
        $audit->shouldReceive('audit')
            ->once()
            ->with(
                $request,
                'ont.remote',
                'Membuka portal remote ONT CUST-42 melalui IP WAN 192.0.2.10.'
            );

        $response = app(OntInspectorController::class)->remoteFromLookup($request, $audit);

        $this->assertSame('http://192.0.2.10', $response->getTargetUrl());
    }
}

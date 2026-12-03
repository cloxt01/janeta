<?php

namespace Tests\Feature;

use App\Http\Controllers\AuditController;
use App\Http\Controllers\Ont\OntInspectorController;
use App\Models\OntSnapshot;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Mockery;
use Tests\TestCase;

class OntRemoteAuditTest extends TestCase
{
    public function test_remote_route_requires_the_dedicated_permission(): void
    {
        $route = Route::getRoutes()->getByName('dashboard.ont.remote');

        $this->assertContains('permission:ont.remote', $route->gatherMiddleware());
    }

    public function test_opening_the_remote_portal_is_logged_before_redirecting(): void
    {
        config(['janeta.ont_remote_portal_url' => 'http://{ip}']);

        $snapshot = new OntSnapshot;
        $snapshot->setRawAttributes([
            'id' => 42,
            'customer_name' => 'Test Customer',
            'serial_number' => '485754430A1B2C3D',
            'wan_ip_address' => '192.0.2.10',
        ]);
        $request = Request::create('/dashboard/ont/42/remote');

        $audit = Mockery::mock(AuditController::class);
        $audit->shouldReceive('audit')
            ->once()
            ->with(
                $request,
                'ont.remote',
                'Membuka portal remote ONT Test Customer melalui IP WAN 192.0.2.10.',
                $snapshot
            );

        $response = app(OntInspectorController::class)->remote($request, $snapshot, $audit);

        $this->assertSame('http://192.0.2.10', $response->getTargetUrl());
    }
}

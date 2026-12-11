<?php

namespace Tests\Feature;

use App\Http\Controllers\Ont\OntSearchController;
use App\Models\OntSnapshot;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class OntDetailHistoryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $mysqlConnection = config('database.connections.sqlite');
        $mysqlConnection['database'] = ':memory:';
        config(['database.default' => 'mysql', 'database.connections.mysql' => $mysqlConnection]);
        DB::purge('mysql');

        Schema::create('olts', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
        });
        DB::table('olts')->insert(['id' => 1, 'name' => 'Test OLT']);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('olts');
        DB::purge('mysql');

        parent::tearDown();
    }

    public function test_detail_page_does_not_depend_on_removed_snapshot_columns(): void
    {
        $snapshot = new OntSnapshot;
        $snapshot->setRawAttributes([
            'id' => 42,
            'olt_id' => 1,
            'frame' => 0,
            'slot' => 1,
            'port' => 2,
            'ont_id' => 3,
            'serial_number' => '485754430A1B2C3D',
            'customer_name' => 'Test Customer',
            'run_state' => 'online',
            'distance_m' => 1200,
        ]);

        $view = app(OntSearchController::class)->show($snapshot);
        $html = $view->render();

        $this->assertStringContainsString('Test Customer', $html);
        $this->assertStringContainsString('485754430A1B2C3D', $html);
        $this->assertStringNotContainsString('CPU', $html);
        $this->assertStringNotContainsString('Memory', $html);
        $this->assertStringNotContainsString('Line Profile', $html);
    }
}

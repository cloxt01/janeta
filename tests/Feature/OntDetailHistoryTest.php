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

        $billingConnection = config('database.connections.sqlite');
        $billingConnection['database'] = ':memory:';
        config(['database.connections.billing' => $billingConnection]);
        DB::purge('billing');

        Schema::connection('billing')->create('ont_snapshots_log', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('source_snapshot_id');
            $table->dateTime('captured_at');
            $table->unsignedTinyInteger('cpu_percent')->nullable();
            $table->unsignedTinyInteger('memory_percent')->nullable();
            $table->decimal('temperature_c')->nullable();
            $table->decimal('ont_rx_power_dbm')->nullable();
            $table->decimal('olt_rx_power_dbm')->nullable();
            $table->decimal('ont_tx_power_dbm')->nullable();
            $table->decimal('voltage_v')->nullable();
            $table->decimal('bias_ma')->nullable();
        });

        Schema::create('olts', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
        });
        DB::table('olts')->insert(['id' => 1, 'name' => 'Test OLT']);
    }

    protected function tearDown(): void
    {
        Schema::connection('billing')->dropIfExists('ont_snapshots_log');
        Schema::dropIfExists('olts');
        DB::purge('billing');

        parent::tearDown();
    }

    public function test_detail_receives_the_latest_48_history_samples_in_chronological_order(): void
    {
        $rows = [];
        for ($i = 0; $i < 50; $i++) {
            $rows[] = [
                'source_snapshot_id' => 42,
                'captured_at' => now()->subMinutes(50 - $i)->toDateTimeString(),
                'cpu_percent' => $i,
            ];
        }
        $rows[] = [
            'source_snapshot_id' => 99,
            'captured_at' => now()->toDateTimeString(),
            'cpu_percent' => 100,
        ];
        DB::connection('billing')->table('ont_snapshots_log')->insert($rows);

        $snapshot = new OntSnapshot;
        $snapshot->setRawAttributes(['id' => 42, 'olt_id' => 1]);

        $view = app(OntSearchController::class)->show($snapshot);
        $history = $view->getData()['history'];

        $this->assertCount(48, $history);
        $this->assertSame(2, (int) $history->first()->cpu_percent);
        $this->assertSame(49, (int) $history->last()->cpu_percent);

        $html = $view->render();
        $this->assertStringContainsString('Grafik histori CPU', $html);
        $this->assertStringContainsString('data-default-field="cpu_percent"', $html);
        $this->assertStringContainsString('data-field="memory_percent"', $html);
        $this->assertStringContainsString('data-field="voltage_v"', $html);
        $this->assertStringContainsString('ONT Tx', $html);
    }
}

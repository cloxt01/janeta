<?php

namespace Tests\Feature;

use App\Models\Incident;
use App\Models\Olt;
use App\Models\OntSnapshot;
use App\Services\IncidentRecorder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class IncidentRecorderTest extends TestCase
{
    private bool $schemasCreated = false;

    protected function setUp(): void
    {
        parent::setUp();

        if (! in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
            $this->markTestSkipped('PDO SQLite driver is not installed.');
        }

        $billingConnection = config('database.connections.sqlite');
        $billingConnection['database'] = ':memory:';
        config(['database.connections.billing' => $billingConnection]);
        DB::purge('billing');

        Schema::create('olts', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->unique();
            $table->timestamps();
        });
        Schema::create('incidents', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('olt_id');
            $table->unsignedTinyInteger('frame');
            $table->unsignedTinyInteger('slot');
            $table->unsignedTinyInteger('port');
            $table->unsignedSmallInteger('threshold');
            $table->dateTime('started_at');
            $table->dateTime('resolved_at')->nullable();
            $table->timestamps();
        });
        Schema::create('incident_customers', function (Blueprint $table): void {
            $table->unsignedBigInteger('incident_id');
            $table->unsignedBigInteger('olt_id');
            $table->unsignedInteger('frame');
            $table->unsignedInteger('slot');
            $table->unsignedInteger('port');
            $table->unsignedInteger('ont_id');
            $table->string('customer_id', 30)->nullable();
            $table->dateTime('down_at');
            $table->dateTime('up_at')->nullable();
            $table->dateTime('up_email_sent_at')->nullable();
            $table->primary(['incident_id', 'olt_id', 'frame', 'slot', 'port', 'ont_id']);
        });
        Schema::connection('billing')->create('ont_snapshots', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('olt_id');
            $table->unsignedTinyInteger('frame');
            $table->unsignedTinyInteger('slot');
            $table->unsignedTinyInteger('port');
            $table->unsignedSmallInteger('ont_id');
            $table->string('customer_id', 30)->nullable();
            $table->string('run_state')->nullable();
            $table->dateTime('last_scraped_at')->nullable();
        });
        $this->schemasCreated = true;
    }

    protected function tearDown(): void
    {
        if ($this->schemasCreated) {
            Schema::dropIfExists('incident_customers');
            Schema::dropIfExists('incidents');
            Schema::dropIfExists('olts');
            Schema::connection('billing')->dropIfExists('ont_snapshots');
            DB::purge('billing');
        }

        parent::tearDown();
    }

    public function test_it_records_a_mass_los_incident_and_resolves_after_ont_recovery(): void
    {
        $olt = Olt::query()->create(['name' => 'TEST-OLT']);
        $downAt = now()->subMinute();

        OntSnapshot::query()->insert([
            'olt_id' => $olt->id,
            'frame' => 0,
            'slot' => 1,
            'port' => 2,
            'ont_id' => 5,
            'customer_id' => 'CUST-123',
            'run_state' => 'offline',
            'last_scraped_at' => $downAt,
        ]);

        $group = [
            'olt' => 'TEST-OLT',
            'frame' => 0,
            'slot' => 1,
            'port' => 2,
            'onts' => [
                5 => ['ontId' => '5'],
            ],
        ];
        $recorder = app(IncidentRecorder::class);

        $recorder->syncMassLos([$group], 1);

        $incident = Incident::query()->firstOrFail();
        $customer = DB::table('incident_customers')->first();
        $this->assertSame('CUST-123', $customer->customer_id);
        $this->assertNull($customer->up_at);
        $this->assertNull($incident->resolved_at);

        $recoveredAt = now();
        OntSnapshot::query()
            ->where('olt_id', $olt->id)
            ->update([
                'run_state' => 'online',
                'last_scraped_at' => $recoveredAt,
            ]);

        $resolvedIncidents = $recorder->syncMassLos([], 1);

        $this->assertNotNull($incident->fresh()->resolved_at);
        $this->assertNotNull(DB::table('incident_customers')->first()->up_at);
        $this->assertNull(DB::table('incident_customers')->first()->up_email_sent_at);
        $this->assertCount(1, $resolvedIncidents);
        $this->assertSame($incident->id, $resolvedIncidents[0]['id']);
        $this->assertSame(1, $resolvedIncidents[0]['affected_onts']);
    }

    public function test_it_does_not_create_an_incident_below_the_alarm_threshold(): void
    {
        $olt = Olt::query()->create(['name' => 'TEST-OLT']);
        $group = [
            'olt' => 'TEST-OLT',
            'frame' => 0,
            'slot' => 1,
            'port' => 2,
            'onts' => [
                5 => ['ontId' => '5'],
            ],
        ];

        app(IncidentRecorder::class)->syncMassLos([$group], 2);

        $this->assertSame(0, Incident::query()->count());
        $this->assertSame(0, DB::table('incident_customers')->count());
    }

    public function test_it_resolves_when_remaining_down_onts_fall_below_the_incident_threshold(): void
    {
        $olt = Olt::query()->create(['name' => 'TEST-OLT']);
        $downAt = now()->subMinute();
        $incident = Incident::query()->create([
            'olt_id' => $olt->id,
            'frame' => 0,
            'slot' => 1,
            'port' => 2,
            'threshold' => 2,
            'started_at' => $downAt,
        ]);

        foreach ([5, 6] as $ontId) {
            DB::table('incident_customers')->insert([
                'incident_id' => $incident->id,
                'olt_id' => $olt->id,
                'frame' => 0,
                'slot' => 1,
                'port' => 2,
                'ont_id' => $ontId,
                'down_at' => $downAt,
            ]);
        }
        OntSnapshot::query()->insert([
            'olt_id' => $olt->id,
            'frame' => 0,
            'slot' => 1,
            'port' => 2,
            'ont_id' => 5,
            'run_state' => 'online',
            'last_scraped_at' => now(),
        ]);

        $resolvedIncidents = app(IncidentRecorder::class)->syncMassLos([], 99, [[
            'olt_id' => $olt->id,
            'frame' => 0,
            'slot' => 1,
            'port' => 2,
        ]]);

        $this->assertNotNull($incident->fresh()->resolved_at);
        $this->assertSame(1, DB::table('incident_customers')->whereNull('up_at')->count());
        $this->assertCount(1, $resolvedIncidents);
        $this->assertSame(1, $resolvedIncidents[0]['down_onts']);
        $this->assertSame(2, $resolvedIncidents[0]['threshold']);
    }

    public function test_it_only_resolves_scanned_incident_ports_when_a_port_scope_is_given(): void
    {
        $olt = Olt::query()->create(['name' => 'TEST-OLT']);
        $downAt = now()->subMinute();
        $incidentIds = [];

        foreach ([2, 3] as $port) {
            $incident = Incident::query()->create([
                'olt_id' => $olt->id,
                'frame' => 0,
                'slot' => 1,
                'port' => $port,
                'threshold' => 1,
                'started_at' => $downAt,
            ]);
            $incidentIds[$port] = $incident->id;

            DB::table('incident_customers')->insert([
                'incident_id' => $incident->id,
                'olt_id' => $olt->id,
                'frame' => 0,
                'slot' => 1,
                'port' => $port,
                'ont_id' => 5,
                'customer_id' => "CUST-{$port}",
                'down_at' => $downAt,
            ]);
            DB::connection('billing')->table('ont_snapshots')->insert([
                'olt_id' => $olt->id,
                'frame' => 0,
                'slot' => 1,
                'port' => $port,
                'ont_id' => 5,
                'customer_id' => "CUST-{$port}",
                'run_state' => 'online',
                'last_scraped_at' => now(),
            ]);
        }

        $resolvedIncidents = app(IncidentRecorder::class)->syncMassLos([], 1, [[
            'olt_id' => $olt->id,
            'frame' => 0,
            'slot' => 1,
            'port' => 2,
        ]]);

        $this->assertCount(1, $resolvedIncidents);
        $this->assertSame($incidentIds[2], $resolvedIncidents[0]['id']);
        $this->assertNotNull(Incident::query()->findOrFail($incidentIds[2])->resolved_at);
        $this->assertNull(Incident::query()->findOrFail($incidentIds[3])->resolved_at);
    }
}

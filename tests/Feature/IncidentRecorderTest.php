<?php

namespace Tests\Feature;

use App\Models\Incident;
use App\Models\IncidentPort;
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
        if (! in_array('sqlite', \PDO::getAvailableDrivers(), true)) $this->markTestSkipped('PDO SQLite driver is not installed.');
        $sqlite = config('database.connections.sqlite');
        $sqlite['database'] = ':memory:';
        config(['database.default' => 'mysql', 'database.connections.mysql' => $sqlite]);
        DB::purge('mysql');
        config(['database.connections.billing.host' => null]);

        Schema::create('olts', function (Blueprint $table): void { $table->id(); $table->string('name')->unique(); $table->timestamps(); });
        Schema::create('incidents', function (Blueprint $table): void {
            $table->id(); $table->string('title')->nullable(); $table->text('comment')->nullable();
            $table->string('event_type', 24)->default('LOS'); $table->dateTime('started_at');
            $table->dateTime('resolved_at')->nullable(); $table->timestamps();
        });
        Schema::create('incident_ports', function (Blueprint $table): void {
            $table->id(); $table->unsignedBigInteger('incident_id'); $table->unsignedBigInteger('olt_id');
            $table->unsignedInteger('frame'); $table->unsignedInteger('slot'); $table->unsignedInteger('port');
            $table->unsignedSmallInteger('threshold'); $table->dateTime('started_at'); $table->dateTime('resolved_at')->nullable(); $table->timestamps();
        });
        Schema::create('incident_customers', function (Blueprint $table): void {
            $table->unsignedBigInteger('incident_id'); $table->unsignedBigInteger('olt_id');
            $table->unsignedInteger('frame'); $table->unsignedInteger('slot'); $table->unsignedInteger('port');
            $table->unsignedInteger('ont_id'); $table->string('customer_id', 30)->nullable();
            $table->dateTime('down_at'); $table->dateTime('up_at')->nullable(); $table->dateTime('up_email_sent_at')->nullable();
            $table->primary(['incident_id', 'olt_id', 'frame', 'slot', 'port', 'ont_id']);
        });
        Schema::create('ont_snapshots', function (Blueprint $table): void {
            $table->id(); $table->unsignedBigInteger('olt_id'); $table->unsignedTinyInteger('frame');
            $table->unsignedTinyInteger('slot'); $table->unsignedTinyInteger('port'); $table->unsignedSmallInteger('ont_id');
            $table->string('customer_id', 30)->nullable(); $table->string('run_state')->nullable(); $table->dateTime('last_scraped_at')->nullable();
        });
        $this->schemasCreated = true;
    }

    protected function tearDown(): void
    {
        if ($this->schemasCreated) {
            foreach (['incident_customers', 'incident_ports', 'incidents', 'olts', 'ont_snapshots'] as $table) Schema::dropIfExists($table);
            DB::purge('mysql');
        }
        parent::tearDown();
    }

    public function test_multiple_ports_on_the_same_olt_are_correlated_into_one_parent_incident(): void
    {
        $olt = Olt::query()->create(['name' => 'TEST-OLT']);
        foreach ([2, 3] as $port) {
            OntSnapshot::query()->insert(['olt_id' => $olt->id, 'frame' => 0, 'slot' => 1, 'port' => $port, 'ont_id' => 5, 'customer_id' => 'CUST-'.$port, 'run_state' => 'offline', 'last_scraped_at' => now()]);
        }
        $groups = [];
        foreach ([2, 3] as $port) $groups[] = ['olt' => 'TEST-OLT', 'frame' => 0, 'slot' => 1, 'port' => $port, 'onts' => [5 => ['ontId' => '5']]];

        app(IncidentRecorder::class)->syncMassOffline($groups, 1);

        $this->assertSame(1, Incident::query()->count());
        $this->assertSame(2, IncidentPort::query()->count());
        $this->assertSame(2, DB::table('incident_customers')->count());
    }

    public function test_parent_incident_resolves_only_after_every_child_port_recovers(): void
    {
        $olt = Olt::query()->create(['name' => 'TEST-OLT']);
        $groups = [];
        $scope = [];
        foreach ([2, 3] as $port) {
            OntSnapshot::query()->insert(['olt_id' => $olt->id, 'frame' => 0, 'slot' => 1, 'port' => $port, 'ont_id' => 5, 'customer_id' => 'CUST-'.$port, 'run_state' => 'offline', 'last_scraped_at' => now()->subMinute()]);
            $groups[] = ['olt' => 'TEST-OLT', 'frame' => 0, 'slot' => 1, 'port' => $port, 'onts' => [5 => ['ontId' => '5']]];
            $scope[] = ['olt_id' => $olt->id, 'frame' => 0, 'slot' => 1, 'port' => $port];
        }
        $recorder = app(IncidentRecorder::class);
        $recorder->syncMassOffline($groups, 1);
        $parent = Incident::query()->firstOrFail();

        OntSnapshot::query()->where('port', 2)->update(['run_state' => 'online', 'last_scraped_at' => now()]);
        $recorder->syncMassOffline([], 1, [$scope[0]]);
        $this->assertNull($parent->fresh()->resolved_at);
        $this->assertNotNull(IncidentPort::query()->where('port', 2)->first()->resolved_at);
        $this->assertNull(IncidentPort::query()->where('port', 3)->first()->resolved_at);

        OntSnapshot::query()->where('port', 3)->update(['run_state' => 'online', 'last_scraped_at' => now()]);
        $resolved = $recorder->syncMassOffline([], 1, [$scope[1]]);
        $this->assertNotNull($parent->fresh()->resolved_at);
        $this->assertCount(1, $resolved);
        $this->assertSame($parent->id, $resolved[0]['id']);
    }

    public function test_it_does_not_create_an_incident_below_the_per_port_threshold(): void
    {
        $olt = Olt::query()->create(['name' => 'TEST-OLT']);
        $group = ['olt' => 'TEST-OLT', 'frame' => 0, 'slot' => 1, 'port' => 2, 'onts' => [5 => ['ontId' => '5']]];
        app(IncidentRecorder::class)->syncMassOffline([$group], 2);
        $this->assertSame(0, Incident::query()->count());
        $this->assertSame(0, IncidentPort::query()->count());
    }
}

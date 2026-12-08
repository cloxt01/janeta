<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class OntSnapshotHistoryRetentionTest extends TestCase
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
            $table->dateTime('captured_at');
        });
    }

    protected function tearDown(): void
    {
        Schema::connection('billing')->dropIfExists('ont_snapshots_log');
        DB::purge('billing');

        parent::tearDown();
    }

    public function test_it_deletes_only_history_older_than_the_configured_retention_period(): void
    {
        config(['scraper.history_retention_days' => 30]);

        DB::connection('billing')->table('ont_snapshots_log')->insert([
            ['captured_at' => now()->subDays(31)->toDateTimeString()],
            ['captured_at' => now()->toDateTimeString()],
        ]);

        $this->artisan('scraper:prune-snapshot-history')
            ->assertExitCode(0);

        $this->assertSame(1, DB::connection('billing')->table('ont_snapshots_log')->count());
        $this->assertSame(
            1,
            DB::connection('billing')->table('ont_snapshots_log')
                ->where('captured_at', '>', now()->subDay())
                ->count()
        );
    }

    public function test_zero_disables_history_pruning(): void
    {
        config(['scraper.history_retention_days' => 0]);

        DB::connection('billing')->table('ont_snapshots_log')->insert([
            'captured_at' => now()->subDays(31)->toDateTimeString(),
        ]);

        $this->artisan('scraper:prune-snapshot-history')
            ->assertExitCode(0);

        $this->assertSame(1, DB::connection('billing')->table('ont_snapshots_log')->count());
    }
}

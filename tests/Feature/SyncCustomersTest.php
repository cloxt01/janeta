<?php

namespace Tests\Feature;

use App\Models\CustomerCache;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SyncCustomersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // sqlite in-memory sebagai pengganti database billing.
        config(['database.connections.billing' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'host' => 'test', 'prefix' => '',
        ]]);
        DB::purge('billing');

        Schema::connection('billing')->create('tbl_customers', function (Blueprint $t) {
            $t->id();
            $t->string('customer_id')->nullable();
            $t->string('kode_isp')->nullable();
            $t->integer('branch_id')->nullable();
            $t->integer('area_id')->nullable();
            $t->integer('sub_area_id')->nullable();
            $t->string('status_customer')->nullable();
            $t->string('address')->nullable();
            // Kolom sensitif: tidak boleh pernah tersalin.
            $t->string('fullname')->nullable();
            $t->string('password')->nullable();
            $t->string('phonenumber')->nullable();
            $t->string('email')->nullable();
            $t->string('va_bca')->nullable();
        });
    }

    public function test_sync_copies_only_non_sensitive_columns_and_parses_address(): void
    {
        DB::connection('billing')->table('tbl_customers')->insert([
            'customer_id' => 'C-001', 'kode_isp' => 'ISP1', 'branch_id' => 1, 'area_id' => 39, 'sub_area_id' => 14,
            'status_customer' => 'Active', 'address' => 'JALAN MELATI V BLOK F6 NOMOR 5',
            'fullname' => 'SECRET NAME', 'password' => 'SECRET-PASS', 'phonenumber' => '0812', 'email' => 'x@y.z', 'va_bca' => '999',
        ]);
        // customer_id kosong harus dilewati.
        DB::connection('billing')->table('tbl_customers')->insert(['customer_id' => null, 'address' => 'harus dilewati']);

        $this->artisan('janeta:sync-customers')->assertExitCode(0);

        $this->assertSame(1, CustomerCache::count());

        $c = CustomerCache::first();
        $this->assertSame('C-001', $c->customer_id);
        $this->assertSame(39, $c->area_id);
        $this->assertSame(14, $c->sub_area_id);
        $this->assertSame('MELATI V', $c->jalan);
        $this->assertSame('F6', $c->blok);
        $this->assertSame('5', $c->nomor);

        // Tidak ada kolom sensitif di tabel cache, dan tidak ada nilainya di baris.
        $columns = Schema::getColumnListing('customers_cache');
        foreach (['fullname', 'password', 'phonenumber', 'email', 'va_bca'] as $forbidden) {
            $this->assertNotContains($forbidden, $columns);
        }
        $this->assertStringNotContainsString('SECRET', json_encode($c->getAttributes()));
    }

    public function test_sync_is_idempotent(): void
    {
        DB::connection('billing')->table('tbl_customers')->insert([
            'customer_id' => 'C-001', 'address' => 'JALAN MELATI V BLOK F6 NOMOR 5',
        ]);

        $this->artisan('janeta:sync-customers')->assertExitCode(0);
        $this->artisan('janeta:sync-customers')->assertExitCode(0);

        $this->assertSame(1, CustomerCache::count());
    }

    public function test_dry_run_writes_nothing(): void
    {
        DB::connection('billing')->table('tbl_customers')->insert(['customer_id' => 'C-001', 'address' => 'X']);

        $this->artisan('janeta:sync-customers', ['--dry-run' => true])->assertExitCode(0);

        $this->assertSame(0, CustomerCache::count());
    }

    public function test_fails_when_billing_not_configured(): void
    {
        config(['database.connections.billing.host' => null]);

        $this->artisan('janeta:sync-customers')->assertExitCode(1);
    }
}

<?php

namespace Tests\Feature;

use App\Models\Odp;
use App\Services\Network\KmzImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use ZipArchive;

class KmzImporterTest extends TestCase
{
    use RefreshDatabase;

    private function makeKmz(): string
    {
        $pm = fn (string $name, float $lon, float $lat) => "<Placemark><name>{$name}</name><Point><coordinates>{$lon},{$lat},0</coordinates></Point></Placemark>";

        $kml = <<<KML
<?xml version="1.0" encoding="UTF-8"?>
<kml xmlns="http://www.opengis.net/kml/2.2"><Document><name>ROOT</name>
  <Folder><name>FTTH BRANCH JANGKAU DUTA INDAH (JGK-DTI)</name>
    <Folder><name>RK</name><Folder><name>JLN-DTI-B03</name><Folder><name>FO DISTRIBUSI</name>
      <Folder><name>OUT 4 Panorama Cibodas</name>
        <Folder><name>ODP 1x16 (12)</name>
          {$pm('DP01', 106.60, -6.20)}
          {$pm('Penanda letak Tanpa Nama', 106.61, -6.21)}
        </Folder>
        <Folder><name>TIANG</name>{$pm('T7', 106.62, -6.22)}</Folder>
      </Folder>
    </Folder></Folder></Folder>
  </Folder>
  <Folder><name>New Branch Batavia.kmz</name>
    <Folder><name>Royal Batavia</name>
      <Folder><name>ODP 1:8</name>{$pm('A1', 106.70, -6.30)}</Folder>
      <Folder><name>KABEL</name><Placemark><name>12C</name><LineString><coordinates>106.7,-6.3 106.71,-6.31</coordinates></LineString></Placemark></Folder>
    </Folder>
  </Folder>
</Document></kml>
KML;

        $path = tempnam(sys_get_temp_dir(), 'kmz').'.kmz';
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('doc.kml', $kml);
        $zip->close();

        return $path;
    }

    public function test_parse_extracts_only_odp_points_with_metadata(): void
    {
        $rows = collect((new KmzImporter)->parse($this->makeKmz()));

        $this->assertCount(3, $rows); // tiang dan kabel tidak ikut

        $named = $rows->firstWhere('name', 'DP01');
        $this->assertSame('DTI', $named['branch']);
        $this->assertSame('JLN-DTI-B03', $named['rk']);
        $this->assertSame('OUT 4', $named['out_port']);
        $this->assertSame('Panorama Cibodas', $named['cluster']);
        $this->assertSame('1:16', $named['splitter']);
        $this->assertSame('odp', $named['kind']);
        $this->assertTrue($named['is_named']);
        $this->assertEqualsWithDelta(-6.20, $named['latitude'], 0.00001);
        $this->assertEqualsWithDelta(106.60, $named['longitude'], 0.00001);

        $unnamed = $rows->firstWhere('is_named', false);
        $this->assertNull($unnamed['name']);

        $batavia = $rows->firstWhere('name', 'A1');
        $this->assertSame('BATAVIA', $batavia['branch']);
        $this->assertSame('1:8', $batavia['splitter']);
        $this->assertSame('Royal Batavia', $batavia['cluster']);
    }

    public function test_import_is_idempotent_and_keeps_pon_mapping(): void
    {
        $kmz = $this->makeKmz();
        $importer = new KmzImporter;

        $importer->import($kmz);
        $this->assertSame(3, Odp::count());

        // Hasil pemetaan manual tidak boleh hilang saat KMZ diimpor ulang.
        Odp::where('name', 'DP01')->update(['olt_name' => 'DUTA', 'pon_port' => '0/3/5']);

        $importer->import($kmz);

        $this->assertSame(3, Odp::count());
        $this->assertSame('0/3/5', Odp::where('name', 'DP01')->value('pon_port'));
    }

    public function test_invalid_file_fails_cleanly(): void
    {
        $this->expectException(\RuntimeException::class);
        (new KmzImporter)->parse('/nonexistent/file.kmz');
    }

    public function test_command_dry_run_does_not_write(): void
    {
        $this->artisan('janeta:import-kmz', ['file' => $this->makeKmz(), '--dry-run' => true])
            ->expectsOutputToContain('Titik ODP-like ditemukan: 3')
            ->assertExitCode(0);

        $this->assertSame(0, Odp::count());
    }
}

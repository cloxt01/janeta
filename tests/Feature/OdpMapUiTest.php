<?php

namespace Tests\Feature;

use App\Models\Odp;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class OdpMapUiTest extends TestCase
{
    use RefreshDatabase;

    private function userWithOdpPermissions(): User
    {
        $user = User::factory()->create();
        $role = Role::query()->create(['name' => 'network-test', 'display_name' => 'Network test']);
        $permissions = collect([
            ['network.odps.view', 'View ODP map'],
            ['network.odps.import', 'Import ODP map'],
        ])->map(fn (array $permission) => Permission::query()->create([
            'name' => $permission[0],
            'display_name' => $permission[1],
            'module' => 'Network',
            'description' => $permission[1],
        ]));

        $role->permissions()->sync($permissions->pluck('id'));
        $user->roles()->attach($role);

        return $user;
    }

    public function test_odp_map_filters_records_and_renders_the_web_page(): void
    {
        $user = $this->userWithOdpPermissions();
        Odp::query()->create([
            'source_hash' => str_repeat('a', 40),
            'branch' => 'DTI',
            'rk' => 'JLN-DTI-B03',
            'cluster' => 'Panorama',
            'kind' => 'odp',
            'name' => 'ODP-01',
            'is_named' => true,
            'splitter' => '1:16',
            'latitude' => -6.2,
            'longitude' => 106.6,
            'folder_path' => 'DTI/Panorama/ODP-01',
        ]);
        Odp::query()->create([
            'source_hash' => str_repeat('b', 40),
            'branch' => 'BATAVIA',
            'kind' => 'tube',
            'is_named' => false,
            'latitude' => -6.3,
            'longitude' => 106.7,
            'folder_path' => 'BATAVIA/Tube',
        ]);

        $this->actingAs($user)
            ->get(route('network.odps.index', ['branch' => 'DTI', 'status' => 'named']))
            ->assertOk()
            ->assertSee('Peta sebaran')
            ->assertSee('ODP-01')
            ->assertDontSee('BATAVIA');
    }

    public function test_web_import_accepts_kml_and_persists_odp_points(): void
    {
        $user = $this->userWithOdpPermissions();
        $kml = <<<'KML'
<?xml version="1.0" encoding="UTF-8"?>
<kml xmlns="http://www.opengis.net/kml/2.2"><Document><name>Test</name>
  <Folder><name>DTI</name><Folder><name>ODP 1:8</name>
    <Placemark><name>ODP-WEB-01</name><Point><coordinates>106.6,-6.2,0</coordinates></Point></Placemark>
  </Folder></Folder>
</Document></kml>
KML;

        $this->actingAs($user)
            ->post(route('network.odps.import'), [
                'file' => UploadedFile::fake()->createWithContent('masterplan.kml', $kml),
            ])
            ->assertRedirect(route('network.odps.index'))
            ->assertSessionHas('success', 'Impor selesai: 1 titik ODP diproses.');

        $this->assertDatabaseHas('odps', [
            'name' => 'ODP-WEB-01',
            'branch' => 'DTI',
            'latitude' => -6.2,
            'longitude' => 106.6,
        ]);
    }
}

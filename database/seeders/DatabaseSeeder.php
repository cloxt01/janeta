<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        User::updateOrCreate(
            ['email' => env('JANETA_SUPER_ADMIN_EMAIL', 'admin@jangkaunet.com')],
            [
                'name' => env('DASHBOARD_ADMIN_NAME', 'JANETA Administrator'),
                'password' => env('DASHBOARD_ADMIN_PASSWORD', '12345678'),
            ],
        );

        $this->call([
            AccessControlSeeder::class,
            OltPortDescriptionSeeder::class,
            OltServicePackageSeeder::class,
            OltRemotePackageSeeder::class,
            HrisOntSeeder::class,
            DashboardTemplateSeeder::class,
            AreaCoordinatesSeeder::class,
        ]);
    }
}

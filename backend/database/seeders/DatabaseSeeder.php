<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(RolesAndPermissionsSeeder::class);
        $this->call(MasterDataSeeder::class);

        // Sample invoice-upload template matching the seeded default Excel mapping.
        try {
            Artisan::call('idms:make-sample-excel');
        } catch (\Throwable $e) {
            $this->command?->warn('Sample Excel template not generated: '.$e->getMessage());
        }
    }
}

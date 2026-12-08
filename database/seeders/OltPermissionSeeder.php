<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class OltPermissionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Panggil OltRoleSeeder agar tersinkronisasi
        $this->call(OltRoleSeeder::class);
    }
}

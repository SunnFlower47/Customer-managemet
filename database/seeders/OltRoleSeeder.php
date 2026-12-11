<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class OltRoleSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // 1. Reset cached roles dan permissions
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        // 2. Daftar Hak Akses (Permissions) untuk Fitur OLT & ONU
        $oltPermissions = [
            // OLT Monitoring & Management
            'view-olt',
            'manage-olt',
            'sync-olt',

            // ONU Management & Operation
            'view-onu',
            'manage-onu',
            'reboot-onu',

            // VLAN Database
            'view-vlan',
            'manage-vlan',

            // Speed Profiles
            'view-speed-profile',
            'manage-speed-profile',

            // GenieACS / Remote ONT (TR-069)
            'view-genieacs',
            'manage-genieacs',
            'remote-onu',
        ];

        // Buat permissions jika belum ada
        foreach ($oltPermissions as $perm) {
            Permission::firstOrCreate([
                'name' => $perm,
                'guard_name' => 'web',
            ]);
        }

        // 3. Pasang Hak Akses ke Role Admin (Full Akses OLT)
        $adminRoles = Role::whereIn('name', ['admin', 'Admin', 'Super Admin'])->get();
        if ($adminRoles->isEmpty()) {
            $adminRoles = collect([Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web'])]);
        }

        foreach ($adminRoles as $role) {
            $role->givePermissionTo($oltPermissions);
        }

        // 4. Pasang Hak Akses ke Role Operator (Monitoring / Viewing)
        $operatorRoles = Role::whereIn('name', ['operator', 'Operator'])->get();
        if ($operatorRoles->isEmpty()) {
            $operatorRoles = collect([Role::firstOrCreate(['name' => 'operator', 'guard_name' => 'web'])]);
        }

        $operatorPermissions = [
            'view-olt',
            'view-onu',
            'view-vlan',
            'view-speed-profile',
            'view-genieacs',
        ];

        foreach ($operatorRoles as $role) {
            $role->givePermissionTo($operatorPermissions);
        }

        $this->command?->info('Seeder OLT Roles & Permissions berhasil dijalankan.');
        $this->command?->info('- Admin mendapatkan full akses OLT & ONU.');
        $this->command?->info('- Operator mendapatkan akses monitoring OLT & ONU.');
    }
}

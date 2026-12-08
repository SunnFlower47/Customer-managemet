<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class PendapatanSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // 1. Reset cached roles and permissions
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        // 2. Daftar Hak Akses (Permissions) untuk Modul Pendapatan
        $permissions = [
            'view-pendapatan',
            'create-pendapatan',
            'edit-pendapatan',
            'delete-pendapatan',
            'export-pendapatan',
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate([
                'name' => $permission,
                'guard_name' => 'web'
            ]);
        }

        // 3. Pasang Permissions ke Role Admin
        $adminRoles = Role::whereIn('name', ['admin', 'Admin', 'Super Admin'])->get();
        foreach ($adminRoles as $role) {
            $role->givePermissionTo($permissions);
        }

        // 4. Pasang Permissions ke Role Operator
        $operatorRoles = Role::whereIn('name', ['operator', 'Operator'])->get();
        foreach ($operatorRoles as $role) {
            $role->givePermissionTo([
                'view-pendapatan',
                'create-pendapatan',
                'edit-pendapatan',
                'export-pendapatan',
            ]);
        }

        $this->command?->info('Permissions modul pendapatan berhasil dipasang ke role Admin dan Operator.');
    }
}

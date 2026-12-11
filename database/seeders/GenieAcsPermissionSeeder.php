<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class GenieAcsPermissionSeeder extends Seeder
{
    public function run(): void
    {
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        $permissions = [
            'view-genieacs',
            'manage-genieacs',
            'remote-onu',
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate([
                'name' => $permission,
                'guard_name' => 'web',
            ]);
        }

        $adminRoles = Role::whereIn('name', ['admin', 'Admin', 'Super Admin'])->get();
        if ($adminRoles->isEmpty()) {
            $adminRoles = collect([Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web'])]);
        }
        foreach ($adminRoles as $role) {
            $role->givePermissionTo($permissions);
        }

        $operatorRoles = Role::whereIn('name', ['operator', 'Operator'])->get();
        foreach ($operatorRoles as $role) {
            $role->givePermissionTo(['view-genieacs']);
        }
    }
}

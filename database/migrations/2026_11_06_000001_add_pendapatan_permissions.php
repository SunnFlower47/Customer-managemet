<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Reset cached roles and permissions
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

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

        // Assign to Admin role
        $adminRole = Role::where('name', 'admin')->where('guard_name', 'web')->first();
        if ($adminRole) {
            $adminRole->givePermissionTo($permissions);
        }

        // Assign to Operator role
        $operatorRole = Role::where('name', 'operator')->where('guard_name', 'web')->first();
        if ($operatorRole) {
            $operatorRole->givePermissionTo([
                'view-pendapatan',
                'create-pendapatan',
                'edit-pendapatan',
                'export-pendapatan',
            ]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $permissions = [
            'view-pendapatan',
            'create-pendapatan',
            'edit-pendapatan',
            'delete-pendapatan',
            'export-pendapatan',
        ];

        foreach ($permissions as $permission) {
            $perm = Permission::where('name', $permission)->where('guard_name', 'web')->first();
            if ($perm) {
                $perm->delete();
            }
        }
    }
};

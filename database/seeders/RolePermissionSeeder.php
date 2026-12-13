<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Models\Permission;
use App\Models\User;

class RolePermissionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Reset cached roles and permissions
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        // Create permissions
        $permissions = [
            // Dashboard
            'view-dashboard',

            // Pelanggan
            'view-pelanggan',
            'create-pelanggan',
            'edit-pelanggan',
            'delete-pelanggan',
            'export-pelanggan',
            'isolir-pelanggan',

            // Paket
            'view-paket',
            'create-paket',
            'edit-paket',
            'delete-paket',

            // Penagih
            'view-penagih',
            'create-penagih',
            'edit-penagih',
            'delete-penagih',

            // Pembayaran
            'view-pembayaran',
            'create-pembayaran',
            'edit-pembayaran',
            'delete-pembayaran',
            'export-pembayaran',
            'update-status-pembayaran',
            'print-invoice-pembayaran',

            // Pendapatan
            'view-pendapatan',
            'create-pendapatan',
            'edit-pendapatan',
            'delete-pendapatan',
            'export-pendapatan',

            // Pengeluaran
            'view-pengeluaran',
            'create-pengeluaran',
            'edit-pengeluaran',
            'delete-pengeluaran',
            'export-pengeluaran',

            // Laporan
            'view-laporan-pendapatan',
            'view-laporan-pengeluaran',
            'view-laporan-laba-rugi',
            'export-laporan',

            // User Management
            'view-user',
            'create-user',
            'edit-user',
            'delete-user',

            // Settings
            'view-settings',
            'manage-roles',
            'manage-permissions',
            'backup-database',
            'restore-database',
            'manage-company-profile',

            // Audit Trail
            'view-audit-trail',

            // Customer Portal
            'view-customer-portal',

            // MikroTik Management
            'view-mikrotik',
            'manage-mikrotik',

            // ODP Management
            'view-odp',
            'manage-odp',

            // ODC Management
            'view-odc',
            'manage-odc',

            // Mapping Management
            'view-mapping',
            'manage-mapping',

            // OLT Monitoring
            'view-olt',
            'manage-olt',
            'sync-olt',

            // ONU Management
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

            // Ticket Management
            'view-ticket',
            'create-ticket',
            'edit-ticket',
            'delete-ticket',
            'assign-ticket',
            'resolve-ticket',

            // Payment Proof Management
            'view-payment-proof',
            'verify-payment-proof',
            'reject-payment-proof',
            'download-payment-proof',
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        // Create roles and assign permissions

        // Admin - Full access
        $adminRole = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $adminRole->givePermissionTo(Permission::all());

        // Operator - Can manage customers, payments, and reports
        $operatorRole = Role::firstOrCreate(['name' => 'operator', 'guard_name' => 'web']);
        $operatorRole->givePermissionTo([
            'view-dashboard',
            'view-pelanggan',
            'create-pelanggan',
            'edit-pelanggan',
            'export-pelanggan',
            'view-paket',
            'view-penagih',
            'view-pembayaran',
            'create-pembayaran',
            'edit-pembayaran',
            'export-pembayaran',
            'update-status-pembayaran',
            'print-invoice-pembayaran',
            'view-pendapatan',
            'create-pendapatan',
            'edit-pendapatan',
            'export-pendapatan',
            'view-pengeluaran',
            'create-pengeluaran',
            'edit-pengeluaran',
            'export-pengeluaran',
            'view-laporan-pendapatan',
            'view-laporan-pengeluaran',
            'view-laporan-laba-rugi',
            'export-laporan',
            'view-odp',
            'view-odc',
            'view-mapping',
            'view-olt',
            'view-onu',
            'view-vlan',
            'view-speed-profile',
            'view-genieacs',
        ]);

        // Penagih - Limited access for collectors
        $penagihRole = Role::firstOrCreate(['name' => 'penagih', 'guard_name' => 'web']);
        $penagihRole->givePermissionTo([
            'view-dashboard',
            'view-pelanggan',
            'view-pembayaran',
            'update-status-pembayaran',
            'print-invoice-pembayaran',
        ]);

        // Assign admin role to existing admin users
        $adminUsers = User::where('role', 'admin')->get();
        foreach ($adminUsers as $user) {
            $user->assignRole('admin');
        }

        // Assign operator role to existing operator users
        $operatorUsers = User::where('role', 'operator')->get();
        foreach ($operatorUsers as $user) {
            $user->assignRole('operator');
        }

        // Assign penagih role to existing penagih users
        $penagihUsers = User::where('role', 'penagih')->get();
        foreach ($penagihUsers as $user) {
            $user->assignRole('penagih');
        }
    }
}

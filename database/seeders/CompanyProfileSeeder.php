<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\CompanyProfile;

class CompanyProfileSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $attributes = [
            'nama_perusahaan' => 'ANDRI.NET',
            'nama_lengkap_perusahaan' => 'ANDRI.NET',
            'inisial_perusahaan' => 'ANDRI.NET',
            'payment_code_prefix' => 'PAY',
            'alamat' => 'Kp Cibatu Kolot Rt/Rw 10/04 Desa.Cibatu Kec.Cibatu Kab.Purwakarta',
            'nomor_kontak' => '+62 878-3221-1726',
            'whatsapp' => '+62 878-3221-1726',
            'dana_phone' => null,
            'mandiri_account' => null,
            'mandiri_account_name' => null,
            'payment_whatsapp' => '087832211726',
            'email_support' => 'support@andrinet.id',
            'website' => 'https://andrinet.id/',
            'ppn_persen' => 11.00,
            'bhp_persen' => 0.50,
            'uso_persen' => 1.25,
            'adm_persen' => 2.50,
        ];

        $existing = CompanyProfile::first();

        if ($existing) {
            $existing->update($attributes);
        } else {
            CompanyProfile::create($attributes);
        }

        $this->command?->info('CompanyProfileSeeder: ANDRI.NET berhasil disimpan.');
    }
}

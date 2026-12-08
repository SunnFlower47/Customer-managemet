<?php

namespace Database\Seeders;

use App\Models\CompanyProfile;
use App\Models\Paket;
use Illuminate\Database\Seeder;

class PaketSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $companyProfile = CompanyProfile::first();
        $ppn = (float) ($companyProfile->ppn_persen ?? 11.00);
        $bhp = (float) ($companyProfile->bhp_persen ?? 0.50);
        $uso = (float) ($companyProfile->uso_persen ?? 1.25);
        $adm = (float) ($companyProfile->adm_persen ?? 2.50);

        $packages = [
            [
                'nama_paket' => 'PAKET 5 MBPS',
                'harga_dasar' => 108460,
                'harga' => 125000,
                'deskripsi' => null,
                'aktif' => true,
            ],
            [
                'nama_paket' => 'PAKET 8 MBPS',
                'harga_dasar' => 130152,
                'harga' => 150000,
                'deskripsi' => null,
                'aktif' => true,
            ],
            [
                'nama_paket' => 'PAKET 10 MBPS',
                'harga_dasar' => 143167,
                'harga' => 165000,
                'deskripsi' => null,
                'aktif' => true,
            ],
            [
                'nama_paket' => 'PAKET PERUMAHAN 10 MBPS',
                'harga_dasar' => 138829,
                'harga' => 160000,
                'deskripsi' => null,
                'aktif' => true,
            ],
            [
                'nama_paket' => 'PAKET 15 MBPS',
                'harga_dasar' => 173536,
                'harga' => 200000,
                'deskripsi' => null,
                'aktif' => true,
            ],
            [
                'nama_paket' => 'PAKET PERUMAHAN 15 MBPS',
                'harga_dasar' => 216920,
                'harga' => 250000,
                'deskripsi' => null,
                'aktif' => true,
            ],
            [
                'nama_paket' => 'PAKET GRATIS',
                'harga_dasar' => 0,
                'harga' => 0,
                'deskripsi' => null,
                'aktif' => true,
            ],
        ];

        foreach ($packages as $pkg) {
            $base = (float) $pkg['harga_dasar'];
            $ppnNominal = $base > 0 ? round($base * ($ppn / 100), 2) : 0;
            $bhpNominal = $base > 0 ? round($base * ($bhp / 100), 2) : 0;
            $usoNominal = $base > 0 ? round($base * ($uso / 100), 2) : 0;
            $admNominal = $base > 0 ? round($base * ($adm / 100), 2) : 0;

            Paket::updateOrCreate(
                ['nama_paket' => $pkg['nama_paket']],
                [
                    'harga_dasar' => $base,
                    'ppn_nominal' => $ppnNominal,
                    'bhp_nominal' => $bhpNominal,
                    'uso_nominal' => $usoNominal,
                    'adm_nominal' => $admNominal,
                    'harga' => $pkg['harga'],
                    'deskripsi' => $pkg['deskripsi'],
                    'aktif' => $pkg['aktif'],
                ]
            );
        }

        $this->command?->info('PaketSeeder: ' . count($packages) . ' paket berhasil disimpan.');
    }
}

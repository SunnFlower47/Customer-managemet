<?php

namespace App\Exports;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class PembayaranExport implements FromQuery, WithChunkReading, WithHeadings, WithMapping, WithStyles, WithColumnWidths
{
    protected Builder $query;

    public function __construct(Builder $query)
    {
        $this->query = $query;
    }

    public function query(): Builder
    {
        return $this->query;
    }

    public function chunkSize(): int
    {
        return 500;
    }

    public function headings(): array
    {
        return [
            'No',
            'Nama Pelanggan',
            'PPPoE',
            'No HP',
            'Alamat',
            'Nama Penagih',
            'Bulan Tagihan',
            'Tahun Tagihan',
            'Jumlah',
            'Status',
            'Tanggal Bayar',
            'Keterangan',
        ];
    }

    public function map($pembayaran): array
    {
        $bulan = (int) ($pembayaran->bulan_tagihan ?? 0);
        $bulanLabel = ($bulan >= 1 && $bulan <= 12)
            ? Carbon::create(null, $bulan, 1)->format('F')
            : '-';

        return [
            $pembayaran->id,
            $pembayaran->pelanggan?->nama ?? '-',
            $pembayaran->pelanggan?->pppoe ?? '-',
            $pembayaran->pelanggan?->no_hp ?? '-',
            $pembayaran->pelanggan?->alamat ?? '-',
            $pembayaran->penagih?->nama ?? ($pembayaran->nama_penagih ?? '-'),
            $bulanLabel,
            $pembayaran->tahun_tagihan ?? '-',
            $pembayaran->jumlah,
            $pembayaran->status === 'lunas' ? 'Lunas' : 'Belum Bayar',
            $pembayaran->tanggal_bayar ? Carbon::parse($pembayaran->tanggal_bayar)->format('d/m/Y H:i') : '-',
            $pembayaran->keterangan ?? '-',
        ];
    }

    public function styles(Worksheet $sheet)
    {
        return [
            1 => ['font' => ['bold' => true]],
        ];
    }

    public function columnWidths(): array
    {
        return [
            'A' => 8,   // No
            'B' => 20,  // Nama Pelanggan
            'C' => 15,  // PPPoE
            'D' => 15,  // No HP
            'E' => 30,  // Alamat
            'F' => 20,  // Nama Penagih
            'G' => 15,  // Bulan Tagihan
            'H' => 12,  // Tahun Tagihan
            'I' => 15,  // Jumlah
            'J' => 12,  // Status
            'K' => 18,  // Tanggal Bayar
            'L' => 20,  // Keterangan
        ];
    }
}

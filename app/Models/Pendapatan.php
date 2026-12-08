<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Carbon\Carbon;

class Pendapatan extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'kategori',
        'nama_pendapatan',
        'deskripsi',
        'jumlah',
        'tanggal_pendapatan',
        'metode_pembayaran',
        'status',
        'bukti_pembayaran',
        'user_id',
    ];

    protected $casts = [
        'tanggal_pendapatan' => 'date',
        'jumlah' => 'decimal:2',
    ];

    /**
     * Get the user that recorded this income
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Scope for filtering by category
     */
    public function scopeByKategori($query, $kategori)
    {
        return $query->where('kategori', $kategori);
    }

    /**
     * Scope for filtering by status
     */
    public function scopeByStatus($query, $status)
    {
        return $query->where('status', $status);
    }

    /**
     * Scope for filtering by date range
     */
    public function scopeByDateRange($query, $startDate, $endDate)
    {
        return $query->whereBetween('tanggal_pendapatan', [$startDate, $endDate]);
    }

    /**
     * Scope for filtering by month and year
     */
    public function scopeByMonthYear($query, $month, $year)
    {
        return $query->whereMonth('tanggal_pendapatan', $month)
                     ->whereYear('tanggal_pendapatan', $year);
    }

    /**
     * Get formatted amount in Rupiah
     */
    public function getFormattedJumlahAttribute(): string
    {
        return 'Rp ' . number_format((float) $this->jumlah, 0, ',', '.');
    }

    /**
     * Get status badge styling
     */
    public function getStatusBadgeClassAttribute(): string
    {
        return match($this->status) {
            'terkonfirmasi' => 'bg-emerald-100 text-emerald-800 border border-emerald-200',
            'pending'       => 'bg-amber-100 text-amber-800 border border-amber-200',
            'dibatalkan'    => 'bg-rose-100 text-rose-800 border border-rose-200',
            default         => 'bg-gray-100 text-gray-800 border border-gray-200'
        };
    }

    /**
     * Get payment method badge styling
     */
    public function getMetodeBadgeClassAttribute(): string
    {
        return match($this->metode_pembayaran) {
            'tunai'      => 'bg-blue-100 text-blue-800 border border-blue-200',
            'transfer'   => 'bg-purple-100 text-purple-800 border border-purple-200',
            'kartu'      => 'bg-indigo-100 text-indigo-800 border border-indigo-200',
            'qris'       => 'bg-teal-100 text-teal-800 border border-teal-200',
            default      => 'bg-gray-100 text-gray-800 border border-gray-200'
        };
    }

    /**
     * Get predefined categories
     */
    public static function getKategoriOptions(): array
    {
        return [
            'Biaya Pasang Baru'   => 'Biaya Pasang Baru / Registrasi',
            'Penjualan Perangkat' => 'Penjualan Perangkat (Router/ONT/Kabel)',
            'Jasa Servis'         => 'Jasa Servis & Maintenance',
            'Voucher Hotspot'     => 'Penjualan Voucher Hotspot',
            'Kemitraan/Sewa'      => 'Sewa Tiang / Kemitraan',
            'Lainnya'             => 'Lainnya (Ketik Manual)',
        ];
    }

    /**
     * Get available payment methods
     */
    public static function getMetodePembayaranOptions(): array
    {
        return [
            'tunai'    => 'Tunai (Cash)',
            'transfer' => 'Transfer Bank',
            'kartu'    => 'Kartu Kredit / Debit',
            'qris'     => 'QRIS',
        ];
    }

    /**
     * Get available statuses
     */
    public static function getStatusOptions(): array
    {
        return [
            'terkonfirmasi' => 'Terkonfirmasi',
            'pending'       => 'Pending',
            'dibatalkan'    => 'Dibatalkan',
        ];
    }
}

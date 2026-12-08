<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use App\Traits\Auditable;

class Odp extends Model
{
    use HasFactory, Auditable;

    protected $fillable = [
        'kode_odp',
        'nama',
        'latitude',
        'longitude',
        'alamat',
        'kapasitas',
        'port_terpakai',
        'status',
        'foto',
        'olt_id',
        'odc_id',
        'parent_odp_id',
    ];

    protected function casts(): array
    {
        return [
            'latitude' => 'decimal:8',
            'longitude' => 'decimal:8',
            'kapasitas' => 'integer',
            'port_terpakai' => 'integer',
        ];
    }

    /**
     * Get the OLT that owns this ODP
     */
    public function olt()
    {
        return $this->belongsTo(Olt::class);
    }

    /**
     * Get the ODC that owns this ODP
     */
    public function odc()
    {
        return $this->belongsTo(Odc::class);
    }

    /**
     * Get all pelanggans connected to this ODP
     */
    public function pelanggans()
    {
        return $this->hasMany(Pelanggan::class);
    }

    /**
     * Get the parent ODP (if this ODP is connected to another ODP)
     */
    public function parentOdp()
    {
        return $this->belongsTo(Odp::class, 'parent_odp_id');
    }

    /**
     * Get all child ODPs connected to this ODP
     */
    public function childOdps()
    {
        return $this->hasMany(Odp::class, 'parent_odp_id');
    }

    /**
     * Get active pelanggans count (aktif or bayar double - both are considered active)
     */
    public function getActivePelanggansCountAttribute()
    {
        return $this->pelanggans()->whereIn('status', ['aktif', 'bayar double'])->count();
    }

    /**
     * Get available ports
     */
    public function getAvailablePortsAttribute()
    {
        return max(0, $this->kapasitas - $this->port_terpakai);
    }

    /**
     * Calculate port terpakai: pelanggan aktif (aktif or bayar double) + jumlah ODP child
     */
    public function calculatePortTerpakai()
    {
        $activePelanggans = $this->pelanggans()->whereIn('status', ['aktif', 'bayar double'])->count();
        $childOdpsCount = $this->childOdps()->count();
        return $activePelanggans + $childOdpsCount;
    }

    /**
     * Update port terpakai based on current data
     */
    public function syncPortTerpakai()
    {
        $portTerpakai = $this->calculatePortTerpakai();
        if ($this->port_terpakai != $portTerpakai) {
            $this->updateQuietly(['port_terpakai' => $portTerpakai]);
            $this->port_terpakai = $portTerpakai;
        }
        // Auto-update status based on port usage
        $this->syncStatusBasedOnPorts();
        return $portTerpakai;
    }

    /**
     * Auto-update status based on port usage
     * Status becomes 'penuh' when port_terpakai >= kapasitas (for kapasitas > 0)
     * Status becomes 'aktif' when port_terpakai < kapasitas and status is 'penuh'
     */
    public function syncStatusBasedOnPorts()
    {
        // Only update if status is 'aktif' or 'penuh' (don't change 'nonaktif')
        if (!in_array($this->status, ['aktif', 'penuh'])) {
            return;
        }

        $isFull = ($this->kapasitas > 0 && $this->port_terpakai >= $this->kapasitas)
            || ($this->kapasitas == 0 && $this->port_terpakai > 0);

        if ($isFull && $this->status !== 'penuh') {
            $this->updateQuietly(['status' => 'penuh']);
            $this->status = 'penuh';
        } elseif (!$isFull && $this->status === 'penuh') {
            $this->updateQuietly(['status' => 'aktif']);
            $this->status = 'aktif';
        }
    }

    /**
     * Update parent ODP port terpakai (cascade update)
     */
    public function updateParentPortTerpakai()
    {
        if ($this->parentOdp) {
            $this->parentOdp->syncPortTerpakai();
            // Cascade to parent's parent if exists
            if ($this->parentOdp->parentOdp) {
                $this->parentOdp->updateParentPortTerpakai();
            }
        }
    }

    /**
     * Get all ancestor ODP IDs (including self optional) to prevent circular parent links.
     */
    public function getAncestorIds(bool $includeSelf = true): array
    {
        $ids = $includeSelf ? [$this->id] : [];
        $current = $this;
        $visited = [$this->id => true];

        while ($current->parent_odp_id && !isset($visited[$current->parent_odp_id])) {
            $visited[$current->parent_odp_id] = true;
            $ids[] = $current->parent_odp_id;
            $current = self::select('id', 'parent_odp_id')->find($current->parent_odp_id);
            if (!$current) {
                break;
            }
        }

        return $ids;
    }

    /**
     * Propagate odc_id change down to all child/descendant ODPs.
     */
    public function propagateOdcToDescendants(?int $odcId): void
    {
        $queue = [$this->id];
        $visited = [$this->id => true];

        while (!empty($queue)) {
            $parentId = array_shift($queue);
            $children = self::where('parent_odp_id', $parentId)->get(['id', 'odc_id']);
            foreach ($children as $child) {
                if (isset($visited[$child->id])) {
                    continue;
                }
                $visited[$child->id] = true;
                if ($child->odc_id !== $odcId) {
                    $child->updateQuietly(['odc_id' => $odcId]);
                }
                $queue[] = $child->id;
            }
        }
    }

    /**
     * Scope for active ODPs (aktif or penuh - both are considered active)
     * Status 'penuh' means capacity is full but ODP is still active/operational
     */
    public function scopeActive($query)
    {
        return $query->whereIn('status', ['aktif', 'penuh']);
    }
}


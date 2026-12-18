<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OltPortCoverageSnapshot extends Model
{
    protected $table = 'olt_port_coverage_snapshots';

    protected $fillable = [
        'olt_id',
        'frame',
        'slot',
        'port',
        'total_ont',
        'total_customer',
        'branches',
        'cities',
        'kelurahans',
        'areas',
        'sub_areas',
        'last_synced_at',
    ];

    public function subAreaLinks()
    {
        return $this->hasMany(OltPortCoverageSubArea::class, 'olt_port_coverage_snapshot_id');
    }

    protected function casts(): array
    {
        return ['last_synced_at' => 'datetime'];
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OltPortCoverageSubArea extends Model
{
    protected $table = 'olt_port_coverage_sub_areas';

    protected $fillable = [
        'olt_port_coverage_snapshot_id',
        'billing_sub_area_id',
    ];

    public function coverageSnapshot(): BelongsTo
    {
        return $this->belongsTo(OltPortCoverageSnapshot::class, 'olt_port_coverage_snapshot_id');
    }
}

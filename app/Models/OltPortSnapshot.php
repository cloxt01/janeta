<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OltPortSnapshot extends Model
{
    protected $connection = 'billing';

    protected $table = 'olt_port_snapshots';

    protected $fillable = [
        'olt_id',
        'frame',
        'slot',
        'port',
        'total_ont',
        'online',
        'offline',
        'los',
        'dying_gasp',
        'state',
        'scrape_run_uuid',
        'scanned_at',
    ];

    protected function casts(): array
    {
        return [
            'scanned_at' => 'datetime',
        ];
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerDowntimeHistory extends Model
{
    protected $fillable = [
        'olt_id', 'customer_id', 'serial_number', 'frame', 'slot', 'port', 'ont_id',
        'down_at', 'up_at', 'duration_seconds', 'down_cause', 'status',
    ];

    protected function casts(): array
    {
        return ['down_at' => 'datetime', 'up_at' => 'datetime'];
    }

    public function olt(): BelongsTo
    {
        return $this->belongsTo(Olt::class);
    }
}

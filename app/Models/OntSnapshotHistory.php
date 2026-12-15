<?php

namespace App\\Models;

use Illuminate\\Database\\Eloquent\\Model;
use Illuminate\\Database\\Eloquent\\Relations\\BelongsTo;

class OntSnapshotHistory extends Model
{
    protected $table = 'ont_snapshot_histories';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'snapshot_data' => 'array',
            'last_seen_at' => 'datetime',
            'removed_at' => 'datetime',
        ];
    }

    public function olt(): BelongsTo
    {
        return $this->belongsTo(Olt::class);
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OntSnapshotLog extends Model
{
    protected $table = 'ont_snapshots_log';
    protected $guarded = [];
    public $timestamps = false;

    protected function casts(): array
    {
        return ['captured_at' => 'datetime'];
    }
}

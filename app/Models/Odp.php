<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Odp extends Model
{
    protected $fillable = [
        'source_hash', 'branch', 'rk', 'out_port', 'cluster', 'kind', 'name', 'is_named',
        'splitter', 'latitude', 'longitude', 'folder_path', 'olt_name', 'pon_port', 'imported_at',
    ];

    protected function casts(): array
    {
        return [
            'is_named' => 'boolean',
            'latitude' => 'float',
            'longitude' => 'float',
            'imported_at' => 'datetime',
        ];
    }
}

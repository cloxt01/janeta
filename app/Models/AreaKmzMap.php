<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AreaKmzMap extends Model
{
    protected $fillable = [
        'area_id', 'sub_area_id', 'area_name', 'sub_area_name',
        'branch', 'kmz_hint', 'confidence', 'confirmed',
    ];

    protected function casts(): array
    {
        return ['confirmed' => 'boolean'];
    }
}

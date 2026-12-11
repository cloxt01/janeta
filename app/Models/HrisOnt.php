<?php

namespace App\\Models;

use Illuminate\\Database\\Eloquent\\Model;
use Illuminate\\Database\\Eloquent\\Relations\\BelongsTo;

class HrisOnt extends Model
{
    protected $table = 'hris_ont';

    protected $fillable = ['brand_id', 'type', 'dual_band'];

    protected function casts(): array
    {
        return ['dual_band' => 'boolean'];
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(HrisBrand::class, 'brand_id');
    }
}

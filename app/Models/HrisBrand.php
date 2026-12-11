<?php

namespace App\\Models;

use Illuminate\\Database\\Eloquent\\Model;
use Illuminate\\Database\\Eloquent\\Relations\\HasMany;

class HrisBrand extends Model
{
    protected $table = 'hris_brand';

    protected $fillable = ['name', 'code'];

    public function onts(): HasMany
    {
        return $this->hasMany(HrisOnt::class, 'brand_id');
    }
}

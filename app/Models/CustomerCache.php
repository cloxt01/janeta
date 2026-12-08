<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CustomerCache extends Model
{
    protected $table = 'customers_cache';

    protected $fillable = [
        'customer_id', 'kode_isp', 'branch_id', 'area_id', 'sub_area_id',
        'status_customer', 'address', 'jalan', 'blok', 'nomor', 'synced_at',
    ];

    protected function casts(): array
    {
        return ['synced_at' => 'datetime'];
    }
}

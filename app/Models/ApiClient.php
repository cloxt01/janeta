<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ApiClient extends Model
{
    protected $fillable = ['name', 'key_hash', 'allowed_ips', 'is_active', 'last_used_at'];
    protected $hidden = ['key_hash'];

    protected function casts(): array
    {
        return ['allowed_ips' => 'array', 'is_active' => 'boolean', 'last_used_at' => 'datetime'];
    }
}

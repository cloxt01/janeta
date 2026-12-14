<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OltServicePackage extends Model
{
    public $timestamps = false;

    protected $table = 'olt_service_packages';

    protected $guarded = [];

    public function olt()
    {
        return $this->belongsTo(Olt::class);
    }

    protected function casts(): array
    {
        return [
            'olt_id' => 'integer',
            'service_id' => 'integer',
            'ont_lineprofile_id' => 'integer',
            'ont_srvprofile_id' => 'integer',
            'gemport' => 'integer',
            'vlan_id' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}
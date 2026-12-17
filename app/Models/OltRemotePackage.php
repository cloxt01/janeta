<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OltRemotePackage extends Model
{
    protected $table = 'olt_remote_packages';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'olt_id' => 'integer',
            'vlan_id' => 'integer',
            'gemport' => 'integer',
            'priority' => 'integer',
            'is_active' => 'boolean',
            'ip_config_enabled' => 'boolean',
            'service_port_enabled' => 'boolean',
        ];
    }

    public function olt()
    {
        return $this->belongsTo(Olt::class);
    }
}

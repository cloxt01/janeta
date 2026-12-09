<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OltProvisionLog extends Model
{
    public $timestamps = false;
    protected $table = 'olt_provision_logs';
    protected $guarded = [];
}

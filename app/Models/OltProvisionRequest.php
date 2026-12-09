<?php

namespace App\\Models;

use Illuminate\\Database\\Eloquent\\Model;
use Illuminate\\Database\\Eloquent\\Relations\\BelongsTo;

class OltProvisionRequest extends Model
{
    protected $table = 'olt_provision_requests';

    protected $guarded = [];

    public function package(): BelongsTo
    {
        return $this->belongsTo(OltServicePackage::class, 'package_id');
    }

    public function autofind(): BelongsTo
    {
        return $this->belongsTo(OltOntAutofind::class, 'autofind_id');
    }

    public function olt(): BelongsTo
    {
        return $this->belongsTo(Olt::class);
    }
}

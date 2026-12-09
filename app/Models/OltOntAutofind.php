<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OltOntAutofind extends Model
{
    public $timestamps = false;
    protected $table = 'olt_ont_autofind';
    protected $guarded = [];
    protected function casts(): array
    {
        return ['first_seen_at' => 'datetime', 'last_seen_at' => 'datetime'];
    }
    public function olt() { return $this->belongsTo(Olt::class); }
}

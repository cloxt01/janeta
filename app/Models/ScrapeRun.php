<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ScrapeRun extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'meta' => 'array', 'saved' => 'boolean',
            'started_at' => 'datetime', 'finished_at' => 'datetime',
        ];
    }

    public function olt(): BelongsTo { return $this->belongsTo(Olt::class); }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AtlasMapFeature extends Model
{
    protected $fillable = ['name', 'type', 'code', 'description', 'geometry', 'properties', 'created_by'];

    protected $casts = [
        'geometry' => 'array',
        'properties' => 'array',
    ];

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ErrorReport extends Model
{
    protected $fillable = [
        'request_id', 'user_id', 'type', 'message', 'url', 'method',
        'http_status', 'user_agent', 'context',
    ];

    protected function casts(): array
    {
        return ['context' => 'array'];
    }
}

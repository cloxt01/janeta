<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OntSnapshot extends Model
{
    protected $table = 'ont_snapshots';

    public const SCRAPE_COLUMNS = [
        'serial_number', 'description', 'control_flag', 'run_state', 'distance_m',
        'ont_rx_power_dbm', 'ont_tx_power_dbm',
        'last_up_time', 'last_down_time', 'last_down_cause',
    ];

    protected $fillable = [
        'olt_id', 'frame', 'slot', 'port', 'ont_id', 'serial_number',
        'ont_vendor', 'ont_model', 'ont_dual_band', 'description',
        'customer_id', 'customer_name', 'control_flag', 'run_state', 'distance_m',
        'ont_rx_power_dbm', 'ont_tx_power_dbm',
        'last_up_time', 'last_down_time', 'last_down_cause', 'last_scraped_at',
    ];

    public function olt(): BelongsTo
    {
        return $this->belongsTo(Olt::class);
    }

    protected function casts(): array
    {
        return ['ont_dual_band' => 'boolean', 'last_scraped_at' => 'datetime'];
    }
}

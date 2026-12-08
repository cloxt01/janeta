<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OntSnapshot extends Model
{
    protected $connection = 'billing';

    protected $table = 'ont_snapshots';

    public const SCRAPE_COLUMNS = [
        'serial_number', 'serial_text', 'description', 'control_flag', 'run_state',
        'config_state', 'match_state', 'line_profile', 'service_profile', 'distance_m',
        'ip_address', 'wan_ip_address', 'cpu_percent', 'memory_percent', 'temperature_c',
        'ont_rx_power_dbm', 'ont_tx_power_dbm', 'olt_rx_power_dbm', 'bias_ma', 'voltage_v',
        'last_up_time', 'last_down_time', 'last_down_cause', 'online_duration', 'last_optical_at',
    ];

    protected $fillable = [
        'olt_id',
        'frame',
        'slot',
        'port',
        'ont_id',
        'serial_number',
        'serial_text',
        'ont_vendor',
        'ont_model',
        'ont_sw_version',
        'ont_dual_band',
        'description',
        'customer_id',
        'customer_name',
        'control_flag',
        'run_state',
        'config_state',
        'match_state',
        'line_profile',
        'service_profile',
        'distance_m',
        'ip_address',
        'wan_ip_address',
        'cpu_percent',
        'memory_percent',
        'temperature_c',
        'ont_rx_power_dbm',
        'ont_tx_power_dbm',
        'olt_rx_power_dbm',
        'bias_ma',
        'voltage_v',
        'last_up_time',
        'last_down_time',
        'last_down_cause',
        'online_duration',
        'last_optical_at',
        'last_scraped_at',
        'detail_scraped_at',
    ];

    public function olt(): BelongsTo
    {
        return $this->belongsTo(Olt::class);
    }

    protected function casts(): array
    {
        return [
            'ont_dual_band' => 'boolean',
            'last_optical_at' => 'datetime',
            'last_scraped_at' => 'datetime',
            'detail_scraped_at' => 'datetime',
        ];
    }
}

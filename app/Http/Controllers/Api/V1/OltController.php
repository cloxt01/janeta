<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\Concerns\RespondsWithEnvelope;
use App\Http\Controllers\Controller;
use App\Models\Olt;
use App\Models\OntSnapshot;

class OltController extends Controller
{
    use RespondsWithEnvelope;

    public function index()
    {
        $olts = Olt::query()->orderBy('name')->get();
        $counts = OntSnapshot::query()
            ->select('olt_id')
            ->selectRaw('COUNT(*) as ont_count')
            ->groupBy('olt_id')
            ->pluck('ont_count', 'olt_id');

        return $this->ok($olts->map(
            fn (Olt $olt): array => $this->present($olt, (int) ($counts[$olt->id] ?? 0))
        ));
    }

    public function show(Olt $olt)
    {
        $count = OntSnapshot::query()->where('olt_id', $olt->id)->count();

        return $this->ok($this->present($olt, $count));
    }

    private function present(Olt $olt, int $ontCount): array
    {
        return [
            'id' => $olt->id,
            'name' => $olt->name,
            'host' => $olt->host,
            'connection_type' => $olt->connection_type,
            'ssh_enabled' => $olt->ssh_enabled,
            'snmp_enabled' => $olt->snmp_enabled,
            'is_active' => $olt->is_active,
            'onts_count' => $ontCount,
        ];
    }
}

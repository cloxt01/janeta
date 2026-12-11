<?php

namespace Tests\Unit;

use App\Models\OltPortSnapshot;
use App\Services\PortMonitorSnapshotBuilder;
use Tests\TestCase;

class PortMonitorSnapshotBuilderTest extends TestCase
{
    public function test_it_builds_port_monitor_data_from_port_snapshot_rows(): void
    {
        $snapshots = collect([
            new OltPortSnapshot([
                'frame' => 0, 'slot' => 1, 'port' => 0,
                'total_ont' => 3, 'online' => 1, 'offline' => 0, 'los' => 1, 'dying_gasp' => 1, 'state' => 'los',
            ]),
            new OltPortSnapshot([
                'frame' => 0, 'slot' => 1, 'port' => 1,
                'total_ont' => 0, 'online' => 0, 'offline' => 0, 'los' => 0, 'dying_gasp' => 0, 'state' => 'inactive',
            ]),
            new OltPortSnapshot([
                'frame' => 0, 'slot' => 2, 'port' => 0,
                'total_ont' => 1, 'online' => 0, 'offline' => 1, 'los' => 0, 'dying_gasp' => 0, 'state' => 'offline',
            ]),
        ]);

        $scan = (new PortMonitorSnapshotBuilder)->build(
            'OLT-TEST',
            0,
            $snapshots
        );

        $this->assertSame(2, $scan['summary']['slots']);
        $this->assertSame(3, $scan['summary']['ports']);
        $this->assertSame(4, $scan['summary']['totalOnt']);
        $this->assertSame(1, $scan['summary']['online']);
        $this->assertSame(1, $scan['summary']['offline']);
        $this->assertSame(1, $scan['summary']['los']);
        $this->assertSame(1, $scan['summary']['dyingGasp']);
        $this->assertSame('online', $scan['slots'][0]['ports'][0]['state']);
        $this->assertSame('inactive', $scan['slots'][0]['ports'][1]['state']);
    }
    public function test_port_is_online_when_at_least_one_ont_is_online(): void
    {
        $snapshot = new OltPortSnapshot([
            'frame' => 0, 'slot' => 1, 'port' => 2,
            'total_ont' => 12, 'online' => 1, 'offline' => 11,
            'los' => 8, 'dying_gasp' => 3, 'state' => 'los',
        ]);

        $scan = (new PortMonitorSnapshotBuilder)->build('OLT-TEST', 0, [$snapshot]);

        $this->assertSame('online', $scan['slots'][0]['ports'][0]['state']);
    }

}

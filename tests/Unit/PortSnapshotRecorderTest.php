<?php

namespace Tests\Unit;

use App\Services\PortSnapshotRecorder;
use Tests\TestCase;

class PortSnapshotRecorderTest extends TestCase
{
    public function test_it_prepares_rows_for_populated_and_empty_scanned_ports(): void
    {
        $rows = (new PortSnapshotRecorder)->buildRows(
            12,
            'run-uuid',
            [[0, 1, 0], [0, 1, 1], [1, 2, 0]],
            [
                ['frame' => 0, 'slot' => 1, 'port' => 0, 'run_state' => 'online'],
                ['frame' => 0, 'slot' => 1, 'port' => 0, 'run_state' => 'offline', 'last_down_cause' => 'LOSi/LOBi'],
                ['frame' => 0, 'slot' => 1, 'port' => 1, 'run_state' => 'offline', 'last_down_cause' => 'dying gasp'],
            ],
            now()
        );

        $this->assertCount(3, $rows);
        $this->assertSame([12, 0, 1, 0], [
            $rows[0]['olt_id'], $rows[0]['frame'], $rows[0]['slot'], $rows[0]['port'],
        ]);
        $this->assertSame(2, $rows[0]['total_ont']);
        $this->assertSame(1, $rows[0]['online']);
        $this->assertSame(1, $rows[0]['los']);
        $this->assertSame(1, $rows[0]['offline']);
        $this->assertSame('offline', $rows[0]['state']);
        $this->assertSame(1, $rows[1]['total_ont']);
        $this->assertSame(1, $rows[1]['dying_gasp']);
        $this->assertSame(1, $rows[1]['offline']);
        $this->assertSame('offline', $rows[1]['state']);
        $this->assertSame(0, $rows[2]['total_ont']);
        $this->assertSame('inactive', $rows[2]['state']);
    }
}

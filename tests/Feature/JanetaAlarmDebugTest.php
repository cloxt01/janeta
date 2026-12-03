<?php

namespace Tests\Feature;

use Tests\TestCase;

class JanetaAlarmDebugTest extends TestCase
{
    public function test_debug_option_enables_olt_debug_logging(): void
    {
        config([
            'janeta.alarm_chat_id' => null,
            'janeta.debug_enabled' => false,
        ]);

        $this->artisan('janeta:alarms --debug')
            ->expectsOutputToContain('Mode debug aktif. Log detail OLT:')
            ->expectsOutput('JANETA_ALARM_CHAT_ID belum dikonfigurasi.')
            ->assertExitCode(1);

        $this->assertTrue(config('janeta.debug_enabled'));
    }
}

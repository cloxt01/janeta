<?php

namespace Tests\Feature;

use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class JanetaAlarmTestCommandTest extends TestCase
{
    public function test_it_sends_a_test_alarm_to_the_configured_chat(): void
    {
        config([
            'janeta.alarm_chat_id' => '-1001234567890',
            'janeta.telegram.token' => 'test-token',
        ]);
        Http::fake([
            '*' => Http::response([
                'ok' => true,
                'result' => ['message_id' => 1],
            ]),
        ]);

        $this->artisan('janeta:alarms:test')
            ->expectsOutput('Test alarm berhasil dikirim ke Telegram.')
            ->assertExitCode(0);

        Http::assertSent(fn (HttpRequest $request) => (
            $request['chat_id'] === '-1001234567890'
            && str_contains($request['text'], 'TEST ALARM JANETA')
            && $request['parse_mode'] === 'Markdown'
        ));
    }

    public function test_dry_run_does_not_send_a_telegram_message(): void
    {
        config(['janeta.alarm_chat_id' => '-1001234567890']);
        Http::fake();

        $this->artisan('janeta:alarms:test --dry-run')
            ->expectsOutput('Dry run: pesan tidak dikirim.')
            ->assertExitCode(0);

        Http::assertNothingSent();
    }

    public function test_it_fails_when_the_alarm_chat_is_not_configured(): void
    {
        config(['janeta.alarm_chat_id' => null]);
        Http::fake();

        $this->artisan('janeta:alarms:test')
            ->expectsOutput('JANETA_ALARM_CHAT_ID belum dikonfigurasi.')
            ->assertExitCode(1);

        Http::assertNothingSent();
    }
}

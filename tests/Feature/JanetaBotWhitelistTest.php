<?php

namespace Tests\Feature;

use App\Models\WhitelistEntry;
use App\Services\JanetaBotService;
use App\Services\OltService;
use App\Services\TelegramClient;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class JanetaBotWhitelistTest extends TestCase
{
    private bool $schemaCreated = false;

    protected function setUp(): void
    {
        parent::setUp();

        if (! in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
            $this->markTestSkipped('PDO SQLite driver is not installed.');
        }

        $sqlite = config('database.connections.sqlite');
        $sqlite['database'] = ':memory:';
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite' => $sqlite,
        ]);
        DB::purge('sqlite');

        Schema::connection('sqlite')->create('whitelist_entries', function (Blueprint $table): void {
            $table->id();
            $table->string('chat_id', 64)->unique();
            $table->string('name')->nullable();
            $table->string('role')->default('user');
            $table->timestamps();
        });

        $this->schemaCreated = true;
    }

    protected function tearDown(): void
    {
        if ($this->schemaCreated) {
            Schema::connection('sqlite')->dropIfExists('whitelist_entries');
            DB::purge('sqlite');
        }

        parent::tearDown();
    }

    public function test_a_whitelisted_group_does_not_authorize_an_unlisted_user(): void
    {
        WhitelistEntry::query()->create([
            'chat_id' => '-1001234567890',
            'name' => 'NOC group',
            'role' => 'user',
        ]);

        $telegram = \Mockery::mock(TelegramClient::class);
        $telegram->shouldReceive('sendMessage')
            ->once()
            ->withArgs(fn ($chatId, $text, $buttons = null): bool => (string) $chatId === '-1001234567890'
                && str_contains($text, 'Akses Ditolak')
                && str_contains($text, '123456789')
                && $buttons === null);

        $this->bot($telegram)->handle([
            'message' => [
                'chat' => ['id' => -1001234567890],
                'from' => ['id' => 123456789, 'first_name' => 'Not Listed'],
                'text' => '/start',
            ],
        ]);
    }

    public function test_a_whitelisted_user_can_use_the_bot_from_a_group(): void
    {
        WhitelistEntry::query()->create([
            'chat_id' => '123456789',
            'name' => 'Allowed user',
            'role' => 'user',
        ]);

        $telegram = \Mockery::mock(TelegramClient::class);
        $telegram->shouldReceive('sendMessage')
            ->once()
            ->withArgs(fn ($chatId, $text, $buttons = null): bool => (string) $chatId === '-1009876543210'
                && str_contains($text, 'JANETA - JangkauNet NetOps Assistant')
                && $buttons === null);

        $this->bot($telegram)->handle([
            'message' => [
                'chat' => ['id' => -1009876543210],
                'from' => ['id' => 123456789, 'first_name' => 'Allowed'],
                'text' => '/start',
            ],
        ]);
    }

    public function test_admin_cannot_revoke_its_own_access_from_a_group_chat(): void
    {
        $admin = WhitelistEntry::query()->create([
            'chat_id' => '123456789',
            'name' => 'Allowed admin',
            'role' => 'admin',
        ]);

        $telegram = \Mockery::mock(TelegramClient::class);
        $telegram->shouldReceive('sendMessage')
            ->once()
            ->withArgs(fn ($chatId, $text, $buttons = null): bool => (string) $chatId === '-1009876543210'
                && str_contains($text, 'tidak bisa menghapus status admin Anda sendiri')
                && $buttons === null);

        $this->bot($telegram)->handle([
            'message' => [
                'chat' => ['id' => -1009876543210],
                'from' => ['id' => 123456789, 'first_name' => 'Allowed'],
                'text' => '/delete_admin 123456789',
            ],
        ]);

        $this->assertSame('admin', $admin->fresh()->role);
    }

    private function bot(TelegramClient $telegram): JanetaBotService
    {
        return new JanetaBotService($telegram, \Mockery::mock(OltService::class));
    }
}

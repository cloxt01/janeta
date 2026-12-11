<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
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

        Schema::connection('sqlite')->create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->timestamps();
        });
        Schema::connection('sqlite')->create('roles', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->unique();
            $table->string('display_name');
            $table->text('description')->nullable();
            $table->timestamps();
        });
        Schema::connection('sqlite')->create('permissions', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->unique();
            $table->string('display_name');
            $table->string('module');
            $table->text('description')->nullable();
            $table->timestamps();
        });
        Schema::connection('sqlite')->create('role_user', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('role_id');
            $table->foreignId('user_id');
            $table->unique(['role_id', 'user_id']);
        });
        Schema::connection('sqlite')->create('permission_role', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('permission_id');
            $table->foreignId('role_id');
            $table->unique(['permission_id', 'role_id']);
        });
        Schema::connection('sqlite')->create('user_permissions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id');
            $table->foreignId('permission_id');
            $table->string('effect')->default('grant');
            $table->timestamps();
            $table->unique(['user_id', 'permission_id']);
        });
        Schema::connection('sqlite')->create('whitelist_entries', function (Blueprint $table): void {
            $table->id();
            $table->string('chat_id', 64)->unique();
            $table->string('name')->nullable();
            $table->foreignId('user_id')->nullable()->index();
            $table->timestamps();
        });

        $this->schemaCreated = true;
    }

    protected function tearDown(): void
    {
        if ($this->schemaCreated) {
            foreach ([
                'whitelist_entries',
                'user_permissions',
                'permission_role',
                'role_user',
                'permissions',
                'roles',
                'users',
            ] as $table) {
                Schema::connection('sqlite')->dropIfExists($table);
            }
            DB::purge('sqlite');
        }

        parent::tearDown();
    }

    public function test_a_whitelisted_group_does_not_authorize_an_unlinked_user(): void
    {
        WhitelistEntry::query()->create(['chat_id' => '-1001234567890']);

        $telegram = \Mockery::mock(TelegramClient::class);
        $telegram->shouldReceive('sendMessage')
            ->once()
            ->withArgs(fn ($chatId, $text, $buttons = null): bool => (string) $chatId === '-1001234567890'
                && str_contains($text, 'belum ditautkan')
                && str_contains($text, '123456789')
                && $buttons === null);

        $this->bot($telegram)->handle([
            'message' => [
                'chat' => ['id' => -1001234567890],
                'from' => ['id' => 123456789, 'first_name' => 'Not Linked'],
                'text' => '/start',
            ],
        ]);
    }

    public function test_an_existing_whitelist_entry_without_a_portal_link_is_denied(): void
    {
        WhitelistEntry::query()->create(['chat_id' => '123456789']);

        $telegram = \Mockery::mock(TelegramClient::class);
        $telegram->shouldReceive('sendMessage')
            ->once()
            ->withArgs(fn ($chatId, $text, $buttons = null): bool => (string) $chatId === '123456789'
                && str_contains($text, 'belum ditautkan')
                && $buttons === null);

        $this->bot($telegram)->handle([
            'message' => [
                'chat' => ['id' => 123456789],
                'from' => ['id' => 123456789, 'first_name' => 'Legacy Entry'],
                'text' => '/start',
            ],
        ]);
    }

    public function test_a_linked_portal_user_can_use_the_bot_from_a_group_chat(): void
    {
        $user = $this->createPortalUser();
        WhitelistEntry::query()->create(['chat_id' => '123456789', 'user_id' => $user->id]);

        $telegram = \Mockery::mock(TelegramClient::class);
        $telegram->shouldReceive('sendMessage')
            ->once()
            ->withArgs(fn ($chatId, $text, $buttons = null): bool => (string) $chatId === '-1009876543210'
                && str_contains($text, 'JANETA - JangkauNet NetOps Assistant')
                && str_contains($text, 'Tidak ada perintah operasional')
                && $buttons === null);

        $this->bot($telegram)->handle([
            'message' => [
                'chat' => ['id' => -1009876543210],
                'from' => ['id' => 123456789, 'first_name' => 'Allowed'],
                'text' => '/start',
            ],
        ]);
    }

    public function test_bot_command_is_denied_when_the_linked_account_lacks_its_portal_permission(): void
    {
        $user = $this->createPortalUser();
        WhitelistEntry::query()->create(['chat_id' => '123456789', 'user_id' => $user->id]);

        $telegram = \Mockery::mock(TelegramClient::class);
        $telegram->shouldReceive('sendMessage')
            ->once()
            ->withArgs(fn ($chatId, $text, $buttons = null): bool => (string) $chatId === '123456789'
                && str_contains($text, 'permission: olt.port.scan')
                && $buttons === null);

        $this->bot($telegram)->handle([
            'message' => [
                'chat' => ['id' => 123456789],
                'from' => ['id' => 123456789, 'first_name' => 'No OLT access'],
                'text' => '/findport DUTA 0/2/1',
            ],
        ]);
    }

    public function test_callback_actions_are_denied_when_the_portal_permission_is_missing(): void
    {
        $user = $this->createPortalUser();
        WhitelistEntry::query()->create(['chat_id' => '123456789', 'user_id' => $user->id]);

        $telegram = \Mockery::mock(TelegramClient::class);
        $telegram->shouldReceive('answerCallback')
            ->once()
            ->with('callback-1', 'Permission portal tidak mencukupi', true);

        $this->bot($telegram)->handle([
            'callback_query' => [
                'id' => 'callback-1',
                'from' => ['id' => 123456789, 'first_name' => 'No restart access'],
                'message' => [
                    'chat' => ['id' => 123456789],
                    'message_id' => 1,
                ],
                'data' => 'reboot_DUTA_0_2_1_3',
            ],
        ]);
    }

    public function test_help_uses_permissions_inherited_from_the_portal_role(): void
    {
        $user = $this->createPortalUser();
        $role = Role::query()->create(['name' => 'noc', 'display_name' => 'NOC']);
        $permission = Permission::query()->create([
            'name' => 'olt.port.scan',
            'display_name' => 'Menjalankan pemindaian port OLT',
            'module' => 'OLT',
        ]);
        $user->roles()->attach($role);
        $role->permissions()->attach($permission);
        WhitelistEntry::query()->create(['chat_id' => '123456789', 'user_id' => $user->id]);

        $telegram = \Mockery::mock(TelegramClient::class);
        $telegram->shouldReceive('sendMessage')
            ->once()
            ->withArgs(fn ($chatId, $text, $buttons = null): bool => (string) $chatId === '123456789'
                && str_contains($text, '/findport')
                && ! str_contains($text, '/check [ID_Customer]')
                && $buttons === null);

        $this->bot($telegram)->handle([
            'message' => [
                'chat' => ['id' => 123456789],
                'from' => ['id' => 123456789, 'first_name' => 'NOC'],
                'text' => '/help',
            ],
        ]);
    }

    private function createPortalUser(): User
    {
        return User::query()->create([
            'name' => 'Portal User',
            'email' => uniqid('telegram-', true).'@example.test',
            'password' => 'password',
        ]);
    }

    private function bot(TelegramClient $telegram): JanetaBotService
    {
        return new JanetaBotService($telegram, \Mockery::mock(OltService::class));
    }
}

<?php

namespace App\Services;

use App\Jobs\ProcessOltServices;
use App\Models\OltServiceRequest;
use App\Models\User;
use App\Models\WhitelistEntry;
use App\Support\TelegramBotPermissions;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class JanetaBotService
{
    private array $actor = [];

    public function __construct(private TelegramClient $telegram, private OltService $olt) {}

    public function handle(array $update): void
    {
        if (isset($update['callback_query'])) {
            $this->callback($update['callback_query']);
            return;
        }
        $message = $update['message'] ?? null;
        if (!$message || !isset($message['chat']['id'])) return;

        $chatId = (string) $message['chat']['id'];
        $userId = (string) ($message['from']['id'] ?? '');
        $text = trim($message['text'] ?? '');
        $entry = $userId === ''
            ? null
            : WhitelistEntry::with('user')->where('chat_id', $userId)->first();

        if (!$entry || ! $entry->user) {
            if (str_starts_with($text, '/')) {
                $this->send($chatId, "🚫 Akses ditolak. ID Telegram Anda belum ditautkan ke akun portal JANETA.\nID User Telegram: {$userId}\nHubungi administrator portal.");
            }
            return;
        }

        if (!str_starts_with($text, '/')) return;

        [$command, $args] = array_pad(preg_split('/\s+/', $text, 2), 2, '');
        $command = strtolower(explode('@', $command)[0]);
        $portalUser = $entry->user;
        $permissions = TelegramBotPermissions::forCommand($command);

        if (! TelegramBotPermissions::allows($portalUser, $permissions)) {
            $this->send(
                $chatId,
                '🚫 Akses ditolak. Akun portal Anda tidak memiliki permission: '
                    . implode(', ', $permissions)
            );
            return;
        }

        $this->actor = [
            'portal_user_id' => $portalUser->id,
            'tg_user_id' => $userId,
            'tg_name' => trim(($message['from']['first_name'] ?? '') . ' ' . ($message['from']['last_name'] ?? ''))
                ?: ($message['from']['username'] ?? 'Telegram User'),
        ];

        try {
            match ($command) {
                '/start', '/help' => $this->send(
                    $chatId,
                    $this->help($message['from']['first_name'] ?? 'Rekan', $portalUser)
                ),
                '/add', '/delete' => $this->send($chatId, 'Kelola whitelist melalui portal JANETA.'),
                '/add_admin', '/delete_admin' => $this->send(
                    $chatId,
                    'Role dan permission akun diatur melalui portal JANETA.'
                ),
                '/list' => $this->listUsers($chatId),
                '/list_admin' => $this->listAdmins($chatId),
                '/check' => $this->dispatchAsync($chatId, 'ont.version', ['id' => trim($args)], 'Memeriksa detail ONT...'),
                '/checksn' => $this->dispatchAsync($chatId, 'ont.serial', ['sn' => strtoupper(trim($args))], 'Memeriksa ONT via Serial Number...'),
                '/findport' => $this->handleFindPortAsync($chatId, $args),
                '/findportont' => $this->handleFindPortOntAsync($chatId, $args),
                '/deactive' => $this->dispatchAsync($chatId, 'ont.version', $this->parseOntArgs($args), 'Mencari ONT, gunakan tombol Nonaktifkan...'),
                '/active'   => $this->dispatchAsync($chatId, 'ont.version', $this->parseOntArgs($args), 'Mencari ONT, gunakan tombol Aktifkan...'),
                default => null,
            };
        } catch (\Throwable $e) {
            Log::error('JANETA command failed', ['command' => $command, 'error' => $e->getMessage()]);
            $this->send($chatId, '❌ Terjadi gangguan internal saat memproses perintah.');
        }
    }

    private function hasRequiredParams(string $operation, array $payload): bool
    {
        $required = match ($operation) {
            'ont.version' => ['id'],
            'ont.serial' => ['sn'],
            'ont.port_scan' => ['olt', 'frame', 'slot', 'port'],
            'ont.find' => ['frame', 'slot', 'port', 'ont_id'],
            'ont.restart',
            'ont.activate',
            'ont.deactivate',
            'ont.wlan' => ['olt', 'frame', 'slot', 'port', 'ont_id'],
            default => [],
        };

        foreach ($required as $key) {
            if (
                !array_key_exists($key, $payload) ||
                trim((string) $payload[$key]) === ''
            ) {
                return false;
            }
        }

        return true;
    }



    private function dispatchAsync(
        string $chatId,
        string $operation,
        array $payload,
        string $loadingText
    ): void {
        if (!$this->hasRequiredParams($operation, $payload)) {
            $this->send($chatId, '⚠️ Parameter perintah tidak lengkap.');
            return;
        }

        $payload['chat_id'] = $chatId;
        $payload += $this->actor;

        $request = OltServiceRequest::create([
            'uuid' => (string) Str::uuid(),
            'user_id' => $this->actor['portal_user_id'],
            'operation' => $operation,
            'payload' => $payload,
            'status' => 'pending',
        ]);

        // Masuk antrean secepat mungkin.
        ProcessOltServices::dispatch($request->id)->onQueue('olt');

        try {
            event(new \App\Events\OltActivityUpdated(
                \App\Support\OltActivityPresenter::make($request, 'pending', 'Menunggu antrean.')
            ));
        } catch (\Throwable $e) {
            Log::warning('JANETA broadcast pending gagal', ['error' => $e->getMessage()]);
        }

        $this->send($chatId, "⏳ {$loadingText}");
    }


    private function parseOntArgs(string $args): array
    {
        $id = trim($args);
        // Jika argumen berupa ID customer, lakukan lookup cepat untuk dapatkan F/S/P/ONT-ID jika diperlukan worker
        return ['id' => $id];
    }


    private function handleFindPortAsync(string $chatId, string $args): void
    {
        $parts = preg_split('/\s+/', trim($args), 2);

        if (count($parts) !== 2) {
            $this->send(
                $chatId,
                '⚠️ Format salah. Contoh penggunaan: `/findport DUTA 0/2/1`'
            );
            return;
        }

        [$olt, $fsp] = $parts;

        if (!preg_match('/^(\d+)\/(\d+)\/(\d+)$/', $fsp, $matches)) {
            $this->send(
                $chatId,
                '⚠️ Format port tidak valid. Contoh: `/findport DUTA 0/2/1`'
            );
            return;
        }

        [$f, $s, $p] = [$matches[1], $matches[2], $matches[3]];

        $this->dispatchAsync(
            $chatId,
            'ont.port_scan',
            [
                'olt' => strtoupper($olt),
                'frame' => $f,
                'slot' => $s,
                'port' => $p,
            ],
            "Memindai port OLT {$olt} {$fsp}..."
        );
    }



    private function handleFindPortOntAsync(string $chatId, string $args): void
    {
        $parts = preg_split('/\s+/', trim($args), 2);

        if (count($parts) !== 2) {
            $this->send(
                $chatId,
                '⚠️ Format salah. Contoh: `/findportont 0/5/13 5`'
            );
            return;
        }

        [$fsp, $id] = $parts;

        if (
            !preg_match('/^(\d+)\/(\d+)\/(\d+)$/', $fsp, $matches) ||
            !ctype_digit($id)
        ) {
            $this->send(
                $chatId,
                '⚠️ Format tidak valid. Contoh: `/findportont 0/5/13 5`'
            );
            return;
        }

        [$f, $s, $p] = [
            $matches[1],
            $matches[2],
            $matches[3],
        ];

        $this->dispatchAsync(
            $chatId,
            'ont.find',
            [
                'frame' => $f,
                'slot' => $s,
                'port' => $p,
                'ont_id' => $id,
            ],
            "Mencari ONT ID {$id} di port {$fsp}..."
        );
    }


    private function send(string $chatId, string $text, ?array $buttons = null): void
    {
        $this->telegram->sendMessage($chatId, $text, $buttons);
    }

    private function listUsers(string $chatId): void
    {
        $users = WhitelistEntry::with('user')
            ->whereHas('user')
            ->get();
        $text = "📋 DAFTAR AKUN PORTAL TERTAUT\n\n";
        $this->send(
            $chatId,
            $users->isEmpty()
                ? $text . 'Belum ada user yang terdaftar.'
                : $text . $users->map(fn ($u) => "• {$u->user->name} — Telegram ID: {$u->chat_id}\n")->implode('')
        );
    }

    private function listAdmins(string $chatId): void
    {
        $text = "DAFTAR ADMINISTRATOR PORTAL TERTAUT\n\n";
        $admins = WhitelistEntry::with('user')
            ->whereHas('user.roles', fn ($query) => $query->whereIn('roles.name', ['admin', 'super-admin']))
            ->get()
            ->values();

        $this->send(
            $chatId,
            $admins->isEmpty()
                ? $text . 'Belum ada administrator yang ditautkan.'
                : $text . $admins->map(fn ($entry, $index) => ($index + 1) . ". {$entry->user->name} — Telegram ID: {$entry->chat_id}\n")->implode('')
        );
    }

    private function help(string $name, User $user): string
    {
        $commands = [
            '/check [ID_Customer] : Cek detail ONT.' => '/check',
            '/checksn [Serial_Number] : Cek ONT berdasarkan serial number.' => '/checksn',
            '/findport [NAMA_OLT] [Frame]/[Slot]/[Port] : Statistik port OLT.' => '/findport',
            '/findportont [Frame]/[Slot]/[Port] [ONT_ID] : Cek ONT spesifik.' => '/findportont',
            '/deactive [ID_Customer] : Nonaktifkan ONT.' => '/deactive',
            '/active [ID_Customer] : Aktifkan kembali ONT.' => '/active',
            '/list : Lihat akun portal yang tertaut.' => '/list',
            '/list_admin : Lihat administrator portal yang tertaut.' => '/list_admin',
        ];
        $available = [];
        foreach ($commands as $description => $command) {
            if (TelegramBotPermissions::allows($user, TelegramBotPermissions::forCommand($command))) {
                $available[] = $description;
            }
        }

        $help = "🚀 JANETA - JangkauNet NetOps Assistant\nHalo {$name}, berikut perintah yang dapat Anda gunakan:\n\n";
        if ($available !== []) {
            $help .= implode("\n", $available) . "\n\n";
        } else {
            $help .= "Tidak ada perintah operasional yang diizinkan untuk akun Anda.\n\n";
        }

        if (TelegramBotPermissions::allows($user, ['telegram.whitelist.manage'])) {
            $help .= "Whitelist dikelola melalui portal JANETA. Role dan permission mengikuti akun portal tertaut.";
        }

        return $help;
    }

    private function callback(array $callback): void
    {
        $data = $callback['data'] ?? '';
        $chatId = (string) ($callback['message']['chat']['id'] ?? '');
        $fromId = (string) ($callback['from']['id'] ?? '');
        $fromName = $callback['from']['first_name'] ?? null;
        $messageId = $callback['message']['message_id'] ?? null;

        $entry = $fromId === ''
            ? null
            : WhitelistEntry::with('user')->where('chat_id', $fromId)->first();
        if (! $entry || ! $entry->user) {
            $this->telegram->answerCallback($callback['id'] ?? '', 'Akun portal belum ditautkan', true);
            return;
        }

        $requiredPermissions = match (true) {
            str_starts_with($data, 'reboot_') => ['ont.restart'],
            str_starts_with($data, 'wlan_') => ['ont.control'],
            str_starts_with($data, 'deact_'), str_starts_with($data, 'deactok_') => ['ont.deactivate'],
            str_starts_with($data, 'act_') => ['ont.activate'],
            str_starts_with($data, 'cancel_') => [],
            default => null,
        };
        if ($requiredPermissions === null) {
            $this->telegram->answerCallback($callback['id'] ?? '', 'Perintah tidak dikenali', true);
            return;
        }
        if (! TelegramBotPermissions::allows($entry->user, $requiredPermissions)) {
            $this->telegram->answerCallback($callback['id'] ?? '', 'Permission portal tidak mencukupi', true);
            return;
        }

        $this->actor = [
            'portal_user_id' => $entry->user->id,
            'tg_user_id' => $fromId,
            'tg_name' => $fromName ?? 'Telegram User',
        ];

        $parts = explode('_', $data);
        [, $olt, $f, $s, $p, $id] = array_pad($parts, 6, '');
        $this->telegram->answerCallback($callback['id'], '⏳ Memproses di background...');
        $coord = "{$f}/{$s}/{$p}:{$id}";

        $ontPayload = [
            'olt' => $olt,
            'frame' => $f,
            'slot' => $s,
            'port' => $p,
            'ont_id' => $id,
        ];

        if (str_starts_with($data, 'reboot_')) {
            $this->dispatchAsync($chatId, 'ont.restart', $ontPayload, "Mengirim perintah restart ONT {$coord}...");

        } elseif (str_starts_with($data, 'wlan_')) {
            $this->dispatchAsync($chatId, 'ont.wlan', $ontPayload, "Memeriksa WLAN ONT {$coord}...");

        } elseif (str_starts_with($data, 'cancel_')) {
            if ($messageId) {
                $this->telegram->deleteMessage($chatId, (int) $messageId);
            }

        } elseif (str_starts_with($data, 'deact_')) {
            $this->send(
                $chatId,
                "⚠️ *KONFIRMASI DEAKTIVASI ONT*\n\n"
                . "• OLT: `{$olt}`\n"
                . "• Koordinat: `{$coord}`\n\n"
                . "Pelanggan akan kehilangan layanan internet.\n\n"
                . "Apakah Anda yakin ingin melanjutkan?",
                [[
                    ['text' => '✅ Ya, nonaktifkan', 'callback_data' => "deactok_{$olt}_{$f}_{$s}_{$p}_{$id}"],
                    ['text' => '❌ Batal', 'callback_data' => 'cancel_x_x_x_x_x'],
                ]]
            );

        } elseif (str_starts_with($data, 'deactok_') || str_starts_with($data, 'act_')) {
            $activate = str_starts_with($data, 'act_');

            // Audit log kini dicatat di ProcessOltServices::audit()
            $this->dispatchAsync(
                $chatId,
                $activate ? 'ont.activate' : 'ont.deactivate',
                $ontPayload,
                ($activate ? 'Mengaktifkan' : 'Menonaktifkan') . " ONT {$coord}..."
            );

            // Hapus tombol agar tidak diklik dua kali.
            if ($messageId) {
                try {
                    $this->telegram->editReplyMarkup($chatId, (int) $messageId, ['inline_keyboard' => []]);
                } catch (\Throwable $e) {
                    Log::warning('JANETA editReplyMarkup gagal', ['error' => $e->getMessage()]);
                }
            }
        }
    }
}

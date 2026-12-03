<?php

namespace App\Console\Commands;

use App\Services\TelegramClient;
use Illuminate\Console\Command;

class JanetaAlarmTestCommand extends Command
{
    protected $signature = 'janeta:alarms:test {--dry-run : Tampilkan pesan tanpa mengirim ke Telegram}';

    protected $description = 'Kirim notifikasi uji alarm JANETA ke Telegram';

    public function handle(TelegramClient $telegram): int
    {
        $chatId = config('janeta.alarm_chat_id');

        if (! $chatId) {
            $this->error('JANETA_ALARM_CHAT_ID belum dikonfigurasi.');

            return self::FAILURE;
        }

        $message = implode("\n", [
            '🧪 *TEST ALARM JANETA*',
            '',
            '• Status: Simulasi',
            '• Pesan ini dikirim manual melalui `janeta:alarms:test`.',
            '• Tidak ada gangguan aktual yang terdeteksi.',
        ]);

        if ($this->option('dry-run')) {
            $this->info('Dry run: pesan tidak dikirim.');
            $this->line($message);

            return self::SUCCESS;
        }

        $telegram->sendMessage($chatId, $message);

        $this->info('Test alarm berhasil dikirim ke Telegram.');

        return self::SUCCESS;
    }
}

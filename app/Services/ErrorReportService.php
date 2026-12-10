<?php

namespace App\Services;

use App\Models\WhitelistEntry;
use Illuminate\Support\Facades\Log;
use Throwable;

class ErrorReportService
{
    public function notifyAdministrators(array $report): void
    {
        if (! config('janeta.error_reporting.enabled', true)) return;
        $chatIds = WhitelistEntry::query()
            ->whereHas('user', fn ($query) => $query->whereHas('roles', fn ($roles) => $roles->whereIn('name', ['admin', 'super-admin'])))
            ->pluck('chat_id')
            ->filter()
            ->unique()
            ->values();

        if ($chatIds->isEmpty()) {
            Log::warning('Error report tidak dikirim: belum ada Telegram admin yang terhubung melalui whitelist.', [
                'request_id' => $report['request_id'] ?? null,
            ]);
            return;
        }

        $text = $this->telegramMessage($report);
        $telegram = app(TelegramClient::class);

        foreach ($chatIds as $chatId) {
            try {
                $telegram->sendMessage($chatId, $text, null, 'HTML');
            } catch (Throwable $exception) {
                Log::warning('Notifikasi error JANETA ke administrator gagal dikirim.', [
                    'request_id' => $report['request_id'] ?? null,
                    'error' => $exception->getMessage(),
                ]);
            }
        }
    }

    private function telegramMessage(array $report): string
    {
        $escape = fn ($value) => htmlspecialchars((string) ($value ?: '-'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $lines = [
            '🚨 <b>JANETA ERROR REPORT</b>',
            '<b>Request ID:</b> <code>'.$escape($report['request_id'] ?? null).'</code>',
            '<b>Jenis:</b> '.$escape($report['type'] ?? 'server_error'),
            '<b>HTTP:</b> '.$escape($report['http_status'] ?? '-'),
            '<b>Pesan:</b> '.$escape(mb_substr((string) ($report['message'] ?? 'Unknown error'), 0, 900)),
            '<b>Halaman:</b> '.$escape(mb_substr((string) ($report['url'] ?? '-'), 0, 350)),
            '<b>Metode:</b> '.$escape($report['method'] ?? '-'),
            '<b>Pengguna:</b> '.$escape($report['user_name'] ?? 'Guest'),
            '<b>Waktu:</b> '.$escape($report['occurred_at'] ?? now()->toDateTimeString()),
        ];

        if (!empty($report['context']['stack'])) {
            $lines[] = '<b>Detail:</b> <pre>'.$escape(mb_substr((string) $report['context']['stack'], 0, 700)).'</pre>';
        }

        return implode("\n", $lines);
    }
}

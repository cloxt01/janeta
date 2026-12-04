<?php

namespace App\Services;

use App\Models\Olt;
use Illuminate\Support\Facades\Log;

class IncidentRecoveryNotifier
{
    public function __construct(private TelegramClient $telegram) {}

    public function sendResolved(array $incidents): int
    {
        if ($incidents === []) {
            return 0;
        }

        $chatId = config('janeta.alarm_chat_id');
        if (! $chatId) {
            Log::channel('alarms')->error('Incident resolved but recovery notification was not sent: JANETA_ALARM_CHAT_ID is empty.', [
                'incident_ids' => collect($incidents)->pluck('id')->all(),
            ]);

            return 0;
        }

        foreach ($incidents as $incident) {
            $oltName = Olt::query()->whereKey($incident['olt_id'])->value('name')
                ?? sprintf('ID %s', $incident['olt_id']);
            $portCoordinate = implode('/', [
                $incident['frame'],
                $incident['slot'],
                $incident['port'],
            ]);
            $incidentUrl = route('incidents.show', $incident['id']);
            $message = implode("\n", [
                '✅ *GANGGUAN SELESAI*',
                '',
                "• Incident: `#{$incident['id']}`",
                "• Detail: {$incidentUrl}",
                "• OLT: `{$oltName}`",
                "• Port GPON: `{$portCoordinate}`",
                "• ONT terdampak: *{$incident['affected_onts']}*",
                "• Sisa ONT down: *{$incident['down_onts']}* (threshold: *{$incident['threshold']}*)",
                "• Mulai: `{$incident['started_at']}`",
                "• Selesai: `{$incident['resolved_at']}`",
            ]);

            $this->telegram->sendMessage($chatId, $message);
            Log::channel('alarms')->info('Incident recovery notification sent', [
                'incident_id' => $incident['id'],
                'olt' => $oltName,
                'port' => $portCoordinate,
                'down_onts' => $incident['down_onts'],
                'threshold' => $incident['threshold'],
                'url' => $incidentUrl,
            ]);
        }

        return count($incidents);
    }
}

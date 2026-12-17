<?php

namespace App\Services;

use App\Models\IncidentPort;
use App\Models\Olt;
use Illuminate\Support\Facades\Log;

class IncidentRecoveryNotifier
{
    public function __construct(private TelegramClient $telegram) {}

    public function sendResolved(array $incidents): int
    {
        if ($incidents === []) return 0;
        $chatId = config('janeta.alarm_chat_id');
        if (! $chatId) {
            Log::channel('alarms')->error('Incident resolved but recovery notification was not sent: JANETA_ALARM_CHAT_ID is empty.', ['incident_ids' => collect($incidents)->pluck('id')->all()]);
            return 0;
        }

        foreach ($incidents as $incident) {
            $ports = IncidentPort::query()->where('incident_id', $incident['id'])->orderBy('olt_id')->orderBy('frame')->orderBy('slot')->orderBy('port')->get();
            $lines = [
                '✅ *GANGGUAN SELESAI*', '',
                '• Incident: #'.$incident['id'],
                '• Detail: '.route('incidents.show', $incident['id']),
                '• Total port: *'.$ports->count().'*',
                '• Total ONT terdampak: *'.($incident['affected_onts'] ?? 0).'*',
                '• Mulai: '.$incident['started_at'],
                '• Selesai: '.$incident['resolved_at'], '', '*PORT TERDAMPAK*',
            ];
            foreach ($ports as $port) {
                $oltName = Olt::query()->whereKey($port->olt_id)->value('name') ?? 'OLT #'.$port->olt_id;
                $lines[] = '• '.$oltName.' '.$port->frame.'/'.$port->slot.'/'.$port->port.' — threshold '.$port->threshold;
            }
            $this->telegram->sendMessage($chatId, implode("\n", $lines));
            Log::channel('alarms')->info('Grouped incident recovery notification sent', ['incident_id' => $incident['id'], 'ports_count' => $ports->count(), 'url' => route('incidents.show', $incident['id'])]);
        }
        return count($incidents);
    }
}

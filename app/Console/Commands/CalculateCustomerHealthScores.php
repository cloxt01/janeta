<?php

namespace App\Console\Commands;

use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class CalculateCustomerHealthScores extends Command
{
    protected $signature = 'janeta:customer-health {--days=30 : Rolling window in days}';
    protected $description = 'Calculate daily customer health scores from recorded downtime and incidents';

    public function handle(): int
    {
        $days = max(1, min(365, (int) $this->option('days')));
        $now = now();
        $start = $now->copy()->subDays($days);
        $db = DB::connection('mysql');

        // Only score customers with an observed ONT or recorded event.
        $ids = $db->table('ont_snapshots')->whereNotNull('customer_id')->pluck('customer_id')
            ->merge($db->table('customer_downtime_histories')->whereNotNull('customer_id')
                ->where(fn ($q) => $q->where('down_at', '>=', $start)->orWhereNull('up_at'))->distinct()->pluck('customer_id'))
            ->merge($db->table('incident_customers')->whereNotNull('customer_id')
                ->where(fn ($q) => $q->where('down_at', '>=', $start)->orWhereNull('up_at'))->distinct()->pluck('customer_id'))
            ->filter(fn ($id) => trim((string) $id) !== '')->map(fn ($id) => (string) $id)->unique()->values();

        foreach ($ids->chunk(500) as $chunk) {
            $downtime = $db->table('customer_downtime_histories')->whereIn('customer_id', $chunk)
                ->where('down_at', '<', $now)
                ->where(fn ($q) => $q->where('up_at', '>', $start)->orWhereNull('up_at'))
                ->get(['customer_id', 'down_at', 'up_at'])->groupBy('customer_id');
            $incidents = $db->table('incident_customers')->whereIn('customer_id', $chunk)
                ->where('down_at', '<', $now)
                ->where(fn ($q) => $q->where('up_at', '>', $start)->orWhereNull('up_at'))
                ->get(['customer_id', 'incident_id'])->groupBy('customer_id');
            $offline = $db->table('ont_snapshots')->whereIn('customer_id', $chunk)
                ->whereRaw('LOWER(run_state) = ?', ['offline'])->distinct()->pluck('customer_id')->flip();
            $rows = [];
            foreach ($chunk as $id) {
                $events = $downtime->get($id, collect());
                $seconds = 0;
                $ongoing = 0;
                foreach ($events as $event) {
                    $down = Carbon::parse($event->down_at)->max($start);
                    $up = $event->up_at ? Carbon::parse($event->up_at)->min($now) : $now->copy();
                    $seconds += max(0, $up->timestamp - $down->timestamp);
                    if ($event->up_at === null) $ongoing++;
                }
                $incidentCount = $incidents->get($id, collect())->pluck('incident_id')->unique()->count();
                $frequencyPenalty = min(25, $events->count() * 5);
                $durationPenalty = min(30, (int) ceil($seconds / 3600) * 3);
                $incidentPenalty = min(25, $incidentCount * 10);
                $activePenalty = $offline->has($id) ? 20 : 0;
                $score = max(0, 100 - $frequencyPenalty - $durationPenalty - $incidentPenalty - $activePenalty);
                $factors = [
                    'window_days' => $days, 'downtime_count' => $events->count(),
                    'downtime_seconds' => $seconds, 'ongoing_downtimes' => $ongoing,
                    'incident_count' => $incidentCount, 'ont_offline' => $offline->has($id),
                    'penalties' => ['frequency' => $frequencyPenalty, 'duration' => $durationPenalty,
                        'incident' => $incidentPenalty, 'offline' => $activePenalty],
                ];
                $rows[] = ['customer_id' => $id, 'score_date' => $now->toDateString(),
                    'score' => $score, 'factors' => json_encode($factors, JSON_THROW_ON_ERROR), 'calculated_at' => $now];
            }
            $db->table('customer_health_scores')->upsert($rows, ['customer_id', 'score_date'], ['score', 'factors', 'calculated_at']);
        }
        $this->info('Calculated health scores for '.$ids->count().' customers.');
        return self::SUCCESS;
    }
}

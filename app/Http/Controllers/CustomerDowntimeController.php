<?php

namespace App\Http\Controllers;

use App\Models\CustomerDowntimeHistory;
use App\Models\Olt;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CustomerDowntimeController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:ONGOING,RECOVERED,all'],
            'olt' => ['nullable', 'integer'],
            'period' => ['nullable', 'in:24h,7d,30d,90d,all'],
        ]);

        $period = $filters['period'] ?? '7d';
        $query = CustomerDowntimeHistory::query()->with('olt')->latest('down_at');

        if (($filters['status'] ?? 'all') !== 'all') {
            $query->where('status', $filters['status']);
        }
        if (! empty($filters['olt'])) {
            $query->where('olt_id', $filters['olt']);
        }
        if (! empty($filters['q'])) {
            $term = trim($filters['q']);
            $query->where(function ($q) use ($term) {
                $q->where('customer_id', 'like', "%{$term}%")
                    ->orWhere('serial_number', 'like', "%{$term}%")
                    ->orWhere('down_cause', 'like', "%{$term}%")
                    ->orWhereHas('olt', fn ($olt) => $olt->where('name', 'like', "%{$term}%"));
            });
        }

        $start = match ($period) {
            '24h' => now()->subDay(),
            '7d' => now()->subDays(7),
            '30d' => now()->subDays(30),
            '90d' => now()->subDays(90),
            default => null,
        };
        if ($start) {
            $query->where('down_at', '>=', $start);
        }

        $base = CustomerDowntimeHistory::query();
        if ($start) {
            $base->where('down_at', '>=', $start);
        }

        $stats = [
            'total' => (clone $base)->count(),
            'ongoing' => (clone $base)->where('status', 'ONGOING')->count(),
            'recovered' => (clone $base)->where('status', 'RECOVERED')->count(),
            'downtime' => (int) (clone $base)->whereNotNull('duration_seconds')->sum('duration_seconds'),
        ];

        $histories = $query->paginate(25)->withQueryString();

        // Billing remains the source of truth for customer names; this module only reads it.
        $customerIds = $histories->getCollection()->pluck('customer_id')->filter()->unique()->values();
        $billingCustomers = collect();
        if ($customerIds->isNotEmpty()) {
            try {
                $billingCustomers = \\Illuminate\\Support\\Facades\\DB::connection('billing')
                    ->table('tbl_customers')
                    ->whereIn('customer_id', $customerIds)
                    ->get(['customer_id', 'fullname'])
                    ->keyBy('customer_id');
            } catch (\\Throwable $exception) {
                report($exception);
            }
        }
        $histories->getCollection()->each(function ($history) use ($billingCustomers): void {
            $history->customer_name = $billingCustomers->get((string) $history->customer_id)?->fullname;
        });

        return view('dashboard.customer-downtime.index', [
            'histories' => $histories,
            'olts' => Olt::orderBy('name')->get(['id', 'name']),
            'stats' => $stats,
            'filters' => $filters,
            'period' => $period,
        ]);
    }
}

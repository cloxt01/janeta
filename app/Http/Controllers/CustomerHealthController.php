<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class CustomerHealthController extends Controller
{
    public function detail(string $customerId): View
    {
        $query = DB::connection('mysql')->table('customer_health_scores')->where('customer_id', $customerId);
        $healthScore = (clone $query)->orderByDesc('score_date')->first();
        $healthTrend = (clone $query)->orderByDesc('score_date')->limit(30)->get()->reverse()->values();

        return view('dashboard.customers.health-detail', compact('customerId', 'healthScore', 'healthTrend'));
    }

    public function index(): View
    {
        $date = DB::connection('mysql')->table('customer_health_scores')->max('score_date');
        $scores = DB::connection('mysql')->table('customer_health_scores')
            ->where('score_date', $date)->where('score', '<', 90)
            ->orderBy('score')->orderBy('customer_id')->paginate(30);
        $names = DB::connection('billing')->table('tbl_customers')
            ->whereIn('customer_id', $scores->pluck('customer_id')->all())
            ->pluck('fullname', 'customer_id');
        return view('dashboard.customers.health', compact('scores', 'names', 'date'));
    }
}

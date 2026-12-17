<?php

namespace App\Http\Controllers;

use App\Services\TvDashboardSnapshotBuilder;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;

class TvDashboardController extends Controller
{
    public function index(TvDashboardSnapshotBuilder $builder): View
    {
        return view('tv.index', [
            'snapshot' => $builder->cached(),
            'summaryUrl' => route('api.v1.tv.summary'),
            'refreshSeconds' => (int) config('janeta.tv.refresh_seconds', 10),
            'spotlightSeconds' => (int) config('janeta.tv.spotlight_seconds', 14),
        ]);
    }

    public function summary(TvDashboardSnapshotBuilder $builder): JsonResponse
    {
        return response()->json($builder->cached());
    }
}

<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class CactiController extends Controller
{
    public function index(): View
    {
        return view('cacti.index', [
            'devices' => DB::table('cacti_devices')->orderBy('description')->paginate(25),
            'latestSync' => DB::table('cacti_sync_logs')->latest('id')->first(),
            'deviceCount' => DB::table('cacti_devices')->count(),
            'interfaceCount' => DB::table('cacti_interfaces')->count(),
        ]);
    }

    public function devices(): JsonResponse
    {
        return response()->json([
            'data' => DB::table('cacti_devices')->orderBy('description')->paginate(100),
        ]);
    }

    public function interfaces(int $device): JsonResponse
    {
        $exists = DB::table('cacti_devices')->where('id', $device)->exists();
        abort_unless($exists, 404);

        return response()->json([
            'data' => DB::table('cacti_interfaces')
                ->where('cacti_device_id', $device)
                ->orderBy('if_name')
                ->paginate(100),
        ]);
    }

    public function traffic(int $interface): JsonResponse
    {
        $exists = DB::table('cacti_interfaces')->where('id', $interface)->exists();
        abort_unless($exists, 404);

        return response()->json([
            'data' => DB::table('cacti_metrics')
                ->where('cacti_interface_id', $interface)
                ->orderByDesc('sampled_at')
                ->limit(1440)
                ->get()
                ->reverse()
                ->values(),
        ]);
    }

    public function syncStatus(): JsonResponse
    {
        return response()->json([
            'latest' => DB::table('cacti_sync_logs')->latest('id')->first(),
        ]);
    }
}

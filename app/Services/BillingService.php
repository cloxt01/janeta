<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class BillingService
{
    public function ontByDesc($cid): ?array
    {
        $row = DB::table('ont_snapshots')->where('customer_id', '=', $cid)->first();

        return $row ? (array) $row : null;
    }
}

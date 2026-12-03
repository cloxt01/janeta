<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\Concerns\RespondsWithEnvelope;
use App\Http\Controllers\Controller;
use App\Models\ScrapeRun;
use Illuminate\Http\Request;

class ScrapeRunController extends Controller
{
    use RespondsWithEnvelope;

    public function index(Request $r)
    {
        $q = ScrapeRun::query()->with('olt:id,name')->latest('id');
        if ($r->filled('olt_id')) {
            $q->where('olt_id', $r->query('olt_id'));
        }
        if ($r->filled('status')) {
            $q->where('status', $r->query('status'));
        }
        $p = $q->paginate(max(1, min((int) $r->query('per_page', 50), 200)));

        return $this->ok($p->items(), ['pagination' => ['page' => $p->currentPage(), 'total' => $p->total(), 'last_page' => $p->lastPage()]]);
    }

    public function show(ScrapeRun $run)
    {
        return $this->ok($run->load('olt:id,name,host'));
    }
}

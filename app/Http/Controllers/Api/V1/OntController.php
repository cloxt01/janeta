<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\Concerns\RespondsWithEnvelope;
use App\Http\Controllers\Controller;
use App\Models\Olt;
use App\Models\OntSnapshot;
use App\Scraper\Support\SerialNumber;
use Illuminate\Http\Request;

/** Data hasil scraping yang TERSIMPAN di DB scraper (tidak menyentuh OLT). */
class OntController extends Controller
{
    use RespondsWithEnvelope;

    /** GET /olts/{olt}/onts?sn=&run_state=&fsp=0/1/0&q=&per_page= */
    public function index(Request $r, Olt $olt)
    {
        $q = OntSnapshot::query()->where('olt_id', $olt->id);
        $this->filters($q, $r);

        return $this->paginated($q->orderBy('frame')->orderBy('slot')->orderBy('port')->orderBy('ont_id'), $r);
    }

    /** GET /onts?sn=...  (lintas OLT) */
    public function search(Request $r)
    {
        $r->validate(['sn' => ['required', 'string', 'min:4']]);
        $q = OntSnapshot::query()->with('olt:id,name,host');
        $this->filters($q, $r);

        return $this->paginated($q->orderByDesc('last_scraped_at'), $r);
    }

    private function filters($q, Request $r): void
    {
        if ($sn = $r->query('sn')) {
            $n = SerialNumber::normalize($sn) ?? strtoupper(trim($sn));
            $q->where('serial_number', 'like', "%{$n}%");
        }
        if ($rs = $r->query('run_state')) {
            $q->where('run_state', $rs);
        }
        if (($fsp = $r->query('fsp')) && preg_match('#^(\d+)[/\-:](\d+)[/\-:](\d+)$#', $fsp, $m)) {
            $q->where(['frame' => $m[1], 'slot' => $m[2], 'port' => $m[3]]);
        }
        if ($s = $r->query('q')) {
            $q->where('description', 'like', "%{$s}%");
        }
    }

    private function paginated($q, Request $r)
    {
        $p = $q->paginate(max(1, min((int) $r->query('per_page', 100), 500)));

        return $this->ok($p->items(), ['pagination' => [
            'page' => $p->currentPage(), 'per_page' => $p->perPage(),
            'total' => $p->total(), 'last_page' => $p->lastPage(),
        ]]);
    }
}

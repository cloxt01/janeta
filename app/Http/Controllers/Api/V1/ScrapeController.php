<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\Concerns\RespondsWithEnvelope;
use App\Http\Controllers\Controller;
use App\Models\Olt;
use App\Scraper\ScrapeManager;
use App\Scraper\Support\SerialNumber;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Semua endpoint di sini SINKRON (tanpa queue): request menunggu sampai scraping selesai.
 */
class ScrapeController extends Controller
{
    use RespondsWithEnvelope;

    public function __construct(private ScrapeManager $manager) {}

    public function testConnection(Request $r, Olt $olt)
    {
        $res = $this->manager->testConnection($olt, $this->client($r));

        return $this->ok($res['data'], $res['meta']);
    }

    /** GET /olts/{olt}/scrape/by-sn/{serial}?optical=1&save=1&raw=0 */
    public function bySerial(Request $r, Olt $olt, string $serial)
    {
        $sn = SerialNumber::normalize($serial);
        if (! $sn) {
            throw ValidationException::withMessages([
                'serial' => 'Serial Number tidak valid. Gunakan 16 hex (485754430A1B2C3D) atau format HWTC0A1B2C3D.',
            ]);
        }
        $res = $this->manager->findBySerial($olt, $sn, $this->opts($r), $this->save($r), $this->client($r));

        return $this->ok($res['data'], $res['meta']);
    }

    /** GET /olts/{olt}/scrape/ont/{f-s-p-ont}  mis. 0-1-0-5 */
    public function byPosition(Request $r, Olt $olt, string $fspo)
    {
        [$f, $s, $p, $id] = array_map('intval', preg_split('/[-_:.]/', $fspo));
        $res = $this->manager->getOnt($olt, $f, $s, $p, $id, $this->opts($r), $this->save($r), $this->client($r));

        return $this->ok($res['data'], $res['meta']);
    }

    private function detailMode(Request $r): bool|string
    {
        $d = $r->input('detail', false);

        return $d === 'smart' ? 'smart' : filter_var($d, FILTER_VALIDATE_BOOLEAN);
    }

    /** POST /olts/{olt}/scrape/bulk  {ports?: ["0/1/0"], optical?, detail?, save?, prune?, raw?} */
    public function bulk(Request $r, Olt $olt)
    {
        $r->validate([
            'ports' => ['nullable', 'array', 'max:256'],
            'ports.*' => ['string', 'regex:#^\d+[/\-:]\d+[/\-:]\d+$#'],
            'optical' => ['sometimes', 'boolean'],
            'wan' => ['sometimes', 'boolean'],
            //            'detail' => ['sometimes', 'boolean'],
            'save' => ['sometimes', 'boolean'],
            'prune' => ['sometimes', 'boolean'],
            'raw' => ['sometimes', 'boolean'],
        ]);
        $opts = $this->opts($r) + [
            'ports' => $r->input('ports', []),
            'detail' => $this->detailMode($r),
            'prune' => $r->boolean('prune', false),
        ];
        $res = $this->manager->bulk($olt, $opts, $this->save($r), $this->client($r));

        return $this->ok($res['data'], $res['meta']);
    }

    private function opts(Request $r): array
    {
        return [
            'optical' => $r->boolean('optical', true),
            'wan' => $r->boolean('wan', (bool) config('scraper.huawei.collect_wan', true)),
            'raw' => $r->boolean('raw', false),
        ];
    }

    private function save(Request $r): bool
    {
        return $r->boolean('save', (bool) config('scraper.save_by_default'));
    }
}

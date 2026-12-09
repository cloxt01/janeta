<?php

namespace App\Http\Controllers\Olt;

use App\Http\Controllers\Controller;
use App\Models\Olt;
use App\Models\OltOntAutofind;
use App\Models\OltProvisionLog;
use App\Models\OltServicePackage;
use App\Services\OltService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Illuminate\Http\RedirectResponse;

class AutoProvisionController extends Controller
{
    public function index(Request $request): View
    {
        $query = OltOntAutofind::with('olt')->whereIn('status', ['pending', 'error']);
        if ($request->filled('olt')) $query->where('olt_id', $request->integer('olt'));
        return view('dashboard.olt.auto-provision', [
            'onts' => $query->orderByDesc('last_seen_at')->paginate(30)->withQueryString(),
            'olts' => Olt::where('is_active', true)->orderBy('name')->get(),
            'packages' => OltServicePackage::where('is_active', true)->orderBy('id')->get(),
        ]);
    }

    public function store(Request $request, OltService $service): RedirectResponse
    {
        $validated = $request->validate([
            'autofind_id' => [
                'required',
                'integer',
                'exists:olt_ont_autofind,id',
            ],
            'package_id' => [
                'required',
                'integer',
                'exists:olt_service_packages,id',
            ],
            'customer_id' => [
                'required',
                'string',
                'max:32',
                'regex:/^[A-Za-z0-9_.-]+$/',
            ],
        ]);

        $result = DB::transaction(function () use ($validated) {
            $ont = OltOntAutofind::whereKey($validated['autofind_id'])
                ->lockForUpdate()
                ->firstOrFail();

            if (!in_array($ont->status, ['pending', 'error'], true)) {
                abort(422, 'ONT tidak berada pada status Pending atau Error.');
            }

            $package = OltServicePackage::whereKey($validated['package_id'])
                ->where('is_active', true)
                ->firstOrFail();

            // Paket wajib memiliki semua parameter provisioning.
            if (
                !$package->ont_lineprofile_id ||
                !$package->ont_srvprofile_id ||
                !$package->gemport ||
                !$package->vlan_id
            ) {
                abort(
                    422,
                    'Konfigurasi OLT Service Package belum lengkap. Periksa Line Profile ID, Service Profile ID, GEM Port, dan VLAN.'
                );
            }

            $ont->update([
                'status' => 'processing',
                'last_error' => null,
            ]);

            return [$ont, $package];
        });

        [$ont, $package] = $result;

        try {
            $olt = Olt::findOrFail($ont->olt_id);

            $provision = $service->provisionAutoFindOnt([
                'olt_name' => $olt->name,

                'frame' => $ont->frame,
                'slot' => $ont->slot,
                'port' => $ont->port,

                'serial_number' => $ont->serial_number,
                'customer_id' => $validated['customer_id'],

                // Konfigurasi diambil dari OltServicePackage.
                'ont_lineprofile_id' => $package->ont_lineprofile_id,
                'ont_srvprofile_id' => $package->ont_srvprofile_id,
                'gemport' => $package->gemport,
                'vlan_id' => $package->vlan_id,
            ]);

            foreach ($provision['commands'] as [$command, $output]) {
                $step = match (true) {
                    str_starts_with($command, 'ont add') => 'ont_add',
                    str_starts_with($command, 'service-port') => 'service_port',
                    str_starts_with($command, 'display ont info') => 'profile_check',
                    default => 'check',
                };

                OltProvisionLog::create([
                    'olt_id' => $olt->id,
                    'serial_number' => $ont->serial_number,
                    'customer_id' => $validated['customer_id'],
                    'package_id' => $package->id,
                    'step' => $step,
                    'success' => !preg_match(
                        '/Failure\s*:|Error\s*:|Unknown command|Parameter error/i',
                        $output
                    ),
                    'command' => $command,
                    'output' => $output,
                ]);
            }

            $ont->update([
                'status' => 'done',
                'last_error' => null,
            ]);

            return back()->with(
                'success',
                "ONT {$ont->serial_number} berhasil diprovision. ONT-ID {$provision['ont_id']}."
            );

        } catch (\Throwable $e) {
            $ont->update([
                'status' => 'error',
                'last_error' => $e->getMessage(),
            ]);

            OltProvisionLog::create([
                'olt_id' => $ont->olt_id,
                'serial_number' => $ont->serial_number,
                'customer_id' => $validated['customer_id'],
                'package_id' => $package->id,
                'step' => 'provision',
                'success' => false,
                'command' => null,
                'output' => $e->getMessage(),
            ]);

            Log::error('Auto provision failed', [
                'autofind_id' => $ont->id,
                'package_id' => $package->id,
                'error' => $e->getMessage(),
            ]);

            return back()
                ->withErrors(['provision' => 'Provision gagal: '.$e->getMessage()])
                ->withInput();
        }
    }
}

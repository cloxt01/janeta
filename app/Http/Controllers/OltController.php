<?php

namespace App\Http\Controllers;

use App\Models\Olt;
use App\Services\Requests\OltManagementService;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class OltController extends Controller
{
    protected AuditController $auditController;
    protected OltManagementService $oltManagementService;

    public function __construct(
        AuditController $auditController,
        OltManagementService $oltManagementService
    ) {
        $this->auditController = $auditController;
        $this->oltManagementService = $oltManagementService;
    }

    /*
    |--------------------------------------------------------------------------
    | INDEX
    |--------------------------------------------------------------------------
    */

    public function index(): View
    {
        $olts = Olt::latest()->paginate(15);
        $branches = collect();
        $oltSubAreas = collect();

        try {
            $branches = DB::connection('billing')->table('hris_branch')
                ->orderBy('branch_name')
                ->get(['id', 'branch_code', 'branch_name']);
        } catch (\\Throwable $exception) {
            report($exception);
        }

        $oltIds = $olts->getCollection()->pluck('id');
        if ($oltIds->isNotEmpty()) {
            try {
                $coverageRows = DB::table('olt_port_coverage_sub_areas as link')
                    ->join('olt_port_coverage_snapshots as snapshot', 'snapshot.id', '=', 'link.olt_port_coverage_snapshot_id')
                    ->whereIn('snapshot.olt_id', $oltIds)
                    ->orderBy('snapshot.frame')
                    ->orderBy('snapshot.slot')
                    ->orderBy('snapshot.port')
                    ->get([
                        'snapshot.olt_id', 'snapshot.frame', 'snapshot.slot', 'snapshot.port',
                        'snapshot.total_ont', 'snapshot.total_customer', 'link.billing_sub_area_id',
                    ]);

                $subAreaIds = $coverageRows->pluck('billing_sub_area_id')->unique()->values();
                $subAreas = $subAreaIds->isEmpty()
                    ? collect()
                    : DB::connection('billing')->table('tbl_area_sub as sa')
                        ->leftJoin('tbl_area as a', 'a.id', '=', 'sa.area_id')
                        ->whereIn('sa.id', $subAreaIds)
                        ->get(['sa.id', 'sa.sub_area_name', 'sa.area_id', 'a.area_name'])
                        ->keyBy('id');

                $oltSubAreas = $coverageRows->groupBy('olt_id')->map(function ($rows) use ($subAreas) {
                    return $rows->groupBy('billing_sub_area_id')->map(function ($ports, $subAreaId) use ($subAreas) {
                        $subArea = $subAreas->get($subAreaId);

                        return [
                            'id' => (int) $subAreaId,
                            'name' => $subArea?->sub_area_name ?: 'Sub-area #'.$subAreaId,
                            'area_name' => $subArea?->area_name,
                            'ports' => $ports->map(fn ($port) => [
                                'frame' => (int) $port->frame,
                                'slot' => (int) $port->slot,
                                'port' => (int) $port->port,
                                'total_ont' => (int) $port->total_ont,
                                'total_customer' => (int) $port->total_customer,
                            ])->values(),
                        ];
                    })->values();
                });
            } catch (\\Throwable $exception) {
                report($exception);
            }
        }

        return view('dashboard.devices.olts', [
            'olts' => $olts,
            'branches' => $branches,
            'oltSubAreas' => $oltSubAreas,
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | STORE
    |--------------------------------------------------------------------------
    */

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate($this->oltRules($request));

        $result = $this->oltManagementService->create($data);

        $olt = $result['olt'];
        $serviceResult = $result['result'];

        $this->auditController->audit(
            $request,
            'olt.created',
            'OLT '.$olt->name.' ditambahkan.',
            $olt
        );

        return back()->with(
            $serviceResult['ok'] ? 'success' : 'error',
            'OLT berhasil ditambahkan. '.$serviceResult['message']
        );
    }
    /*
    |--------------------------------------------------------------------------
    | VALIDATION RULES
    |--------------------------------------------------------------------------
    */

    private function oltRules(Request $request, ?Olt $olt = null): array
    {
        return [
            'name' => [
                'required',
                'string',
                'max:100',
                Rule::unique('olts', 'name')->ignore($olt?->id),
            ],

            'host' => ['required', 'string', 'max:255'],
            'branch_id' => ['nullable', 'integer', function ($attribute, $value, $fail) {
                if (filled($value) && ! DB::connection('billing')->table('hris_branch')->where('id', $value)->exists()) {
                    $fail('Branch yang dipilih tidak ditemukan di database Billing.');
                }
            }],

            'ssh_enabled' => ['boolean'],
            'ssh_port' => ['nullable', 'integer', 'between:1,65535'],
            'ssh_username' => [
                Rule::requiredIf($request->boolean('ssh_enabled')),
                'nullable',
                'string',
                'max:255',
            ],
            'ssh_password' => ['nullable', 'string'],
            'ssh_private_key' => ['nullable', 'string'],

            'snmp_enabled' => ['boolean'],
            'snmp_port' => ['nullable', 'integer', 'between:1,65535'],
            'snmp_community' => [
                Rule::requiredIf($request->boolean('snmp_enabled')),
                'nullable',
                'string',
                'max:255',
            ],
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | UPDATE
    |--------------------------------------------------------------------------
    */

    public function update(Request $request, Olt $olt): RedirectResponse
    {
        $rules = $this->oltRules($request, $olt);
        $rules['is_active'] = ['boolean'];
        $data = $request->validate($rules);

        $data['is_active'] = $request->boolean('is_active');

        $result = $this->oltManagementService->update($olt, $data);

        $olt = $result['olt'];
        $serviceResult = $result['result'];

        $this->auditController->audit(
            $request,
            'olt.updated',
            'OLT '.$olt->name.' diperbarui.',
            $olt
        );

        return back()->with(
            $serviceResult['ok'] ? 'success' : 'error',
            'OLT berhasil diperbarui. '.$serviceResult['message']
        );
    }

    /*
    |--------------------------------------------------------------------------
    | DESTROY
    |--------------------------------------------------------------------------
    */

    public function destroy(Request $request, Olt $olt): RedirectResponse
    {
        $this->auditController->audit(
            $request,
            'olt.deleted',
            'OLT '.$olt->name.' dihapus.',
            $olt
        );

        $this->oltManagementService->delete($olt);

        return back()->with('success', 'OLT berhasil dihapus.');
    }
    /*
    |--------------------------------------------------------------------------
    | TEST CONNECTION
    |--------------------------------------------------------------------------
    */

    public function test(
        Request $request,
        Olt $olt
    ): RedirectResponse {
        $result = $this->oltManagementService->testServices($olt);

        $this->auditController->audit(
            $request,
            'olt.connection_test',
            'Koneksi OLT '.$olt->name.' diuji: '.$result['message'].'.',
            $olt
        );

        return back()->with(
            $result['ok'] ? 'success' : 'error',
            $olt->name.': '.$result['message']
        );
    }
    /*
    |--------------------------------------------------------------------------
    | TEST ALL CONNECTIONS
    |--------------------------------------------------------------------------
    */

    public function testAll(Request $request): RedirectResponse
    {
        $result = $this->oltManagementService->testAll();

        $this->auditController->audit(
            $request,
            'olt.connection_test_all',
            $result['ok']
                ? 'Seluruh koneksi OLT aktif berhasil diuji.'
                : 'Uji koneksi selesai dengan kegagalan pada: '
                .$result['failed']->keys()->implode(', ').'.'
        );

        return back()->with(
            $result['ok'] ? 'success' : 'error',
            $result['ok']
                ? 'Semua OLT aktif berhasil terhubung.'
                : 'Sebagian koneksi gagal: '
                .$result['failed']->keys()->implode(', ')
        );
    }

}

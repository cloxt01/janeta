<?php

namespace App\Http\Controllers;

use App\Models\Olt;
use App\Models\OltRemotePackage;
use App\Services\Requests\OltManagementService;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\Rule;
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
        return view('dashboard.devices.olts', [
            'olts' => Olt::latest()->paginate(15),
            'remotePackages' => OltRemotePackage::whereIn('olt_id', Olt::select('id'))->get()->keyBy('olt_id'),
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
        $rules['remote_ip_config_enabled'] = ['nullable', 'boolean'];
        $rules['remote_service_port_enabled'] = ['nullable', 'boolean'];

        $data = $request->validate($rules);

        $data['is_active'] = $request->boolean('is_active');

        $remotePackage = OltRemotePackage::where('olt_id', $olt->id)->first();
        if ($remotePackage) {
            $remotePackage->update([
                'ip_config_enabled' => $request->boolean('remote_ip_config_enabled'),
                'service_port_enabled' => $request->boolean('remote_service_port_enabled'),
            ]);
        }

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

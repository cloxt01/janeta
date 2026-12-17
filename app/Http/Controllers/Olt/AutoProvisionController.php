<?php

namespace App\Http\Controllers\Olt;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessAutoProvision;
use App\Events\AutoProvisionStatusUpdated;
use App\Models\Olt;
use App\Models\OltOntAutofind;
use App\Models\OltProvisionRequest;
use App\Models\OltRemotePackage;
use App\Models\OltServicePackage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class AutoProvisionController extends Controller
{
    public function index(): View
    {
        return view('dashboard.olt.auto-provision', [
            'packages' => OltServicePackage::with('olt:id,name')->where('is_active', true)->orderBy('name')->get(),
            'requests' => OltProvisionRequest::with(['package', 'olt'])
                ->latest()->paginate(30),
            'remotePackages' => OltRemotePackage::with('olt:id,name')->whereHas('olt')->orderBy('olt_id')->get(),
        ]);
    }


    public function updateRemoteSettings(Request $request, Olt $olt): RedirectResponse
    {
        $data = $request->validate([
            'vlan_id' => ['required', 'integer', 'between:1,4094'],
            'gemport' => ['required', 'integer', 'min:1'],
            'ip_mode' => ['required', 'in:dhcp'],
            'priority' => ['required', 'integer', 'between:0,7'],
            'ip_config_enabled' => ['nullable', 'boolean'],
            'service_port_enabled' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        OltRemotePackage::updateOrCreate(
            ['olt_id' => $olt->id],
            [
                'vlan_id' => $data['vlan_id'],
                'gemport' => $data['gemport'],
                'ip_mode' => $data['ip_mode'],
                'priority' => $data['priority'],
                'ip_config_enabled' => $request->boolean('ip_config_enabled'),
                'service_port_enabled' => $request->boolean('service_port_enabled'),
                'is_active' => $request->boolean('is_active'),
            ]
        );

        return back()->with('success', 'Konfigurasi remote provisioning untuk '.$olt->name.' berhasil disimpan.');
    }

    public function packages(Request $request): JsonResponse
    {
        $packages = OltServicePackage::query()->where('is_active', true)->with('olt:id,name')
            ->orderBy('name')->get(['id', 'olt_id', 'name', 'ont_lineprofile_id', 'ont_srvprofile_id', 'gemport', 'vlan_id']);
        return response()->json(['success' => true, 'data' => $packages]);
    }

    public function requests(): JsonResponse
    {
        $requests = OltProvisionRequest::with(['package:id,name', 'olt:id,name'])
            ->latest()->paginate(30);

        return response()->json([
            'success' => true,
            'data' => $requests->items(),
            'pagination' => [
                'current_page' => $requests->currentPage(),
                'last_page' => $requests->lastPage(),
                'total' => $requests->total(),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        $data = $request->validate([
            'serial_number' => ['required', 'string', 'min:8', 'max:32', 'regex:/^[A-Za-z0-9]+$/'],
            'description' => ['required', 'string', 'min:1', 'max:32', 'regex:/^[A-Za-z0-9_. -]+$/'],
            'package_id' => ['required', 'integer', 'exists:olt_service_packages,id'],
        ]);

        $sn = strtoupper($data['serial_number']);
        $package = OltServicePackage::whereKey($data['package_id'])->where('is_active', true)->firstOrFail();
        $olt = Olt::query()->whereKey($package->olt_id)->where('is_active', true)->where('connection_type', 'ssh')->where('ssh_enabled', true)->firstOrFail();

        foreach (['ont_lineprofile_id', 'ont_srvprofile_id', 'gemport', 'vlan_id'] as $field) {
            if ((int) $package->{$field} < 1) {
                $message = 'Paket belum lengkap. Periksa Line Profile ID, Service Profile ID, GEM Port, dan VLAN.';
                return $request->expectsJson()
                    ? response()->json(['success' => false, 'message' => $message], 422)
                    : back()->withErrors(['provision' => $message])->withInput();
            }
        }

        $record = DB::transaction(function () use ($sn, $data, $request, $olt) {
            $existing = OltProvisionRequest::where('serial_number', $sn)->lockForUpdate()->first();

            if ($existing && in_array($existing->status, ['waiting_autofind', 'matched', 'processing', 'completed'], true)) {
                return ['conflict' => true, 'request' => $existing];
            }

            $record = OltProvisionRequest::updateOrCreate(
                ['serial_number' => $sn],
                [
                    'package_id' => $data['package_id'],
                    'olt_id' => $olt->id,
                    'description' => trim($data['description']),
                    'created_by' => $request->user()->id,
                    'status' => 'waiting_autofind',
                    'autofind_id' => null,
                    'ont_id' => null,
                    'last_error' => null,
                ]
            );

            $found = OltOntAutofind::where('olt_id', $olt->id)->where('serial_number', $sn)
                ->whereIn('status', ['pending', 'error'])
                ->where('last_seen_at', '>=', now()->subMinutes(2))
                ->orderByDesc('last_seen_at')
                ->get();

            $oltIds = $found->pluck('olt_id')->unique()->values();

            if ($oltIds->count() > 1) {
                $record->update([
                    'status' => 'failed',
                    'last_error' => 'SN ditemukan pada lebih dari satu OLT. Tentukan OLT secara manual sebelum provisioning.',
                ]);
            } elseif ($oltIds->count() === 1) {
                $ont = $found->first();
                $record->update([
                    'status' => 'matched',
                    'autofind_id' => $ont->id,
                    'olt_id' => $ont->olt_id,
                ]);
                ProcessAutoProvision::dispatch($record->id)->onQueue('olt')->afterCommit();
            }

            return ['conflict' => false, 'request' => $record->fresh()];
        });

        if ($record['conflict']) {
            $message = 'SN ini sudah memiliki permintaan aktif atau sudah selesai.';
            return $request->expectsJson()
                ? response()->json(['success' => false, 'code' => 'DUPLICATE_SERIAL_NUMBER', 'message' => $message], 409)
                : back()->withErrors(['provision' => $message])->withInput();
        }

        $created = $record['request'];
        AutoProvisionStatusUpdated::dispatch($created, $created->status === 'waiting_autofind'
            ? 'Permintaan tersimpan. Menunggu AutoFind menemukan serial number.'
            : ($created->status === 'matched' ? 'SN ditemukan. Provisioning masuk antrean.' : $created->last_error));
        $message = $created->status === 'matched'
            ? 'SN sudah ditemukan. Provisioning otomatis masuk antrean.'
            : ($created->status === 'failed' ? $created->last_error : 'Permintaan tersimpan. Menunggu AutoFind menemukan SN.');

        return $request->expectsJson()
            ? response()->json([
                'success' => true,
                'message' => $message,
                'data' => [
                    'id' => $created->id,
                    'serial_number' => $created->serial_number,
                    'description' => $created->description,
                    'olt_id' => $olt->id,
                    'olt' => $olt->name,
                    'package' => $package->name,
                    'status' => $created->status,
                ],
            ], 201)
            : back()->with('success', $message);
    }

    public function retry(Request $request, OltProvisionRequest $provisionRequest): RedirectResponse|JsonResponse
    {
        abort_unless(in_array($provisionRequest->status, ['failed'], true), 409, 'Hanya permintaan gagal yang dapat diulang.');

        $matched = OltOntAutofind::where('olt_id', $provisionRequest->olt_id)->where('serial_number', $provisionRequest->serial_number)
            ->whereIn('status', ['pending', 'error'])
            ->where('last_seen_at', '>=', now()->subMinutes(2))
            ->orderByDesc('last_seen_at')
            ->get();
        $oltIds = $matched->pluck('olt_id')->unique();

        if ($oltIds->count() !== 1) {
            $message = $oltIds->isEmpty()
                ? 'ONT belum ditemukan kembali oleh AutoFind.'
                : 'SN ditemukan pada lebih dari satu OLT; retry dibatalkan.';
            return $request->expectsJson()
                ? response()->json(['success' => false, 'message' => $message], 409)
                : back()->withErrors(['provision' => $message]);
        }

        $ont = $matched->first();
        $provisionRequest->update([
            'status' => 'matched',
            'autofind_id' => $ont->id,
            'olt_id' => $provisionRequest->olt_id,
            'ont_id' => null,
            'last_error' => null,
        ]);
        ProcessAutoProvision::dispatch($provisionRequest->id)->onQueue('olt');
        AutoProvisionStatusUpdated::dispatch($provisionRequest->fresh(), 'Retry provisioning masuk antrean.');

        return $request->expectsJson()
            ? response()->json(['success' => true, 'message' => 'Retry provisioning masuk antrean.'])
            : back()->with('success', 'Retry provisioning masuk antrean.');
    }

    public function cancel(Request $request, OltProvisionRequest $provisionRequest): RedirectResponse|JsonResponse
    {
        if (!in_array($provisionRequest->status, ['waiting_autofind', 'failed'], true)) {
            return $request->expectsJson()
                ? response()->json(['success' => false, 'message' => 'Permintaan yang sudah matched/processing/completed tidak dapat dibatalkan.'], 409)
                : back()->withErrors(['provision' => 'Permintaan tidak dapat dibatalkan pada status ini.']);
        }

        $provisionRequest->update(['status' => 'cancelled']);
        AutoProvisionStatusUpdated::dispatch($provisionRequest->fresh(), 'Permintaan provisioning dibatalkan.');

        return $request->expectsJson()
            ? response()->json(['success' => true, 'message' => 'Permintaan dibatalkan.'])
            : back()->with('success', 'Permintaan dibatalkan.');
    }
}

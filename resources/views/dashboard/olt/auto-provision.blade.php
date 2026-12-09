<x-layouts.dashboard title="Auto Provision">
    <div class="mx-auto max-w-7xl space-y-5 px-4 py-5 text-sm text-gray-200">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-xl font-semibold text-white">Auto Provision ONT</h1>
                <p class="mt-1 text-xs text-gray-400">Daftarkan SN dan paket. JANETA akan menunggu AutoFind lalu memprovision otomatis.</p>
            </div>
            <span class="rounded-full border border-emerald-900 bg-emerald-950/50 px-3 py-1 text-xs text-emerald-300">AutoFind scheduler</span>
        </div>

        @if(session('success'))
            <div class="rounded-xl border border-emerald-800 bg-emerald-950/40 p-3 text-emerald-300">{{ session('success') }}</div>
        @endif
        @if($errors->has('provision'))
            <div class="rounded-xl border border-red-800 bg-red-950/40 p-3 text-red-300">{{ $errors->first('provision') }}</div>
        @endif

        <form method="POST" action="{{ route('auto-provision.store') }}" class="grid gap-3 rounded-xl border border-white/10 bg-[#17191d] p-4 md:grid-cols-4">
            @csrf
            <label class="text-xs text-gray-400 md:col-span-2">
                Serial Number ONT
                <input name="serial_number" value="{{ old('serial_number') }}" required minlength="8" maxlength="32" pattern="[A-Za-z0-9]+" placeholder="485754435423DCB1" class="mt-1 w-full rounded-lg border border-white/10 bg-[#0d0f12] px-3 py-2 font-mono text-sm uppercase text-white">
            </label>
            <label class="text-xs text-gray-400">
                Service Package
                <select name="package_id" required class="mt-1 w-full rounded-lg border border-white/10 bg-[#0d0f12] px-3 py-2 text-sm text-white">
                    <option value="">Pilih paket</option>
                    @foreach($packages as $package)
                        <option value="{{ $package->id }}" @selected(old('package_id') == $package->id)>
                            {{ $package->name }} · VLAN {{ $package->vlan_id }}
                        </option>
                    @endforeach
                </select>
            </label>
            <label class="text-xs text-gray-400">
                Customer ID (opsional)
                <input name="customer_id" value="{{ old('customer_id') }}" maxlength="32" pattern="[A-Za-z0-9_.-]+" placeholder="ID pelanggan / deskripsi" class="mt-1 w-full rounded-lg border border-white/10 bg-[#0d0f12] px-3 py-2 text-sm text-white">
            </label>
            <div class="md:col-span-4">
                <button class="rounded-lg bg-emerald-700 px-4 py-2 text-xs font-semibold text-white hover:bg-emerald-600">Simpan Permintaan</button>
            </div>
        </form>

        <div class="overflow-hidden rounded-xl border border-white/10 bg-[#17191d]">
            <div class="flex items-center justify-between border-b border-white/10 px-4 py-3">
                <div class="font-medium text-white">Daftar Permintaan Provisioning</div>
                <div id="provisionLiveNotice" class="text-[11px] text-emerald-400">● Menunggu pembaruan realtime</div>
                <div class="text-xs text-gray-500">{{ $requests->total() }} data</div>
            </div>
            <div class="overflow-x-auto">
                    <table class="w-full min-w-[900px] text-left text-xs">
                        <thead class="bg-black/20 text-gray-500">
                            <tr>
                                <th class="px-4 py-3">Serial Number</th>
                                <th class="px-4 py-3">Package</th>
                                <th class="px-4 py-3">OLT / ONT-ID</th>
                                <th class="px-4 py-3">Status</th>
                                <th class="px-4 py-3">Didaftarkan</th>
                                <th class="px-4 py-3">Keterangan / Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-white/5">
                            @if($requests->isEmpty())
                                <tr data-empty-row><td colspan="6" class="p-10 text-center text-sm text-gray-500">Belum ada permintaan provisioning.</td></tr>
                            @endif
                            @foreach($requests as $item)
                                <tr class="align-top" data-request-id="{{ $item->id }}">
                                    <td class="px-4 py-4 font-mono text-white">{{ $item->serial_number }}</td>
                                    <td class="px-4 py-4 text-gray-300">{{ $item->package?->name ?? '-' }}</td>
                                    <td class="px-4 py-4">
                                        <div>{{ $item->olt?->name ?? '-' }}</div>
                                        <div class="mt-1 text-gray-500">{{ $item->ont_id ? 'ONT-ID '.$item->ont_id : '-' }}</div>
                                    </td>
                                    <td class="px-4 py-4">
                                        <span data-status-pill class="rounded-full px-2 py-1 {{ $item->status === 'completed' ? 'bg-emerald-950 text-emerald-300' : (in_array($item->status, ['failed', 'cancelled']) ? 'bg-red-950 text-red-300' : ($item->status === 'processing' ? 'bg-sky-950 text-sky-300' : 'bg-amber-950 text-amber-300')) }}">{{ strtoupper(str_replace('_', ' ', $item->status)) }}</span>
                                    </td>
                                    <td class="px-4 py-4 text-gray-400">{{ $item->created_at?->format('d/m/Y H:i') }}</td>
                                    <td class="px-4 py-4">
                                        @if($item->last_error)<p class="mb-2 max-w-sm whitespace-normal text-red-300">{{ $item->last_error }}</p>@endif
                                        @if($item->status === 'failed')
                                            <div class="flex gap-2">
                                                <form method="POST" action="{{ route('auto-provision.retry', $item) }}">@csrf<button class="text-amber-300 hover:text-amber-200">Retry</button></form>
                                                <form method="POST" action="{{ route('auto-provision.cancel', $item) }}">@csrf<button class="text-gray-400 hover:text-white">Cancel</button></form>
                                            </div>
                                        @elseif($item->status === 'waiting_autofind')
                                            <form method="POST" action="{{ route('auto-provision.cancel', $item) }}">@csrf<button class="text-gray-400 hover:text-white">Cancel</button></form>
                                        @else
                                            <span class="text-gray-500">-</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if($requests->hasPages())
                    <div class="border-t border-white/10 px-4 py-3">{{ $requests->links() }}</div>
                @endif
        </div>
        <p class="text-xs leading-5 text-gray-500">Profile ID, GEM Port, dan VLAN selalu dibaca dari service package saat job berjalan. Jika SN ditemukan pada lebih dari satu OLT, JANETA menghentikan pencocokan dan menandai permintaan gagal untuk mencegah salah registrasi.</p>
    </div>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    const tableBody = document.querySelector('[data-request-table]') || document.querySelector('tbody');
    const notice = document.getElementById('provisionLiveNotice');
    if (!tableBody) return;

    const labels = {
        waiting_autofind: 'MENUNGGU AUTOFIND',
        matched: 'SN DITEMUKAN · ANTREAN',
        processing: 'PROVISIONING',
        completed: 'SELESAI',
        failed: 'GAGAL',
        cancelled: 'DIBATALKAN',
    };

    function makeCell(value, className = '') {
        const td = document.createElement('td');
        td.className = className;
        td.textContent = value || '-';
        return td;
    }

    function applyStatus(payload) {
        let row = tableBody.querySelector('[data-request-id="' + payload.id + '"]');

        if (!row) {
            tableBody.querySelector('[data-empty-row]')?.remove();
            row = document.createElement('tr');
            row.className = 'align-top';
            row.dataset.requestId = payload.id;
            row.append(
                makeCell(payload.serial_number, 'px-4 py-4 font-mono text-white'),
                makeCell(payload.package, 'px-4 py-4 text-gray-300'),
                makeCell(payload.olt || '-', 'px-4 py-4'),
                makeCell('', 'px-4 py-4'),
                makeCell(payload.created_at ? new Date(payload.created_at).toLocaleString() : '-', 'px-4 py-4 text-gray-400'),
                makeCell('', 'px-4 py-4')
            );
            tableBody.prepend(row);
        }

        const cells = row.querySelectorAll('td');
        if (payload.package) cells[1].textContent = payload.package;

        const oltCell = cells[2];
        oltCell.textContent = '';
        const oltName = document.createElement('div');
        oltName.textContent = payload.olt || '-';
        const ontId = document.createElement('div');
        ontId.className = 'mt-1 text-gray-500';
        ontId.textContent = payload.ont_id ? 'ONT-ID ' + payload.ont_id : '-';
        oltCell.append(oltName, ontId);

        const pill = document.createElement('span');
        pill.dataset.statusPill = '';
        pill.className = 'rounded-full px-2 py-1 ' +
            (payload.status === 'completed' ? 'bg-emerald-950 text-emerald-300' :
            (['failed', 'cancelled'].includes(payload.status) ? 'bg-red-950 text-red-300' :
            (payload.status === 'processing' ? 'bg-sky-950 text-sky-300' : 'bg-amber-950 text-amber-300')));
        pill.textContent = labels[payload.status] || String(payload.status || 'UNKNOWN').toUpperCase();
        cells[3].replaceChildren(pill);

        const detail = document.createElement('div');
        detail.className = payload.last_error ? 'max-w-sm whitespace-normal text-red-300' : 'text-gray-400';
        detail.textContent = payload.last_error || payload.message || 'Status diperbarui realtime.';
        cells[5].replaceChildren(detail);

        if (notice) {
            notice.textContent = '● Status diperbarui ' + new Date().toLocaleTimeString();
        }
    }

    if (window.Echo) {
        window.Echo.private('auto-provision')
            .listen('.AutoProvisionStatusUpdated', applyStatus);
    } else if (notice) {
        notice.textContent = 'Realtime belum terhubung · periksa koneksi Reverb';
        notice.classList.remove('text-emerald-400');
        notice.classList.add('text-amber-400');
    }

    window.addEventListener('beforeunload', () => {
        window.Echo?.leave('auto-provision');
    }, { once: true });
});
</script>
@endpush

</x-layouts.dashboard>

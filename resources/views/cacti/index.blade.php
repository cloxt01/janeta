<x-layouts.dashboard title="Cacti Monitoring">
    <div class="mx-auto max-w-7xl space-y-5">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <h1 class="text-xl font-semibold text-white">Cacti Monitoring</h1>
                <p class="mt-1 text-sm text-gray-400">Monitoring perangkat dan interface dari Cacti (read-only).</p>
            </div>
            <div class="text-xs text-gray-400">
                Sinkronisasi terakhir:
                <span class="text-gray-200">{{ $latestSync?->finished_at ? \Illuminate\Support\Carbon::parse($latestSync->finished_at)->format('d M Y H:i:s') : 'Belum ada' }}</span>
            </div>
        </div>

        <div class="grid gap-3 sm:grid-cols-3">
            <div class="rounded-xl border border-white/10 bg-white/[.03] p-4">
                <div class="text-xs text-gray-400">Devices</div>
                <div class="mt-2 text-2xl font-semibold text-white">{{ number_format($deviceCount) }}</div>
            </div>
            <div class="rounded-xl border border-white/10 bg-white/[.03] p-4">
                <div class="text-xs text-gray-400">Interfaces terdeteksi</div>
                <div class="mt-2 text-2xl font-semibold text-white">{{ number_format($interfaceCount) }}</div>
            </div>
            <div class="rounded-xl border border-white/10 bg-white/[.03] p-4">
                <div class="text-xs text-gray-400">Status sinkronisasi</div>
                <div class="mt-2 text-lg font-semibold {{ $latestSync?->status === 'success' ? 'text-emerald-400' : ($latestSync?->status === 'failed' ? 'text-red-400' : 'text-gray-200') }}">{{ ucfirst($latestSync?->status ?? 'Belum berjalan') }}</div>
            </div>
        </div>

        @if($latestSync?->message)
            <div class="rounded-lg border border-white/10 bg-white/[.03] px-4 py-3 text-sm text-gray-300">{{ $latestSync->message }}</div>
        @endif

        <div class="overflow-hidden rounded-xl border border-white/10">
            <div class="border-b border-white/10 px-4 py-3 text-sm font-semibold text-white">Daftar perangkat Cacti</div>
            <div class="overflow-x-auto">
                <table class="min-w-full text-left text-sm">
                    <thead class="bg-white/[.03] text-xs uppercase text-gray-400">
                        <tr><th class="px-4 py-3">Device</th><th class="px-4 py-3">Hostname</th><th class="px-4 py-3">IP / Host</th><th class="px-4 py-3">Status</th><th class="px-4 py-3">Last poll</th></tr>
                    </thead>
                    <tbody class="divide-y divide-white/10">
                        @forelse($devices as $device)
                            <tr class="text-gray-300">
                                <td class="px-4 py-3 font-medium text-white">{{ $device->description ?: 'Host #'.$device->cacti_host_id }}</td>
                                <td class="px-4 py-3">{{ $device->hostname ?: '—' }}</td>
                                <td class="px-4 py-3 font-mono text-xs">{{ $device->management_ip ?: '—' }}</td>
                                <td class="px-4 py-3">{{ $device->is_enabled ? 'Enabled' : 'Disabled' }}</td>
                                <td class="px-4 py-3">{{ $device->last_polled_at ?: '—' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-4 py-8 text-center text-gray-500">Belum ada perangkat. Aktifkan koneksi Cacti dan jalankan sinkronisasi.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="border-t border-white/10 px-4 py-3">{{ $devices->links() }}</div>
        </div>
    </div>
</x-layouts.dashboard>

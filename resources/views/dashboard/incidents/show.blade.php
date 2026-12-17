<x-layouts.dashboard title="Detail Incident #{{ $incident->id }}">
    <div class="incident-page">
        <a href="{{ route('incidents.index', ['status' => $incident->resolved_at ? 'resolved' : 'active']) }}" class="incident-back">
            <i data-lucide="arrow-left" class="h-4 w-4"></i>
            Kembali ke daftar incident
        </a>

        <section class="incident-card">
            <div class="flex flex-wrap items-start justify-between gap-4 px-5 py-5 sm:px-6">
                <div class="min-w-0">
                    <p class="incident-eyebrow">Monitoring / Incident #{{ $incident->id }}</p>
                    <h1 class="incident-title">{{ $incident->title ?: 'Incident #'.$incident->id }}</h1>
                    <p class="incident-description">{{ $incident->event_type ?? 'LOS' }} · {{ $ports->count() }} port terdampak · {{ $customers->count() }} ONT tercatat</p>
                    @if($incident->comment)
                        <p class="mt-2 text-[12px] text-[var(--jn-text-muted)]">{{ $incident->comment }}</p>
                    @endif
                </div>
                <span @class([
                    'incident-detail-status',
                    'is-active' => ! $incident->resolved_at,
                    'is-resolved' => (bool) $incident->resolved_at,
                ])>
                    {{ $incident->resolved_at ? 'Incident selesai' : 'Incident aktif' }}
                </span>
            </div>

            <div class="incident-detail-grid">
                <div class="incident-detail-metric">
                    <p class="incident-detail-label">Mulai</p>
                    <p class="incident-detail-value">{{ $incident->started_at?->format('d M Y H:i:s') ?? '—' }}</p>
                </div>
                <div class="incident-detail-metric">
                    <p class="incident-detail-label">Selesai</p>
                    <p class="incident-detail-value">{{ $incident->resolved_at?->format('d M Y H:i:s') ?? 'Belum pulih' }}</p>
                </div>
                <div class="incident-detail-metric">
                    <p class="incident-detail-label">Port terdampak</p>
                    <p class="incident-detail-value">{{ number_format($ports->count()) }} port</p>
                </div>
                <div class="incident-detail-metric">
                    <p class="incident-detail-label">Durasi</p>
                    <p class="incident-detail-value">{{ $durationLabel }}</p>
                </div>
            </div>

            @if($incident->resolved_at && $downCount > 0)
                <p class="border-t border-[var(--jn-border)] px-5 py-3 text-[11px] leading-relaxed text-[var(--jn-text-muted)] sm:px-6">
                    Incident selesai karena seluruh port sudah berada di bawah threshold masing-masing. Sebagian ONT masih tercatat down dan tidak otomatis dianggap pulih.
                </p>
            @endif
        </section>

        @if(session('success'))
            <div class="rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-600">{{ session('success') }}</div>
        @endif
        @if($errors->any())
            <div class="rounded-lg border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-500">{{ $errors->first() }}</div>
        @endif

        <section class="incident-card p-5 sm:p-6">
            <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 class="text-sm font-semibold text-[var(--jn-text-strong)]">Incident Workspace</h2>
                    <p class="mt-1 text-xs text-[var(--jn-text-muted)]">Status penanganan internal terpisah dari status pemulihan jaringan otomatis.</p>
                </div>
                <span class="rounded-full px-3 py-1 text-xs font-semibold {{ $incident->workflow_status === 'closed' ? 'bg-emerald-500/10 text-emerald-500' : 'bg-amber-500/10 text-amber-500' }}">
                    {{ ucfirst(str_replace('_', ' ', $incident->workflow_status ?? 'open')) }}
                </span>
            </div>

            @if(auth()->user()->hasPermission('incident.workflow.manage'))
                <form method="POST" action="{{ route('incidents.workflow.update', $incident) }}" class="grid gap-4">
                    @csrf @method('PUT')
                    <div class="grid gap-4 md:grid-cols-2">
                        <label class="grid gap-1 text-xs text-[var(--jn-text-muted)]">Judul incident
                            <input name="title" maxlength="180" value="{{ old('title', $incident->title) }}" class="rounded-lg border border-[var(--jn-border)] bg-[var(--jn-bg)] px-3 py-2 text-sm text-[var(--jn-text)]">
                        </label>
                        <label class="grid gap-1 text-xs text-[var(--jn-text-muted)]">Status penanganan
                            <select name="workflow_status" class="rounded-lg border border-[var(--jn-border)] bg-[var(--jn-bg)] px-3 py-2 text-sm text-[var(--jn-text)]">
                                @foreach(['open' => 'Open', 'investigating' => 'Investigating', 'monitoring' => 'Monitoring', 'closed' => 'Closed'] as $value => $label)
                                    <option value="{{ $value }}" @selected(old('workflow_status', $incident->workflow_status ?? 'open') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="grid gap-1 text-xs text-[var(--jn-text-muted)]">Klasifikasi
                            <select name="mark" class="rounded-lg border border-[var(--jn-border)] bg-[var(--jn-bg)] px-3 py-2 text-sm text-[var(--jn-text)]">
                                <option value="">Belum ditandai</option>
                                @foreach(['major' => 'Major', 'minor' => 'Minor', 'maintenance' => 'Maintenance', 'false_positive' => 'False positive'] as $value => $label)
                                    <option value="{{ $value }}" @selected(old('mark', $incident->mark) === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="grid gap-1 text-xs text-[var(--jn-text-muted)] md:col-span-2">Komentar / ringkasan incident
                            <textarea name="comment" rows="2" maxlength="5000" class="rounded-lg border border-[var(--jn-border)] bg-[var(--jn-bg)] px-3 py-2 text-sm text-[var(--jn-text)]">{{ old('comment', $incident->comment) }}</textarea>
                        </label>
                        <label class="grid gap-1 text-xs text-[var(--jn-text-muted)] md:col-span-2">Root cause
                            <textarea name="root_cause" rows="2" maxlength="5000" class="rounded-lg border border-[var(--jn-border)] bg-[var(--jn-bg)] px-3 py-2 text-sm text-[var(--jn-text)]">{{ old('root_cause', $incident->root_cause) }}</textarea>
                        </label>
                        <label class="grid gap-1 text-xs text-[var(--jn-text-muted)] md:col-span-2">Resolution notes
                            <textarea name="resolution_notes" rows="2" maxlength="5000" class="rounded-lg border border-[var(--jn-border)] bg-[var(--jn-bg)] px-3 py-2 text-sm text-[var(--jn-text)]">{{ old('resolution_notes', $incident->resolution_notes) }}</textarea>
                        </label>
                    </div>
                    <div class="flex justify-end"><button class="rounded-lg bg-[#164194] px-4 py-2 text-xs font-semibold text-white hover:bg-[#1D50AD]">Simpan perubahan</button></div>
                </form>
            @endif

            @if(auth()->user()->hasPermission('incident.assign'))
                <form method="POST" action="{{ route('incidents.assign', $incident) }}" class="mt-5 flex flex-wrap items-end gap-3 border-t border-[var(--jn-border)] pt-4">
                    @csrf @method('PUT')
                    <label class="grid min-w-[220px] flex-1 gap-1 text-xs text-[var(--jn-text-muted)]">PIC / penanggung jawab
                        <select name="assigned_to" class="rounded-lg border border-[var(--jn-border)] bg-[var(--jn-bg)] px-3 py-2 text-sm text-[var(--jn-text)]">
                            <option value="">Belum ditetapkan</option>
                            @foreach($assignees as $assignee)
                                <option value="{{ $assignee->id }}" @selected((string) $incident->assigned_to === (string) $assignee->id)>{{ $assignee->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <button class="rounded-lg border border-[var(--jn-border)] px-4 py-2 text-xs font-semibold text-[var(--jn-text-strong)]">Simpan PIC</button>
                </form>
            @endif

            <div class="mt-4 flex flex-wrap items-center justify-between gap-3 border-t border-[var(--jn-border)] pt-4">
                <div class="text-xs text-[var(--jn-text-muted)]">
                    @if($incident->reviewed_at)
                        Direview {{ $incident->reviewed_at->format('d M Y H:i') }}
                    @else
                        Belum direview
                    @endif
                </div>
                @if(auth()->user()->hasPermission('incident.review'))
                    <form method="POST" action="{{ route('incidents.review', $incident) }}">@csrf
                        <button class="rounded-lg border border-[var(--jn-border)] px-4 py-2 text-xs font-semibold text-[var(--jn-text-strong)]">Tandai reviewed</button>
                    </form>
                @endif
            </div>
        </section>

        <section class="incident-card p-5 sm:p-6">
            <div class="mb-4">
                <h2 class="text-sm font-semibold text-[var(--jn-text-strong)]">Catatan & komentar</h2>
                <p class="mt-1 text-xs text-[var(--jn-text-muted)]">Diskusi penanganan incident. Komentar dapat diedit oleh penulis atau Admin yang memiliki izin kelola.</p>
            </div>
            @if(auth()->user()->hasPermission('incident.comment'))
                <form method="POST" action="{{ route('incidents.comments.store', $incident) }}" class="mb-5 grid gap-2">
                    @csrf
                    <textarea name="body" rows="3" required maxlength="5000" placeholder="Tulis update penanganan, hasil pengecekan, atau informasi lapangan..." class="w-full rounded-lg border border-[var(--jn-border)] bg-[var(--jn-bg)] px-3 py-2 text-sm text-[var(--jn-text)]"></textarea>
                    @if(auth()->user()->hasPermission('incident.comment.manage'))
                        <label class="flex items-center gap-2 text-xs text-[var(--jn-text-muted)]"><input type="checkbox" name="is_internal" value="1"> Catatan internal</label>
                    @endif
                    <div class="flex justify-end"><button class="rounded-lg bg-[#164194] px-4 py-2 text-xs font-semibold text-white hover:bg-[#1D50AD]">Tambah komentar</button></div>
                </form>
            @endif
            <div class="grid gap-3">
                @forelse($comments as $item)
                    <article class="rounded-lg border border-[var(--jn-border)] p-3">
                        <div class="mb-2 flex flex-wrap items-center justify-between gap-2 text-xs">
                            <div class="font-semibold text-[var(--jn-text-strong)]">{{ $item->user_name ?: 'User dihapus' }}
                                <span class="ml-2 font-normal text-[var(--jn-text-muted)]">{{ \Illuminate\Support\Carbon::parse($item->created_at)->format('d M Y H:i') }}{{ $item->edited_at ? ' · diedit' : '' }}</span>
                                @if($item->is_internal)<span class="ml-2 rounded bg-amber-500/10 px-2 py-1 text-amber-500">Internal</span>@endif
                            </div>
                        </div>
                        @if(auth()->id() === $item->user_id || auth()->user()->hasPermission('incident.comment.manage'))
                            <form method="POST" action="{{ route('incidents.comments.update', [$incident, $item->id]) }}" class="grid gap-2">
                                @csrf @method('PUT')
                                <textarea name="body" rows="2" required maxlength="5000" class="w-full rounded-lg border border-[var(--jn-border)] bg-[var(--jn-bg)] px-3 py-2 text-sm text-[var(--jn-text)]">{{ $item->body }}</textarea>
                                <div class="flex justify-end gap-2">
                                    @if(auth()->user()->hasPermission('incident.comment.manage'))
                                        <button form="delete-comment-{{ $item->id }}" class="rounded-lg border border-red-500/30 px-3 py-1.5 text-xs text-red-500" onclick="return confirm('Hapus komentar ini?')">Hapus</button>
                                    @endif
                                    <button class="rounded-lg border border-[var(--jn-border)] px-3 py-1.5 text-xs text-[var(--jn-text-strong)]">Simpan edit</button>
                                </div>
                            </form>
                            @if(auth()->user()->hasPermission('incident.comment.manage'))
                                <form id="delete-comment-{{ $item->id }}" method="POST" action="{{ route('incidents.comments.destroy', [$incident, $item->id]) }}" class="hidden">@csrf @method('DELETE')</form>
                            @endif
                        @else
                            <p class="whitespace-pre-line text-sm text-[var(--jn-text)]">{{ $item->body }}</p>
                        @endif
                    </article>
                @empty
                    <p class="rounded-lg border border-dashed border-[var(--jn-border)] p-5 text-center text-xs text-[var(--jn-text-muted)]">Belum ada komentar pada incident ini.</p>
                @endforelse
            </div>
        </section>

        <section class="incident-card p-5 sm:p-6">
            <h2 class="mb-3 text-sm font-semibold text-[var(--jn-text-strong)]">Activity log</h2>
            <div class="grid gap-3">
                @forelse($activityLogs as $log)
                    <div class="flex gap-3 border-l-2 border-[var(--jn-border)] pl-3">
                        <div class="min-w-0 flex-1">
                            <p class="text-xs text-[var(--jn-text)]">{{ $log->description }}</p>
                            <p class="mt-1 text-[10px] text-[var(--jn-text-muted)]">{{ $log->user_name ?: 'System' }} · {{ \Illuminate\Support\Carbon::parse($log->created_at)->format('d M Y H:i:s') }}</p>
                        </div>
                    </div>
                @empty
                    <p class="text-xs text-[var(--jn-text-muted)]">Belum ada aktivitas manual.</p>
                @endforelse
            </div>
        </section>

        <section class="incident-card">
            <div class="incident-section-head">
                <div>
                    <h2 class="text-[13px] font-semibold text-[var(--jn-text-strong)]">Port terdampak</h2>
                    <p class="mt-1 text-[11px] text-[var(--jn-text-muted)]">Setiap port memiliki threshold dan waktu pemulihan sendiri.</p>
                </div>
                <span class="incident-muted-text">{{ $ports->count() }} port</span>
            </div>
            <div class="incident-table-wrap">
                <table class="incident-table">
                    <thead><tr><th>OLT</th><th>Frame / Slot / Port</th><th>Deskripsi</th><th>Threshold</th><th>ONT down</th><th>Mulai</th><th>Pulih</th><th>Status</th></tr></thead>
                    <tbody>
                        @forelse($ports as $port)
                            <tr>
                                <td class="incident-primary-text">{{ $port->olt_name }}</td>
                                <td>{{ $port->frame }}/{{ $port->slot }}/{{ $port->port }}</td>
                                <td>{{ $port->description ?: '—' }}</td>
                                <td>{{ $port->threshold }} ONT</td>
                                <td>{{ $port->down_count }}</td>
                                <td>{{ \Illuminate\Support\Carbon::parse($port->started_at)->format('d M Y H:i:s') }}</td>
                                <td>{{ $port->resolved_at ? \Illuminate\Support\Carbon::parse($port->resolved_at)->format('d M Y H:i:s') : '—' }}</td>
                                <td><span @class(['incident-status', 'is-resolved' => (bool) $port->resolved_at, 'is-active' => ! $port->resolved_at])>{{ $port->resolved_at ? 'Pulih' : 'Down' }}</span></td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="incident-empty">Belum ada port pada incident ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <section class="incident-card">
            <div class="incident-section-head">
                <div>
                    <h2 class="text-[13px] font-semibold text-[var(--jn-text-strong)]">Area terdampak</h2>
                    <p class="mt-1 text-[11px] text-[var(--jn-text-muted)]">Pemetaan pelanggan dari database Billing saat incident tercatat.</p>
                </div>
                <span class="incident-muted-text">{{ $areaImpacts->count() }} kelompok area</span>
            </div>
            <div class="incident-table-wrap">
                <table class="incident-table">
                    <thead>
                        <tr>
                            <th>Area</th>
                            <th>Sub-area / Cluster</th>
                            <th>Branch</th>
                            <th>Pelanggan</th>
                            <th>Down</th>
                            <th>Pulih</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($areaImpacts as $area)
                            <tr>
                                <td class="incident-primary-text">{{ $area->area_name }}</td>
                                <td>{{ $area->sub_area_name }}</td>
                                <td>{{ $area->branch_id ?: '—' }}</td>
                                <td class="tabular-nums">{{ number_format($area->total) }}</td>
                                <td class="tabular-nums">{{ number_format($area->down) }}</td>
                                <td class="tabular-nums">{{ number_format($area->recovered) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="incident-empty">Belum ada data area Billing untuk pelanggan pada incident ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <section class="incident-card">
            <div class="incident-section-head">
                <div>
                    <h2 class="text-[13px] font-semibold text-[var(--jn-text-strong)]">ONT terdampak</h2>
                    <p class="mt-1 text-[11px] text-[var(--jn-text-muted)]">Status pemulihan ONT dari seluruh port yang tergabung dalam insiden.</p>
                </div>
                <div class="flex flex-wrap gap-4 text-[11px] tabular-nums">
                    <span class="incident-muted-text">Down <b class="ml-1 font-semibold text-[var(--jn-text-strong)]">{{ number_format($downCount) }}</b></span>
                    <span class="incident-muted-text">Pulih <b class="ml-1 font-semibold text-[var(--jn-ok)]">{{ number_format($recoveredCount) }}</b></span>
                </div>
            </div>

            <div class="incident-table-wrap">
                <table class="incident-table incident-table--detail">
                    <thead>
                        <tr>
                            <th>Port</th>
                            <th>ONT ID</th>
                            <th>ID Pelanggan</th>
                            <th>Nama Pelanggan</th>
                            <th>Area / Cluster</th>
                            <th>Terpantau down</th>
                            <th>Pulih</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($customers as $customer)
                            <tr>
                                <td>{{ $customer->frame }}/{{ $customer->slot }}/{{ $customer->port }}</td>
                                <td class="tabular-nums incident-primary-text">{{ $customer->ont_id }}</td>
                                <td>{{ $customer->customer_id ?: '—' }}</td>
                                <td>{{ $customer->billing_fullname ?: '—' }}</td>
                                <td>{{ $customer->billing_area_name ?: '—' }}{{ $customer->billing_sub_area_name ? ' / ' . $customer->billing_sub_area_name : '' }}</td>
                                <td class="whitespace-nowrap incident-muted-text">{{ $customer->down_at->format('d M Y H:i:s') }}</td>
                                <td class="whitespace-nowrap incident-muted-text">{{ $customer->up_at?->format('d M Y H:i:s') ?? '—' }}</td>
                                <td>
                                    <span @class([
                                        'incident-status',
                                        'is-resolved' => (bool) $customer->up_at,
                                        'is-active' => ! $customer->up_at,
                                    ])>
                                        {{ $customer->up_at ? 'Pulih' : 'Down' }}
                                    </span>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="incident-empty">Belum ada data ONT untuk incident ini.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</x-layouts.dashboard>

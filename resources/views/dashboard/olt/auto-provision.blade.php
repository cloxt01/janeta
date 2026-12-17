<x-layouts.dashboard title="Auto Provision">
    <style>
        .provision-page {
            width:100%; max-width:1500px; margin:0 auto;
            display:grid; gap:18px; color:var(--jn-text);
        }
        .provision-header {
            display:flex; flex-wrap:wrap; align-items:flex-end; justify-content:space-between; gap:14px;
        }
        .provision-eyebrow {
            margin-bottom:8px; color:var(--jn-text-muted); font-size:10px;
            font-weight:700; letter-spacing:.12em; text-transform:uppercase;
        }
        .provision-title {
            margin:0; color:var(--jn-text-strong); font-size:25px;
            font-weight:700; letter-spacing:-.035em; line-height:1.15;
        }
        .provision-description {
            max-width:680px; margin-top:8px; color:var(--jn-text-muted);
            font-size:12px; line-height:1.7;
        }
        .provision-card {
            min-width:0; overflow:hidden; border:1px solid var(--jn-border);
            border-radius:16px; background:var(--jn-panel);
            box-shadow:0 8px 24px rgba(2,12,27,.035);
        }
        .provision-form {
            display:grid; grid-template-columns:minmax(0,2fr) minmax(210px,1fr) minmax(210px,1fr);
            gap:16px; padding:20px;
        }
        .provision-field { display:flex; min-width:0; flex-direction:column; gap:7px; }
        .provision-field label {
            color:var(--jn-text-muted); font-size:11px; font-weight:600;
        }
        .provision-field input,.provision-field select {
            width:100%; min-width:0; height:42px; padding:0 13px;
            border:1px solid var(--jn-line-input); border-radius:9px;
            color:var(--jn-text-strong); background:var(--jn-surface-2);
            font:inherit; font-size:12px; outline:none;
            transition:border-color .16s,box-shadow .16s,background .16s;
        }
        .provision-field input::placeholder { color:var(--jn-text-muted); opacity:1; }
        .provision-field input:focus,.provision-field select:focus {
            border-color:var(--jn-primary); box-shadow:0 0 0 3px var(--jn-primary-soft);
        }
        .provision-field select option { color:var(--jn-text-strong); background:var(--jn-panel); }
        .provision-form-actions { grid-column:1/-1; display:flex; justify-content:flex-start; padding-top:1px; }
        .provision-submit {
            display:inline-flex; min-height:40px; align-items:center; justify-content:center;
            gap:8px; padding:0 18px; border:1px solid var(--jn-primary);
            border-radius:9px; color:#fff; background:var(--jn-primary);
            font-size:12px; font-weight:650; cursor:pointer;
            transition:background .15s,border-color .15s,transform .15s;
        }
        .provision-submit:hover:not(:disabled) { background:var(--jn-primary-hover); border-color:var(--jn-primary-hover); }
        .provision-submit:active:not(:disabled) { background:var(--jn-primary-pressed); transform:translateY(1px); }
        .provision-submit:disabled { opacity:.55; cursor:not-allowed; }
        .provision-alert {
            padding:12px 15px; border:1px solid var(--jn-border); border-radius:11px;
            font-size:12px; line-height:1.6;
        }
        .provision-alert.is-success { color:var(--jn-ok); border-color:var(--jn-ok-border); background:var(--jn-ok-bg); }
        .provision-alert.is-error { color:var(--jn-danger); border-color:var(--jn-danger-border); background:var(--jn-danger-bg); }
        .provision-list-head {
            display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between;
            gap:12px; padding:16px 19px; border-bottom:1px solid var(--jn-border);
        }
        .provision-list-title { color:var(--jn-text-strong); font-size:13px; font-weight:650; }
        .provision-list-description { margin-top:4px; color:var(--jn-text-muted); font-size:11px; }
        .provision-list-meta { display:flex; flex-wrap:wrap; align-items:center; justify-content:flex-end; gap:10px; }
        .provision-last-update { color:var(--jn-text-muted); font-size:10px; white-space:nowrap; }
        .provision-total {
            display:inline-flex; min-height:27px; align-items:center; padding:0 10px;
            border:1px solid var(--jn-border); border-radius:999px;
            color:var(--jn-text-muted); background:var(--jn-surface-2);
            font-size:10px; font-weight:600; white-space:nowrap;
        }
        .provision-table-wrap { width:100%; overflow-x:auto; }
        .provision-table { width:100%; min-width:900px; border-collapse:collapse; text-align:left; }
        .provision-table th {
            padding:12px 16px; border-bottom:1px solid var(--jn-line);
            color:var(--jn-text-muted); background:var(--jn-surface-2);
            font-size:10px; font-weight:700; letter-spacing:.045em;
            text-transform:uppercase; white-space:nowrap;
        }
        .provision-table td {
            padding:15px 16px; border-bottom:1px solid var(--jn-line-soft);
            color:var(--jn-text); font-size:11px; vertical-align:top;
        }
        .provision-table tbody tr:last-child td { border-bottom:0; }
        .provision-table tbody tr:hover { background:var(--jn-panel-hover); }
        .provision-serial { color:var(--jn-text-strong)!important; font-weight:650; letter-spacing:.015em; }
        .provision-secondary { display:block; margin-top:4px; color:var(--jn-text-muted); font-size:10px; }
        .provision-status {
            display:inline-flex; min-height:24px; align-items:center; padding:3px 9px;
            border:1px solid transparent; border-radius:999px;
            font-size:9px; font-weight:750; letter-spacing:.035em; white-space:nowrap;
        }
        .provision-status.is-completed {
            color:#087443; background:#eaf7ef; border-color:#b8dec7;
        }
        .provision-status.is-matched {
            color:#164194; background:#edf4ff; border-color:#c7d9f6;
        }
        .provision-status.is-waiting {
            color:#946200; background:#fff7df; border-color:#f2d58a;
        }
        .provision-status.is-processing {
            color:#164194; background:#edf4ff; border-color:#c7d9f6;
        }
        .provision-status.is-failed {
            color:#b42335; background:#fff0f1; border-color:#f3c5cb;
        }
        .provision-status.is-cancelled {
            color:#64748b; background:#eef2f7; border-color:#dce4f0;
        }
        .provision-actions { display:flex; flex-wrap:wrap; align-items:center; gap:10px; }
        .provision-action {
            padding:0; border:0; color:var(--jn-text-muted); background:transparent;
            font-size:11px; font-weight:600; cursor:pointer;
        }
        .provision-action:hover { color:var(--jn-primary); text-decoration:underline; }
        .provision-action.is-retry { color:#a66a00; }
        .provision-action.is-retry:hover { color:#805000; }
        .provision-error { max-width:360px; margin-bottom:7px; color:var(--jn-danger); white-space:normal; line-height:1.5; }
        .provision-empty { padding:42px 18px!important; color:var(--jn-text-muted)!important; text-align:center; }
        .provision-footer {
            display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between;
            gap:12px; padding:13px 19px; border-top:1px solid var(--jn-border);
        }
        .provision-note {
            margin:0; color:var(--jn-text-muted); font-size:11px; line-height:1.7;
        }
        .provision-pagination { color:var(--jn-text-muted); }
        @media(max-width:900px) {
            .provision-form { grid-template-columns:repeat(2,minmax(0,1fr)); }
            .provision-field:first-child { grid-column:1/-1; }
        }
        @media(max-width:600px) {
            .provision-title { font-size:22px; }
            .provision-form { grid-template-columns:minmax(0,1fr); padding:15px; }
            .provision-field:first-child,.provision-form-actions { grid-column:auto; }
            .provision-form-actions,.provision-submit { width:100%; }
            .provision-list-head { align-items:flex-start; padding:14px 15px; }
            .provision-list-meta { width:100%; justify-content:flex-start; }
            .provision-footer { padding:12px 15px; }
        }
        :root[data-theme="dark"] .provision-status.is-completed {
            color:#4cd286; background:rgba(47,191,113,.12); border-color:rgba(47,191,113,.3);
        }
        :root[data-theme="dark"] .provision-status.is-matched {
            color:#8db7ff; background:rgba(22,65,148,.22); border-color:rgba(91,139,214,.35);
        }
        :root[data-theme="dark"] .provision-status.is-waiting {
            color:#e0b155; background:rgba(224,177,85,.12); border-color:rgba(224,177,85,.3);
        }
        :root[data-theme="dark"] .provision-status.is-processing {
            color:#8db7ff; background:rgba(22,65,148,.22); border-color:rgba(91,139,214,.35);
        }
        :root[data-theme="dark"] .provision-status.is-failed {
            color:#f08a8a; background:rgba(229,96,92,.12); border-color:rgba(229,96,92,.3);
        }
        :root[data-theme="dark"] .provision-status.is-cancelled {
            color:#a5b4c7; background:rgba(148,163,184,.1); border-color:rgba(148,163,184,.2);
        }
        :root[data-theme="dark"] .provision-action.is-retry { color:#e0b155; }
        :root[data-theme="dark"] .provision-action.is-retry:hover { color:#f5d28a; }
    </style>

    <div class="provision-page">
        <header class="provision-header">
            <div>
                <p class="provision-eyebrow">Network · OLT</p>
                <h1 class="provision-title">Auto Provision ONT</h1>
                <p class="provision-description">
                    Daftarkan serial number dan paket layanan. JANETA akan menunggu SN ditemukan oleh AutoFind, lalu memasukkan permintaan provisioning ke proses OLT secara otomatis.
                </p>
            </div>
            @include('layouts.partials.realtime-status')
        </header>

        @if(session('success'))
            <div class="provision-alert is-success" role="status">{{ session('success') }}</div>
        @endif
        @if($errors->has('provision'))
            <div class="provision-alert is-error" role="alert">{{ $errors->first('provision') }}</div>
        @endif

        <form method="POST" action="{{ route('auto-provision.store') }}" class="provision-card provision-form">
            @csrf

            <div class="provision-field">
                <label for="provision-serial">Serial Number ONT</label>
                <input id="provision-serial" name="serial_number" value="{{ old('serial_number') }}"
                       required minlength="8" maxlength="32" pattern="[A-Za-z0-9]+"
                       placeholder="485754435423DCB1" autocomplete="off" spellcheck="false"
                       class="font-mono uppercase">
            </div>

            <div class="provision-field">
                <label for="provision-package">Service Package / OLT</label>
                <select id="provision-package" name="package_id" required>
                    <option value="">Pilih paket</option>
                    @foreach($packages as $package)
                        <option value="{{ $package->id }}" @selected(old('package_id') == $package->id)>
                            {{ $package->name }} · {{ $package->olt?->name ?? 'OLT tidak tersedia' }} · Line {{ $package->ont_lineprofile_id }} · Service {{ $package->ont_srvprofile_id }} · GEM {{ $package->gemport }} · VLAN {{ $package->vlan_id }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="provision-field">
                <label for="provision-customer">Description ONT</label>
                <input id="provision-customer" name="description" value="{{ old('description') }}"
                       required maxlength="32" pattern="[A-Za-z0-9_. -]+"
                       placeholder="Contoh: PELANGGAN-ANDI-RT05" autocomplete="off">
            </div>

            <div class="provision-form-actions">
                <button type="submit" class="provision-submit">
                    <i data-lucide="plus-circle" class="h-4 w-4"></i>
                    Simpan Permintaan
                </button>
            </div>
        </form>


        <section class="provision-card">
            <div class="provision-list-head">
                <div>
                    <h2 class="provision-list-title">Konfigurasi Remote Provisioning</h2>
                    <p class="provision-list-description">Atur fitur tambahan per OLT. Service-port utama dari service package tetap dibuat dan tidak terpengaruh toggle di bawah.</p>
                </div>
            </div>
            <div class="grid gap-3 p-4">
                @forelse($remotePackages as $remotePackage)
                    <form method="POST" action="{{ route('auto-provision.remote-settings', $remotePackage->olt_id) }}"
                          class="rounded-xl border border-[var(--jn-border)] bg-[var(--jn-surface-2)] p-4">
                        @csrf
                        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <h3 class="text-sm font-semibold text-[var(--jn-text-strong)]">{{ $remotePackage->olt?->name ?? 'OLT #'.$remotePackage->olt_id }}</h3>
                                <p class="mt-1 text-[10px] text-[var(--jn-text-muted)]">Remote VLAN {{ $remotePackage->vlan_id }} · GEM Port {{ $remotePackage->gemport }}</p>
                            </div>
                            <button type="submit" class="provision-submit">Simpan Konfigurasi</button>
                        </div>
                        <div class="grid gap-3 md:grid-cols-3">
                            <label class="provision-field">
                                <span>VLAN Remote</span>
                                <input type="number" name="vlan_id" min="1" max="4094" required value="{{ old('vlan_id', $remotePackage->vlan_id) }}">
                            </label>
                            <label class="provision-field">
                                <span>GEM Port Remote</span>
                                <input type="number" name="gemport" min="1" required value="{{ old('gemport', $remotePackage->gemport) }}">
                            </label>
                            <label class="provision-field">
                                <span>Priority</span>
                                <input type="number" name="priority" min="0" max="7" required value="{{ old('priority', $remotePackage->priority) }}">
                            </label>
                        </div>
                        <input type="hidden" name="ip_mode" value="dhcp">
                        <div class="mt-4 flex flex-wrap gap-x-7 gap-y-3">
                            <label class="inline-flex items-center gap-2 text-xs text-[var(--jn-text)]">
                                <input type="hidden" name="ip_config_enabled" value="0">
                                <input type="checkbox" name="ip_config_enabled" value="1" @checked($remotePackage->ip_config_enabled) class="h-4 w-4 accent-[#164194]">
                                Aktifkan Remote IP Config (ont ipconfig)
                            </label>
                            <label class="inline-flex items-center gap-2 text-xs text-[var(--jn-text)]">
                                <input type="hidden" name="service_port_enabled" value="0">
                                <input type="checkbox" name="service_port_enabled" value="1" @checked($remotePackage->service_port_enabled) class="h-4 w-4 accent-[#164194]">
                                Aktifkan Remote Service-Port tambahan
                            </label>
                            <label class="inline-flex items-center gap-2 text-xs text-[var(--jn-text)]">
                                <input type="hidden" name="is_active" value="0">
                                <input type="checkbox" name="is_active" value="1" @checked($remotePackage->is_active) class="h-4 w-4 accent-[#164194]">
                                Aktifkan konfigurasi remote OLT ini
                            </label>
                        </div>
                    </form>
                @empty
                    <p class="p-5 text-center text-xs text-[var(--jn-text-muted)]">Belum ada konfigurasi remote OLT. Jalankan seeder OltRemotePackageSeeder untuk membuat konfigurasi awal.</p>
                @endforelse
            </div>
        </section>

        <section class="provision-card">
            <div class="provision-list-head">
                <div>
                    <h2 class="provision-list-title">Daftar Permintaan Provisioning</h2>
                    <p class="provision-list-description">Perubahan status permintaan diperbarui melalui koneksi realtime.</p>
                </div>

                <div class="provision-list-meta">
                    <span id="provisionLiveNotice" class="provision-last-update">Belum ada pembaruan baru</span>
                    <span class="provision-total">{{ number_format($requests->total()) }} data</span>
                </div>
            </div>

            <div class="provision-table-wrap">
                <table class="provision-table">
                    <thead>
                        <tr>
                            <th>Serial Number</th>
                            <th>Description</th>
                            <th>Package</th>
                            <th>OLT / ONT-ID</th>
                            <th>Status</th>
                            <th>Didaftarkan</th>
                            <th>Keterangan / Aksi</th>
                        </tr>
                    </thead>
                    <tbody data-request-table>
                        @forelse($requests as $item)
                            @php
                                $statusClass = match ($item->status) {
                                    'completed' => 'is-completed',
                                    'matched' => 'is-matched',
                                    'processing' => 'is-processing',
                                    'failed' => 'is-failed',
                                    'cancelled' => 'is-cancelled',
                                    default => 'is-waiting',
                                };
                            @endphp
                            <tr data-request-id="{{ $item->id }}">
                                <td class="provision-serial font-mono">{{ $item->serial_number }}</td>
                                <td>{{ $item->description ?? '—' }}</td>
                                <td>{{ $item->package?->name ?? '—' }}</td>
                                <td>
                                    {{ $item->olt?->name ?? '—' }}
                                    <span class="provision-secondary">{{ $item->ont_id ? 'ONT-ID '.$item->ont_id : 'ONT-ID belum tersedia' }}</span>
                                </td>
                                <td>
                                    <span data-status-pill class="provision-status {{ $statusClass }}">
                                        {{ strtoupper(str_replace('_', ' ', $item->status)) }}
                                    </span>
                                </td>
                                <td class="whitespace-nowrap">{{ $item->created_at?->format('d/m/Y H:i') ?? '—' }}</td>
                                <td>
                                    @if($item->last_error)
                                        <p class="provision-error">{{ $item->last_error }}</p>
                                    @endif

                                    @if($item->status === 'failed')
                                        <div class="provision-actions">
                                            <form method="POST" action="{{ route('auto-provision.retry', $item) }}">
                                                @csrf
                                                <button type="submit" class="provision-action is-retry">Retry</button>
                                            </form>
                                            <form method="POST" action="{{ route('auto-provision.cancel', $item) }}">
                                                @csrf
                                                <button type="submit" class="provision-action">Cancel</button>
                                            </form>
                                        </div>
                                    @elseif($item->status === 'waiting_autofind')
                                        <form method="POST" action="{{ route('auto-provision.cancel', $item) }}">
                                            @csrf
                                            <button type="submit" class="provision-action">Cancel</button>
                                        </form>
                                    @else
                                        <span class="provision-secondary">—</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr data-empty-row>
                                <td colspan="7" class="provision-empty">
                                    <i data-lucide="inbox" class="mx-auto mb-2 h-6 w-6"></i>
                                    Belum ada permintaan provisioning.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if($requests->hasPages())
                <div class="provision-footer">
                    <span class="provision-last-update">
                        Menampilkan {{ $requests->firstItem() }}–{{ $requests->lastItem() }} dari {{ number_format($requests->total()) }} permintaan
                    </span>
                    <div class="provision-pagination jn-pagination">{{ $requests->links('pagination::tailwind') }}</div>
                </div>
            @endif
        </section>

        <p class="provision-note">
            Profile ID, GEM Port, dan VLAN selalu dibaca dari service package saat job berjalan. Jika SN ditemukan pada lebih dari satu OLT, JANETA menghentikan pencocokan dan menandai permintaan gagal untuk mencegah salah registrasi.
        </p>
    </div>

    @push('scripts')
        <script>
            document.addEventListener('DOMContentLoaded', () => {
                const tableBody = document.querySelector('[data-request-table]');
                const packageSelect = document.getElementById('provision-package');
                if (packageSelect) packageSelect.disabled = false;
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

                const statusClass = (status) => ({
                    waiting_autofind: 'is-waiting',
                    matched: 'is-matched',
                    processing: 'is-processing',
                    completed: 'is-completed',
                    failed: 'is-failed',
                    cancelled: 'is-cancelled',
                }[status] || 'is-waiting');

                const retryUrlTemplate = @json(route('auto-provision.retry', ['provisionRequest' => '__ID__']));
                const cancelUrlTemplate = @json(route('auto-provision.cancel', ['provisionRequest' => '__ID__']));
                const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';

                function actionForm(label, url, className = '') {
                    const form = document.createElement('form');
                    form.method = 'POST';
                    form.action = url;

                    const token = document.createElement('input');
                    token.type = 'hidden';
                    token.name = '_token';
                    token.value = csrfToken;

                    const button = document.createElement('button');
                    button.type = 'submit';
                    button.className = 'provision-action ' + className;
                    button.textContent = label;

                    form.append(token, button);
                    return form;
                }

                function actionElements(payload) {
                    const wrapper = document.createElement('div');
                    wrapper.className = 'provision-actions';

                    const id = encodeURIComponent(String(payload.id));
                    const retryUrl = retryUrlTemplate.replace('__ID__', id);
                    const cancelUrl = cancelUrlTemplate.replace('__ID__', id);

                    if (payload.status === 'failed') {
                        wrapper.append(actionForm('Retry', retryUrl, 'is-retry'));
                        wrapper.append(actionForm('Cancel', cancelUrl));
                    } else if (payload.status === 'waiting_autofind') {
                        wrapper.append(actionForm('Cancel', cancelUrl));
                    }

                    return wrapper;
                }

                const formatDate = (value) => {
                    if (!value) return '—';
                    const date = new Date(value);
                    if (Number.isNaN(date.getTime())) return '—';
                    return new Intl.DateTimeFormat('id-ID', {
                        dateStyle: 'short',
                        timeStyle: 'short',
                    }).format(date);
                };

                function makeCell(value, className = '') {
                    const td = document.createElement('td');
                    td.className = className;
                    td.textContent = value || '—';
                    return td;
                }

                function applyStatus(payload) {
                    if (!payload?.id) return;

                    let row = tableBody.querySelector('[data-request-id="' + CSS.escape(String(payload.id)) + '"]');

                    if (!row) {
                        tableBody.querySelector('[data-empty-row]')?.remove();
                        row = document.createElement('tr');
                        row.dataset.requestId = payload.id;

                        row.append(
                            makeCell(payload.serial_number, 'provision-serial font-mono'),
                            makeCell(payload.description),
                            makeCell(payload.package),
                            makeCell(payload.olt || '—'),
                            makeCell(''),
                            makeCell(formatDate(payload.created_at), 'whitespace-nowrap'),
                            makeCell('')
                        );
                        tableBody.prepend(row);
                    }

                    const cells = row.querySelectorAll('td');
                    if (payload.serial_number) cells[0].textContent = payload.serial_number;
                    if (payload.description) cells[1].textContent = payload.description;
                    if (payload.package) cells[2].textContent = payload.package;

                    const oltCell = cells[3];
                    oltCell.replaceChildren();
                    oltCell.append(document.createTextNode(payload.olt || '—'));
                    const ontId = document.createElement('span');
                    ontId.className = 'provision-secondary';
                    ontId.textContent = payload.ont_id ? 'ONT-ID ' + payload.ont_id : 'ONT-ID belum tersedia';
                    oltCell.append(ontId);

                    const pill = document.createElement('span');
                    pill.dataset.statusPill = '';
                    pill.className = 'provision-status ' + statusClass(payload.status);
                    pill.textContent = labels[payload.status] || String(payload.status || 'UNKNOWN').toUpperCase();
                    cells[4].replaceChildren(pill);

                    const detailItems = [];
                    if (payload.last_error || payload.message) {
                        const detail = document.createElement('div');
                        detail.className = payload.last_error ? 'provision-error' : 'provision-last-update';
                        detail.textContent = payload.last_error || payload.message;
                        detailItems.push(detail);
                    }
                    const actions = actionElements(payload);
                    if (actions.childElementCount) detailItems.push(actions);
                    if (!detailItems.length) {
                        const empty = document.createElement('span');
                        empty.className = 'provision-secondary';
                        empty.textContent = '—';
                        detailItems.push(empty);
                    }
                    cells[6].replaceChildren(...detailItems);

                    if (notice) {
                        notice.textContent = 'Update terakhir ' + new Date().toLocaleTimeString('id-ID');
                    }
                }

                if (window.Echo) {
                    window.Echo.private('auto-provision')
                        .listen('.AutoProvisionStatusUpdated', applyStatus);
                } else {
                    console.warn('[JANETA] Laravel Echo belum tersedia untuk Auto Provision.');
                }

                window.addEventListener('beforeunload', () => {
                    window.Echo?.leave('auto-provision');
                }, { once: true });
            });
        </script>
    @endpush
</x-layouts.dashboard>

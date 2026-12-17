<x-layouts.dashboard title="Incident Availability">
    <style>
        .ia-page{display:grid;gap:16px;max-width:1500px;margin:0 auto;color:var(--jn-text)}
        .ia-head{display:flex;align-items:flex-start;justify-content:space-between;gap:16px;flex-wrap:wrap}
        .ia-kicker{font-size:11px;letter-spacing:.09em;text-transform:uppercase;color:var(--jn-muted)}
        .ia-title{margin-top:4px;font-size:23px;line-height:1.2;font-weight:650;color:var(--jn-text-strong)}
        .ia-subtitle{margin-top:6px;color:var(--jn-text-muted);font-size:12px}
        .ia-card{min-width:0;background:var(--jn-panel);border:1px solid var(--jn-border);border-radius:11px;overflow:hidden}
        .ia-card-head{display:flex;justify-content:space-between;align-items:center;gap:12px;padding:15px 17px;border-bottom:1px solid var(--jn-border)}
        .ia-card-title{font-size:13px;font-weight:650;color:var(--jn-text-strong)}
        .ia-card-sub{font-size:11px;color:var(--jn-text-muted);margin-top:3px}
        .ia-summary{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px}
        .ia-metric{padding:14px 15px;background:var(--jn-panel);border:1px solid var(--jn-border);border-radius:10px;min-width:0}
        .ia-metric-label{font-size:11px;color:var(--jn-text-muted);display:flex;align-items:center;gap:7px}
        .ia-dot{width:7px;height:7px;border-radius:50%;background:#64748b}
        .ia-dot.red{background:#ef626c}.ia-dot.green{background:#22c58b}.ia-dot.blue{background:#4f8ee8}.ia-dot.yellow{background:#e9b949}
        .ia-metric-value{font-size:23px;font-weight:680;letter-spacing:-.04em;margin-top:9px;color:var(--jn-text-strong);font-variant-numeric:tabular-nums}
        .ia-metric-foot{font-size:10px;color:var(--jn-text-muted);margin-top:2px}
        .ia-timeline{padding:16px 17px 14px}
        .ia-legend{display:flex;gap:14px;flex-wrap:wrap;font-size:10px;color:var(--jn-text-muted)}
        .ia-legend span{display:inline-flex;align-items:center;gap:6px}
        .ia-legend i{width:8px;height:8px;border-radius:2px;display:inline-block}
        .ia-axis{display:grid;grid-template-columns:repeat(13,minmax(0,1fr));margin:0 0 8px 112px;color:var(--jn-text-muted);font-size:9px}
        .ia-axis span:last-child{text-align:right}
        .ia-lanes{display:grid;gap:9px}
        .ia-lane{display:grid;grid-template-columns:100px minmax(0,1fr);gap:12px;align-items:center}
        .ia-lane-label{min-width:0}
        .ia-lane-name{font-size:10px;font-weight:600;color:var(--jn-text-strong);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
        .ia-lane-port{font-size:9px;color:var(--jn-text-muted);margin-top:2px}
        .ia-track{height:24px;position:relative;border:1px solid var(--jn-border);border-radius:5px;overflow:hidden;background:repeating-linear-gradient(to right,transparent 0,transparent calc(8.333% - 1px),var(--jn-border) calc(8.333% - 1px),var(--jn-border) 8.333%)}
        .ia-segment{position:absolute;top:4px;height:14px;min-width:4px;border-radius:3px;background:#e35d68;box-shadow:0 0 10px rgba(227,93,104,.18)}
        .ia-segment.ongoing{background:#e8bd42;box-shadow:0 0 10px rgba(232,189,66,.16)}
        .ia-segment.recovered{background:#22c58b;box-shadow:0 0 10px rgba(34,197,139,.2)}
        .ia-empty-timeline{padding:28px 10px;text-align:center;color:var(--jn-text-muted);font-size:12px;border:1px dashed var(--jn-border);border-radius:8px}
        .ia-period{display:flex;align-items:center;gap:5px;flex-wrap:wrap}
        .ia-period button{padding:7px 10px;border:1px solid var(--jn-border);border-radius:6px;background:transparent;color:var(--jn-text-muted);font-size:10px;white-space:nowrap;cursor:pointer}
        .ia-period button.active{background:var(--jn-accent-soft);border-color:var(--jn-accent);color:var(--jn-text-strong)}
        .ia-toolbar{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;padding:13px 16px}
        .ia-tabs{display:flex;gap:4px;align-items:center}
        .ia-tab{padding:7px 10px;border-radius:6px;font-size:11px;color:var(--jn-text-muted);border:1px solid transparent}
        .ia-tab.active{background:var(--jn-accent-soft);border-color:var(--jn-accent);color:var(--jn-text-strong)}
        .ia-search{display:flex;gap:7px}
        .ia-search input{height:34px;width:min(270px,55vw);padding:0 10px;border:1px solid var(--jn-border);border-radius:7px;background:var(--jn-bg);color:var(--jn-text);font-size:11px;outline:none}
        .ia-search button{height:34px;padding:0 12px;border:1px solid var(--jn-border);border-radius:7px;background:var(--jn-panel-hover);color:var(--jn-text);font-size:11px}
        .ia-table-wrap{overflow-x:auto}
        .ia-table{width:100%;border-collapse:collapse;min-width:760px}
        .ia-table th{padding:10px 13px;text-align:left;color:var(--jn-text-muted);font-size:10px;font-weight:550;white-space:nowrap;border-top:1px solid var(--jn-border);border-bottom:1px solid var(--jn-border)}
        .ia-table td{padding:12px 13px;border-bottom:1px solid var(--jn-border-soft);font-size:11px;vertical-align:middle}
        .ia-table tbody tr:hover{background:var(--jn-panel-hover)}
        .ia-primary{font-weight:600;color:var(--jn-text-strong)}
        .ia-muted{color:var(--jn-text-muted)}
        .ia-status{display:inline-flex;align-items:center;gap:6px;padding:4px 8px;border-radius:99px;font-size:10px;font-weight:600}
        .ia-status.active{background:rgba(232,189,66,.12);color:#e8bd42}
        .ia-status.resolved{background:rgba(34,197,139,.12);color:#22c58b}
        .ia-link{color:var(--jn-text-strong);font-weight:600}
        .ia-link:hover{color:var(--jn-accent)}
        .ia-empty{padding:34px!important;text-align:center;color:var(--jn-text-muted)}
        .ia-footer{display:flex;justify-content:space-between;align-items:center;gap:12px;padding:12px 15px;flex-wrap:wrap}
        .ia-audio-controls{display:flex;align-items:center;gap:8px;flex-wrap:wrap;padding:8px;background:var(--jn-bg);border:1px solid var(--jn-border);border-radius:10px;box-shadow:0 5px 18px rgba(0,0,0,.16)}
        .ia-audio-state{font-size:10px;color:var(--jn-text-muted);font-variant-numeric:tabular-nums;padding:0 5px;min-width:92px}
        .ia-audio-btn{height:38px;padding:0 15px;border:1px solid var(--jn-border);border-radius:8px;background:var(--jn-panel-hover);color:var(--jn-text-strong);font-size:11px;font-weight:800;letter-spacing:.025em;cursor:pointer;transition:background .15s,border-color .15s,box-shadow .15s,transform .15s}
        .ia-audio-btn:hover:not(:disabled){transform:translateY(-1px);filter:brightness(1.12)}
        .ia-audio-btn.is-enabled{background:rgba(34,197,139,.16);border:1px solid rgba(34,197,139,.75);color:#42e3a7;box-shadow:inset 0 0 0 1px rgba(34,197,139,.12),0 0 13px rgba(34,197,139,.12)}
        .ia-audio-btn.is-disabled{background:rgba(239,98,108,.13);border:1px solid rgba(239,98,108,.65);color:#ff858d}
        .ia-audio-ack{background:rgba(232,189,66,.14);border:1px solid rgba(232,189,66,.6);color:#f2ca61}
        .ia-audio-ack:disabled{opacity:.35;filter:grayscale(1)}
        .ia-audio-btn:disabled{cursor:not-allowed}
        .ia-alarm-active .ia-audio-state{color:#ff737d;font-weight:800}
        .ia-alarm-active .ia-audio-controls{border-color:rgba(239,98,108,.55);box-shadow:0 0 18px rgba(239,98,108,.12)}
        @media(max-width:650px){.ia-audio-controls{width:100%;justify-content:flex-start}.ia-audio-state{flex-basis:100%;padding:2px 5px}}

        @media(max-width:850px){.ia-summary{grid-template-columns:repeat(2,minmax(0,1fr))}.ia-axis{margin-left:0}.ia-lane{grid-template-columns:82px minmax(0,1fr);gap:8px}}
        @media(max-width:520px){.ia-title{font-size:20px}.ia-summary{gap:7px}.ia-metric{padding:11px}.ia-metric-value{font-size:20px}.ia-timeline{padding:13px 11px}.ia-lane{grid-template-columns:72px minmax(0,1fr)}.ia-axis{font-size:8px}}
    </style>

    @php
        $impactHours = intdiv((int) $timelineImpactSeconds, 3600);
        $impactMinutes = intdiv(((int) $timelineImpactSeconds % 3600), 60);
        $timelineActive = $timelineIncidents->whereNull('resolved_at')->count();
        $timelineResolved = $timelineIncidents->whereNotNull('resolved_at')->count();
    @endphp

    <div class="ia-page" data-active-incidents="@json($activeIncidentIds)">
        <header class="ia-head">
            <div>
                <p class="ia-kicker">Network Intelligence · Monitoring</p>
                <h1 class="ia-title">Incident Availability</h1>
                <p class="ia-subtitle">Timeline insiden terkorelasi berdasarkan status ONT Summary · {{ $periodLabel }} terakhir.</p>
            </div>
            <div class="ia-legend" style="align-self:center">
                <span><i style="background:#e35d68"></i> Impacting</span>
                <span><i style="background:#e8bd42"></i> Ongoing</span>
                <span><i style="background:#22c58b"></i> Recovered</span>
            </div>

            <div class="ia-audio-controls" aria-label="Incident alarm controls">
                <span class="ia-audio-state" data-ia-audio-count aria-live="polite">No active alarm</span>
                <button type="button" class="ia-audio-btn" data-ia-audio-toggle aria-pressed="true">♫ Alarm ON</button>
                <button type="button" class="ia-audio-btn ia-audio-ack" data-ia-audio-ack disabled>ACK / Silence</button>
            </div>
        </header>

        <section class="ia-summary" aria-label="Incident summary">
            <div class="ia-metric">
                <div class="ia-metric-label"><i class="ia-dot red"></i> Impacting duration</div>
                <div class="ia-metric-value">{{ $impactHours }}<span style="font-size:13px">h</span> {{ $impactMinutes }}<span style="font-size:13px">m</span></div>
                <div class="ia-metric-foot">Akumulasi durasi insiden dalam {{ $periodLabel }}</div>
            </div>
            <div class="ia-metric">
                <div class="ia-metric-label"><i class="ia-dot yellow"></i> Ongoing</div>
                <div class="ia-metric-value">{{ number_format($timelineActive) }}</div>
                <div class="ia-metric-foot">Incident aktif pada rentang waktu</div>
            </div>
            <div class="ia-metric">
                <div class="ia-metric-label"><i class="ia-dot green"></i> Recovered</div>
                <div class="ia-metric-value">{{ number_format($timelineResolved) }}</div>
                <div class="ia-metric-foot">Incident pulih pada rentang waktu</div>
            </div>
            <div class="ia-metric">
                <div class="ia-metric-label"><i class="ia-dot blue"></i> Total events</div>
                <div class="ia-metric-value">{{ number_format($timelineIncidents->count()) }}</div>
                <div class="ia-metric-foot">Insiden terkorelasi</div>
            </div>
        </section>

        <section class="ia-card">
            <div class="ia-card-head">
                <div>
                    <h2 class="ia-card-title">Availability timeline</h2>
                    <p class="ia-card-sub">{{ $timelineStart->format('d M Y H:i') }} — {{ $timelineEnd->format('d M Y H:i') }} · {{ $periodLabel }}</p>
                </div>
                <form method="GET" action="{{ route('incidents.index') }}" class="ia-period" aria-label="Timeline period">
                    <input type="hidden" name="status" value="{{ $status }}">
                    @if($search !== '')<input type="hidden" name="q" value="{{ $search }}">@endif
                    @foreach([30 => '30m', 60 => '1h', 180 => '3h', 360 => '6h', 720 => '12h', 1440 => '24h', 4320 => '3d', 10080 => '7d', 43200 => '30d', 259200 => '6mo', 525600 => '1y'] as $minutes => $label)
                        <button type="submit" name="period" value="{{ $minutes }}" @class(['active' => $period === $minutes])>{{ $label }}</button>
                    @endforeach
                </form>
            </div>
            <div class="ia-timeline">
                @if($timelineIncidents->isEmpty())
                    <div class="ia-empty-timeline">Belum ada incident pada rentang waktu ini.</div>
                @else
                    <div class="ia-axis">
                        @for($tick = 0; $tick <= 6; $tick++)
                            <span>{{ $timelineStart->copy()->addSeconds((int) (($timelineEnd->getTimestamp() - $timelineStart->getTimestamp()) * $tick / 6))->format($period <= 1440 ? 'H:i' : ($period <= 10080 ? 'd M H:i' : 'd M')) }}</span>
                        @endfor
                    </div>
                    <div class="ia-lanes">
                        @foreach($timelineIncidents as $event)
                            <div class="ia-lane">
                                <div class="ia-lane-label">
                                    <div class="ia-lane-name">{{ $event->title ?: 'Incident #'.$event->id }}</div>
                                    <div class="ia-lane-port">Incident #{{ $event->id }}</div>
                                </div>
                                <div class="ia-track" title="Incident #{{ $event->id }} · {{ $event->timeline_duration }}">
                                    <a href="{{ route('incidents.show', $event->id) }}"
                                       class="ia-segment {{ $event->resolved_at ? 'recovered' : 'ongoing' }}"
                                       style="left:{{ number_format($event->timeline_left, 3, '.', '') }}%;width:{{ number_format($event->timeline_width, 3, '.', '') }}%"
                                       aria-label="Incident #{{ $event->id }} {{ $event->resolved_at ? 'recovered' : 'ongoing' }}"></a>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </section>

        <section class="ia-card">
            <div class="ia-card-head">
                <div>
                    <h2 class="ia-card-title">Event list</h2>
                    <p class="ia-card-sub">Daftar incident mass offline yang tercatat.</p>
                </div>
                <span class="ia-card-sub">Showing {{ $incidents->count() }} of {{ number_format($incidents->total()) }} events</span>
            </div>
            <div class="ia-toolbar">
                <nav class="ia-tabs" aria-label="Filter status incident">
                    @foreach(['active' => 'Active', 'resolved' => 'Recovered', 'all' => 'All events'] as $value => $label)
                        <a href="{{ route('incidents.index', ['status' => $value, 'q' => $search ?: null, 'period' => $period]) }}"
                           @class(['ia-tab', 'active' => $status === $value])>{{ $label }}</a>
                    @endforeach
                </nav>
                <form method="GET" action="{{ route('incidents.index') }}" class="ia-search">
                    <input type="hidden" name="status" value="{{ $status }}">
                    <input type="hidden" name="period" value="{{ $period }}">
                    <input name="q" value="{{ $search }}" placeholder="Search OLT, port, customer or ID" autocomplete="off">
                    <button type="submit">Search</button>
                </form>
            </div>
            <div class="ia-table-wrap">
                <table class="ia-table">
                    <thead>
                        <tr>
                            <th>Impacting</th>
                            <th>Time / Date</th>
                            <th>Event details</th>
                            <th>Comment</th>
                            <th>Duration</th>
                            <th>Status</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($incidents as $incident)
                            <tr>
                                <td><span class="ia-status active">⚠ {{ $incident->ports->count() }} port</span></td>
                                <td class="ia-muted whitespace-nowrap">{{ $incident->started_at?->format('H:i | d M Y') ?? '—' }}</td>
                                <td>
                                    <div class="ia-primary">{{ $incident->title ?: 'Incident #'.$incident->id }}</div>
                                    <div class="ia-muted" style="margin-top:3px">
                                        @foreach($incident->ports as $port)
                                            <span>{{ $port->olt_name }} {{ $port->frame }}/{{ $port->slot }}/{{ $port->port }}</span>@if(!$loop->last), @endif
                                        @endforeach
                                    </div>
                                </td>
                                <td class="ia-muted">{{ $incident->comment ?: '—' }}</td>
                                <td class="ia-muted whitespace-nowrap">{{ $incident->duration_label }}</td>
                                <td>
                                    <span class="ia-status {{ $incident->resolved_at ? 'resolved' : 'active' }}">
                                        {{ $incident->resolved_at ? 'Recovered' : 'Ongoing' }}
                                    </span>
                                </td>
                                <td><a class="ia-link whitespace-nowrap" href="{{ route('incidents.show', $incident) }}">Details →</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="ia-empty">Tidak ada incident untuk filter ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($incidents->hasPages())
                <div class="ia-footer">
                    <p class="ia-card-sub">{{ $incidents->firstItem() }}–{{ $incidents->lastItem() }} dari {{ number_format($incidents->total()) }} events</p>
                    <div class="jn-pagination">{{ $incidents->onEachSide(1)->links('pagination::tailwind') }}</div>
                </div>
            @endif
        </section>
    </div>
</x-layouts.dashboard>

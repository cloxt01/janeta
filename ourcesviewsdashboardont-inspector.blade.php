[1mdiff --cc resources/views/dashboard/ont-inspector.blade.php[m
[1mindex 479cf0f,931b2dd..0000000[m
[1m--- a/resources/views/dashboard/ont-inspector.blade.php[m
[1m+++ b/resources/views/dashboard/ont-inspector.blade.php[m
[36m@@@ -29,18 -29,12 +29,18 @@@[m
          .oi-table a{color:#eee;text-decoration:none;font-weight:600}[m
          .oi-table a:hover{color:var(--jn-green)}[m
          .oi-table small{display:block;margin-top:3px;color:#858585;font-size:11px}[m
[31m-         .oi-state{display:inline-flex;align-items:center;gap:7px}[m
[32m+         .oi-optical{font-variant-numeric:tabular-nums;font-weight:600}.oi-optical.rx{color:#55c7ff}.oi-optical.tx{color:#c4a5ff}.oi-optical-na{color:#777;font-weight:400}.oi-state{display:inline-flex;align-items:center;gap:7px}[m
          .oi-state:before{content:'';width:7px;height:7px;border-radius:50%;background:#e5605c}[m
          .oi-state.online:before{background:#2fbf71;box-shadow:0 0 0 3px rgba(47,191,113,.13)}[m
[32m +        .oi-pill{display:inline-flex;padding:4px 8px;border:1px solid rgba(255,255,255,.1);border-radius:99px;color:#bbb;font-size:11px}[m
[32m +        .oi-pill.active{color:#55d895;border-color:rgba(47,191,113,.25);background:rgba(47,191,113,.08)}[m
[32m +        .oi-pill.warn{color:#f0bd70;border-color:rgba(240,189,112,.2);background:rgba(240,189,112,.07)}[m
          .oi-pagination{display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;padding:13px 17px;color:#888;font-size:12px}[m
[31m -        .oi-pagination nav{display:flex;gap:5px}[m
[31m -        .oi-pagination a,.oi-pagination span{padding:5px 9px;border:1px solid var(--jn-border);border-radius:6px;color:#ccc;text-decoration:none}[m
[32m +        .oi-section-title{padding:13px 17px 0;color:#eee;font-size:13px;font-weight:600}[m
[32m +        .oi-stat{display:flex;justify-content:space-between;gap:10px;padding:7px 0;color:#aaa;font-size:12px;border-bottom:1px solid rgba(255,255,255,.05);text-decoration:none}[m
[32m +        .oi-stat:last-child{border:0}[m
[32m +        @media(max-width:1100px){.oi-filter{grid-template-columns:repeat(2,minmax(0,1fr))}.oi-filter input[type=search]{grid-column:1/-1}}[m
[32m +        @media(max-width:560px){.oi-filter{grid-template-columns:1fr}.oi-filter input[type=search]{grid-column:auto}}[m
      </style>[m
  [m
      <div class="oi-head">[m
[36m@@@ -124,33 -93,20 +124,37 @@@[m
  [m
          <div class="oi-table-wrap">[m
              <table class="oi-table">[m
[32m++<<<<<<< HEAD[m
[32m +                <thead><tr><th>Pelanggan / Customer ID</th><th>Billing</th><th>SN</th><th>OLT / Posisi</th><th>Vendor / Model</th><th>Status ONT</th><th>Down Cause</th><th>Jarak</th><th>Update</th></tr></thead>[m
[32m++=======[m
[32m+                 <thead><tr><th>Customer / SN</th><th>OLT / Posisi</th><th>Vendor / Model</th><th>Status</th><th>Last down cause</th><th>RX Power</th><th>TX Power</th><th>Jarak</th><th>Diperbarui</th></tr></thead>[m
[32m++>>>>>>> c2356096a295eb9f2fa100611d114fc4cee511b6[m
                  <tbody>[m
                      @forelse($onts as $ont)[m
[32m +                        @php[m
[32m +                            $cause = trim((string) $ont->last_down_cause);[m
[32m +                            $state = strtolower((string) $ont->run_state);[m
[32m +                            $isDying = $state === 'offline' && preg_match('/\bdying[\s-]*gasp\b/i', $cause);[m
[32m +                            $isLos = $state === 'offline' && preg_match('/\b(?:los|losi|lofi|lob|lobi)\b/i', $cause);[m
[32m +                        @endphp[m
                          <tr>[m
[31m -                            <td><a href="{{ $detail($ont) }}">{{ $ont->customer_name ?: $ont->serial_number }}</a><small>{{ $ont->customer_id ?: $ont->serial_number }}</small></td>[m
[32m +                            <td><a href="{{ $detail($ont) }}">{{ $ont->billing_fullname ?: $ont->customer_name ?: 'Tanpa nama' }}</a><small>{{ $ont->customer_id ?: 'Customer ID kosong' }}</small></td>[m
[32m +                            <td>[m
[32m +                                @if($ont->billing_status)[m
[32m +                                    <span class="oi-pill {{ $ont->billing_status === 'Active' ? 'active' : ($ont->billing_status === 'Dismantle' ? 'warn' : '') }}">{{ $ont->billing_status }}</span>[m
[32m +                                @else[m
[32m +                                    <span class="oi-pill">Tidak ditemukan</span>[m
[32m +                                @endif[m
[32m +                            </td>[m
[32m +                            <td>{{ $ont->serial_number ?: '—' }}</td>[m
                              <td>{{ $ont->olt?->name ?? '—' }}<small>{{ $ont->frame }}/{{ $ont->slot }}/{{ $ont->port }} · ID {{ $ont->ont_id }}{{ $ont->port_description ? ' · '.$ont->port_description : '' }}</small></td>[m
                              <td>{{ $ont->ont_vendor ?: '—' }}<small>{{ $ont->ont_model ?: '—' }}</small></td>[m
[31m -                            <td><span class="oi-state {{ strtolower((string) $ont->run_state) === 'online' ? 'online' : '' }}">{{ $ont->run_state ?: 'Unknown' }}</span></td>[m
[32m +                            <td><span class="oi-state {{ $state === 'online' ? 'online' : '' }}">{{ $ont->run_state ?: 'Unknown' }}</span></td>[m
                              <td>[m
[31m -                                @php $cause = trim((string) $ont->last_down_cause); @endphp[m
[31m -                                @if(strtolower((string) $ont->run_state) === 'offline' && preg_match('/\bdying[\s-]*gasp\b/i', $cause))[m
[32m +                                @if($isDying)[m
                                      <span class="text-orange-300">Dying Gasp</span>[m
[31m -                                @elseif(strtolower((string) $ont->run_state) === 'offline' && preg_match('/\b(?:los|losi|lofi|lob|lobi)\b/i', $cause))[m
[31m -                                    <span class="text-slate-400" title="{{ $cause }}">LOS · log</span>[m
[32m +                                @elseif($isLos)[m
[32m +                                    <span class="oi-muted" title="{{ $cause }}">LOS</span>[m
                                  @else[m
                                      <span class="oi-muted">{{ $cause !== '' ? $cause : '—' }}</span>[m
                                  @endif[m
[36m@@@ -159,7 -117,7 +165,11 @@@[m
                              <td>{{ $ont->last_scraped_at?->diffForHumans() ?? '—' }}</td>[m
                          </tr>[m
                      @empty[m
[32m++<<<<<<< HEAD[m
[32m +                        <tr><td colspan="9" class="oi-muted">Tidak ada ONT yang cocok dengan filter.</td></tr>[m
[32m++=======[m
[32m+                         <tr><td colspan="9" class="oi-muted">Tidak ada ONT yang cocok.</td></tr>[m
[32m++>>>>>>> c2356096a295eb9f2fa100611d114fc4cee511b6[m
                      @endforelse[m
                  </tbody>[m
              </table>[m

@extends('admin.layouts.app')

@section('title', 'Linimasa Sales')

@push('head')
  <link rel="stylesheet" href="{{ asset('vendor/leaflet/leaflet.css') }}">
  <style>
    .timeline-grid {
      display: grid;
      grid-template-columns: minmax(0, 1.35fr) minmax(0, 1fr);
      gap: 16px;
      align-items: start;
    }
    @media (max-width: 980px) {
      .timeline-grid {
        grid-template-columns: 1fr;
      }
    }
    .timeline-map-wrap {
      position: relative;
      height: 460px;
      width: 100%;
      border-radius: 0 0 var(--radius-lg) var(--radius-lg);
      overflow: hidden;
      background: var(--surface-inset);
    }
    @media (max-width: 640px) {
      .timeline-map-wrap {
        height: 320px;
      }
    }
    html.dark #salesRouteMap .leaflet-tile-pane {
      filter: invert(100%) hue-rotate(180deg) brightness(92%) contrast(90%);
    }
    html.dark .leaflet-popup-content-wrapper,
    html.dark .leaflet-popup-tip {
      background: var(--surface-card);
      color: var(--text-primary);
    }
    .route-pin {
      display: flex;
      align-items: center;
      justify-content: center;
      width: 26px;
      height: 26px;
      border-radius: 999px;
      color: #FFFFFF;
      font-size: 11px;
      font-weight: 700;
      border: 2px solid #FFFFFF;
      box-shadow: 0 2px 6px rgba(15, 23, 42, 0.35);
    }
    .tl-list {
      list-style: none;
      margin: 0;
      padding: 14px 18px;
      max-height: 520px;
      overflow-y: auto;
    }
    .tl-item {
      position: relative;
      display: grid;
      grid-template-columns: 48px 18px minmax(0, 1fr);
      gap: 10px;
      padding-bottom: 16px;
    }
    .tl-item:last-child {
      padding-bottom: 2px;
    }
    .tl-item:not(:last-child)::before {
      content: '';
      position: absolute;
      left: 66px;
      top: 16px;
      bottom: 0;
      width: 2px;
      background: var(--border-default);
    }
    .tl-time {
      font-size: 12px;
      font-weight: 600;
      color: var(--text-muted);
      text-align: right;
      padding-top: 2px;
      font-variant-numeric: tabular-nums;
    }
    .tl-node {
      display: flex;
      justify-content: center;
      padding-top: 4px;
      position: relative;
      z-index: 1;
    }
    .tl-dot {
      width: 10px;
      height: 10px;
      border-radius: 999px;
      border: 2px solid var(--surface-card);
      box-shadow: 0 0 0 1px var(--border-strong);
    }
    .tl-body {
      min-width: 0;
    }
    .tl-title-row {
      display: flex;
      align-items: baseline;
      justify-content: space-between;
      gap: 8px;
      flex-wrap: wrap;
    }
    .tl-title {
      font-size: 13px;
      font-weight: 600;
      color: var(--text-primary);
    }
    .tl-amount {
      font-size: 12px;
      font-weight: 700;
      color: var(--status-success-text);
      font-variant-numeric: tabular-nums;
    }
    .tl-desc {
      margin-top: 2px;
      font-size: 12px;
      color: var(--text-body);
      line-height: 1.45;
      overflow-wrap: anywhere;
    }
    .tl-meta {
      margin-top: 5px;
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      gap: 8px;
      font-size: 11px;
      color: var(--text-muted);
    }
    .status-dot-inline {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      font-size: 12px;
      font-weight: 600;
    }
    .status-dot-inline::before {
      content: '';
      width: 8px;
      height: 8px;
      border-radius: 999px;
      background: var(--dot-color, var(--text-muted));
    }
    .map-legend {
      display: flex;
      flex-wrap: wrap;
      gap: 10px;
      font-size: 11px;
      color: var(--text-muted);
      padding: 10px 16px;
      border-top: 1px solid var(--border-default);
      background: var(--surface-inset);
    }
    .map-legend-item {
      display: inline-flex;
      align-items: center;
      gap: 5px;
    }
    .map-legend-swatch {
      width: 9px;
      height: 9px;
      border-radius: 999px;
      display: inline-block;
    }
  </style>
@endpush

@section('content')
  @php
    $eventColors = [
      'shift_start' => '#16A34A',
      'shift_end' => '#475569',
      'location_ping' => '#64748B',
      'checkin' => '#2563EB',
      'deviation_checkin' => '#D97706',
      'checkin_cancel' => '#94A3B8',
      'order' => '#15803D',
      'payment' => '#0F766E',
      'return' => '#DC2626',
      'new_store' => '#7C3AED',
    ];
    $shiftStatusMeta = [
      'active' => ['label' => 'Sedang Perjalanan', 'color' => '#16A34A', 'text' => 'var(--status-success-text)'],
      'ended' => ['label' => 'Selesai', 'color' => '#2563EB', 'text' => 'var(--accent-default)'],
      'auto_closed' => ['label' => 'Ditutup 18:00', 'color' => '#D97706', 'text' => 'var(--status-warning-text)'],
      'none' => ['label' => 'Belum Mulai', 'color' => '#94A3B8', 'text' => 'var(--text-muted)'],
    ];
  @endphp

  <div class="page-header">
    <div>
      <h1 class="page-title">Linimasa Perjalanan Sales</h1>
      <p class="page-subtitle">Pantau rute kunjungan, posisi terakhir, deviasi, dan aktivitas lapangan secara kronologis ({{ $selectedDateLabel }} &middot; jam kerja 08:30–18:00 WIB).</p>
    </div>
    @if ($selectedSales)
      <a href="{{ route('admin.timeline.index', ['date' => $selectedDate]) }}" class="btn btn-outline">Kembali ke Ringkasan Tim</a>
    @endif
  </div>

  {{-- Filter Bar --}}
  <form method="GET" action="{{ route('admin.timeline.index') }}" class="toolbar" role="search">
    <label for="sales-filter" class="sr-only">Pilih sales</label>
    <select id="sales-filter" name="sales_id" class="select" style="max-width:240px;" data-auto-submit>
      <option value="">Semua Sales (Ringkasan Tim)</option>
      @foreach ($salesUsers as $sales)
        <option value="{{ $sales->id }}" {{ (string) $selectedSalesId === (string) $sales->id ? 'selected' : '' }}>
          {{ $sales->name }}
        </option>
      @endforeach
    </select>
    <label for="date-filter" class="sr-only">Pilih tanggal</label>
    <input id="date-filter" type="date" name="date" value="{{ $selectedDate }}" class="input tabular" style="max-width:170px;" data-auto-submit>
    <a href="{{ route('admin.timeline.index', ['date' => $todayDate, 'sales_id' => $selectedSalesId]) }}"
       class="btn btn-sm {{ $selectedDate === $todayDate ? 'btn-primary' : 'btn-outline' }}">Hari Ini</a>
    <a href="{{ route('admin.timeline.index', ['date' => $yesterdayDate, 'sales_id' => $selectedSalesId]) }}"
       class="btn btn-sm {{ $selectedDate === $yesterdayDate ? 'btn-primary' : 'btn-outline' }}">Kemarin</a>
    <button type="submit" class="btn btn-outline btn-sm">Terapkan</button>
    @if ($selectedDate === $todayDate)
      <label style="display:inline-flex; align-items:center; gap:6px; margin-left:auto; font-size:12px; font-weight:600; color:var(--text-body); cursor:pointer;">
        <input id="liveAutoRefresh" type="checkbox" checked style="accent-color:var(--accent-default);">
        <span>Live (30 dtk)</span>
        <span id="liveLastUpdated" class="text-muted tabular" style="font-weight:400;"></span>
      </label>
    @endif
  </form>

  @if ($selectedSales && $timeline)
    @php
      $sm = $timeline['summary'];
      $stMeta = $shiftStatusMeta[$sm['shift_status']] ?? $shiftStatusMeta['none'];
    @endphp
    <section class="summary-strip" aria-label="Ringkasan perjalanan sales">
      <div class="summary-cell lead">
        <div class="summary-label">{{ $selectedSales->name }}</div>
        <div class="summary-value" style="font-size:20px; display:flex; align-items:center; gap:8px;">
          <span class="status-dot-inline" style="--dot-color:{{ $stMeta['color'] }}; color:{{ $stMeta['text'] }}; font-size:18px;">
            {{ $stMeta['label'] }}
          </span>
        </div>
        <div class="summary-sub tabular">
          @if ($timeline['shift'])
            Mulai {{ $timeline['shift']['started_time_label'] ?? '-' }} WIB
            @if ($timeline['shift']['ended_time_label'])
              <span class="meta-dot" aria-hidden="true">&middot;</span>
              Selesai {{ $timeline['shift']['ended_time_label'] }} WIB
            @endif
          @else
            Belum menekan Mulai Perjalanan
          @endif
        </div>
      </div>

      <div class="summary-cell">
        <div class="summary-label">Kunjungan Toko</div>
        <div class="summary-value tabular">{{ $sm['visit_count'] }}</div>
        <div class="summary-sub tabular">
          @if ($sm['deviation_count'] > 0)
            <span style="color:var(--status-warning-text); font-weight:600;">{{ $sm['deviation_count'] }} deviasi</span>
          @else
            0 deviasi
          @endif
        </div>
      </div>

      <div class="summary-cell">
        <div class="summary-label">Pesanan Tercatat</div>
        <div class="summary-value tabular">Rp {{ number_format($sm['order_value'], 0, ',', '.') }}</div>
        <div class="summary-sub tabular">{{ $sm['order_count'] }} pesanan</div>
      </div>

      <div class="summary-cell">
        <div class="summary-label">Estimasi Jarak</div>
        <div class="summary-value tabular">{{ number_format($sm['total_distance_km'], 2, ',', '.') }} km</div>
        <div class="summary-sub tabular">{{ count($timeline['route_points']) }} titik GPS</div>
      </div>
    </section>

    @if (!empty($sm['anomalies']['alerts']))
      <div class="alert alert-warning" role="status" style="margin-bottom:14px; display:flex; align-items:center; gap:10px; flex-wrap:wrap; background:var(--status-warning-bg); color:var(--status-warning-text); border:1px solid var(--status-warning-ring); border-radius:var(--radius-md); padding:10px 14px; font-size:13px;">
        <strong>Catatan Pemantauan:</strong>
        @foreach ($sm['anomalies']['alerts'] as $alertLabel)
          <span class="badge badge-warning">{{ $alertLabel }}</span>
        @endforeach
      </div>
    @endif

    <div class="timeline-grid">
      {{-- Peta Rute --}}
      <section class="card card-flush" aria-label="Peta rute perjalanan">
        <div class="card-header" style="padding:14px 18px; border-bottom:1px solid var(--border-default); display:flex; align-items:center; justify-content:space-between; gap:8px; flex-wrap:wrap;">
          <div>
            <h2 class="card-title" style="margin:0;">Peta Rute Perjalanan</h2>
            <p class="text-muted" style="margin:2px 0 0; font-size:12px;">
              @if ($timeline['last_location'])
                Posisi terakhir: {{ $timeline['last_location']['time_label'] }} WIB
                ({{ number_format($timeline['last_location']['latitude'], 5) }}, {{ number_format($timeline['last_location']['longitude'], 5) }})
              @else
                Belum ada titik koordinat GPS terekam pada tanggal ini.
              @endif
            </p>
          </div>
          @if ($timeline['last_location'])
            <a href="https://www.google.com/maps?q={{ $timeline['last_location']['latitude'] }},{{ $timeline['last_location']['longitude'] }}"
               target="_blank" rel="noopener" class="btn btn-outline btn-sm">Buka Posisi Terakhir</a>
          @endif
        </div>

        <div class="timeline-map-wrap">
          @if (count($timeline['route_points']) > 0)
            <div id="salesRouteMap" style="height:100%; width:100%;"></div>
          @else
            <div class="empty-box" style="height:100%; display:flex; flex-direction:column; justify-content:center;">
              <div class="empty-icon" aria-hidden="true">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="3"/></svg>
              </div>
              <h3>Belum ada rute GPS</h3>
              <p>Titik lokasi muncul otomatis setelah sales menekan Mulai Perjalanan, Check-in, atau Catat Posisi.</p>
            </div>
          @endif
        </div>

        <div class="map-legend">
          <span class="map-legend-item"><span class="map-legend-swatch" style="background:#16A34A;"></span>Mulai</span>
          <span class="map-legend-item"><span class="map-legend-swatch" style="background:#2563EB;"></span>Check-in</span>
          <span class="map-legend-item"><span class="map-legend-swatch" style="background:#D97706;"></span>Deviasi</span>
          <span class="map-legend-item"><span class="map-legend-swatch" style="background:#15803D;"></span>Order</span>
          <span class="map-legend-item"><span class="map-legend-swatch" style="background:#DC2626;"></span>Retur</span>
          <span class="map-legend-item"><span class="map-legend-swatch" style="background:#64748B;"></span>Titik GPS</span>
        </div>
      </section>

      {{-- Daftar Linimasa Kronologis --}}
      <section class="card card-flush" aria-label="Kronologi aktivitas lapangan">
        <div class="card-header" style="padding:14px 18px; border-bottom:1px solid var(--border-default);">
          <h2 class="card-title" style="margin:0;">Linimasa Aktivitas</h2>
          <p class="text-muted" style="margin:2px 0 0; font-size:12px;">{{ $sm['event_count'] }} catatan aktivitas (WIB, urut dari paling awal).</p>
        </div>

        @if (count($timeline['events']) === 0)
          <div class="empty-box">
            <h3>Belum ada aktivitas</h3>
            <p>Belum ada check-in, pesanan, atau catatan perjalanan untuk {{ $selectedSales->name }} pada {{ $selectedDateLabel }}.</p>
          </div>
        @else
          <ol class="tl-list">
            @foreach ($timeline['events'] as $event)
              @php $dotColor = $eventColors[$event['event_type']] ?? '#64748B'; @endphp
              <li class="tl-item">
                <div class="tl-time">{{ $event['time_label'] }}</div>
                <div class="tl-node" aria-hidden="true">
                  <span class="tl-dot" style="background:{{ $dotColor }};"></span>
                </div>
                <div class="tl-body">
                  <div class="tl-title-row">
                    <span class="tl-title">{{ $event['title'] }}</span>
                    @if ($event['amount'] !== null && $event['amount'] > 0)
                      <span class="tl-amount">Rp {{ number_format($event['amount'], 0, ',', '.') }}</span>
                    @endif
                  </div>
                  @if ($event['description'])
                    <div class="tl-desc">{{ $event['description'] }}</div>
                  @endif
                  <div class="tl-meta">
                    <span>{{ $event['type_label'] }}</span>
                    @if ($event['store_name'])
                      <span>{{ $event['store_code'] ? $event['store_code'] . ' ' : '' }}{{ $event['store_name'] }}</span>
                    @endif
                    @if ($event['is_deviation'])
                      <span style="color:var(--status-warning-text); font-weight:600;">Deviasi</span>
                    @endif
                    @if ($event['latitude'] !== null && $event['longitude'] !== null)
                      <a href="https://www.google.com/maps?q={{ $event['latitude'] }},{{ $event['longitude'] }}"
                         target="_blank" rel="noopener" style="color:var(--accent-default); font-weight:500;">
                        Buka Maps
                      </a>
                    @endif
                  </div>
                </div>
              </li>
            @endforeach
          </ol>
        @endif
      </section>
    </div>
  @else
    {{-- Ringkasan Tim --}}
    @php $totals = $teamSummary['totals']; @endphp
    <section class="summary-strip" aria-label="Ringkasan perjalanan tim sales">
      <div class="summary-cell lead">
        <div class="summary-label">Sales Aktif Perjalanan</div>
        <div class="summary-value tabular">{{ $totals['active_shift_count'] }} / {{ $totals['sales_count'] }}</div>
        <div class="summary-sub">Pada {{ $selectedDateLabel }}</div>
      </div>
      <div class="summary-cell">
        <div class="summary-label">Total Kunjungan</div>
        <div class="summary-value tabular">{{ $totals['total_visits'] }}</div>
        <div class="summary-sub tabular">{{ $totals['total_deviations'] }} deviasi</div>
      </div>
      <div class="summary-cell">
        <div class="summary-label">Total Pesanan</div>
        <div class="summary-value tabular">Rp {{ number_format($totals['total_order_value'], 0, ',', '.') }}</div>
        <div class="summary-sub tabular">{{ $totals['total_orders'] }} pesanan</div>
      </div>
      <div class="summary-cell">
        <div class="summary-label">Akumulasi Jarak</div>
        <div class="summary-value tabular">{{ number_format($totals['total_distance_km'], 2, ',', '.') }} km</div>
        <div class="summary-sub">Estimasi rute GPS</div>
      </div>
    </section>

    <section class="card card-flush">
      @if (empty($teamSummary['rows']))
        <div class="empty-box">
          <h3>Belum ada akun sales aktif</h3>
          <p>Tambahkan akun sales terlebih dahulu di menu Akun Sales.</p>
        </div>
      @else
        <div class="table-scroll" role="region" aria-label="Tabel ringkasan perjalanan tim sales" tabindex="0">
          <table class="data-table">
            <thead>
              <tr>
                <th scope="col">Sales</th>
                <th scope="col">Status Perjalanan</th>
                <th scope="col">Aktivitas / Posisi Terakhir</th>
                <th scope="col" class="text-right">Kunjungan</th>
                <th scope="col" class="text-right">Pesanan</th>
                <th scope="col" class="text-right">Jarak</th>
                <th scope="col" class="text-right">Aksi</th>
              </tr>
            </thead>
            <tbody>
              @foreach ($teamSummary['rows'] as $row)
                @php $stMeta = $shiftStatusMeta[$row['shift_status']] ?? $shiftStatusMeta['none']; @endphp
                <tr>
                  <td>
                    <div class="fw-600" style="color:var(--text-primary);">{{ $row['name'] }}</div>
                    <div class="meta-row">{{ '@' . $row['username'] }}</div>
                  </td>
                  <td>
                    <span class="status-dot-inline" style="--dot-color:{{ $stMeta['color'] }}; color:{{ $stMeta['text'] }};">
                      {{ $stMeta['label'] }}
                    </span>
                    @if ($row['started_time_label'])
                      <div class="meta-row tabular">
                        Mulai {{ $row['started_time_label'] }}
                        @if ($row['ended_time_label'])
                          sampai {{ $row['ended_time_label'] }}
                        @endif
                        WIB
                      </div>
                    @endif
                    @if (!empty($row['anomalies']['alerts']))
                      <div style="display:flex; flex-wrap:wrap; gap:4px; margin-top:4px;">
                        @foreach ($row['anomalies']['alerts'] as $alertLabel)
                          <span class="badge badge-warning">{{ $alertLabel }}</span>
                        @endforeach
                      </div>
                    @endif
                  </td>
                  <td>
                    @if ($row['last_event_title'])
                      <div class="fw-600" style="color:var(--text-primary);">{{ $row['last_event_title'] }}</div>
                      <div class="meta-row tabular">
                        {{ $row['last_seen_label'] }} WIB
                        @if ($row['last_latitude'] !== null && $row['last_longitude'] !== null)
                          <span class="meta-dot" aria-hidden="true">&middot;</span>
                          <a href="https://www.google.com/maps?q={{ $row['last_latitude'] }},{{ $row['last_longitude'] }}"
                             target="_blank" rel="noopener" style="color:var(--accent-default);">Peta</a>
                        @endif
                      </div>
                    @else
                      <span class="text-muted">Belum ada aktivitas</span>
                    @endif
                  </td>
                  <td class="text-right tabular">
                    <div>{{ $row['visit_count'] }}</div>
                    @if ($row['deviation_count'] > 0)
                      <div class="meta-row" style="justify-content:flex-end; color:var(--status-warning-text);">{{ $row['deviation_count'] }} deviasi</div>
                    @endif
                  </td>
                  <td class="text-right tabular">
                    <div>Rp {{ number_format($row['order_value'], 0, ',', '.') }}</div>
                    <div class="meta-row" style="justify-content:flex-end;">{{ $row['order_count'] }} nota</div>
                  </td>
                  <td class="text-right tabular">{{ number_format($row['total_distance_km'], 2, ',', '.') }} km</td>
                  <td class="text-right">
                    <a href="{{ route('admin.timeline.index', ['date' => $selectedDate, 'sales_id' => $row['sales_id']]) }}"
                       class="btn btn-sm btn-outline">Lihat Rute</a>
                  </td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
      @endif
    </section>
  @endif
@endsection

@if ($selectedDate === $todayDate)
  @push('scripts')
    <script>
      (function () {
        const toggle = document.getElementById('liveAutoRefresh');
        const label = document.getElementById('liveLastUpdated');
        if (!toggle) return;

        const nowLabel = new Intl.DateTimeFormat('id-ID', {
          timeZone: 'Asia/Jakarta',
          hour: '2-digit',
          minute: '2-digit',
          second: '2-digit',
          hour12: false,
        }).format(new Date()).replace(/\./g, ':');
        if (label) {
          label.textContent = 'Diperbarui ' + nowLabel + ' WIB';
        }

        const STORAGE_KEY = 'm21_timeline_live';
        try {
          const saved = localStorage.getItem(STORAGE_KEY);
          if (saved === 'off') toggle.checked = false;
        } catch (_) {}

        toggle.addEventListener('change', () => {
          try {
            localStorage.setItem(STORAGE_KEY, toggle.checked ? 'on' : 'off');
          } catch (_) {}
        });

        setInterval(() => {
          if (toggle.checked && !document.hidden) {
            window.location.reload();
          }
        }, 30000);
      })();
    </script>
  @endpush
@endif

@if ($selectedSales && $timeline && count($timeline['route_points']) > 0)
  @push('scripts')
    <script src="{{ asset('vendor/leaflet/leaflet.js') }}"></script>
    <script>
      (function () {
        const container = document.getElementById('salesRouteMap');
        if (!container) return;

        const points = @json($timeline['route_points']);
        const colors = @json($eventColors);

        if (typeof L === 'undefined') {
          container.innerHTML = '<div style="padding:24px;text-align:center;color:var(--text-muted);font-size:13px;">Peta interaktif tidak dapat dimuat saat ini. Gunakan tautan Buka Maps pada daftar linimasa.</div>';
          return;
        }

        const latLngs = points.map((p) => [p.latitude, p.longitude]);
        const map = L.map(container, { zoomControl: true }).setView(latLngs[0], 13);

        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
          maxZoom: 19,
          attribution: '&copy; OpenStreetMap contributors',
        }).addTo(map);

        if (latLngs.length >= 2) {
          L.polyline(latLngs, {
            color: '#162B5B',
            weight: 3.5,
            opacity: 0.85,
            dashArray: '6, 6',
          }).addTo(map);
        }

        function escapeHtml(value) {
          return String(value ?? '').replace(/[&<>"']/g, (ch) => ({
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#39;',
          }[ch]));
        }

        points.forEach((p) => {
          const color = colors[p.event_type] || '#64748B';
          const icon = L.divIcon({
            className: '',
            html: '<div class="route-pin" style="background:' + color + ';">' + p.sequence + '</div>',
            iconSize: [26, 26],
            iconAnchor: [13, 13],
            popupAnchor: [0, -14],
          });

          const storeLine = p.store_name
            ? '<div style="margin-top:2px;font-size:12px;">' + escapeHtml((p.store_code ? p.store_code + ' ' : '') + p.store_name) + '</div>'
            : '';
          const amountLine = p.amount && p.amount > 0
            ? '<div style="margin-top:2px;font-size:12px;font-weight:700;color:#15803D;">Rp ' + Number(p.amount).toLocaleString('id-ID') + '</div>'
            : '';
          const mapsHref = 'https://www.google.com/maps?q=' + encodeURIComponent(p.latitude + ',' + p.longitude);

          L.marker([p.latitude, p.longitude], { icon })
            .addTo(map)
            .bindPopup(
              '<div style="min-width:170px;font-family:inherit;">' +
                '<div style="font-size:11px;color:#64748B;font-weight:600;">#' + p.sequence + ' &middot; ' + escapeHtml(p.time_label) + ' WIB</div>' +
                '<div style="font-size:13px;font-weight:700;margin-top:2px;">' + escapeHtml(p.title) + '</div>' +
                storeLine +
                amountLine +
                '<div style="margin-top:6px;"><a href="' + mapsHref + '" target="_blank" rel="noopener" style="font-size:12px;font-weight:600;">Buka Google Maps</a></div>' +
              '</div>'
            );
        });

        if (latLngs.length >= 2) {
          map.fitBounds(L.latLngBounds(latLngs), { padding: [36, 36] });
        } else {
          map.setView(latLngs[0], 16);
        }
      })();
    </script>
  @endpush
@endif

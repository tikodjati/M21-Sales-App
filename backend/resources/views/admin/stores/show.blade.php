@extends('admin.layouts.app')

@section('title', 'Riwayat Produk · ' . $store->store_name)

@section('content')
  <div class="page-header">
    <div>
      <h1 class="page-title">{{ $store->store_name }}</h1>
      <div class="page-subtitle meta-row" style="font-size:13px;">
        @if (!empty($store->store_code))
          <span class="sku-tag">{{ $store->store_code }}</span>
          <span class="meta-dot" aria-hidden="true">&middot;</span>
        @endif
        <span>Sales: {{ $store->user?->name ?? '-' }}</span>
        @if (!empty($store->visit_schedule))
          <span class="meta-dot" aria-hidden="true">&middot;</span>
          <span>Jadwal: <strong>{{ $store->visit_schedule }}</strong></span>
        @endif
        @if (!empty($store->district))
          <span class="meta-dot" aria-hidden="true">&middot;</span>
          <span>Kec. {{ $store->district }}</span>
        @endif
        @if (!empty($store->phone_number))
          <span class="meta-dot" aria-hidden="true">&middot;</span>
          <span class="tabular">{{ $store->phone_number }}</span>
        @endif
      </div>
    </div>
    <div class="header-actions">
      @if (!empty($store->maps_url))
        <a href="{{ $store->maps_url }}" target="_blank" rel="noopener noreferrer" class="btn btn-outline">Buka Maps</a>
      @endif
      <a href="{{ route('admin.stores.edit', $store) }}" class="btn btn-outline">Edit Toko</a>
      <a href="{{ route('admin.stores.index') }}" class="btn btn-outline">Kembali ke Data Toko</a>
    </div>
  </div>

  {{-- Compact Unified Summary Strip --}}
  <section class="summary-strip" aria-label="Ringkasan belanja toko">
    <div class="summary-cell lead">
      <div class="summary-label">Total Nilai Belanja</div>
      <div class="summary-value tabular">Rp {{ number_format($summary['total_spent'], 0, ',', '.') }}</div>
      <div class="summary-sub tabular">
        <span>{{ $summary['total_orders'] }} transaksi aktif</span>
        @if ($summary['total_returned_units'] > 0)
          <span>{{ $summary['total_returned_units'] }} satuan diretur</span>
        @endif
      </div>
    </div>

    <div class="summary-cell">
      <div class="summary-label">Produk Pernah Dibeli</div>
      <div class="summary-value tabular">{{ $summary['unique_products'] }} Produk</div>
      <div class="summary-sub tabular">{{ $summary['total_units'] }} total satuan bersih</div>
    </div>

    <div class="summary-cell">
      <div class="summary-label">Piutang Aktif Toko</div>
      <div class="summary-value tabular {{ $unpaidTotal > 0 ? ($hasOverdue ? 'danger' : 'warning') : 'success' }}">
        Rp {{ number_format($unpaidTotal, 0, ',', '.') }}
      </div>
      <div class="summary-sub">
        {{ $unpaidTotal > 0 ? ($hasOverdue ? 'Terdapat tagihan overdue' : 'Tempo berjalan') : 'Seluruh nota lunas' }}
      </div>
    </div>

    <div class="summary-cell">
      <div class="summary-label">Pembelian Terakhir</div>
      <div class="summary-value tabular" style="font-size:18px;">
        {{ $summary['last_order_at'] ? \Carbon\Carbon::parse($summary['last_order_at'])->timezone(config('app.timezone'))->format('d M Y') : '-' }}
      </div>
      <div class="summary-sub">{{ $store->address ? \Illuminate\Support\Str::limit($store->address, 38) : '-' }}</div>
    </div>
  </section>

  @if (!empty($recommendations))
    <section class="card card-flush" aria-labelledby="smart-rec-heading">
      <header class="card-header">
        <div>
          <h2 id="smart-rec-heading" class="card-title">Rekomendasi Penawaran Produk (SPK)</h2>
          <div class="text-muted" style="font-size:12px; margin-top:2px;">
            {{ $recommendationMeta['mode_label'] ?? 'Berbasis histori transaksi' }}
            @if (!empty($recommendationMeta['signals_used']))
              &middot; Sinyal: {{ implode(', ', $recommendationMeta['signals_used']) }}
            @endif
          </div>
        </div>
        <span class="text-muted tabular" style="font-size:12px;">
          {{ count($recommendations) }} saran penawaran
        </span>
      </header>
      <div class="table-scroll" role="region" aria-label="Tabel rekomendasi produk untuk ditawarkan ke toko" tabindex="0">
        <table class="data-table">
          <thead>
            <tr>
              <th scope="col">Produk</th>
              <th scope="col">Strategi</th>
              <th scope="col">Alasan Rekomendasi</th>
              <th scope="col" class="text-right">Saran Penawaran</th>
              <th scope="col" class="text-right">Skor SPK</th>
            </tr>
          </thead>
          <tbody>
            @foreach ($recommendations as $rec)
              @php
                $strategyTone = match ($rec['strategy']) {
                    'restock' => 'info',
                    'cross_sell' => 'success',
                    'category_fit' => 'warning',
                    default => '',
                };
              @endphp
              <tr>
                <td>
                  <div class="fw-600" style="color:var(--text-primary);">{{ $rec['product_name'] }}</div>
                  <div class="prod-meta-row">
                    @if (!empty($rec['sku']))
                      <span class="sku-tag">{{ $rec['sku'] }}</span>
                    @endif
                    @if (!empty($rec['category']))
                      <span class="cat-tag">{{ $rec['category'] }}</span>
                    @endif
                    @if (!empty($rec['principle']))
                      <span class="text-muted" style="font-size:11.5px;">{{ $rec['principle'] }}</span>
                    @endif
                  </div>
                </td>
                <td>
                  <span class="status-inline {{ $strategyTone }}">
                    <span class="status-dot" aria-hidden="true"></span>{{ $rec['strategy_label'] }}
                  </span>
                </td>
                <td style="max-width:340px; color:var(--text-secondary); font-size:12.5px; line-height:1.45;">
                  {{ $rec['reason'] }}
                </td>
                <td class="text-right tabular">
                  <div class="fw-600" style="color:var(--text-primary);">
                    {{ $rec['suggested_quantity'] }} {{ strtoupper($rec['suggested_unit']) }}
                  </div>
                  <div class="text-muted" style="font-size:11.5px;">
                    Rp {{ number_format($rec['current_price'], 0, ',', '.') }}/{{ strtoupper($rec['suggested_unit']) }}
                  </div>
                </td>
                <td class="text-right tabular">
                  <div class="fw-600" style="color:var(--text-primary);">{{ $rec['score'] }}/100</div>
                  <div class="text-muted" style="font-size:11.5px;">{{ $rec['priority_label'] }}</div>
                </td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
    </section>
  @endif

  <nav class="view-tabs" aria-label="Filter periode riwayat pembelian">
    @foreach (\App\Services\StoreProductHistoryService::PERIODS as $pKey => $pLabel)
      <a href="{{ route('admin.stores.show', ['store' => $store, 'period' => $pKey, 'q' => $search]) }}"
         class="view-tab {{ $period === $pKey ? 'active' : '' }}">
        {{ $pLabel }}
      </a>
    @endforeach
  </nav>

  <form method="GET" action="{{ route('admin.stores.show', $store) }}" class="toolbar" role="search">
    <input type="hidden" name="period" value="{{ $period }}">
    <label for="q-store-products" class="sr-only">Cari produk yang pernah dibeli</label>
    <input id="q-store-products" type="search" name="q" value="{{ $search }}" class="input" style="max-width:300px;" placeholder="Cari nama produk, SKU, atau principle...">
    <button type="submit" class="btn btn-outline">Cari</button>
    @if ($search !== '' || $period !== 'all')
      <a href="{{ route('admin.stores.show', $store) }}" class="btn btn-outline">Reset</a>
    @endif
  </form>

  <section class="card card-flush" aria-labelledby="store-products-heading">
    <header class="card-header">
      <h2 id="store-products-heading" class="card-title">Riwayat Produk yang Pernah Dibeli</h2>
      <span class="text-muted tabular" style="font-size:12px;">{{ count($products) }} item ditampilkan</span>
    </header>

    @if (empty($products))
      <div class="empty-box">
        <div class="empty-icon" aria-hidden="true">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"/><path d="m3.3 7 8.7 5 8.7-5"/><path d="M12 22V12"/></svg>
        </div>
        <h3>Belum ada riwayat pembelian produk</h3>
        <p>{{ $search !== '' || $period !== 'all' ? 'Tidak ada produk yang cocok dengan filter periode atau pencarian saat ini.' : 'Toko ini belum memiliki transaksi pesanan aktif.' }}</p>
      </div>
    @else
      <div class="table-scroll" role="region" aria-label="Tabel riwayat produk dibeli toko" tabindex="0">
        <table class="data-table">
          <thead>
            <tr>
              <th scope="col">Produk</th>
              <th scope="col" class="text-right">Frekuensi</th>
              <th scope="col" class="text-right">Total Qty</th>
              <th scope="col">Terakhir Beli</th>
              <th scope="col" class="text-right">Total Nilai</th>
              <th scope="col">Katalog Sekarang</th>
            </tr>
          </thead>
          <tbody>
            @foreach ($products as $prod)
              <tr>
                <td>
                  <div class="fw-600" style="color:var(--text-primary);">{{ $prod['product_name'] }}</div>
                  <div class="prod-meta-row">
                    @if (!empty($prod['sku']))
                      <span class="sku-tag">{{ $prod['sku'] }}</span>
                    @endif
                    @if (!empty($prod['category']))
                      <span class="cat-tag">{{ $prod['category'] }}</span>
                    @endif
                    @if (!empty($prod['principle']))
                      <span class="text-muted" style="font-size:11.5px;">{{ $prod['principle'] }}</span>
                    @endif
                  </div>
                </td>
                <td class="text-right tabular fw-600" style="color:var(--text-primary);">
                  {{ $prod['order_count'] }}x pesan
                </td>
                <td class="text-right tabular">
                  <div class="fw-600" style="color:var(--text-primary);">
                    {{ $prod['net_quantity'] }} {{ strtoupper($prod['unit']) }}
                  </div>
                  @if ($prod['returned_quantity'] > 0)
                    <div style="font-size:11.5px; color:var(--status-warning-text);">
                      Pesan {{ $prod['total_quantity'] }} &middot; Retur {{ $prod['returned_quantity'] }}
                    </div>
                  @endif
                </td>
                <td>
                  <div class="tabular fw-500" style="color:var(--text-primary);">
                    {{ $prod['last_purchased_at'] ? \Carbon\Carbon::parse($prod['last_purchased_at'])->timezone(config('app.timezone'))->format('d M Y') : '-' }}
                  </div>
                  <div class="meta-stack" style="margin-top:1px;">
                    <span class="tabular">{{ $prod['last_quantity'] }} {{ strtoupper($prod['unit']) }} @ Rp {{ number_format($prod['last_unit_price'], 0, ',', '.') }}</span>
                    <a href="{{ route('admin.orders.show', $prod['last_order_id']) }}" class="order-code" style="color:var(--accent-default);">#{{ $prod['last_order_number'] }}</a>
                  </div>
                </td>
                <td class="text-right tabular fw-600" style="color:var(--text-primary);">
                  Rp {{ number_format($prod['total_spent'], 0, ',', '.') }}
                </td>
                <td>
                  @if ($prod['is_active'])
                    <span class="status-inline success"><span class="status-dot" aria-hidden="true"></span>Aktif</span>
                    @if ($prod['current_price'] > 0)
                      <div class="text-muted tabular" style="font-size:11.5px; margin-top:2px;">
                        Rp {{ number_format($prod['current_price'], 0, ',', '.') }}/{{ strtoupper($prod['unit']) }}
                      </div>
                    @endif
                  @else
                    <span class="status-inline"><span class="status-dot" aria-hidden="true"></span>Nonaktif</span>
                  @endif
                </td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
    @endif
  </section>

  @if (!empty($recentTransactions))
    <section class="card card-flush" aria-labelledby="recent-tx-heading">
      <header class="card-header">
        <h2 id="recent-tx-heading" class="card-title">Log Pembelian Terbaru</h2>
        <span class="text-muted tabular" style="font-size:12px;">{{ count($recentTransactions) }} baris terakhir</span>
      </header>
      <div class="table-scroll" role="region" aria-label="Log kronologis pembelian produk" tabindex="0">
        <table class="data-table">
          <thead>
            <tr>
              <th scope="col">Tanggal &amp; Nota</th>
              <th scope="col">Produk</th>
              <th scope="col" class="text-right">Qty</th>
              <th scope="col" class="text-right">Harga Satuan</th>
              <th scope="col" class="text-right">Subtotal</th>
            </tr>
          </thead>
          <tbody>
            @foreach ($recentTransactions as $tx)
              <tr>
                <td>
                  <div class="tabular fw-500" style="color:var(--text-primary);">
                    {{ $tx['purchased_at'] ? \Carbon\Carbon::parse($tx['purchased_at'])->timezone(config('app.timezone'))->format('d M Y, H:i') : '-' }}
                  </div>
                  <div class="meta-stack" style="margin-top:1px;">
                    <a href="{{ route('admin.orders.show', $tx['order_id']) }}" class="order-code" style="color:var(--accent-default);">#{{ $tx['order_number'] }}</a>
                    <span>{{ $tx['sales_name'] }}</span>
                  </div>
                </td>
                <td>
                  <div class="fw-600" style="color:var(--text-primary);">{{ $tx['product_name'] }}</div>
                  @if (!empty($tx['sku']))
                    <span class="sku-tag" style="margin-top:3px;">{{ $tx['sku'] }}</span>
                  @endif
                </td>
                <td class="text-right tabular">
                  <span class="fw-600" style="color:var(--text-primary);">{{ $tx['quantity'] }} {{ strtoupper($tx['unit']) }}</span>
                  @if ($tx['returned_quantity'] > 0)
                    <div style="font-size:11.5px; color:var(--status-warning-text);">Retur {{ $tx['returned_quantity'] }}</div>
                  @endif
                </td>
                <td class="text-right tabular">Rp {{ number_format($tx['unit_price'], 0, ',', '.') }}</td>
                <td class="text-right tabular fw-600" style="color:var(--text-primary);">Rp {{ number_format($tx['subtotal'], 0, ',', '.') }}</td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
    </section>
  @endif
@endsection

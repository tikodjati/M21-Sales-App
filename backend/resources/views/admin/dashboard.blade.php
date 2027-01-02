@extends('admin.layouts.app')

@section('title', 'Ringkasan Dashboard')

@section('content')
  @php
    $totalTasks = $stats['pending_returns'] + ($stats['pending_settlements'] ?? 0) + $stats['pending_discount'] + $stats['pending_transfer'] + $stats['overdue_count'];
    $receivablesTotal = $stats['overdue_total'] + $stats['tempo_total'];
    $receivablesCount = $stats['overdue_count'] + $stats['tempo_count'];
  @endphp

  <div class="page-header">
    <div>
      <h1 class="page-title">Ringkasan Operasional</h1>
      <p class="page-subtitle">Penjualan aktif, piutang berjalan, dan antrean verifikasi hari ini.</p>
    </div>
    <div class="header-actions">
      <a href="{{ route('admin.orders.index') }}" class="btn btn-outline">Semua Pesanan</a>
      <a href="{{ route('admin.products.create') }}" class="btn btn-primary">+ Tambah Produk</a>
    </div>
  </div>

  {{-- Unified ERP Summary Strip (replaces 4 detached boxes) --}}
  <section class="summary-strip" aria-label="Metrik operasional utama">
    <div class="summary-cell lead">
      <div class="summary-label">{{ $stats['approved_returns_total'] > 0 ? 'Omzet Bersih Aktif' : 'Total Omzet Aktif' }}</div>
      <div class="summary-value tabular">Rp {{ number_format($stats['total_omzet'], 0, ',', '.') }}</div>
      <div class="summary-sub tabular">
        <span>{{ $stats['total_orders'] }} pesanan ({{ $stats['today_orders'] }} hari ini)</span>
        @if ($stats['approved_returns_total'] > 0)
          <span class="meta-dot" aria-hidden="true">&middot;</span>
          <span style="color:var(--status-warning-text); font-weight:600;">Retur -Rp {{ number_format($stats['approved_returns_total'], 0, ',', '.') }}</span>
        @endif
      </div>
    </div>

    <div class="summary-cell">
      <div class="summary-label">Piutang Tempo</div>
      <div class="summary-value tabular {{ $stats['overdue_count'] > 0 ? 'danger' : ($receivablesCount > 0 ? 'warning' : 'success') }}">
        Rp {{ number_format($receivablesTotal, 0, ',', '.') }}
      </div>
      <div class="summary-sub tabular">
        @if ($stats['overdue_count'] > 0)
          <span style="color:var(--status-danger-text); font-weight:600;">{{ $stats['overdue_count'] }} overdue</span>
          @if ($stats['tempo_count'] > 0)
            <span class="meta-dot" aria-hidden="true">&middot;</span>
            <span>{{ $stats['tempo_count'] }} tempo aktif</span>
          @endif
        @elseif ($stats['tempo_count'] > 0)
          <span>{{ $stats['tempo_count'] }} nota dalam masa tenggang</span>
        @else
          <span>Seluruh tagihan lunas</span>
        @endif
      </div>
    </div>

    <div class="summary-cell">
      <div class="summary-label">Antrean Verifikasi</div>
      <div class="summary-value tabular {{ $totalTasks > 0 ? 'warning' : 'success' }}">
        {{ $totalTasks }} Tugas
      </div>
      <div class="summary-sub tabular">
        <span>{{ $stats['pending_returns'] }} retur</span>
        @if (($stats['pending_settlements'] ?? 0) > 0)
          <span>{{ $stats['pending_settlements'] }} setoran</span>
        @endif
        <span>{{ $stats['pending_discount'] }} diskon</span>
        <span>{{ $stats['pending_transfer'] }} transfer</span>
      </div>
    </div>

    <div class="summary-cell">
      <div class="summary-label">Katalog &amp; Tim</div>
      <div class="summary-value tabular">{{ $stats['active_products'] }} Produk</div>
      <div class="summary-sub tabular">
        <span>{{ $stats['total_stores'] }} toko</span>
        <span class="meta-dot" aria-hidden="true">&middot;</span>
        <span>{{ $stats['active_sales'] }} sales aktif</span>
      </div>
    </div>
  </section>

  <div class="two-col">
    <section class="card card-flush" aria-labelledby="recent-orders-heading">
      <header class="card-header">
        <h2 id="recent-orders-heading" class="card-title">Pesanan Terbaru</h2>
        <a href="{{ route('admin.orders.index') }}" class="btn btn-outline btn-sm">Lihat Semua</a>
      </header>
      @if ($recentOrders->isEmpty())
        <div class="empty-box">
          <div class="empty-icon" aria-hidden="true">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Z"/><path d="M14 2v6h6"/></svg>
          </div>
          <h3>Belum ada pesanan masuk</h3>
          <p>Pesanan dari aplikasi sales akan muncul otomatis di sini.</p>
          <a href="{{ route('admin.products.create') }}" class="btn btn-primary btn-sm" style="margin-top:8px;">Input Produk Pertama</a>
        </div>
      @else
        <div class="table-scroll" role="region" aria-label="Tabel pesanan terbaru" tabindex="0">
          <table class="data-table">
            <thead>
              <tr>
                <th scope="col">Toko &amp; Nota</th>
                <th scope="col">Metode</th>
                <th scope="col" class="text-right">Tagihan</th>
                <th scope="col">Status</th>
                <th scope="col"><span class="sr-only">Aksi</span></th>
              </tr>
            </thead>
            <tbody>
              @foreach ($recentOrders as $order)
                @php
                  $p = $order->payment;
                  $isPaid = $p && $p->payment_status === 'paid';
                  $netAmt = $order->netAmount();
                  $paidAmt = $order->effectivePaidAmount();
                  $remAmt = $order->remainingAmount();
                  $isOverdue = $order->isOverdue();
                  $isPartial = !$isPaid && $paidAmt > 0 && $remAmt > 0.01;
                  $methodText = match ($p?->payment_method ?? 'cash') {
                    'tempo' => 'Tempo',
                    'transfer' => 'Transfer',
                    default => 'Cash',
                  };
                @endphp
                <tr>
                  <td>
                    <div class="fw-600" style="color:var(--text-primary);">{{ $order->store?->store_name ?? 'Toko' }}</div>
                    <div class="meta-stack" style="margin-top:2px;">
                      <span class="order-code">#{{ $order->order_number }}</span>
                      <span>{{ $order->user?->name ?? 'Sales' }}</span>
                    </div>
                  </td>
                  <td><span class="method-label">{{ $methodText }}</span></td>
                  <td class="text-right tabular">
                    <div class="fw-600" style="color:var(--text-primary);">Rp {{ number_format($netAmt, 0, ',', '.') }}</div>
                    @if ($order->approvedReturnDeduction() > 0)
                      <div style="font-size:11.5px; color:var(--status-warning-text);">Retur -Rp {{ number_format($order->approvedReturnDeduction(), 0, ',', '.') }}</div>
                    @endif
                  </td>
                  <td>
                    @if ($order->order_status === 'cancelled')
                      <span class="status-inline danger"><span class="status-dot" aria-hidden="true"></span>Dibatalkan</span>
                    @elseif ($isOverdue)
                      <span class="status-inline danger"><span class="status-dot" aria-hidden="true"></span>Overdue</span>
                    @elseif ($isPartial)
                      <span class="status-inline warning"><span class="status-dot" aria-hidden="true"></span>Cicilan</span>
                    @elseif ($isPaid)
                      <span class="status-inline success"><span class="status-dot" aria-hidden="true"></span>Lunas</span>
                    @else
                      <span class="status-inline primary"><span class="status-dot" aria-hidden="true"></span>Belum Lunas</span>
                    @endif
                  </td>
                  <td class="text-right">
                    <a href="{{ route('admin.orders.show', $order) }}" class="btn btn-outline btn-sm">Detail</a>
                  </td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
      @endif
    </section>

    <section class="card card-flush" aria-labelledby="action-queue-heading">
      <header class="card-header">
        <h2 id="action-queue-heading" class="card-title">Perlu Tindak Lanjut</h2>
        @if ($totalTasks > 0)
          <span class="badge badge-warning tabular">{{ $totalTasks }} item</span>
        @else
          <span class="status-inline success"><span class="status-dot" aria-hidden="true"></span>Semua aman</span>
        @endif
      </header>

      @if ($totalTasks === 0)
        <div class="empty-box" style="padding:32px 20px;">
          <div class="empty-icon" aria-hidden="true" style="color:var(--status-success-text); background:var(--status-success-bg);">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg>
          </div>
          <h3>Tidak ada antrean tertunda</h3>
          <p>Seluruh retur, permintaan diskon, bukti transfer, dan tagihan tempo dalam kondisi aman.</p>
        </div>
      @else
        <ul class="queue-list" role="list">
          @if (($stats['pending_settlements'] ?? 0) > 0)
            <li>
              <a href="{{ route('admin.orders.index', ['filter' => 'settlement_pending']) }}" class="queue-row">
                <div class="queue-main">
                  <span class="queue-icon warning" aria-hidden="true">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 2v20M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
                  </span>
                  <div>
                    <div class="queue-title">Verifikasi Setoran Sales</div>
                    <div class="queue-desc tabular">{{ $stats['pending_settlements'] }} pengajuan pelunasan/cicilan menunggu verifikasi</div>
                  </div>
                </div>
                <span class="queue-right">
                  <span class="badge badge-warning tabular">{{ $stats['pending_settlements'] }}</span>
                  <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>
                </span>
              </a>
            </li>
          @endif

          @if ($stats['pending_returns'] > 0)
            <li>
              <a href="{{ route('admin.returns.index', ['status' => 'pending']) }}" class="queue-row">
                <div class="queue-main">
                  <span class="queue-icon warning" aria-hidden="true">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5"/></svg>
                  </span>
                  <div>
                    <div class="queue-title">Approval Retur Sales</div>
                    <div class="queue-desc tabular">{{ $stats['pending_returns'] }} pengajuan menunggu keputusan</div>
                  </div>
                </div>
                <span class="queue-right">
                  <span class="badge badge-warning tabular">{{ $stats['pending_returns'] }}</span>
                  <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>
                </span>
              </a>
            </li>
          @endif

          @if ($stats['pending_discount'] > 0)
            <li>
              <a href="{{ route('admin.orders.index', ['filter' => 'discount']) }}" class="queue-row">
                <div class="queue-main">
                  <span class="queue-icon primary" aria-hidden="true">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="9" cy="9" r="2"/><circle cx="15" cy="15" r="2"/><path d="M19 5 5 19"/></svg>
                  </span>
                  <div>
                    <div class="queue-title">Evaluasi Diskon Pesanan</div>
                    <div class="queue-desc tabular">{{ $stats['pending_discount'] }} nota meminta potongan harga</div>
                  </div>
                </div>
                <span class="queue-right">
                  <span class="badge badge-primary tabular">{{ $stats['pending_discount'] }}</span>
                  <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>
                </span>
              </a>
            </li>
          @endif

          @if ($stats['pending_transfer'] > 0)
            <li>
              <a href="{{ route('admin.orders.index', ['filter' => 'transfer_pending']) }}" class="queue-row">
                <div class="queue-main">
                  <span class="queue-icon primary" aria-hidden="true">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/></svg>
                  </span>
                  <div>
                    <div class="queue-title">Verifikasi Transfer BRI</div>
                    <div class="queue-desc tabular">{{ $stats['pending_transfer'] }} pembayaran menunggu pengecekan mutasi</div>
                  </div>
                </div>
                <span class="queue-right">
                  <span class="badge badge-primary tabular">{{ $stats['pending_transfer'] }}</span>
                  <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>
                </span>
              </a>
            </li>
          @endif

          @foreach ($urgentOverdue as $order)
            @php $remAmt = $order->remainingAmount(); @endphp
            <li>
              <a href="{{ route('admin.orders.show', $order) }}" class="queue-row">
                <div class="queue-main">
                  <span class="queue-icon danger" aria-hidden="true">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                  </span>
                  <div>
                    <div class="queue-title">{{ $order->store?->store_name ?? 'Toko' }}</div>
                    <div class="queue-desc tabular">Overdue · JT {{ $order->payment?->due_date?->format('d M Y') ?? '-' }}</div>
                  </div>
                </div>
                <span class="queue-right tabular fw-600" style="color:var(--status-danger-text); font-size:13px;">
                  Rp {{ number_format($remAmt, 0, ',', '.') }}
                </span>
              </a>
            </li>
          @endforeach
        </ul>
      @endif
    </section>
  </div>
@endsection

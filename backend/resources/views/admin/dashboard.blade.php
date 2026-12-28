@extends('admin.layouts.app')

@section('title', 'Ringkasan Dashboard')

@section('content')
  <div class="page-header">
    <div>
      <h1 class="page-title">Ringkasan Operasional</h1>
      <p class="page-subtitle">Pantau omzet penjualan, tagihan jatuh tempo, dan katalog produk secara langsung.</p>
    </div>
    <div class="header-actions">
      <a href="{{ route('admin.orders.index') }}" class="btn btn-outline">Semua Pesanan</a>
      <a href="{{ route('admin.products.create') }}" class="btn btn-primary">+ Tambah Produk</a>
    </div>
  </div>

  @if ($stats['pending_discount'] > 0 || $stats['pending_transfer'] > 0 || $stats['pending_returns'] > 0)
    <div class="alert alert-warning" style="display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:10px;">
      <div>
        <strong>Perlu Tindak Lanjut:</strong>
        @if ($stats['pending_returns'] > 0)
          <span>{{ $stats['pending_returns'] }} pengajuan retur menunggu persetujuan.</span>
        @endif
        @if ($stats['pending_discount'] > 0)
          <span>{{ $stats['pending_discount'] }} pesanan meminta evaluasi diskon.</span>
        @endif
        @if ($stats['pending_transfer'] > 0)
          <span>{{ $stats['pending_transfer'] }} pembayaran Transfer BRI menunggu verifikasi.</span>
        @endif
      </div>
      <div style="display:flex; gap:8px; flex-wrap:wrap;">
        @if ($stats['pending_returns'] > 0)
          <a href="{{ route('admin.returns.index', ['status' => 'pending']) }}" class="btn btn-outline btn-sm">Tinjau Retur</a>
        @endif
        @if ($stats['pending_discount'] > 0)
          <a href="{{ route('admin.orders.index', ['filter' => 'discount']) }}" class="btn btn-outline btn-sm">Cek Diskon</a>
        @endif
        @if ($stats['pending_transfer'] > 0)
          <a href="{{ route('admin.orders.index', ['filter' => 'transfer_pending']) }}" class="btn btn-outline btn-sm">Verifikasi Transfer</a>
        @endif
      </div>
    </div>
  @endif

  <section class="kpi-grid" aria-label="Metrik operasional utama">
    <article class="kpi-card lead">
      <div class="kpi-label">{{ $stats['approved_returns_total'] > 0 ? 'Omzet Bersih Aktif' : 'Total Omzet Aktif' }}</div>
      <div class="kpi-value tabular">Rp {{ number_format($stats['total_omzet'], 0, ',', '.') }}</div>
      <div class="kpi-meta-pills">
        <span class="kpi-meta-pill">{{ $stats['total_orders'] }} pesanan ({{ $stats['today_orders'] }} hari ini)</span>
        @if ($stats['approved_returns_total'] > 0)
          <span class="kpi-meta-pill">Retur -Rp {{ number_format($stats['approved_returns_total'], 0, ',', '.') }}</span>
        @endif
      </div>
    </article>

    <article class="kpi-card">
      <div class="kpi-label">Tagihan Overdue</div>
      <div class="kpi-value tabular {{ $stats['overdue_count'] > 0 ? 'danger' : 'success' }}">
        Rp {{ number_format($stats['overdue_total'], 0, ',', '.') }}
      </div>
      <div class="kpi-meta tabular">{{ $stats['overdue_count'] }} nota melewati jatuh tempo</div>
    </article>

    <article class="kpi-card">
      <div class="kpi-label">Tempo Berjalan</div>
      <div class="kpi-value tabular {{ $stats['tempo_count'] > 0 ? 'warning' : '' }}">
        Rp {{ number_format($stats['tempo_total'], 0, ',', '.') }}
      </div>
      <div class="kpi-meta tabular">{{ $stats['tempo_count'] }} nota dalam masa tenggang</div>
    </article>

    <article class="kpi-card">
      <div class="kpi-label">Katalog &amp; Jaringan</div>
      <div class="kpi-value tabular">{{ $stats['active_products'] }} Produk</div>
      <div class="kpi-meta-pills">
        <span class="kpi-meta-pill">{{ $stats['total_stores'] }} toko</span>
        <span class="kpi-meta-pill">{{ $stats['active_sales'] }} sales aktif</span>
      </div>
    </article>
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
          <p>Pesanan yang dibuat sales melalui aplikasi Android akan tampil otomatis di sini.</p>
          <a href="{{ route('admin.products.create') }}" class="btn btn-primary btn-sm" style="margin-top:8px;">Input Produk Pertama</a>
        </div>
      @else
        <div class="table-scroll" role="region" aria-label="Tabel pesanan terbaru" tabindex="0">
          <table class="data-table">
            <thead>
              <tr>
                <th scope="col">Nota &amp; Toko</th>
                <th scope="col">Metode</th>
                <th scope="col" class="text-right">Total</th>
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
                @endphp
                <tr>
                  <td>
                    <div class="fw-600" style="color:var(--text-primary);">#{{ $order->order_number }}</div>
                    <div class="meta-row">
                      <span>{{ $order->store?->store_name ?? 'Toko' }}</span>
                      <span class="meta-dot" aria-hidden="true">&middot;</span>
                      <span>{{ $order->user?->name ?? 'Sales' }}</span>
                    </div>
                  </td>
                  <td><span class="badge">{{ strtoupper($p?->payment_method ?? 'cash') }}</span></td>
                  <td class="text-right tabular fw-600" style="color:var(--text-primary);">Rp {{ number_format($netAmt, 0, ',', '.') }}</td>
                  <td>
                    @if ($order->order_status === 'cancelled')
                      <span class="badge badge-danger">Dibatalkan</span>
                    @elseif ($isOverdue)
                      <span class="badge badge-danger">Overdue</span>
                    @elseif ($isPartial)
                      <span class="badge badge-warning">Cicilan</span>
                    @elseif ($isPaid)
                      <span class="badge badge-success">Lunas</span>
                    @else
                      <span class="badge badge-primary">Belum Lunas</span>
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

    <section class="card card-flush" aria-labelledby="overdue-heading">
      <header class="card-header">
        <h2 id="overdue-heading" class="card-title">Tagihan Overdue Prioritas</h2>
        <a href="{{ route('admin.orders.index', ['filter' => 'overdue']) }}" class="btn btn-outline btn-sm">Semua</a>
      </header>
      @if ($urgentOverdue->isEmpty())
        <div class="empty-box">
          <div class="empty-icon" aria-hidden="true" style="color:var(--status-success-text); background:var(--status-success-bg);">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg>
          </div>
          <h3>Tidak ada tagihan overdue</h3>
          <p>Seluruh tagihan tempo berjalan dalam kondisi aman.</p>
        </div>
      @else
        <div class="table-scroll" role="region" aria-label="Tabel tagihan overdue" tabindex="0">
          <table class="data-table">
            <thead>
              <tr>
                <th scope="col">Toko &amp; Jatuh Tempo</th>
                <th scope="col" class="text-right">Sisa</th>
                <th scope="col"><span class="sr-only">Aksi</span></th>
              </tr>
            </thead>
            <tbody>
              @foreach ($urgentOverdue as $order)
                @php
                  $remAmt = $order->remainingAmount();
                @endphp
                <tr>
                  <td>
                    <div class="fw-600" style="color:var(--text-primary);">{{ $order->store?->store_name ?? 'Toko' }}</div>
                    <div class="meta-row tabular">
                      <span>#{{ $order->order_number }}</span>
                      <span class="meta-dot" aria-hidden="true">&middot;</span>
                      <span>Jatuh tempo {{ $order->payment?->due_date?->format('d M Y') ?? '-' }}</span>
                    </div>
                  </td>
                  <td class="text-right tabular fw-600" style="color:var(--status-danger-text);">
                    Rp {{ number_format($remAmt, 0, ',', '.') }}
                  </td>
                  <td class="text-right">
                    <a href="{{ route('admin.orders.show', $order) }}" class="btn btn-outline btn-sm">Kelola</a>
                  </td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
      @endif
    </section>
  </div>
@endsection

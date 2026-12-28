@extends('admin.layouts.app')

@section('title', 'Pesanan & Tagihan')

@section('content')
  <div class="page-header">
    <div>
      <h1 class="page-title">Pesanan, Diskon &amp; Tagihan</h1>
      <p class="page-subtitle">Pantau transaksi seluruh sales, setujui permintaan diskon, dan verifikasi pembayaran.</p>
    </div>
  </div>

  <nav class="view-tabs" aria-label="Filter status pesanan">
    @php
      $tabs = [
        'all' => 'Semua',
        'overdue' => 'Overdue',
        'tempo' => 'Tempo Belum Lunas',
        'transfer_pending' => 'Verifikasi Transfer',
        'discount' => 'Minta Diskon',
        'paid' => 'Lunas',
        'cancelled' => 'Dibatalkan',
      ];
    @endphp
    @foreach ($tabs as $key => $label)
      <a href="{{ route('admin.orders.index', ['filter' => $key, 'q' => $search, 'sales_id' => $salesId]) }}"
         class="view-tab {{ $filter === $key ? 'active' : '' }}">
        {{ $label }}
      </a>
    @endforeach
  </nav>

  <form method="GET" action="{{ route('admin.orders.index') }}" class="toolbar" role="search">
    <input type="hidden" name="filter" value="{{ $filter }}">
    <label for="q-orders" class="sr-only">Cari nota atau toko</label>
    <input id="q-orders" type="search" name="q" value="{{ $search }}" class="input" style="max-width:280px;" placeholder="Cari nomor nota atau nama toko...">
    <label for="sales-filter" class="sr-only">Filter berdasarkan sales</label>
    <select id="sales-filter" name="sales_id" class="select" style="max-width:220px;">
      <option value="">Semua Sales</option>
      @foreach ($salesUsers as $sales)
        <option value="{{ $sales->id }}" {{ (string)$salesId === (string)$sales->id ? 'selected' : '' }}>
          {{ $sales->name }}
        </option>
      @endforeach
    </select>
    <button type="submit" class="btn btn-outline">Terapkan</button>
    @if ($search !== '' || !empty($salesId) || $filter !== 'all')
      <a href="{{ route('admin.orders.index') }}" class="btn btn-outline">Reset</a>
    @endif
  </form>

  <section class="card card-flush">
    @if ($orders->isEmpty())
      <div class="empty-box">
        <div class="empty-icon" aria-hidden="true">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Z"/><path d="M14 2v6h6"/></svg>
        </div>
        <h3>Tidak ada pesanan ditemukan</h3>
        <p>Belum ada pesanan yang cocok dengan filter aktif saat ini.</p>
      </div>
    @else
      <div class="table-scroll" role="region" aria-label="Tabel pesanan" tabindex="0">
        <table class="data-table">
          <thead>
            <tr>
              <th scope="col">Nota &amp; Tanggal</th>
              <th scope="col">Toko &amp; Sales</th>
              <th scope="col">Metode</th>
              <th scope="col" class="text-right">Total / Sisa</th>
              <th scope="col">Pembayaran</th>
              <th scope="col">Proses</th>
              <th scope="col" class="text-right">Aksi</th>
            </tr>
          </thead>
          <tbody>
            @foreach ($orders as $order)
              @php
                $p = $order->payment;
                $isPaid = $p && $p->payment_status === 'paid';
                $deductionAmt = $order->approvedReturnDeduction();
                $netAmt = $order->netAmount();
                $paidAmt = $order->effectivePaidAmount();
                $remAmt = $order->remainingAmount();
                $isOverdue = $order->isOverdue();
                $isPartial = !$isPaid && $paidAmt > 0 && $remAmt > 0.01;
                $hasDiscReq = $order->items->contains('is_discount_requested', true);
                $pendingRetCount = $order->pendingReturnCount();
                $statusLabels = [
                  'approved' => 'Disetujui',
                  'processing' => 'Diproses',
                  'completed' => 'Selesai',
                  'cancelled' => 'Dibatalkan',
                ];
              @endphp
              <tr>
                <td>
                  <div class="fw-600" style="color:var(--text-primary);">#{{ $order->order_number }}</div>
                  <div class="text-muted tabular" style="font-size:12px;">{{ $order->created_at->format('d M Y, H:i') }}</div>
                  @if ($hasDiscReq || $pendingRetCount > 0)
                    <div class="prod-meta-row">
                      @if ($hasDiscReq)
                        <span class="badge badge-warning">Minta Diskon</span>
                      @endif
                      @if ($pendingRetCount > 0)
                        <span class="badge badge-danger">{{ $pendingRetCount }} Retur Menunggu</span>
                      @endif
                    </div>
                  @endif
                </td>
                <td>
                  <div class="fw-600" style="color:var(--text-primary);">{{ $order->store?->store_name ?? 'Toko' }}</div>
                  <div class="text-muted" style="font-size:12px;">{{ $order->user?->name ?? 'Sales' }}</div>
                </td>
                <td>
                  <span class="badge">{{ strtoupper($p?->payment_method ?? 'cash') }}</span>
                  @if ($p?->due_date && !$isPaid)
                    <div class="text-muted tabular" style="font-size:11.5px; margin-top:4px;">JT: {{ $p->due_date->format('d M Y') }}</div>
                  @endif
                </td>
                <td class="text-right tabular">
                  <div class="fw-600" style="color:var(--text-primary);">Rp {{ number_format($netAmt, 0, ',', '.') }}</div>
                  @if ($deductionAmt > 0)
                    <div style="font-size:11.5px; color:var(--status-warning-text); font-weight:500;">
                      Retur -Rp {{ number_format($deductionAmt, 0, ',', '.') }}
                    </div>
                  @endif
                  @if ($isPartial)
                    <div style="font-size:11.5px; color:var(--status-danger-text); font-weight:600;">
                      Sisa Rp {{ number_format($remAmt, 0, ',', '.') }}
                    </div>
                  @endif
                </td>
                <td>
                  @if ($order->order_status === 'cancelled')
                    <span class="badge badge-danger">Dibatalkan</span>
                  @elseif ($isOverdue)
                    <span class="badge badge-danger">{{ $isPartial ? 'Overdue (Cicil)' : 'Overdue' }}</span>
                  @elseif ($isPartial)
                    <span class="badge badge-warning">Cicilan</span>
                  @elseif ($isPaid)
                    <span class="badge badge-success">Lunas</span>
                  @elseif (($p?->payment_method ?? '') === 'transfer')
                    <span class="badge badge-primary">Cek Bukti</span>
                  @else
                    <span class="badge badge-warning">Belum Lunas</span>
                  @endif
                </td>
                <td>
                  <span class="badge {{ $order->order_status === 'cancelled' ? 'badge-danger' : ($order->order_status === 'completed' ? 'badge-success' : '') }}">
                    {{ $statusLabels[$order->order_status] ?? ucfirst($order->order_status) }}
                  </span>
                </td>
                <td class="text-right">
                  <a href="{{ route('admin.orders.show', $order) }}" class="btn btn-outline btn-sm">Kelola</a>
                </td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>

      @if ($orders->hasPages())
        <div class="pagination-bar">
          <div class="tabular">Menampilkan {{ $orders->firstItem() }} sampai {{ $orders->lastItem() }} dari {{ $orders->total() }} pesanan</div>
          <div class="pagination-links">
            @if ($orders->onFirstPage())
              <span class="btn btn-outline btn-sm" style="opacity:.45; pointer-events:none;">Sebelumnya</span>
            @else
              <a href="{{ $orders->previousPageUrl() }}" class="btn btn-outline btn-sm">Sebelumnya</a>
            @endif
            @if ($orders->hasMorePages())
              <a href="{{ $orders->nextPageUrl() }}" class="btn btn-outline btn-sm">Berikutnya</a>
            @else
              <span class="btn btn-outline btn-sm" style="opacity:.45; pointer-events:none;">Berikutnya</span>
            @endif
          </div>
        </div>
      @endif
    @endif
  </section>
@endsection

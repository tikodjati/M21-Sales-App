@extends('admin.layouts.app')

@section('title', 'Pesanan & Tagihan')

@section('content')
  <div class="page-header">
    <div>
      <h1 class="page-title">Pesanan, Diskon &amp; Tagihan</h1>
      <p class="page-subtitle">Pantau transaksi seluruh sales, akumulasi value PO per tanggal, dan verifikasi pembayaran.</p>
    </div>
  </div>

  {{-- Ringkasan Akumulasi Value PO --}}
  <section class="summary-strip" aria-label="Akumulasi value PO">
    <div class="summary-cell lead">
      <div class="summary-label">
        {{ $selectedDate ? 'Akumulasi Value PO (' . $poSummary['selected_date_label'] . ')' : 'Value PO Hari Ini (' . $poSummary['today_date_label'] . ')' }}
      </div>
      <div class="summary-value tabular">
        Rp {{ number_format($selectedDate ? $poSummary['filtered_value'] : $poSummary['today_value'], 0, ',', '.') }}
      </div>
      <div class="summary-sub tabular">
        @if ($selectedDate)
          <span>{{ $poSummary['filtered_active_count'] }} nota aktif</span>
          @if ($poSummary['filtered_returns'] > 0)
            <span class="meta-dot" aria-hidden="true">&middot;</span>
            <span style="color:var(--status-warning-text); font-weight:600;">Retur -Rp {{ number_format($poSummary['filtered_returns'], 0, ',', '.') }}</span>
          @endif
        @else
          <span>{{ $poSummary['today_active_count'] }} nota aktif hari ini</span>
          @if ($poSummary['today_returns'] > 0)
            <span class="meta-dot" aria-hidden="true">&middot;</span>
            <span style="color:var(--status-warning-text); font-weight:600;">Retur -Rp {{ number_format($poSummary['today_returns'], 0, ',', '.') }}</span>
          @endif
        @endif
      </div>
    </div>

    <div class="summary-cell">
      <div class="summary-label">{{ $selectedDate ? 'Filter Tanggal' : 'Total PO Terfilter' }}</div>
      <div class="summary-value tabular">
        @if ($selectedDate)
          {{ $poSummary['selected_date_label'] }}
        @else
          Rp {{ number_format($poSummary['filtered_value'], 0, ',', '.') }}
        @endif
      </div>
      <div class="summary-sub tabular">
        @if ($selectedDate)
          {{ $poSummary['filtered_cancelled_count'] }} dibatalkan
        @else
          {{ $poSummary['filtered_active_count'] }} nota aktif &middot; {{ $poSummary['selected_date_label'] }}
        @endif
      </div>
    </div>

    <div class="summary-cell">
      <div class="summary-label">Akses Cepat Tanggal</div>
      <div style="display:flex; gap:6px; flex-wrap:wrap; margin-top:6px;">
        <a href="{{ route('admin.orders.index', ['filter' => $filter, 'q' => $search, 'sales_id' => $salesId, 'date' => $poSummary['today_date']]) }}"
           class="btn btn-sm {{ $selectedDate === $poSummary['today_date'] ? 'btn-primary' : 'btn-outline' }}">Hari Ini</a>
        <a href="{{ route('admin.orders.index', ['filter' => $filter, 'q' => $search, 'sales_id' => $salesId, 'date' => $poSummary['yesterday_date']]) }}"
           class="btn btn-sm {{ $selectedDate === $poSummary['yesterday_date'] ? 'btn-primary' : 'btn-outline' }}">Kemarin</a>
        <a href="{{ route('admin.orders.index', ['filter' => $filter, 'q' => $search, 'sales_id' => $salesId]) }}"
           class="btn btn-sm {{ empty($selectedDate) ? 'btn-primary' : 'btn-outline' }}">Semua</a>
      </div>
    </div>
  </section>

  <nav class="view-tabs" aria-label="Filter status pesanan">
    @php
      $tabs = [
        'all' => 'Semua',
        'overdue' => 'Overdue',
        'tempo' => 'Tempo Belum Lunas',
        'settlement_pending' => 'Verifikasi Setoran',
        'transfer_pending' => 'Verifikasi Transfer',
        'discount' => 'Minta Diskon',
        'paid' => 'Lunas',
        'cancelled' => 'Dibatalkan',
      ];
    @endphp
    @foreach ($tabs as $key => $label)
      <a href="{{ route('admin.orders.index', ['filter' => $key, 'q' => $search, 'sales_id' => $salesId, 'date' => $selectedDate]) }}"
         class="view-tab {{ $filter === $key ? 'active' : '' }}">
        {{ $label }}
      </a>
    @endforeach
  </nav>

  <form method="GET" action="{{ route('admin.orders.index') }}" class="toolbar" role="search">
    <input type="hidden" name="filter" value="{{ $filter }}">
    <label for="q-orders" class="sr-only">Cari nota atau toko</label>
    <input id="q-orders" type="search" name="q" value="{{ $search }}" class="input" style="max-width:250px;" placeholder="Cari nomor nota, kode, atau toko...">
    <label for="sales-filter" class="sr-only">Filter berdasarkan sales</label>
    <select id="sales-filter" name="sales_id" class="select" style="max-width:200px;" data-auto-submit>
      <option value="">Semua Sales</option>
      @foreach ($salesUsers as $sales)
        <option value="{{ $sales->id }}" {{ (string)$salesId === (string)$sales->id ? 'selected' : '' }}>
          {{ $sales->name }}
        </option>
      @endforeach
    </select>
    <label for="date-filter" class="sr-only">Filter tanggal eksekusi transaksi</label>
    <input id="date-filter" type="date" name="date" value="{{ $selectedDate }}" class="input tabular" style="max-width:170px;" data-auto-submit>
    <button type="submit" class="btn btn-outline">Terapkan</button>
    @if ($search !== '' || !empty($salesId) || $filter !== 'all' || !empty($selectedDate))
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
              <th scope="col">Toko &amp; Nota</th>
              <th scope="col">Sales</th>
              <th scope="col">Metode</th>
              <th scope="col" class="text-right">Tagihan / Sisa</th>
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
                $pendingSettleCount = $order->pendingSettlementCount();
                $methodText = match ($p?->payment_method ?? 'cash') {
                  'tempo' => 'Tempo',
                  'transfer' => 'Transfer BRI',
                  default => 'Cash',
                };
                $statusLabels = [
                  'approved' => 'Disetujui',
                  'processing' => 'Diproses',
                  'completed' => 'Selesai',
                  'cancelled' => 'Dibatalkan',
                ];
              @endphp
              <tr>
                <td>
                  <div class="fw-600" style="color:var(--text-primary); display:flex; align-items:center; gap:6px; flex-wrap:wrap;">
                    <span>{{ $order->store?->store_name ?? 'Toko' }}</span>
                    @if (!empty($order->store?->store_code))
                      <span class="sku-tag">{{ $order->store->store_code }}</span>
                    @endif
                  </div>
                  <div class="meta-row">
                    <span class="order-code">#{{ $order->order_number }}</span>
                    <span class="meta-dot" aria-hidden="true">&middot;</span>
                    <span class="tabular">{{ $order->created_at->format('d M Y, H:i') }}</span>
                  </div>
                  @if ($hasDiscReq || $pendingRetCount > 0 || $pendingSettleCount > 0 || !empty(trim((string) $order->notes)))
                    <div class="prod-meta-row">
                      @if ($pendingSettleCount > 0)
                        <span class="badge badge-warning">{{ $pendingSettleCount }} Setoran Menunggu</span>
                      @endif
                      @if ($pendingRetCount > 0)
                        <span class="badge badge-danger">{{ $pendingRetCount }} Retur Menunggu</span>
                      @endif
                      @if ($hasDiscReq)
                        <span class="badge badge-warning">Minta Diskon</span>
                      @endif
                      @if (!empty(trim((string) $order->notes)))
                        <span class="badge badge-primary" title="{{ $order->notes }}">Ada Catatan</span>
                      @endif
                    </div>
                    @if (!empty(trim((string) $order->notes)))
                      <div class="text-muted" style="font-size:11.5px; margin-top:3px; max-width:260px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;">
                        {{ \Illuminate\Support\Str::limit(strtok($order->notes, "\n"), 64) }}
                      </div>
                    @endif
                  @endif
                </td>
                <td style="color:var(--text-body);">{{ $order->user?->name ?? 'Sales' }}</td>
                <td>
                  <div class="method-label">{{ $methodText }}</div>
                  @if ($p?->due_date && !$isPaid)
                    <div class="text-muted tabular" style="font-size:11.5px; margin-top:2px;">JT {{ $p->due_date->format('d M Y') }}</div>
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
                    <span class="status-inline danger"><span class="status-dot" aria-hidden="true"></span>Dibatalkan</span>
                  @elseif ($isOverdue)
                    <span class="status-inline danger"><span class="status-dot" aria-hidden="true"></span>{{ $isPartial ? 'Overdue (Cicil)' : 'Overdue' }}</span>
                  @elseif ($isPartial)
                    <span class="status-inline warning"><span class="status-dot" aria-hidden="true"></span>Cicilan</span>
                  @elseif ($isPaid)
                    <span class="status-inline success"><span class="status-dot" aria-hidden="true"></span>Lunas</span>
                  @elseif (($p?->payment_method ?? '') === 'transfer')
                    <span class="status-inline primary"><span class="status-dot" aria-hidden="true"></span>Cek Bukti</span>
                  @else
                    <span class="status-inline warning"><span class="status-dot" aria-hidden="true"></span>Belum Lunas</span>
                  @endif
                </td>
                <td style="color:var(--text-muted); font-size:12.5px; font-weight:500;">
                  {{ $statusLabels[$order->order_status] ?? ucfirst($order->order_status) }}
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

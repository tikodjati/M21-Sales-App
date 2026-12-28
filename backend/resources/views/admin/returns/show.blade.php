@extends('admin.layouts.app')

@section('title', 'Retur #' . $orderReturn->return_number)

@section('content')
  <div class="page-header">
    <div>
      <h1 class="page-title">Retur #{{ $orderReturn->return_number }}</h1>
      <div class="page-subtitle meta-row" style="font-size:13px;">
        <span>Nota #{{ $orderReturn->order?->order_number ?? '-' }}</span>
        <span class="meta-dot" aria-hidden="true">&middot;</span>
        <span>{{ $orderReturn->store?->store_name ?? 'Toko' }}</span>
        <span class="meta-dot" aria-hidden="true">&middot;</span>
        <span>Diajukan oleh {{ $orderReturn->user?->name ?? 'Sales' }}</span>
        <span class="meta-dot" aria-hidden="true">&middot;</span>
        <span class="tabular">{{ $orderReturn->created_at->format('d M Y, H:i') }}</span>
      </div>
    </div>
    <div class="header-actions">
      <a href="{{ route('admin.orders.show', $orderReturn->order_id) }}" class="btn btn-outline">Buka Nota #{{ $orderReturn->order?->order_number ?? '' }}</a>
      <a href="{{ route('admin.returns.index') }}" class="btn btn-outline">Kembali ke Retur</a>
    </div>
  </div>

  <div class="two-col">
    <div style="display:flex; flex-direction:column; gap:16px;">
      <section class="card">
        <div style="display:flex; flex-wrap:wrap; justify-content:space-between; align-items:center; gap:10px; margin-bottom:14px;">
          <h2 class="card-title">Ringkasan Pengajuan Retur</h2>
          <div class="prod-meta-row" style="margin-top:0;">
            <span class="badge {{ $orderReturn->return_type === 'delivery' ? 'badge-primary' : 'badge-warning' }}">
              {{ $orderReturn->returnTypeLabel() }}
            </span>
            <span class="badge">{{ $orderReturn->resolutionLabel() }}</span>
            @if ($orderReturn->status === 'approved')
              <span class="badge badge-success">Disetujui</span>
            @elseif ($orderReturn->status === 'rejected')
              <span class="badge badge-danger">Ditolak</span>
            @else
              <span class="badge badge-warning">Menunggu Persetujuan</span>
            @endif
          </div>
        </div>

        <div class="return-detail-grid">
          <div>
            <div class="kpi-label">Total Nilai Retur</div>
            <div class="font-display tabular fw-600" style="font-size:22px; color:var(--accent-default); margin-top:2px;">
              Rp {{ number_format($orderReturn->total_return_amount, 0, ',', '.') }}
            </div>
          </div>
          <div>
            <div class="kpi-label">Alasan Utama</div>
            <div class="fw-600" style="color:var(--text-primary); margin-top:4px;">{{ $orderReturn->reason }}</div>
          </div>
        </div>

        @if ($orderReturn->notes)
          <div style="margin-top:14px; padding-top:12px; border-top:1px solid var(--border-default);">
            <div class="kpi-label" style="margin-bottom:4px;">Kronologi / Catatan Pengaju</div>
            <div style="white-space:pre-wrap; font-size:13px; color:var(--text-body);">{{ $orderReturn->notes }}</div>
          </div>
        @endif

        @if ($orderReturn->admin_note)
          <div style="margin-top:14px; padding-top:12px; border-top:1px solid var(--border-default);">
            <div class="kpi-label" style="margin-bottom:4px;">Catatan Keputusan Admin</div>
            <div style="white-space:pre-wrap; font-size:13px; color:var(--text-primary); font-weight:500;">{{ $orderReturn->admin_note }}</div>
          </div>
        @endif
      </section>

      <section class="card card-flush">
        <header class="card-header">
          <h2 class="card-title">Daftar Barang Diretur</h2>
          <span class="badge tabular">{{ $orderReturn->items->count() }} baris</span>
        </header>
        @if ($orderReturn->items->isEmpty())
          <div style="padding:18px; font-size:13px; color:var(--text-muted);">
            Retur ini berupa penyesuaian nominal tagihan langsung tanpa pengembalian fisik item barang.
          </div>
        @else
          <div class="table-scroll" role="region" aria-label="Daftar item retur" tabindex="0">
            <table class="data-table">
              <thead>
                <tr>
                  <th scope="col">Produk</th>
                  <th scope="col">Kondisi</th>
                  <th scope="col" class="text-right">Qty</th>
                  <th scope="col" class="text-right">Harga Satuan</th>
                  <th scope="col" class="text-right">Subtotal</th>
                </tr>
              </thead>
              <tbody>
                @foreach ($orderReturn->items as $item)
                  <tr>
                    <td class="fw-600" style="color:var(--text-primary);">{{ $item->product?->product_name ?? 'Produk' }}</td>
                    <td>
                      <span class="badge {{ in_array($item->item_condition, ['damaged', 'expired'], true) ? 'badge-danger' : 'badge-warning' }}">
                        {{ $item->conditionLabel() }}
                      </span>
                    </td>
                    <td class="text-right tabular fw-500">{{ $item->quantity }} {{ strtoupper($item->unit) }}</td>
                    <td class="text-right tabular">Rp {{ number_format($item->unit_price, 0, ',', '.') }}</td>
                    <td class="text-right tabular fw-600" style="color:var(--text-primary);">Rp {{ number_format($item->subtotal, 0, ',', '.') }}</td>
                  </tr>
                @endforeach
              </tbody>
            </table>
          </div>
        @endif
      </section>

      @if ($orderReturn->resolvedPhotoUrl())
        <section class="card">
          <h2 class="card-title" style="margin-bottom:12px;">Foto Bukti Retur</h2>
          <img src="{{ $orderReturn->resolvedPhotoUrl() }}"
               alt="Foto bukti retur {{ $orderReturn->return_number }}"
               class="proof-preview">
        </section>
      @endif
    </div>

    <div style="display:flex; flex-direction:column; gap:16px;">
      @if ($orderReturn->status === 'pending')
        <section class="card">
          <h2 class="card-title" style="margin-bottom:8px;">Setujui Pengajuan Retur</h2>
          <p class="help-text" style="margin:0 0 12px;">
            @if ($orderReturn->resolution === 'deduct_bill')
              Persetujuan akan memotong sisa tagihan nota #{{ $orderReturn->order?->order_number }} sebesar Rp {{ number_format($orderReturn->total_return_amount, 0, ',', '.') }} secara otomatis.
            @elseif ($orderReturn->resolution === 'replace_goods')
              Persetujuan akan mencatat penukaran barang baru untuk toko tanpa mengubah nilai tagihan nota.
            @elseif ($orderReturn->resolution === 'refund_cash')
              Persetujuan akan mencatat Refund Tunai sebesar Rp {{ number_format($orderReturn->total_return_amount, 0, ',', '.') }} kepada toko.
            @elseif ($orderReturn->resolution === 'refund_transfer')
              Persetujuan akan mencatat Refund Transfer sebesar Rp {{ number_format($orderReturn->total_return_amount, 0, ',', '.') }} kepada toko.
            @else
              Persetujuan akan mencatat penyelesaian {{ $orderReturn->resolutionLabel() }} untuk pengajuan retur ini.
            @endif
          </p>
          <form method="POST" action="{{ route('admin.returns.approve', $orderReturn) }}">
            @csrf
            <div class="field">
              <label for="approve_admin_note">Catatan Persetujuan / Referensi (Opsional)</label>
              <input id="approve_admin_note" name="admin_note" type="text" class="input" placeholder="contoh: Barang fisik diterima gudang / bukti transfer refund">
            </div>
            <button type="submit" class="btn btn-success btn-full">Setujui Retur</button>
          </form>
        </section>

        <section class="card">
          <h2 class="card-title" style="margin-bottom:8px;">Tolak Pengajuan Retur</h2>
          <p class="help-text" style="margin:0 0 12px;">
            Jika ditolak, tagihan nota tidak berubah dan kuota retur barang kembali tersedia.
          </p>
          <form method="POST" action="{{ route('admin.returns.reject', $orderReturn) }}">
            @csrf
            <div class="field">
              <label for="reject_admin_note">Alasan Penolakan (Wajib)</label>
              <textarea id="reject_admin_note" name="admin_note" class="textarea" required placeholder="Jelaskan alasan penolakan agar sales mengetahuinya..."></textarea>
            </div>
            <button type="submit" class="btn btn-danger-soft btn-full">Tolak Pengajuan</button>
          </form>
        </section>
      @else
        <section class="card">
          <h2 class="card-title" style="margin-bottom:10px;">Keputusan Admin</h2>
          <div style="display:grid; gap:6px; font-size:13px;">
            <div style="display:flex; justify-content:space-between;">
              <span class="text-muted">Status</span>
              @if ($orderReturn->status === 'approved')
                <span class="badge badge-success">Disetujui</span>
              @else
                <span class="badge badge-danger">Ditolak</span>
              @endif
            </div>
            <div style="display:flex; justify-content:space-between;">
              <span class="text-muted">Diproses Oleh</span>
              <span class="fw-600">{{ $orderReturn->approver?->name ?? 'Admin' }}</span>
            </div>
            <div style="display:flex; justify-content:space-between;">
              <span class="text-muted">Waktu Keputusan</span>
              <span class="tabular">{{ $orderReturn->approved_at?->format('d M Y, H:i') ?? '-' }}</span>
            </div>
          </div>
        </section>
      @endif

      @if ($orderReturn->order)
        @php $ord = $orderReturn->order; @endphp
        <section class="card">
          <h2 class="card-title" style="margin-bottom:10px;">Keuangan Nota #{{ $ord->order_number }}</h2>
          <div style="display:grid; gap:7px; font-size:13px;">
            <div style="display:flex; justify-content:space-between;">
              <span class="text-muted">Total Nota Awal</span>
              <span class="tabular fw-600">Rp {{ number_format($ord->total_amount, 0, ',', '.') }}</span>
            </div>
            <div style="display:flex; justify-content:space-between;">
              <span class="text-muted">Total Potongan Retur</span>
              <span class="tabular fw-600" style="color:var(--status-warning-text);">
                - Rp {{ number_format($ord->approvedReturnDeduction(), 0, ',', '.') }}
              </span>
            </div>
            <div style="display:flex; justify-content:space-between;">
              <span class="text-muted">Tagihan Bersih</span>
              <span class="tabular fw-600" style="color:var(--text-primary);">Rp {{ number_format($ord->netAmount(), 0, ',', '.') }}</span>
            </div>
            <div style="display:flex; justify-content:space-between;">
              <span class="text-muted">Sudah Terbayar</span>
              <span class="tabular fw-600" style="color:var(--status-success-text);">Rp {{ number_format($ord->effectivePaidAmount(), 0, ',', '.') }}</span>
            </div>
            <div style="display:flex; justify-content:space-between; padding-top:6px; border-top:1px solid var(--border-default);">
              <span class="text-muted fw-600">Sisa Tagihan</span>
              <span class="tabular fw-600" style="color:{{ $ord->remainingAmount() > 0 ? 'var(--status-danger-text)' : 'var(--status-success-text)' }};">
                Rp {{ number_format($ord->remainingAmount(), 0, ',', '.') }}
              </span>
            </div>
          </div>
          <a href="{{ route('admin.orders.show', $ord) }}" class="btn btn-outline btn-sm btn-full" style="margin-top:12px;">
            Kelola Nota Pesanan
          </a>
        </section>
      @endif
    </div>
  </div>
@endsection

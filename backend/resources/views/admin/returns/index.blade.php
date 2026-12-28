@extends('admin.layouts.app')

@section('title', 'Retur Kiriman & Tagihan')

@section('content')
  <div class="page-header">
    <div>
      <h1 class="page-title">Approval Retur Kiriman &amp; Tagihan</h1>
      <p class="page-subtitle">Pengajuan retur dikirim oleh sales dari aplikasi mobile dan wajib mendapat persetujuan Admin terlebih dahulu.</p>
    </div>
  </div>

  <section class="kpi-grid" aria-label="Ringkasan retur">
    <article class="kpi-card lead">
      <div class="kpi-label">Total Nilai Retur Disetujui</div>
      <div class="kpi-value tabular">Rp {{ number_format($summary['approved_total'], 0, ',', '.') }}</div>
      <div class="kpi-meta tabular">{{ $summary['approved_count'] }} retur telah disetujui</div>
    </article>

    <article class="kpi-card">
      <div class="kpi-label">Menunggu Persetujuan</div>
      <div class="kpi-value tabular {{ $summary['pending_count'] > 0 ? 'warning' : 'success' }}">
        {{ $summary['pending_count'] }} Retur
      </div>
      <div class="kpi-meta">Perlu tinjauan admin</div>
    </article>

    <article class="kpi-card">
      <div class="kpi-label">Potongan Tagihan / Refund</div>
      <div class="kpi-value tabular">Rp {{ number_format($summary['deduct_bill_total'] + $summary['refund_total'], 0, ',', '.') }}</div>
      <div class="kpi-meta-pills">
        <span class="kpi-meta-pill">Potong: Rp {{ number_format($summary['deduct_bill_total'], 0, ',', '.') }}</span>
        <span class="kpi-meta-pill">Refund: Rp {{ number_format($summary['refund_total'], 0, ',', '.') }}</span>
      </div>
    </article>

    <article class="kpi-card">
      <div class="kpi-label">Pengajuan Ditolak</div>
      <div class="kpi-value tabular">{{ $summary['rejected_count'] }} Retur</div>
      <div class="kpi-meta">Kuota barang otomatis dipulihkan</div>
    </article>
  </section>

  <nav class="view-tabs" aria-label="Filter status retur">
    @php
      $statusTabs = [
        'all' => 'Semua',
        'pending' => 'Menunggu',
        'approved' => 'Disetujui',
        'rejected' => 'Ditolak',
      ];
    @endphp
    @foreach ($statusTabs as $key => $label)
      <a href="{{ route('admin.returns.index', ['status' => $key, 'return_type' => $returnType, 'resolution' => $resolution, 'q' => $search]) }}"
         class="view-tab {{ $status === $key ? 'active' : '' }}">
        <span>{{ $label }}</span>
        @if ($key === 'pending' && $summary['pending_count'] > 0)
          <span class="badge badge-warning tabular">{{ $summary['pending_count'] }}</span>
        @endif
      </a>
    @endforeach
  </nav>

  <form method="GET" action="{{ route('admin.returns.index') }}" class="filter-bar" role="search">
    <input type="hidden" name="status" value="{{ $status }}">
    <div class="filter-search">
      <label for="q-returns" class="sr-only">Cari nomor retur, nota, atau toko</label>
      <input id="q-returns" type="search" name="q" value="{{ $search }}" class="input" placeholder="Cari nomor retur, nota, toko, atau alasan...">
    </div>
    <div class="filter-select-sm">
      <label for="type-filter" class="sr-only">Filter jenis retur</label>
      <select id="type-filter" name="return_type" class="select" data-auto-submit>
        <option value="all" {{ $returnType === 'all' ? 'selected' : '' }}>Semua Jenis</option>
        <option value="delivery" {{ $returnType === 'delivery' ? 'selected' : '' }}>Retur Kiriman</option>
        <option value="billing" {{ $returnType === 'billing' ? 'selected' : '' }}>Retur Tagihan</option>
      </select>
    </div>
    <div class="filter-select">
      <label for="resolution-filter" class="sr-only">Filter penyelesaian retur</label>
      <select id="resolution-filter" name="resolution" class="select" data-auto-submit>
        <option value="all" {{ $resolution === 'all' ? 'selected' : '' }}>Semua Penyelesaian</option>
        @foreach (\App\Models\OrderReturn::RESOLUTIONS as $resKey => $resLabel)
          <option value="{{ $resKey }}" {{ $resolution === $resKey ? 'selected' : '' }}>{{ $resLabel }}</option>
        @endforeach
      </select>
    </div>
    <button type="submit" class="btn btn-outline">Terapkan</button>
    @if ($search !== '' || $status !== 'all' || $returnType !== 'all' || $resolution !== 'all')
      <a href="{{ route('admin.returns.index') }}" class="btn btn-outline">Reset</a>
    @endif
  </form>

  <section class="card card-flush">
    @if ($returns->isEmpty())
      <div class="empty-box">
        <div class="empty-icon" aria-hidden="true">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5"/></svg>
        </div>
        <h3>Belum ada pengajuan retur</h3>
        <p>Pengajuan retur kiriman maupun retur tagihan dari sales di aplikasi mobile akan tampil di sini untuk persetujuan Admin.</p>
      </div>
    @else
      <div class="table-scroll" role="region" aria-label="Tabel data retur" tabindex="0">
        <table class="data-table">
          <thead>
            <tr>
              <th scope="col">No. Retur &amp; Tanggal</th>
              <th scope="col">Nota &amp; Toko</th>
              <th scope="col">Jenis &amp; Penyelesaian</th>
              <th scope="col" class="text-right">Nilai Retur</th>
              <th scope="col">Status</th>
              <th scope="col" class="text-right">Aksi</th>
            </tr>
          </thead>
          <tbody>
            @foreach ($returns as $ret)
              <tr>
                <td>
                  <div class="fw-600" style="color:var(--text-primary);">#{{ $ret->return_number }}</div>
                  <div class="text-muted tabular" style="font-size:12px;">{{ $ret->created_at->format('d M Y, H:i') }}</div>
                  <div class="text-muted" style="font-size:11.5px; margin-top:2px;">Oleh {{ $ret->user?->name ?? 'Sales' }}</div>
                </td>
                <td>
                  <div class="fw-600" style="color:var(--text-primary);">{{ $ret->store?->store_name ?? 'Toko' }}</div>
                  <div class="meta-row">
                    <a href="{{ route('admin.orders.show', $ret->order_id) }}" class="meta-filter-link">#{{ $ret->order?->order_number ?? '-' }}</a>
                    <span class="meta-dot" aria-hidden="true">&middot;</span>
                    <span>{{ $ret->items->count() > 0 ? $ret->items->sum('quantity') . ' satuan barang' : 'Penyesuaian nota' }}</span>
                  </div>
                </td>
                <td>
                  <div class="prod-meta-row" style="margin-top:0;">
                    <span class="badge {{ $ret->return_type === 'delivery' ? 'badge-primary' : 'badge-warning' }}">
                      {{ $ret->returnTypeLabel() }}
                    </span>
                    <span class="badge">{{ $ret->resolutionLabel() }}</span>
                  </div>
                  <div class="text-muted" style="font-size:12px; margin-top:4px; max-width:260px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;">
                    {{ $ret->reason }}
                  </div>
                </td>
                <td class="text-right tabular fw-600" style="color:var(--text-primary);">
                  Rp {{ number_format($ret->total_return_amount, 0, ',', '.') }}
                </td>
                <td>
                  @if ($ret->status === 'approved')
                    <span class="badge badge-success">Disetujui</span>
                  @elseif ($ret->status === 'rejected')
                    <span class="badge badge-danger">Ditolak</span>
                  @else
                    <span class="badge badge-warning">Menunggu</span>
                  @endif
                </td>
                <td class="text-right">
                  <a href="{{ route('admin.returns.show', $ret) }}" class="btn {{ $ret->status === 'pending' ? 'btn-primary' : 'btn-outline' }} btn-sm">
                    {{ $ret->status === 'pending' ? 'Tinjau' : 'Detail' }}
                  </a>
                </td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>

      @if ($returns->hasPages())
        <div class="pagination-bar">
          <div class="tabular">Menampilkan {{ $returns->firstItem() }} sampai {{ $returns->lastItem() }} dari {{ $returns->total() }} retur</div>
          <div class="pagination-links">
            @if ($returns->onFirstPage())
              <span class="btn btn-outline btn-sm" style="opacity:.45; pointer-events:none;">Sebelumnya</span>
            @else
              <a href="{{ $returns->previousPageUrl() }}" class="btn btn-outline btn-sm">Sebelumnya</a>
            @endif
            @if ($returns->hasMorePages())
              <a href="{{ $returns->nextPageUrl() }}" class="btn btn-outline btn-sm">Berikutnya</a>
            @else
              <span class="btn btn-outline btn-sm" style="opacity:.45; pointer-events:none;">Berikutnya</span>
            @endif
          </div>
        </div>
      @endif
    @endif
  </section>
@endsection

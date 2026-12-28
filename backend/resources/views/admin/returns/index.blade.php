@extends('admin.layouts.app')

@section('title', 'Retur Kiriman & Tagihan')

@section('content')
  <div class="page-header">
    <div>
      <h1 class="page-title">Approval Retur Kiriman &amp; Tagihan</h1>
      <p class="page-subtitle">Tinjau pengajuan retur dari sales sebelum memotong tagihan atau mencatat refund.</p>
    </div>
  </div>

  {{-- Compact Unified Summary Strip --}}
  <section class="summary-strip" aria-label="Ringkasan retur">
    <div class="summary-cell lead">
      <div class="summary-label">Total Retur Disetujui</div>
      <div class="summary-value tabular">Rp {{ number_format($summary['approved_total'], 0, ',', '.') }}</div>
      <div class="summary-sub tabular">{{ $summary['approved_count'] }} retur telah diverifikasi</div>
    </div>

    <div class="summary-cell">
      <div class="summary-label">Menunggu Approval</div>
      <div class="summary-value tabular {{ $summary['pending_count'] > 0 ? 'warning' : 'success' }}">
        {{ $summary['pending_count'] }} Pengajuan
      </div>
      <div class="summary-sub">{{ $summary['pending_count'] > 0 ? 'Perlu keputusan admin' : 'Semua sudah diproses' }}</div>
    </div>

    <div class="summary-cell">
      <div class="summary-label">Potongan &amp; Refund</div>
      <div class="summary-value tabular">Rp {{ number_format($summary['deduct_bill_total'] + $summary['refund_total'], 0, ',', '.') }}</div>
      <div class="summary-sub tabular">
        <span>Potong Rp {{ number_format($summary['deduct_bill_total'], 0, ',', '.') }}</span>
        <span class="meta-dot" aria-hidden="true">&middot;</span>
        <span>Refund Rp {{ number_format($summary['refund_total'], 0, ',', '.') }}</span>
      </div>
    </div>

    <div class="summary-cell">
      <div class="summary-label">Ditolak</div>
      <div class="summary-value tabular">{{ $summary['rejected_count'] }} Retur</div>
      <div class="summary-sub">Kuota retur otomatis dipulihkan</div>
    </div>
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
        <p>Pengajuan retur kiriman maupun retur tagihan dari sales akan tampil di sini untuk persetujuan Admin.</p>
      </div>
    @else
      <div class="table-scroll" role="region" aria-label="Tabel data retur" tabindex="0">
        <table class="data-table">
          <thead>
            <tr>
              <th scope="col">Toko &amp; No. Retur</th>
              <th scope="col">Nota Terkait</th>
              <th scope="col">Jenis &amp; Alasan</th>
              <th scope="col" class="text-right">Nilai Retur</th>
              <th scope="col">Status</th>
              <th scope="col" class="text-right">Aksi</th>
            </tr>
          </thead>
          <tbody>
            @foreach ($returns as $ret)
              <tr>
                <td>
                  <div class="fw-600" style="color:var(--text-primary);">{{ $ret->store?->store_name ?? 'Toko' }}</div>
                  <div class="meta-row">
                    <span class="order-code">#{{ $ret->return_number }}</span>
                    <span class="meta-dot" aria-hidden="true">&middot;</span>
                    <span class="tabular">{{ $ret->created_at->format('d M Y, H:i') }}</span>
                  </div>
                </td>
                <td>
                  <div>
                    <a href="{{ route('admin.orders.show', $ret->order_id) }}" class="order-code" style="color:var(--accent-default);">#{{ $ret->order?->order_number ?? '-' }}</a>
                  </div>
                  <div class="text-muted" style="font-size:12px; margin-top:2px;">
                    {{ $ret->user?->name ?? 'Sales' }} &middot; {{ $ret->items->count() > 0 ? $ret->items->sum('quantity') . ' satuan' : 'Koreksi nota' }}
                  </div>
                </td>
                <td>
                  <div class="fw-600" style="color:var(--text-primary); font-size:12.5px;">
                    {{ $ret->returnTypeLabel() }}
                    <span class="text-muted" style="font-weight:500;">&middot; {{ $ret->resolutionLabel() }}</span>
                  </div>
                  <div class="text-muted" style="font-size:12px; margin-top:2px; max-width:260px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;">
                    {{ $ret->reason }}
                  </div>
                </td>
                <td class="text-right tabular fw-600" style="color:var(--text-primary);">
                  Rp {{ number_format($ret->total_return_amount, 0, ',', '.') }}
                </td>
                <td>
                  @if ($ret->status === 'approved')
                    <span class="status-inline success"><span class="status-dot" aria-hidden="true"></span>Disetujui</span>
                  @elseif ($ret->status === 'rejected')
                    <span class="status-inline danger"><span class="status-dot" aria-hidden="true"></span>Ditolak</span>
                  @else
                    <span class="status-inline warning"><span class="status-dot" aria-hidden="true"></span>Menunggu</span>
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

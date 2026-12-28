@extends('admin.layouts.app')

@section('title', 'Data Toko')

@section('content')
  <div class="page-header">
    <div>
      <h1 class="page-title">Data Toko &amp; Teritori</h1>
      <p class="page-subtitle">Pantau seluruh toko binaan, status piutang, dan pembagian teritori sales.</p>
    </div>
  </div>

  <form method="GET" action="{{ route('admin.stores.index') }}" class="toolbar" role="search">
    <label for="q-stores" class="sr-only">Cari toko</label>
    <input id="q-stores" type="search" name="q" value="{{ $search }}" class="input" style="max-width:300px;" placeholder="Cari nama toko, PIC, telepon, atau alamat...">
    <label for="sales-store-filter" class="sr-only">Filter berdasarkan sales</label>
    <select id="sales-store-filter" name="sales_id" class="select" style="max-width:220px;">
      <option value="">Semua Sales</option>
      @foreach ($salesUsers as $sales)
        <option value="{{ $sales->id }}" {{ (string)$salesId === (string)$sales->id ? 'selected' : '' }}>
          {{ $sales->name }}
        </option>
      @endforeach
    </select>
    <button type="submit" class="btn btn-outline">Terapkan</button>
    @if ($search !== '' || !empty($salesId))
      <a href="{{ route('admin.stores.index') }}" class="btn btn-outline">Reset</a>
    @endif
  </form>

  <section class="card card-flush">
    @if ($stores->isEmpty())
      <div class="empty-box">
        <div class="empty-icon" aria-hidden="true">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="m2 7 4.41-4.41A2 2 0 0 1 7.83 2h8.34a2 2 0 0 1 1.42.59L22 7"/><path d="M4 12v8a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-8"/><path d="M2 7h20"/></svg>
        </div>
        <h3>Belum ada toko terdaftar</h3>
        <p>Toko yang didaftarkan sales di lapangan akan muncul otomatis di sini.</p>
      </div>
    @else
      <div class="table-scroll" role="region" aria-label="Tabel data toko" tabindex="0">
        <table class="data-table">
          <thead>
            <tr>
              <th scope="col">Nama Toko &amp; PIC</th>
              <th scope="col">Alamat</th>
              <th scope="col">Sales Penanggung Jawab</th>
              <th scope="col" class="text-right">Piutang Aktif</th>
              <th scope="col" class="text-right">Aksi</th>
            </tr>
          </thead>
          <tbody>
            @foreach ($stores as $store)
              @php
                $unpaidTotal = 0.0;
                $hasOverdue = false;
                $activeOrdersCount = 0;
                foreach ($store->orders as $ord) {
                  if ($ord->order_status === 'cancelled') continue;
                  $activeOrdersCount++;
                  $rem = $ord->remainingAmount();
                  if ($rem > 0.01) {
                    $unpaidTotal += $rem;
                    if ($ord->isOverdue()) {
                      $hasOverdue = true;
                    }
                  }
                }
              @endphp
              <tr>
                <td>
                  <a href="{{ route('admin.stores.show', $store) }}" class="fw-600" style="color:var(--text-primary);">{{ $store->store_name }}</a>
                  <div class="meta-stack" style="margin-top:2px;">
                    <span>{{ $store->owner_name }}</span>
                    <span class="tabular">{{ $store->phone_number }}</span>
                  </div>
                </td>
                <td style="max-width:300px;">
                  <div style="font-size:12.5px; color:var(--text-body);">{{ $store->address }}</div>
                  <div class="text-muted tabular" style="font-size:11px; margin-top:2px;">
                    {{ $activeOrdersCount }} transaksi &middot; GPS {{ number_format($store->latitude, 5) }}, {{ number_format($store->longitude, 5) }}
                  </div>
                </td>
                <td style="color:var(--text-body); font-weight:500;">{{ $store->user?->name ?? '-' }}</td>
                <td class="text-right tabular">
                  @if ($unpaidTotal > 0)
                    <span class="status-inline {{ $hasOverdue ? 'danger' : 'warning' }}">
                      <span class="status-dot" aria-hidden="true"></span>Rp {{ number_format($unpaidTotal, 0, ',', '.') }}
                    </span>
                  @else
                    <span class="status-inline success">
                      <span class="status-dot" aria-hidden="true"></span>Lunas
                    </span>
                  @endif
                </td>
                <td class="text-right">
                  <div class="row-actions">
                    <a href="{{ route('admin.stores.show', $store) }}" class="btn btn-outline btn-sm">Riwayat</a>
                    <a href="{{ route('admin.stores.edit', $store) }}" class="btn btn-outline btn-sm">Edit</a>
                  </div>
                </td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>

      @if ($stores->hasPages())
        <div class="pagination-bar">
          <div class="tabular">Menampilkan {{ $stores->firstItem() }} sampai {{ $stores->lastItem() }} dari {{ $stores->total() }} toko</div>
          <div class="pagination-links">
            @if ($stores->onFirstPage())
              <span class="btn btn-outline btn-sm" style="opacity:.45; pointer-events:none;">Sebelumnya</span>
            @else
              <a href="{{ $stores->previousPageUrl() }}" class="btn btn-outline btn-sm">Sebelumnya</a>
            @endif
            @if ($stores->hasMorePages())
              <a href="{{ $stores->nextPageUrl() }}" class="btn btn-outline btn-sm">Berikutnya</a>
            @else
              <span class="btn btn-outline btn-sm" style="opacity:.45; pointer-events:none;">Berikutnya</span>
            @endif
          </div>
        </div>
      @endif
    @endif
  </section>
@endsection

@extends('admin.layouts.app')

@section('title', 'Master Produk')

@section('content')
  <div class="page-header">
    <div>
      <h1 class="page-title">Master Produk / Barang</h1>
      <p class="page-subtitle">Atur katalog dan harga satuan Pack &amp; Box. Produk Aktif langsung tampil di aplikasi sales.</p>
    </div>
    <a href="{{ route('admin.products.create') }}" class="btn btn-primary">+ Tambah Produk</a>
  </div>

  <nav class="view-tabs" aria-label="Filter status produk">
    <a href="{{ route('admin.products.index', ['q' => $search]) }}" class="view-tab {{ $status === 'all' ? 'active' : '' }}">
      Semua <span class="badge tabular">{{ $counts['all'] }}</span>
    </a>
    <a href="{{ route('admin.products.index', ['status' => 'active', 'q' => $search]) }}" class="view-tab {{ $status === 'active' ? 'active' : '' }}">
      Aktif <span class="badge tabular">{{ $counts['active'] }}</span>
    </a>
    <a href="{{ route('admin.products.index', ['status' => 'inactive', 'q' => $search]) }}" class="view-tab {{ $status === 'inactive' ? 'active' : '' }}">
      Nonaktif <span class="badge tabular">{{ $counts['inactive'] }}</span>
    </a>
  </nav>

  <form method="GET" action="{{ route('admin.products.index') }}" class="toolbar" role="search" id="productSearchForm">
    @if ($status !== 'all')
      <input type="hidden" name="status" value="{{ $status }}">
    @endif
    <label for="q-products" class="sr-only">Cari produk</label>
    <div class="search-autocomplete">
      <input id="q-products" type="search" name="q" value="{{ $search }}" class="input"
        placeholder="Cari nama produk, kode SKU, atau principle..."
        autocomplete="off"
        role="combobox"
        aria-expanded="false"
        aria-autocomplete="list"
        aria-controls="product-suggest-list"
        data-product-suggest
        data-suggest-url="{{ route('admin.products.suggest') }}"
        data-suggest-status="{{ $status }}">
      <div id="product-suggest-list" class="suggest-panel" role="listbox" aria-label="Rekomendasi produk" hidden></div>
    </div>
    <button type="submit" class="btn btn-outline">Cari</button>
    @if ($search !== '')
      <a href="{{ route('admin.products.index', ['status' => $status]) }}" class="btn btn-outline">Reset</a>
    @endif
  </form>

  <section class="card card-flush">
    @if ($products->isEmpty())
      <div class="empty-box">
        <div class="empty-icon" aria-hidden="true">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"/><path d="m3.3 7 8.7 5 8.7-5"/><path d="M12 22V12"/></svg>
        </div>
        @if ($search !== '')
          <h3>Tidak ada produk cocok untuk "{{ $search }}"</h3>
          <p>Periksa ejaan kata kunci atau pilih rekomendasi produk yang paling mirip di bawah ini.</p>
          @if (!empty($didYouMean))
            <div class="did-you-mean">
              <div class="did-you-mean-label">Mungkin maksud Anda:</div>
              <div class="did-you-mean-chips">
                @foreach ($didYouMean as $item)
                  <a href="{{ route('admin.products.index', ['status' => $status, 'q' => $item['product_name']]) }}" class="suggest-chip">
                    <span>{{ $item['product_name'] }}</span>
                    @if (!empty($item['kode']))
                      <span class="suggest-chip-code">{{ $item['kode'] }}</span>
                    @endif
                  </a>
                @endforeach
              </div>
            </div>
          @endif
          <a href="{{ route('admin.products.index', ['status' => $status]) }}" class="btn btn-outline btn-sm" style="margin-top:12px;">Tampilkan Semua Produk</a>
        @else
          <h3>Belum ada produk di katalog</h3>
          <p>Tambahkan barang pertama beserta harga Pack dan Box agar sales dapat membuat pesanan.</p>
          <a href="{{ route('admin.products.create') }}" class="btn btn-primary btn-sm" style="margin-top:8px;">+ Tambah Produk Baru</a>
        @endif
      </div>
    @else
      <div class="table-scroll" role="region" aria-label="Tabel master produk" tabindex="0">
        <table class="data-table">
          <thead>
            <tr>
              <th scope="col">Nama Produk</th>
              <th scope="col" class="text-right">Harga Pack</th>
              <th scope="col" class="text-right">Harga Box</th>
              <th scope="col">Status</th>
              <th scope="col" class="text-right">Aksi</th>
            </tr>
          </thead>
          <tbody>
            @foreach ($products as $product)
              <tr>
                <td>
                  <div class="fw-600" style="color:var(--text-primary);">{{ $product->product_name }}</div>
                  @if ($product->description)
                    <div class="text-muted" style="font-size:12px;">{{ \Illuminate\Support\Str::limit($product->description, 80) }}</div>
                  @endif
                </td>
                <td class="text-right tabular fw-600" style="color:var(--text-primary);">
                  @if ($product->price_pack > 0)
                    <div>Rp {{ number_format($product->price_pack, 0, ',', '.') }}</div>
                  @else
                    <div class="text-muted" style="font-weight:500;">-</div>
                  @endif
                  @if ($product->limit_price_pack > 0)
                    <div class="text-muted" style="font-size:11.5px; font-weight:500;">Limit Rp {{ number_format($product->limit_price_pack, 0, ',', '.') }}</div>
                  @endif
                </td>
                <td class="text-right tabular fw-600" style="color:var(--text-primary);">
                  @if ($product->price_box > 0)
                    <div>Rp {{ number_format($product->price_box, 0, ',', '.') }}</div>
                  @else
                    <div class="text-muted" style="font-weight:500;">-</div>
                  @endif
                  @if ($product->limit_price_box > 0)
                    <div class="text-muted" style="font-size:11.5px; font-weight:500;">Limit Rp {{ number_format($product->limit_price_box, 0, ',', '.') }}</div>
                  @endif
                </td>
                <td>
                  @if ($product->is_active)
                    <span class="badge badge-success">Aktif</span>
                  @else
                    <span class="badge">Nonaktif</span>
                  @endif
                </td>
                <td class="text-right">
                  <div style="display:inline-flex; gap:6px; flex-wrap:wrap; justify-content:flex-end;">
                    <a href="{{ route('admin.products.edit', $product) }}" class="btn btn-outline btn-sm">Edit</a>
                    <form method="POST" action="{{ route('admin.products.toggle', $product) }}">
                      @csrf
                      <button type="submit" class="btn btn-sm {{ $product->is_active ? 'btn-danger-soft' : 'btn-success' }}">
                        {{ $product->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                      </button>
                    </form>
                  </div>
                </td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>

      @if ($products->hasPages())
        <div class="pagination-bar">
          <div class="tabular">Menampilkan {{ $products->firstItem() }} sampai {{ $products->lastItem() }} dari {{ $products->total() }} produk</div>
          <div class="pagination-links">
            @if ($products->onFirstPage())
              <span class="btn btn-outline btn-sm" style="opacity:.45; pointer-events:none;">Sebelumnya</span>
            @else
              <a href="{{ $products->previousPageUrl() }}" class="btn btn-outline btn-sm">Sebelumnya</a>
            @endif
            @if ($products->hasMorePages())
              <a href="{{ $products->nextPageUrl() }}" class="btn btn-outline btn-sm">Berikutnya</a>
            @else
              <span class="btn btn-outline btn-sm" style="opacity:.45; pointer-events:none;">Berikutnya</span>
            @endif
          </div>
        </div>
      @endif
    @endif
  </section>
@endsection

@extends('admin.layouts.app')

@section('title', $isEdit ? 'Edit Produk' : 'Tambah Produk Baru')

@section('content')
  <div class="page-header">
    <div>
      <h1 class="page-title">{{ $isEdit ? 'Edit Produk' : 'Tambah Produk Baru' }}</h1>
      <p class="page-subtitle">Masukkan nama barang dan harga satuan Pack &amp; Box untuk katalog sales.</p>
    </div>
    <a href="{{ route('admin.products.index') }}" class="btn btn-outline">Kembali</a>
  </div>

  <section class="card" style="max-width:720px;">
    <form method="POST" action="{{ $isEdit ? route('admin.products.update', $product) : route('admin.products.store') }}" novalidate>
      @csrf
      @if ($isEdit)
        @method('PUT')
      @endif

      <div class="field">
        <label for="product_name">Nama Produk *</label>
        <input id="product_name" name="product_name" type="text" class="input"
          value="{{ old('product_name', $product->product_name) }}"
          placeholder="contoh: Kopi M21 Signature Blend"
          @error('product_name') aria-invalid="true" aria-describedby="product_name-error" @enderror
          required>
        @error('product_name')
          <p id="product_name-error" class="field-error" role="alert">{{ $message }}</p>
        @enderror
      </div>

      <div class="form-grid">
        <div class="field">
          <label for="sku">Kode Produk / SKU (Opsional)</label>
          <input id="sku" name="sku" type="text" class="input"
            style="font-family:ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;"
            value="{{ old('sku', $product->sku) }}"
            placeholder="contoh: JGJ-AMA"
            @error('sku') aria-invalid="true" aria-describedby="sku-error" @enderror>
          @error('sku')
            <p id="sku-error" class="field-error" role="alert">{{ $message }}</p>
          @enderror
        </div>

        <div class="field">
          <label for="category">Kategori (Opsional)</label>
          <input id="category" name="category" type="text" list="category-options" class="input"
            value="{{ old('category', $product->category) }}"
            placeholder="contoh: FOOD"
            @error('category') aria-invalid="true" aria-describedby="category-error" @enderror>
          @if (!empty($categories))
            <datalist id="category-options">
              @foreach ($categories as $cat)
                <option value="{{ $cat }}">
              @endforeach
            </datalist>
          @endif
          @error('category')
            <p id="category-error" class="field-error" role="alert">{{ $message }}</p>
          @enderror
        </div>
      </div>

      <div class="field">
        <label for="principle">Principle / Pemasok (Opsional)</label>
        <input id="principle" name="principle" type="text" list="principle-options" class="input"
          value="{{ old('principle', $product->principle) }}"
          placeholder="contoh: ARUM MANIS ARIANA"
          @error('principle') aria-invalid="true" aria-describedby="principle-error" @enderror>
        @if (!empty($principles))
          <datalist id="principle-options">
            @foreach ($principles as $p)
              <option value="{{ $p }}">
            @endforeach
          </datalist>
        @endif
        @error('principle')
          <p id="principle-error" class="field-error" role="alert">{{ $message }}</p>
        @enderror
      </div>

      <div class="field">
        <label for="description">Catatan Tambahan (Opsional)</label>
        <textarea id="description" name="description" class="textarea"
          placeholder="Catatan khusus varian, promo, atau keterangan tambahan..."
          @error('description') aria-invalid="true" aria-describedby="description-error" @enderror>{{ old('description', $product->description) }}</textarea>
        @error('description')
          <p id="description-error" class="field-error" role="alert">{{ $message }}</p>
        @enderror
      </div>

      <div class="form-grid">
        <div class="field">
          <label for="price_pack">Harga per Pack (Rp) (Opsional)</label>
          <div class="input-prefix-wrap @error('price_pack') is-invalid @enderror">
            <span class="input-prefix">Rp</span>
            <input id="price_pack" name="price_pack" type="text" inputmode="numeric" data-rupiah class="input tabular"
              value="{{ old('price_pack', ($isEdit && $product->price_pack > 0) ? number_format($product->price_pack, 0, ',', '.') : '') }}"
              placeholder="Kosongkan jika hanya dijual per Box"
              @error('price_pack') aria-invalid="true" aria-describedby="price_pack-error" @enderror>
          </div>
          @error('price_pack')
            <p id="price_pack-error" class="field-error" role="alert">{{ $message }}</p>
          @else
            <span class="help-text">Kosongkan atau isi 0 jika produk hanya menggunakan satuan Box.</span>
          @enderror
        </div>

        <div class="field">
          <label for="price_box">Harga per Box (Rp) *</label>
          <div class="input-prefix-wrap @error('price_box') is-invalid @enderror">
            <span class="input-prefix">Rp</span>
            <input id="price_box" name="price_box" type="text" inputmode="numeric" data-rupiah class="input tabular"
              value="{{ old('price_box', $isEdit ? number_format($product->price_box, 0, ',', '.') : '') }}"
              placeholder="520.000"
              @error('price_box') aria-invalid="true" aria-describedby="price_box-error" @enderror
              required>
          </div>
          @error('price_box')
            <p id="price_box-error" class="field-error" role="alert">{{ $message }}</p>
          @else
            <span class="help-text">Harga grosir per box yang tampil di aplikasi sales.</span>
          @enderror
        </div>
      </div>

      <div class="form-grid">
        <div class="field">
          <label for="limit_price_pack">Limit Harga Pack (Rp) (Internal Admin)</label>
          <div class="input-prefix-wrap">
            <span class="input-prefix">Rp</span>
            <input id="limit_price_pack" name="limit_price_pack" type="text" inputmode="numeric" data-rupiah class="input tabular"
              value="{{ old('limit_price_pack', ($isEdit && $product->limit_price_pack > 0) ? number_format($product->limit_price_pack, 0, ',', '.') : '') }}"
              placeholder="Batas bawah setelah diskon">
          </div>
          <span class="help-text">Hanya tampil di panel Admin sebagai acuan batas diskon.</span>
        </div>

        <div class="field">
          <label for="limit_price_box">Limit Harga Karton / Box (Rp) (Internal Admin)</label>
          <div class="input-prefix-wrap">
            <span class="input-prefix">Rp</span>
            <input id="limit_price_box" name="limit_price_box" type="text" inputmode="numeric" data-rupiah class="input tabular"
              value="{{ old('limit_price_box', ($isEdit && $product->limit_price_box > 0) ? number_format($product->limit_price_box, 0, ',', '.') : '') }}"
              placeholder="Batas bawah setelah diskon">
          </div>
          <span class="help-text">Acuan harga minimum karton saat menyetujui permintaan diskon.</span>
        </div>
      </div>

      <div class="form-grid">
        <div class="field">
          <label for="packs_per_box">Isi Pack per Box (Opsional)</label>
          <input id="packs_per_box" name="packs_per_box" type="number" min="1" class="input tabular"
            value="{{ old('packs_per_box', $product->packs_per_box) }}"
            placeholder="contoh: 10">
        </div>

        <div class="field">
          <label for="pcs_per_box">Isi Pcs / Renteng per Box (Opsional)</label>
          <div style="display:flex; gap:8px;">
            <input id="pcs_per_box" name="pcs_per_box" type="number" min="1" class="input tabular"
              value="{{ old('pcs_per_box', $product->pcs_per_box) }}"
              placeholder="contoh: 100">
            <select name="pcs_unit_label" class="select" style="max-width:120px;" aria-label="Satuan isi terkecil">
              <option value="PCS" {{ old('pcs_unit_label', $product->pcs_unit_label ?: 'PCS') === 'PCS' ? 'selected' : '' }}>PCS</option>
              <option value="RENTENG" {{ old('pcs_unit_label', $product->pcs_unit_label) === 'RENTENG' ? 'selected' : '' }}>RENTENG</option>
            </select>
          </div>
        </div>
      </div>

      <label class="check-row" style="margin:4px 0 18px;">
        <input type="checkbox" name="is_active" value="1" {{ old('is_active', $product->is_active ?? true) ? 'checked' : '' }}>
        <span>Tampilkan produk ini sebagai Aktif di katalog aplikasi sales</span>
      </label>

      <div style="display:flex; gap:8px; flex-wrap:wrap;">
        <button type="submit" class="btn btn-primary">{{ $isEdit ? 'Simpan Perubahan' : 'Simpan Produk Baru' }}</button>
        <a href="{{ route('admin.products.index') }}" class="btn btn-outline">Batal</a>
      </div>
    </form>
  </section>
@endsection

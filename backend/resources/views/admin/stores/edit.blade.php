@extends('admin.layouts.app')

@section('title', 'Edit Toko')

@section('content')
  <div class="page-header">
    <div>
      <h1 class="page-title">Edit Data Toko</h1>
      <p class="page-subtitle">Perbarui informasi toko atau alihkan teritori ke sales lain.</p>
    </div>
    <a href="{{ route('admin.stores.index') }}" class="btn btn-outline">Kembali</a>
  </div>

  <section class="card" style="max-width:740px;">
    <form method="POST" action="{{ route('admin.stores.update', $store) }}" novalidate>
      @csrf
      @method('PUT')

      <div class="field">
        <label for="user_id">Sales Penanggung Jawab *</label>
        <select id="user_id" name="user_id" class="select" @error('user_id') aria-invalid="true" aria-describedby="user_id-error" @enderror required>
          @foreach ($salesUsers as $sales)
            <option value="{{ $sales->id }}" {{ (int)old('user_id', $store->user_id) === (int)$sales->id ? 'selected' : '' }}>
              {{ $sales->name }} ({{ '@' . $sales->username }})
            </option>
          @endforeach
        </select>
        @error('user_id')
          <p id="user_id-error" class="field-error" role="alert">{{ $message }}</p>
        @enderror
      </div>

      <div class="form-grid">
        <div class="field">
          <label for="store_name">Nama Toko *</label>
          <input id="store_name" name="store_name" type="text" class="input" value="{{ old('store_name', $store->store_name) }}" @error('store_name') aria-invalid="true" aria-describedby="store_name-error" @enderror required>
          @error('store_name')
            <p id="store_name-error" class="field-error" role="alert">{{ $message }}</p>
          @enderror
        </div>
        <div class="field">
          <label for="owner_name">Nama Pemilik / PIC *</label>
          <input id="owner_name" name="owner_name" type="text" class="input" value="{{ old('owner_name', $store->owner_name) }}" @error('owner_name') aria-invalid="true" aria-describedby="owner_name-error" @enderror required>
          @error('owner_name')
            <p id="owner_name-error" class="field-error" role="alert">{{ $message }}</p>
          @enderror
        </div>
      </div>

      <div class="field">
        <label for="phone_number">Nomor Telepon / WhatsApp *</label>
        <input id="phone_number" name="phone_number" type="text" class="input tabular" value="{{ old('phone_number', $store->phone_number) }}" @error('phone_number') aria-invalid="true" aria-describedby="phone_number-error" @enderror required>
        @error('phone_number')
          <p id="phone_number-error" class="field-error" role="alert">{{ $message }}</p>
        @enderror
      </div>

      <div class="field">
        <label for="address">Alamat Lengkap *</label>
        <textarea id="address" name="address" class="textarea" @error('address') aria-invalid="true" aria-describedby="address-error" @enderror required>{{ old('address', $store->address) }}</textarea>
        @error('address')
          <p id="address-error" class="field-error" role="alert">{{ $message }}</p>
        @enderror
      </div>

      <div class="form-grid">
        <div class="field">
          <label for="latitude">Latitude *</label>
          <input id="latitude" name="latitude" type="text" class="input tabular" value="{{ old('latitude', $store->latitude) }}" @error('latitude') aria-invalid="true" aria-describedby="latitude-error" @enderror required>
          @error('latitude')
            <p id="latitude-error" class="field-error" role="alert">{{ $message }}</p>
          @enderror
        </div>
        <div class="field">
          <label for="longitude">Longitude *</label>
          <input id="longitude" name="longitude" type="text" class="input tabular" value="{{ old('longitude', $store->longitude) }}" @error('longitude') aria-invalid="true" aria-describedby="longitude-error" @enderror required>
          @error('longitude')
            <p id="longitude-error" class="field-error" role="alert">{{ $message }}</p>
          @enderror
        </div>
      </div>

      <div style="display:flex; gap:8px; flex-wrap:wrap; margin-top:6px;">
        <button type="submit" class="btn btn-primary">Simpan Perubahan Toko</button>
        <a href="{{ route('admin.stores.index') }}" class="btn btn-outline">Batal</a>
      </div>
    </form>
  </section>
@endsection

@extends('admin.layouts.app')

@section('title', $isEdit ? 'Edit Akun' : 'Tambah Akun Baru')

@section('content')
  <div class="page-header">
    <div>
      <h1 class="page-title">{{ $isEdit ? 'Edit Akun Pengguna' : 'Tambah Akun Baru' }}</h1>
      <p class="page-subtitle">Akun Sales langsung dapat digunakan untuk login di aplikasi Android M21.</p>
    </div>
    <a href="{{ route('admin.users.index') }}" class="btn btn-outline">Kembali</a>
  </div>

  <section class="card" style="max-width:700px;">
    <form method="POST" action="{{ $isEdit ? route('admin.users.update', $account) : route('admin.users.store') }}" novalidate>
      @csrf
      @if ($isEdit)
        @method('PUT')
      @endif

      <div class="form-grid">
        <div class="field">
          <label for="name">Nama Lengkap *</label>
          <input id="name" name="name" type="text" class="input" value="{{ old('name', $account->name) }}" placeholder="contoh: Budi Pratama" @error('name') aria-invalid="true" aria-describedby="name-error" @enderror required>
          @error('name')
            <p id="name-error" class="field-error" role="alert">{{ $message }}</p>
          @enderror
        </div>
        <div class="field">
          <label for="username">Username Login *</label>
          <input id="username" name="username" type="text" class="input" value="{{ old('username', $account->username) }}" placeholder="contoh: sales1" @error('username') aria-invalid="true" aria-describedby="username-error" @enderror required>
          @error('username')
            <p id="username-error" class="field-error" role="alert">{{ $message }}</p>
          @enderror
        </div>
      </div>

      <div class="form-grid">
        <div class="field">
          <label for="role">Peran *</label>
          <select id="role" name="role" class="select">
            <option value="sales" {{ old('role', $account->role) === 'sales' ? 'selected' : '' }}>Sales Lapangan</option>
            <option value="admin" {{ old('role', $account->role) === 'admin' ? 'selected' : '' }}>Administrator</option>
          </select>
        </div>
        <div class="field">
          <label for="status">Status Akun *</label>
          <select id="status" name="status" class="select">
            <option value="active" {{ old('status', $account->status) === 'active' ? 'selected' : '' }}>Aktif</option>
            <option value="inactive" {{ old('status', $account->status) === 'inactive' ? 'selected' : '' }}>Nonaktif</option>
          </select>
        </div>
      </div>

      <div class="form-grid">
        <div class="field">
          <label for="password">{{ $isEdit ? 'Kata Sandi Baru (Opsional)' : 'Kata Sandi *' }}</label>
          <input id="password" name="password" type="password" class="input" {{ $isEdit ? '' : 'required' }} placeholder="{{ $isEdit ? 'Kosongkan jika tidak diubah' : 'Minimal 8 karakter' }}" @error('password') aria-invalid="true" aria-describedby="password-error" @enderror>
          @error('password')
            <p id="password-error" class="field-error" role="alert">{{ $message }}</p>
          @enderror
        </div>
        <div class="field">
          <label for="password_confirmation">Konfirmasi Kata Sandi {{ $isEdit ? '' : '*' }}</label>
          <input id="password_confirmation" name="password_confirmation" type="password" class="input" {{ $isEdit ? '' : 'required' }} placeholder="Ulangi kata sandi">
        </div>
      </div>

      <div style="display:flex; gap:8px; flex-wrap:wrap; margin-top:6px;">
        <button type="submit" class="btn btn-primary">{{ $isEdit ? 'Simpan Perubahan' : 'Buat Akun' }}</button>
        <a href="{{ route('admin.users.index') }}" class="btn btn-outline">Batal</a>
      </div>
    </form>
  </section>
@endsection

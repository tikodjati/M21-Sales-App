@extends('admin.layouts.app')

@section('title', 'Akun Sales')

@section('content')
  <div class="page-header">
    <div>
      <h1 class="page-title">Kelola Akun Sales &amp; Admin</h1>
      <p class="page-subtitle">Tambahkan akun sales baru untuk login di aplikasi Android, atau atur ulang kata sandi.</p>
    </div>
    <a href="{{ route('admin.users.create') }}" class="btn btn-primary">+ Tambah Akun</a>
  </div>

  <nav class="view-tabs" aria-label="Filter peran pengguna">
    <a href="{{ route('admin.users.index', ['q' => $search]) }}" class="view-tab {{ $role === 'all' ? 'active' : '' }}">Semua</a>
    <a href="{{ route('admin.users.index', ['role' => 'sales', 'q' => $search]) }}" class="view-tab {{ $role === 'sales' ? 'active' : '' }}">Sales</a>
    <a href="{{ route('admin.users.index', ['role' => 'admin', 'q' => $search]) }}" class="view-tab {{ $role === 'admin' ? 'active' : '' }}">Admin</a>
  </nav>

  <form method="GET" action="{{ route('admin.users.index') }}" class="toolbar" role="search">
    @if ($role !== 'all')
      <input type="hidden" name="role" value="{{ $role }}">
    @endif
    <label for="q-users" class="sr-only">Cari akun pengguna</label>
    <input id="q-users" type="search" name="q" value="{{ $search }}" class="input" style="max-width:300px;" placeholder="Cari nama atau username...">
    <button type="submit" class="btn btn-outline">Cari</button>
    @if ($search !== '')
      <a href="{{ route('admin.users.index', ['role' => $role]) }}" class="btn btn-outline">Reset</a>
    @endif
  </form>

  <section class="card card-flush">
    @if ($users->isEmpty())
      <div class="empty-box">
        <div class="empty-icon" aria-hidden="true">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/></svg>
        </div>
        <h3>Akun tidak ditemukan</h3>
        <p>Tambahkan akun sales pertama agar tim lapangan dapat mulai menggunakan aplikasi.</p>
        <a href="{{ route('admin.users.create') }}" class="btn btn-primary btn-sm" style="margin-top:8px;">+ Tambah Akun Baru</a>
      </div>
    @else
      <div class="table-scroll" role="region" aria-label="Tabel akun pengguna" tabindex="0">
        <table class="data-table">
          <thead>
            <tr>
              <th scope="col">Nama &amp; Username</th>
              <th scope="col">Peran</th>
              <th scope="col">Status</th>
              <th scope="col" class="text-right">Toko Binaan</th>
              <th scope="col" class="text-right">Pesanan</th>
              <th scope="col" class="text-right">Aksi</th>
            </tr>
          </thead>
          <tbody>
            @foreach ($users as $account)
              <tr>
                <td>
                  <div class="fw-600" style="color:var(--text-primary);">{{ $account->name }}</div>
                  <div class="text-muted" style="font-size:12px;">{{ '@' . $account->username }}</div>
                </td>
                <td>
                  <span class="badge {{ $account->role === 'admin' ? 'badge-primary' : '' }}">
                    {{ strtoupper($account->role) }}
                  </span>
                </td>
                <td>
                  <span class="badge {{ $account->status === 'active' ? 'badge-success' : 'badge-danger' }}">
                    {{ $account->status === 'active' ? 'Aktif' : 'Nonaktif' }}
                  </span>
                </td>
                <td class="text-right tabular fw-600">{{ $account->stores_count }}</td>
                <td class="text-right tabular fw-600">{{ $account->orders_count }}</td>
                <td class="text-right">
                  <a href="{{ route('admin.users.edit', $account) }}" class="btn btn-outline btn-sm">Edit / Reset Sandi</a>
                </td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
    @endif
  </section>
@endsection

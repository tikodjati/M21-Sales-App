<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>@yield('title', 'Dashboard') &middot; M21 Admin</title>
  <script>
    (function(){try{if(localStorage.getItem('m21_theme')==='dark'){document.documentElement.classList.add('dark');}}catch(_){}})();
  </script>
  <link rel="stylesheet" href="{{ asset('css/admin.css') }}">
  @stack('head')
</head>
<body>
  <a href="#main-content" class="skip-link">Langsung ke konten utama</a>

  @php
    $adminName = auth()->user()->name ?? 'Admin';
    $initials = collect(preg_split('/\s+/', trim($adminName)))
      ->filter()
      ->take(2)
      ->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))
      ->implode('') ?: 'AD';
  @endphp

  <div class="app-shell">
    <aside class="sidebar" aria-label="Navigasi utama">
      <div class="sidebar-brand">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true">
          <path d="M3 19V5l6.5 8L16 5v14" stroke="#162B5B" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/>
          <path d="M19.5 19V9.5L21 8" stroke="#162B5B" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>
        </svg>
        <span class="brand-wordmark">M21 Admin</span>
        <span class="brand-env">ERP</span>
      </div>

      <nav class="sidebar-nav" aria-label="Menu operasional">
        <div>
          <div class="nav-group-label">Operasional</div>
          <ul class="nav-list" role="list">
            <li>
              <a href="{{ route('admin.dashboard') }}" class="nav-link {{ request()->routeIs('admin.dashboard') ? 'active' : '' }}" @if(request()->routeIs('admin.dashboard')) aria-current="page" @endif>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/></svg>
                <span>Dashboard</span>
              </a>
            </li>
            <li>
              <a href="{{ route('admin.orders.index') }}" class="nav-link {{ request()->routeIs('admin.orders.*') ? 'active' : '' }}" @if(request()->routeIs('admin.orders.*')) aria-current="page" @endif>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Z"/><path d="M14 2v6h6"/><path d="M8 13h8"/><path d="M8 17h6"/></svg>
                <span>Pesanan &amp; Tagihan</span>
              </a>
            </li>
            <li>
              <a href="{{ route('admin.returns.index') }}" class="nav-link {{ request()->routeIs('admin.returns.*') ? 'active' : '' }}" @if(request()->routeIs('admin.returns.*')) aria-current="page" @endif>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5"/><path d="M12 7v5l3 2"/></svg>
                <span>Retur</span>
                @if (($navPendingReturnsCount ?? 0) > 0)
                  <span class="nav-badge tabular" aria-label="{{ $navPendingReturnsCount }} retur menunggu persetujuan">{{ $navPendingReturnsCount }}</span>
                @endif
              </a>
            </li>
            <li>
              <a href="{{ route('admin.timeline.index') }}" class="nav-link {{ request()->routeIs('admin.timeline.*') ? 'active' : '' }}" @if(request()->routeIs('admin.timeline.*')) aria-current="page" @endif>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="6" cy="19" r="3"/><circle cx="18" cy="5" r="3"/><path d="M12 19h4.5a3.5 3.5 0 0 0 0-7h-8a3.5 3.5 0 0 1 0-7H12"/></svg>
                <span>Linimasa Sales</span>
              </a>
            </li>
          </ul>
        </div>

        <div>
          <div class="nav-group-label">Master Data</div>
          <ul class="nav-list" role="list">
            <li>
              <a href="{{ route('admin.products.index') }}" class="nav-link {{ request()->routeIs('admin.products.*') ? 'active' : '' }}" @if(request()->routeIs('admin.products.*')) aria-current="page" @endif>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"/><path d="m3.3 7 8.7 5 8.7-5"/><path d="M12 22V12"/></svg>
                <span>Master Produk</span>
              </a>
            </li>
            <li>
              <a href="{{ route('admin.stores.index') }}" class="nav-link {{ request()->routeIs('admin.stores.*') ? 'active' : '' }}" @if(request()->routeIs('admin.stores.*')) aria-current="page" @endif>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m2 7 4.41-4.41A2 2 0 0 1 7.83 2h8.34a2 2 0 0 1 1.42.59L22 7"/><path d="M4 12v8a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-8"/><path d="M2 7h20"/></svg>
                <span>Data Toko</span>
              </a>
            </li>
            <li>
              <a href="{{ route('admin.users.index') }}" class="nav-link {{ request()->routeIs('admin.users.*') ? 'active' : '' }}" @if(request()->routeIs('admin.users.*')) aria-current="page" @endif>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                <span>Akun Sales</span>
              </a>
            </li>
          </ul>
        </div>
      </nav>

      <div class="sidebar-footer">
        <div class="account-row">
          <div class="avatar-circle" aria-hidden="true">{{ $initials }}</div>
          <div class="account-meta">
            <div class="account-name">{{ $adminName }}</div>
            <div class="account-role">{{ '@' . (auth()->user()->username ?? 'admin') }}</div>
          </div>
        </div>
        <form method="POST" action="{{ route('admin.logout') }}">
          @csrf
          <button type="submit" class="btn btn-outline btn-full btn-sm">Keluar</button>
        </form>
      </div>
    </aside>

    <header class="topbar">
      <div class="topbar-left">
        <button id="mobileMenuBtn" type="button" class="menu-btn" aria-label="Buka menu navigasi" aria-expanded="false" aria-controls="mobileDrawer">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
        </button>

        <nav class="breadcrumb" aria-label="Breadcrumb">
          <ol>
            <li><a href="{{ route('admin.dashboard') }}">M21</a></li>
            <li aria-hidden="true">/</li>
            <li aria-current="page">@yield('title', 'Dashboard')</li>
          </ol>
        </nav>
      </div>

      <div class="topbar-right">
        <button id="openCmdBtn" type="button" class="cmd-trigger" aria-label="Buka navigasi cepat (Ctrl K)">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
          <span class="cmd-trigger-label">Navigasi cepat...</span>
          <kbd class="kbd">Ctrl K</kbd>
        </button>
        <button type="button" class="theme-toggle" data-theme-toggle aria-pressed="false" aria-label="Ganti ke tema gelap">
          <svg class="icon-moon" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z"/></svg>
          <svg class="icon-sun" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2"/><path d="M12 20v2"/><path d="m4.93 4.93 1.41 1.41"/><path d="m17.66 17.66 1.41 1.41"/><path d="M2 12h2"/><path d="M20 12h2"/><path d="m6.34 17.66-1.41 1.41"/><path d="m19.07 4.93-1.41 1.41"/></svg>
          <span data-theme-label>Gelap</span>
        </button>
      </div>
    </header>

    <main id="main-content" class="main-scroll">
      <div class="content-wrap">
        @if (session('success'))
          <div class="alert alert-success" role="status">{{ session('success') }}</div>
        @endif
        @if (session('warning'))
          <div class="alert" role="status" style="background:var(--status-warning-bg, #FEF3C7); color:var(--status-warning-text, #92400E); border:1px solid var(--status-warning-border, #F59E0B);">{{ session('warning') }}</div>
        @endif
        @if (session('error'))
          <div class="alert alert-danger" role="alert">{{ session('error') }}</div>
        @endif
        @if ($errors->any())
          <div class="alert alert-danger" role="alert">
            <strong>Periksa kembali formulir:</strong>
            <ul style="margin:6px 0 0 18px; padding:0;">
              @foreach ($errors->all() as $err)
                <li>{{ $err }}</li>
              @endforeach
            </ul>
          </div>
        @endif

        @yield('content')

        <footer class="main-footer">
          <span>PT M21 Corporation &middot; Panel Administrasi Distribusi</span>
          <span>Data tersinkron langsung dengan aplikasi Android sales</span>
        </footer>
      </div>
    </main>
  </div>

  {{-- Mobile Drawer (<dialog> native focus-trap & Esc) --}}
  <dialog id="mobileDrawer" class="mobile-drawer" aria-label="Menu navigasi mobile">
    <div style="display:flex; flex-direction:column; height:100%;">
      <div class="sidebar-brand" style="justify-content:space-between;">
        <span class="brand-wordmark">M21 Admin</span>
        <button id="closeDrawerBtn" type="button" class="menu-btn" style="display:inline-flex;" aria-label="Tutup menu navigasi">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
        </button>
      </div>
      <nav class="sidebar-nav" aria-label="Menu operasional mobile">
        <ul class="nav-list" role="list">
          <li><a href="{{ route('admin.dashboard') }}" class="nav-link {{ request()->routeIs('admin.dashboard') ? 'active' : '' }}">Dashboard</a></li>
          <li><a href="{{ route('admin.orders.index') }}" class="nav-link {{ request()->routeIs('admin.orders.*') ? 'active' : '' }}">Pesanan &amp; Tagihan</a></li>
          <li>
            <a href="{{ route('admin.returns.index') }}" class="nav-link {{ request()->routeIs('admin.returns.*') ? 'active' : '' }}">
              <span>Retur</span>
              @if (($navPendingReturnsCount ?? 0) > 0)
                <span class="nav-badge tabular">{{ $navPendingReturnsCount }}</span>
              @endif
            </a>
          </li>
          <li><a href="{{ route('admin.products.index') }}" class="nav-link {{ request()->routeIs('admin.products.*') ? 'active' : '' }}">Master Produk</a></li>
          <li><a href="{{ route('admin.timeline.index') }}" class="nav-link {{ request()->routeIs('admin.timeline.*') ? 'active' : '' }}">Linimasa Sales</a></li>
          <li><a href="{{ route('admin.stores.index') }}" class="nav-link {{ request()->routeIs('admin.stores.*') ? 'active' : '' }}">Data Toko</a></li>
          <li><a href="{{ route('admin.users.index') }}" class="nav-link {{ request()->routeIs('admin.users.*') ? 'active' : '' }}">Akun Sales</a></li>
        </ul>
      </nav>
      <div class="sidebar-footer">
        <form method="POST" action="{{ route('admin.logout') }}">
          @csrf
          <button type="submit" class="btn btn-outline btn-full btn-sm">Keluar</button>
        </form>
      </div>
    </div>
  </dialog>

  {{-- Command Palette (<dialog> Ctrl+K) --}}
  <dialog id="commandPalette" class="cmd-dialog" aria-label="Navigasi cepat">
    <div class="cmd-input-row">
      <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
      <label for="cmdSearchInput" class="sr-only">Cari halaman atau tindakan</label>
      <input id="cmdSearchInput" type="text" class="cmd-input" role="combobox" aria-expanded="true" aria-controls="cmdList" aria-autocomplete="list" placeholder="Ketik tujuan: produk, pesanan, overdue, toko, sales...">
      <kbd class="kbd">Esc</kbd>
    </div>
    <ul id="cmdList" class="cmd-list" role="listbox">
      <li class="cmd-item" role="option" data-keywords="dashboard ringkasan omzet beranda"><a href="{{ route('admin.dashboard') }}"><span>Ringkasan Dashboard</span><span class="text-muted">Halaman</span></a></li>
      <li class="cmd-item" role="option" data-keywords="tambah produk baru barang katalog"><a href="{{ route('admin.products.create') }}"><span>+ Tambah Produk Baru</span><span class="text-muted">Aksi</span></a></li>
      <li class="cmd-item" role="option" data-keywords="master produk barang harga pack box"><a href="{{ route('admin.products.index') }}"><span>Master Produk / Barang</span><span class="text-muted">Halaman</span></a></li>
      <li class="cmd-item" role="option" data-keywords="pesanan order tagihan cicilan"><a href="{{ route('admin.orders.index') }}"><span>Pesanan &amp; Tagihan</span><span class="text-muted">Halaman</span></a></li>
      <li class="cmd-item" role="option" data-keywords="retur kiriman tagihan barang rusak pengembalian approval"><a href="{{ route('admin.returns.index') }}"><span>Approval Retur Kiriman &amp; Tagihan</span><span class="text-muted">Halaman</span></a></li>
      <li class="cmd-item" role="option" data-keywords="linimasa timeline sfa perjalanan rute peta gps sales"><a href="{{ route('admin.timeline.index') }}"><span>Linimasa Perjalanan Sales (SFA)</span><span class="text-muted">Halaman</span></a></li>
      <li class="cmd-item" role="option" data-keywords="overdue jatuh tempo menunggak"><a href="{{ route('admin.orders.index', ['filter' => 'overdue']) }}"><span>Filter Tagihan Overdue</span><span class="text-muted">Filter</span></a></li>
      <li class="cmd-item" role="option" data-keywords="transfer bri verifikasi bukti"><a href="{{ route('admin.orders.index', ['filter' => 'transfer_pending']) }}"><span>Verifikasi Transfer BRI</span><span class="text-muted">Filter</span></a></li>
      <li class="cmd-item" role="option" data-keywords="toko teritori peta gps"><a href="{{ route('admin.stores.index') }}"><span>Data Toko &amp; Teritori</span><span class="text-muted">Halaman</span></a></li>
      <li class="cmd-item" role="option" data-keywords="tambah akun sales baru user"><a href="{{ route('admin.users.create') }}"><span>+ Tambah Akun Sales</span><span class="text-muted">Aksi</span></a></li>
      <li class="cmd-item" role="option" data-keywords="akun sales user pengguna"><a href="{{ route('admin.users.index') }}"><span>Kelola Akun Sales</span><span class="text-muted">Halaman</span></a></li>
    </ul>
  </dialog>

  <script src="{{ asset('js/admin.js') }}"></script>
  @stack('scripts')
</body>
</html>

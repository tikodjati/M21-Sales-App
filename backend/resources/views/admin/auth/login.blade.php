<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Masuk Admin &middot; M21 Admin</title>
  <script>
    (function(){try{if(localStorage.getItem('m21_theme')==='dark'){document.documentElement.classList.add('dark');}}catch(_){}})();
  </script>
  <link rel="stylesheet" href="{{ asset('css/admin.css') }}">
</head>
<body>
  <main class="login-shell">
    <section class="login-brand-pane" aria-label="Identitas Sistem">
      <div style="display:flex; align-items:center; gap:10px;">
        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" aria-hidden="true">
          <path d="M3 19V5l6.5 8L16 5v14" stroke="#FFFFFF" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/>
          <path d="M19.5 19V9.5L21 8" stroke="#FFFFFF" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>
        </svg>
        <span style="font-family:var(--font-display); font-weight:700; font-size:17px; letter-spacing:-0.02em;">M21 Corporation</span>
      </div>

      <div>
        <h1>Kontrol katalog barang, pesanan &amp; piutang lapangan.</h1>
        <p>Perubahan harga Pack dan Box, persetujuan diskon, serta verifikasi pembayaran langsung tersinkron ke aplikasi Android sales.</p>
      </div>

      <div style="font-size:12px; color:#94A3B8;">
        PT M21 Corporation &middot; Panel Administrasi Distribusi
      </div>
    </section>

    <section class="login-form-pane" aria-labelledby="login-heading" style="position:relative;">
      <div style="position:absolute; top:20px; right:20px;">
        <button type="button" class="theme-toggle" data-theme-toggle aria-pressed="false" aria-label="Ganti ke tema gelap">
          <svg class="icon-moon" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z"/></svg>
          <svg class="icon-sun" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2"/><path d="M12 20v2"/><path d="m4.93 4.93 1.41 1.41"/><path d="m17.66 17.66 1.41 1.41"/><path d="M2 12h2"/><path d="M20 12h2"/><path d="m6.34 17.66-1.41 1.41"/><path d="m19.07 4.93-1.41 1.41"/></svg>
          <span data-theme-label>Gelap</span>
        </button>
      </div>
      <div class="login-form-box">
        <h2 id="login-heading" style="margin:0 0 4px; font-size:20px; font-weight:700;">M21 Admin Panel</h2>
        <p style="margin:0 0 20px; font-size:13px; color:var(--text-muted);">Masuk menggunakan akun administrator aktif.</p>

        @if (session('success'))
          <div class="alert alert-success" role="status" style="margin-bottom:14px;">{{ session('success') }}</div>
        @endif
        @if (session('error'))
          <div class="alert alert-danger" role="alert" style="margin-bottom:14px;">{{ session('error') }}</div>
        @endif
        @if (!empty($throttleError))
          <div class="alert alert-danger" role="alert" style="margin-bottom:14px;">{{ $throttleError }}</div>
        @endif

        <form method="POST" action="{{ route('admin.login.submit') }}" novalidate>
          @csrf
          <div class="field">
            <label for="username">Username Admin</label>
            <input id="username" name="username" type="text" class="input"
              value="{{ old('username') }}"
              placeholder="admin"
              autocomplete="username"
              @error('username') aria-invalid="true" aria-describedby="username-error" @enderror
              required autofocus>
            @error('username')
              <p id="username-error" class="field-error" role="alert">{{ $message }}</p>
            @enderror
          </div>

          <div class="field">
            <label for="password">Kata Sandi</label>
            <input id="password" name="password" type="password" class="input"
              placeholder="Masukkan kata sandi"
              autocomplete="current-password"
              @error('password') aria-invalid="true" aria-describedby="password-error" @enderror
              required>
            @error('password')
              <p id="password-error" class="field-error" role="alert">{{ $message }}</p>
            @enderror
          </div>

          <label class="check-row" style="margin-bottom:16px; color:var(--text-muted);">
            <input type="checkbox" name="remember" value="1">
            <span>Pertahankan sesi masuk di browser ini</span>
          </label>

          <button type="submit" class="btn btn-primary btn-full">Masuk ke Dashboard</button>
        </form>
      </div>
    </section>
  </main>
  <script src="{{ asset('js/admin.js') }}"></script>
</body>
</html>

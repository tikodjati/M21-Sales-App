@echo off
title M21 Sales App - Demo Server Launcher
call "%~dp0start-db.bat"

echo.
echo ============================================================
echo   M21 SALES APP - MODE PRESENTASI DEMO (USB / WI-FI / HOTSPOT)
echo ============================================================
echo.
echo [INFO] Alamat IP Laptop Aktif (masukkan di tablet jika perlu):
powershell -NoProfile -Command "Get-NetIPAddress -AddressFamily IPv4 | Where-Object { $_.InterfaceAlias -notlike '*Loopback*' -and $_.IPAddress -notlike '169.254.*' } | ForEach-Object { Write-Host ('  - ' + $_.InterfaceAlias + ' : ' + $_.IPAddress + ':8000') }"
echo.
echo [TIPS PRESENTASI AMAN TANPA KABEL USB]:
echo   1. Nyalakan Mobile Hotspot di HP atau Laptop, lalu sambungkan
echo      Laptop + Tablet ke Wi-Fi / Hotspot yang SAMA.
echo   2. Pastikan jaringan Wi-Fi sama dengan profil Firewall yg diizinkan.
echo   3. Jika laptop/tablet pindah ruangan: daftar toko demo baru
echo      ("+ Toko Baru") agar Check-in radius 100m lolos di lokasi demo.
echo.

where adb >nul 2>nul
if %errorlevel% equ 0 (
    adb reverse tcp:8000 tcp:8000 >nul 2>nul
)

echo [INFO] Menjalankan Laravel API Server di http://0.0.0.0:8000 ...
cd /d "%~dp0backend"
php artisan serve --host=0.0.0.0 --port=8000

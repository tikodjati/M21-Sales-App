@echo off
tasklist /fi "imagename eq mysqld.exe" | findstr /i "mysqld.exe" >nul
if %errorlevel% equ 0 (
    echo [INFO] MariaDB / MySQL server sudah berjalan di port 3306.
) else (
    echo [INFO] Menjalankan MariaDB Server...
    start "MariaDB Server" /b mysqld
    timeout /t 2 /nobreak >nul
    echo [OK] MariaDB Server telah dijalankan.
)

@echo off
call "%~dp0start-db.bat"
echo [INFO] Menjalankan Laravel API Server di http://127.0.0.1:8000 ...
cd /d "%~dp0backend"
php artisan serve --host=0.0.0.0 --port=8000

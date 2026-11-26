@echo off
echo ========================================================
echo Mendaftarkan MariaDB sebagai Layanan Windows (Auto-Start)
echo ========================================================
echo Script ini memerlukan hak akses Administrator (UAC).
echo.
powershell -Command "Start-Process cmd -ArgumentList '/c mysql_install_db --service=MariaDB && sc start MariaDB && pause' -Verb RunAs"

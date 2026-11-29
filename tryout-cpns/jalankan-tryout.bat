@echo off
rem Menjalankan aplikasi Tryout SKD: menyalakan MySQL XAMPP (jika belum), server PHP lokal, lalu membuka browser.
setlocal
set XAMPP=C:\xampp
set PORT=8090
cd /d "%~dp0"

if not exist "%XAMPP%\php\php.exe" (
  echo XAMPP tidak ditemukan di %XAMPP%.
  echo Pasang XAMPP dari https://www.apachefriends.org atau ubah baris "set XAMPP=" di file ini.
  pause
  exit /b 1
)

powershell -NoProfile -Command "if (Test-NetConnection 127.0.0.1 -Port 3306 -InformationLevel Quiet -WarningAction SilentlyContinue) { exit 0 } else { exit 1 }"
if errorlevel 1 (
  echo Menyalakan MySQL XAMPP...
  start "MySQL XAMPP" /min "%XAMPP%\mysql\bin\mysqld.exe" --defaults-file="%XAMPP%\mysql\bin\my.ini" --standalone
  timeout /t 5 /nobreak >nul
)

"%XAMPP%\php\php.exe" install.php

echo.
echo Tryout berjalan di http://127.0.0.1:%PORT%/  (tutup jendela ini untuk mematikan server)
start "" "http://127.0.0.1:%PORT%/"
"%XAMPP%\php\php.exe" -S 127.0.0.1:%PORT% -t "%~dp0." "%~dp0router.php"

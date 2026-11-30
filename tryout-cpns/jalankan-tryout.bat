@echo off
rem Menjalankan aplikasi Tryout: memastikan MySQL menyala, menyinkronkan bank soal, lalu menyalakan server PHP lokal.
rem Bisa dipakai dengan XAMPP maupun PHP + MySQL yang dipasang terpisah (php harus ada di PATH).
rem Kalau Anda memakai Apache, file ini tidak diperlukan: lihat README.md.
setlocal
set XAMPP=C:\xampp
set PORT=8090
cd /d "%~dp0"

rem --- cari php.exe: XAMPP dulu, kalau tidak ada pakai yang di PATH
set "PHP="
if exist "%XAMPP%\php\php.exe" set "PHP=%XAMPP%\php\php.exe"
if not defined PHP for /f "delims=" %%p in ('where php 2^>nul') do if not defined PHP set "PHP=%%p"
if not defined PHP (
  echo PHP tidak ditemukan. Pasang PHP 8 ^(aktifkan ekstensi pdo_mysql^) dan tambahkan ke PATH,
  echo atau pasang XAMPP di %XAMPP%.
  pause
  exit /b 1
)

rem --- MySQL: kalau port 3306 belum terbuka, nyalakan MySQL XAMPP bila ada; selain itu minta pengguna menyalakan service-nya
powershell -NoProfile -Command "if (Test-NetConnection 127.0.0.1 -Port 3306 -InformationLevel Quiet -WarningAction SilentlyContinue) { exit 0 } else { exit 1 }"
if errorlevel 1 (
  if exist "%XAMPP%\mysql\bin\mysqld.exe" (
    echo Menyalakan MySQL XAMPP...
    start "MySQL XAMPP" /min "%XAMPP%\mysql\bin\mysqld.exe" --defaults-file="%XAMPP%\mysql\bin\my.ini" --standalone
    timeout /t 5 /nobreak >nul
  ) else (
    echo MySQL belum berjalan di port 3306. Nyalakan service MySQL Anda dulu
    echo ^(misalnya: buka services.msc lalu Start "MySQL80"^), kemudian jalankan file ini lagi.
    echo Jika port atau password MySQL berbeda, atur di config.local.php.
    pause
    exit /b 1
  )
)

"%PHP%" install.php
if errorlevel 1 (
  echo.
  echo install.php gagal. Periksa user/password MySQL di config.local.php ^(salin dari config.local.example.php^).
  pause
  exit /b 1
)

echo.
echo Tryout berjalan di http://127.0.0.1:%PORT%/  (tutup jendela ini untuk mematikan server)
start "" "http://127.0.0.1:%PORT%/"
"%PHP%" -S 127.0.0.1:%PORT% -t "%~dp0." "%~dp0router.php"

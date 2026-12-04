@echo off
cd /d "%~dp0"
echo ============================================
echo   UNDIAN KAB/KOTA - Jalankan Aplikasi
echo ============================================
echo.
echo   URL   : http://127.0.0.1:8000
echo   Admin : http://127.0.0.1:8000/admin
echo   Login : superadmin / 12345678
echo.
echo   (Tekan Ctrl+C untuk berhenti)
echo -------------------------------------------
echo.

REM =====================================================================
REM Cache config & route dibangun ulang SETIAP start (total +-0,5 detik):
REM - config cache wajib dibuat ulang tiap start karena config/wilayah.php
REM   membaca nilai .env (APP_KABKOTA, APP_ID_LOKASI, APP_WINNERS_PER_PAGE).
REM   Dengan begitu .env terbaru selalu terbaca DAN boot framework
REM   per-request jauh lebih cepat.
REM - File blade kompilasi TIDAK dihapus lagi: Laravel otomatis
REM   meng-compile ulang blade yang berubah, jadi menghapusnya hanya
REM   memperlambat load pertama tanpa manfaat.
REM =====================================================================
echo Membangun cache aplikasi...
php artisan config:cache >nul 2>&1
php artisan route:cache >nul 2>&1
echo.

REM Jika server ternyata SUDAH berjalan di port 8000 (misal script dijalankan
REM dua kali), jangan menyalakan server lagi - langsung buka browser saja.
REM Pemeriksaan pakai netstat, instan dan tanpa menyalakan PHP.
netstat -ano | findstr /c:":8000 " | find "LISTENING" >nul
if not errorlevel 1 (
    echo   Server sudah berjalan - membuka browser...
    echo.
    start "" http://127.0.0.1:8000
    pause
    exit /b
)

REM Browser dibuka SETELAH server siap DAN halaman sudah di-"warm-up" di
REM belakang layar: /admin/login + asset Livewire (request PHP paling
REM berat) + halaman utama + /api/get-data/warmup (membuka koneksi SQL Server
REM dan meng-compile plan SP getWinner SEBELUM operator menekan Start).
REM Hasilnya, klik pertama user sudah terasa cepat. Kalau warm-up gagal,
REM browser tetap dibuka.
start "" /min powershell -NoProfile -Command "$u='http://127.0.0.1:8000';try{$h=(Invoke-WebRequest -UseBasicParsing ($u+'/admin/login')).Content}catch{$h=''};$m=[regex]::Match($h,'livewire\.min\.js\?id=([a-z0-9]+)');if($m.Success){try{Invoke-WebRequest -UseBasicParsing ($u+'/livewire/livewire.min.js?id='+$m.Groups[1].Value)|Out-Null}catch{}};try{Invoke-WebRequest -UseBasicParsing $u|Out-Null}catch{};try{Invoke-WebRequest -UseBasicParsing ($u+'/api/get-data/warmup')|Out-Null}catch{};Start-Process $u"

echo Menyalakan server...
echo.
REM CATATAN: PHP_CLI_SERVER_WORKERS tidak boleh dipakai di Windows.
REM Server bawaan PHP tidak mendukung forking di Windows (muncul WARN),
REM tapi Laravel tetap memakai regex baris log ber-PID -> crash "Undefined
REM array key 1" pada request pertama dan server mati. Di Windows memang
REM 1 worker, request API halaman diatasi lewat cache server-side (lihat
REM ApiController) dan warm-up sehingga tetap cepat.
php artisan serve --host=127.0.0.1 --port=8000
pause

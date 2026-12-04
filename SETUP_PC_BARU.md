# Checklist Pindah / Update ke PC Lain

Panduan ini merangkum semua yang perlu disiapkan saat project dijalankan di
PC/laptop lain. Pembagian pentingnya: sebagian ikut **git** (otomatis saat
`git clone`/`git pull`), sebagian **tidak ikut git** (harus dibuat/dikopi
manual), dan sebagian lagi **milik PC-nya sendiri** (tidak ada di project).

---

## 1. Yang ikut git — tidak perlu diubah

| Item | Keterangan |
|---|---|
| `start.bat` | Versi cepat (cache rebuild + warm-up + deteksi server jalan) |
| Migrasi & seeder | Termasuk migration `ensure_get_winner_stored_procedures` yang otomatis memasang stored procedure `getWinner`/`getWinnerBbn` |
| Kode aplikasi, config, routes | Termasuk `config/wilayah.php`, `config/database.php` (blok sqlsrv) |
| Asset public yang di-track | `public/codebase/`, `public/audio/`, dll (68 file) |

> **Ingat:** commit & push dulu semua perubahan di PC lama
> (`git add -A && git commit && git push`) sebelum pindah.

---

## 2. Yang TIDAK ikut git — harus dibuat/dikopi manual

| Item | Cara |
|---|---|
| `.env` | **Copy file `.env` dari PC lama** (paling aman, karena membawa `APP_KEY`, konfigurasi DB, `APP_KABKOTA`, `APP_ID_LOKASI`, `APP_WINNERS_PER_PAGE`). Kalau dibuat baru dari `.env.example`, `APP_KEY` berbeda → data sesi/terenkripsi lama tidak terbaca |
| Database `undian_samsat` | Lihat bagian 4 di bawah |
| `vendor/` | Jalankan `composer install` (composer.lock ikut git, jadi versi paket pasti sama) |
| `node_modules/` + `public/build/` | Jalankan `npm ci` lalu `npm run build`. **Wajib** — `public/build` tidak ikut git; tanpa itu halaman utama tampil tanpa CSS/JS/font/gambar latar |
| Symlink `public/storage` | Jalankan `php artisan storage:link` |

## 3. Yang milik PC-nya sendiri (machine-local)

1. **XAMPP / PHP ≥ 8.1** (project teruji di PHP 8.2.12), dan `php` harus
   **ada di PATH** karena `start.bat` memanggil `php` langsung.
2. **Aktifkan opcache di `php.ini`** (PC lama sudah; PC baru perlu diulang):
   ```ini
   zend_extension=opcache        ; buka komentar baris ini

   [opcache]
   opcache.enable=1
   opcache.enable_cli=1          ; dibutuhkan oleh "php artisan serve"
   opcache.memory_consumption=256
   opcache.interned_strings_buffer=16
   opcache.max_accelerated_files=20000
   ```
   Tanpa opcache, setiap request mem-boot ulang ribuan file PHP
   Laravel + Filament → halaman admin terasa sangat lambat.
3. **Driver SQL Server untuk PHP** — TIDAK disertakan XAMPP:
   ekstensi `pdo_sqlsrv` + `sqlsrv` (versi x64, Thread Safe, sesuai versi
   PHP) dan **ODBC Driver 17 atau 18**. Panduan lengkap ada di
   `SQLSERVER_SETUP.md`.
4. **SQL Server** berjalan dengan **Windows Authentication**, dan
   **TCP/IP aktif permanen di port 1433** (di PC lama TCP/IP hanya sementara
   di 1434 — ini yang harus difinalkan, lihat `SQLSERVER_SETUP.md`).
   Alternatif: pakai **MySQL/XAMPP** (didukung, tinggal ubah blok DB di `.env`).
5. **Node.js** (untuk `npm run build`, lihat tabel di atas).
6. Port **8000** tidak dipakai aplikasi lain.

## 4. Database — dua pilihan

- **Opsi A — mulai bersih (struktur + data awal saja):**
  ```bash
  php artisan migrate --seed
  ```
  Stored procedure `getWinner`/`getWinnerBbn` ikut dibuat oleh migrasi.
  Data yang Anda input setelah seeding di PC lama TIDAK ikut.
- **Opsi B — bawa data aktual (undian/pemenang yang sudah ada):**
  Backup-restore database di SQL Server (SSMS → Tasks → Backup/Restore),
  atau copy file dump SQL (di PC lama `*.sql` di-gitignore, jadi dikopi
  manual). Setelah restore, jalankan tetap `php artisan migrate` untuk
  memastikan migrasi terbaru (mis. stored procedure) terpasang.

## 5. Urutan langkah di PC baru

```bash
# 1. Clone project
git clone <url-repo> && cd undiangebyar

# 2. Copy .env dari PC lama

# 3. Dependensi PHP
composer install

# 4. Dependensi JS + build asset
npm ci
npm run build

# 5. Symlink storage
php artisan storage:link

# 6. Database (pilih salah satu)
php artisan migrate --seed     # opsi A
#   atau restore backup DB     # opsi B, lalu:
php artisan migrate

# 7. Pastikan php.ini (opcache + pdo_sqlsrv) sudah diatur

# 8. Jalankan
start.bat
```

## 6. Verifikasi cepat setelah pindah

- `php artisan about` — cek environment
- Buka `http://127.0.0.1:8000` — halaman utama berhias lengkap (menandakan
  `npm run build` sukses)
- Login admin `superadmin / 12345678`, buka resource apa pun (menandakan
  DB + driver sqlsrv jalan)
- Lakukan satu pengundian uji — menandakan stored procedure `getWinner` jalan

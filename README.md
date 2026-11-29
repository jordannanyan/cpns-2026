# CPNS 2026

Bahan persiapan SKD CPNS 2026: aplikasi tryout lokal, materi siap cetak, dan dokumen strategi.

| Folder / file | Isi |
|---|---|
| `tryout-cpns/` | Aplikasi web tryout SKD (PHP + MySQL): 20 paket tryout tanpa soal berulang, tryout acak ulang, 3.333 soal |
| `Materi Cetak/` | Materi TWK, TIU, TKP dalam PDF A4 siap cetak |
| `Strategi CPNS 2026 – ….pdf` | Rencana formasi, jadwal, dan target nilai |

File zip sumber (latihan soal dan paket materi) tidak ikut di repo karena ukurannya di atas batas GitHub.

## Menjalankan aplikasi tryout di komputer lain (Windows)

**Yang dibutuhkan:** [XAMPP](https://www.apachefriends.org) (sudah berisi PHP 8 dan MySQL/MariaDB) dan Git.

1. Pasang XAMPP di lokasi bawaan `C:\xampp`. Tidak perlu mengubah pengaturan apa pun.
2. Ambil repo ini:
   ```
   git clone https://github.com/jordannanyan/cpns-2026.git
   ```
3. Buka folder `cpns-2026\tryout-cpns` lalu klik dua kali **`jalankan-tryout.bat`**.

File `.bat` itu otomatis:
- menyalakan MySQL XAMPP jika belum menyala,
- membuat database `tryout_skd_2026` dan mengimpor bank soal (hanya pada saat pertama kali),
- menjalankan server dan membuka **http://127.0.0.1:8090/** di browser.

Biarkan jendela hitam yang muncul tetap terbuka selama memakai aplikasi. Tutup jendela itu untuk mematikan server.

### Kalau ada kendala

| Masalah | Solusi |
|---|---|
| "XAMPP tidak ditemukan" | XAMPP terpasang di folder lain. Ubah baris `set XAMPP=C:\xampp` di `jalankan-tryout.bat`. |
| "Tidak bisa terhubung ke MySQL" | Nyalakan MySQL lewat XAMPP Control Panel, lalu jalankan `.bat` lagi. |
| MySQL memakai password | Isi `DB_USER` / `DB_PASS` di `tryout-cpns/config.php`. |
| Port 8090 sudah dipakai | Ubah baris `set PORT=8090` di `jalankan-tryout.bat`. |
| Port 3306 bentrok dengan MySQL lain | Matikan MySQL lain itu, atau sesuaikan `DB_PORT` di `config.php`. |

### Lewat XAMPP Control Panel (tanpa `.bat`)

1. Start **MySQL** di XAMPP Control Panel.
2. Buka Command Prompt di folder `tryout-cpns`, lalu jalankan:
   ```
   C:\xampp\php\php.exe install.php
   C:\xampp\php\php.exe -S 127.0.0.1:8090 router.php
   ```
3. Buka http://127.0.0.1:8090/.

### macOS / Linux

Butuh PHP 8 (dengan ekstensi `pdo_mysql`) dan MySQL atau MariaDB. Sesuaikan user/password di `config.php`, lalu jalankan:
```
cd tryout-cpns
php install.php
php -S 127.0.0.1:8090 router.php
```

## Catatan

- **Riwayat tryout tersimpan di MySQL masing-masing komputer** dan tidak ikut tersinkron lewat Git. Untuk memindahkan riwayat, ekspor database `tryout_skd_2026` dari komputer lama (phpMyAdmin → Export) lalu impor di komputer baru *sebelum* menjalankan `install.php`.
- `php install.php --reset` membuat ulang database dan **menghapus semua riwayat tryout**.
- Kunci jawaban berasal dari file sumber, jadi sebagian bisa salah. Gunakan tombol "Tandai kunci salah" di halaman pembahasan.
- Ambang batas yang dipakai mengikuti SKD 2024 (TWK 65, TIU 80, TKP 166) dan bisa diubah di `config.php`.

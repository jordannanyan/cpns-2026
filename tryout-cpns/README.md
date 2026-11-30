# Tryout SKD & SKB CPNS 2026

Aplikasi tryout lokal: PHP + MySQL/MariaDB, dibuka lewat browser. Bank soal ada di `data/bank.json`,
gambar soal di `assets/soal/`. Riwayat pengerjaan tersimpan di database masing-masing laptop (tidak ikut git).

## Kebutuhan

- PHP 7.4 atau lebih baru (disarankan PHP 8) dengan ekstensi **pdo_mysql** aktif
  (di `php.ini`: hapus tanda `;` pada baris `extension=pdo_mysql`).
- MySQL 5.7/8.x atau MariaDB 10.x. User MySQL yang dipakai harus boleh membuat database.

## 1. Atur koneksi database

Jika MySQL Anda memakai user `root` tanpa password di port 3306 (bawaan XAMPP), langkah ini boleh dilewati.
Selain itu, salin `config.local.example.php` menjadi `config.local.php`, lalu isi host, port, user, dan password.
File `config.local.php` tidak ikut di-commit.

## 2. Buat database dan muat bank soal

Dari folder ini jalankan:

```
php install.php
```

Database `tryout_skd_2026` dibuat otomatis beserta paket tryout. Setiap selesai `git pull`, jalankan perintah
ini lagi untuk menyinkronkan soal baru. Riwayat tetap aman. (`php install.php --reset` menghapus semua riwayat.)

## 3. Jalankan

**Cara A: tanpa Apache.** Klik dua kali `jalankan-tryout.bat`. Skrip memakai PHP dari XAMPP atau dari PATH,
menjalankan `install.php`, lalu membuka http://127.0.0.1:8090/.

**Cara B: lewat Apache yang sudah terpasang.** Tambahkan ke `httpd.conf` (atau file di `conf/extra/` yang di-Include),
ganti jalurnya dengan lokasi folder hasil clone:

```apache
Alias /tryout "C:/jalur/ke/cpns-2026/tryout-cpns"
<Directory "C:/jalur/ke/cpns-2026/tryout-cpns">
    Options -Indexes
    AllowOverride All
    Require local
</Directory>
```

Pastikan modul PHP aktif di Apache (misalnya `LoadModule php_module ".../php8apache2_4.dll"` dan
`AddType application/x-httpd-php .php`), lalu restart Apache dan buka http://localhost/tryout/.
`AllowOverride All` wajib agar file `.htaccess` menyembunyikan `data/bank.json` (berisi kunci jawaban),
`backup/`, dan file konfigurasi dari browser. `Require local` membuat aplikasi hanya bisa dibuka dari laptop itu sendiri.

## Masalah umum

| Pesan | Penyebab |
|---|---|
| `could not find driver` | Ekstensi `pdo_mysql` belum aktif di `php.ini` (CLI maupun Apache bisa memakai php.ini berbeda). |
| `Access denied for user` | User/password di `config.local.php` salah. |
| `Connection refused` / `No connection could be made` | Service MySQL belum menyala atau port berbeda. |
| Halaman tampil tapi data tidak muncul | Buka `api.php?aksi=beranda` untuk melihat pesan galatnya; biasanya `install.php` belum dijalankan. |

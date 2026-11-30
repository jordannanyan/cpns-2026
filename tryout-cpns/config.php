<?php
date_default_timezone_set('Asia/Jakarta');
// Koneksi MySQL/MariaDB. Bawaan: XAMPP (root tanpa password). Laptop dengan setelan lain cukup membuat
// config.local.php (salin dari config.local.example.php); file itu tidak ikut di-commit, jadi aman saat git pull.
$__lokal = is_file(__DIR__ . '/config.local.php') ? require __DIR__ . '/config.local.php' : [];
if (!is_array($__lokal)) $__lokal = [];
define('DB_HOST', $__lokal['host'] ?? '127.0.0.1');
define('DB_PORT', (int)($__lokal['port'] ?? 3306));
define('DB_NAME', $__lokal['database'] ?? 'tryout_skd_2026');
define('DB_USER', $__lokal['user'] ?? 'root');
define('DB_PASS', $__lokal['password'] ?? '');
unset($__lokal);

// Aturan SKD (formasi umum). Ambang batas mengikuti ketentuan SKD 2024; sesuaikan bila pengumuman 2026 berbeda.
const SKD = [
    'TWK' => ['jumlah' => 30, 'ambang' => 65,  'maks' => 150, 'nama' => 'Tes Wawasan Kebangsaan'],
    'TIU' => ['jumlah' => 35, 'ambang' => 80,  'maks' => 175, 'nama' => 'Tes Intelegensia Umum'],
    'TKP' => ['jumlah' => 45, 'ambang' => 166, 'maks' => 225, 'nama' => 'Tes Karakteristik Pribadi'],
];
const DURASI_DETIK = 100 * 60;

// Tryout SKB (CAT) formasi Penata Kelola Sistem dan Teknologi Informasi – Mahkamah Agung.
// Durasi 90 menit mengikuti jadwal SKB CAT MA 2024 (Pengumuman 50/SEK/PENG.KP1.1.6/XII/2024).
// Jumlah soal resmi tidak diumumkan; 100 soal adalah asumsi latihan, ubah di sini bila perlu.
const SKB = [
    'jumlah' => 100,
    'durasi' => 90 * 60,
    'nama'   => 'SKB Penata Kelola Sistem dan Teknologi Informasi',
    'instansi' => 'Mahkamah Agung RI',
];

function db(bool $withDb = true): PDO {
    static $pdo = null;
    if ($withDb && $pdo) return $pdo;
    $dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ($withDb ? ';dbname=' . DB_NAME : '') . ';charset=utf8mb4';
    $p = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    if ($withDb) $pdo = $p;
    return $p;
}

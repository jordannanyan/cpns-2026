<?php
// Salin file ini menjadi config.local.php lalu sesuaikan dengan MySQL di laptop Anda.
// config.local.php tidak ikut di-commit (lihat .gitignore), jadi password tidak tersebar dan git pull tidak bentrok.
return [
    'host'     => '127.0.0.1',
    'port'     => 3306,
    'database' => 'tryout_skd_2026',   // akan dibuat otomatis oleh install.php jika belum ada
    'user'     => 'root',
    'password' => '',
];

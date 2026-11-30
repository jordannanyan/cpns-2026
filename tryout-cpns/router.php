<?php
// Router untuk server bawaan PHP: sembunyikan bank soal (berisi kunci) dan file konfigurasi dari browser.
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (preg_match('#^/(data/|backup/|\.ht|config|install\.php|router\.php|jalankan-tryout\.bat|README\.md)#i', $path)) {
    http_response_code(404);
    exit('Tidak ditemukan');
}
return false; // biarkan server PHP melayani file lainnya seperti biasa

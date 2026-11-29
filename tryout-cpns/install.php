<?php
// Membuat database tryout_skd_2026, mengimpor bank soal, dan menyusun paket tryout tanpa soal berulang.
// Jalankan sekali:  C:\xampp\php\php.exe install.php
// Jalankan ulang dengan --reset untuk menghapus semua riwayat dan menyusun ulang dari awal.
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Jalankan dari command line.'); }
require __DIR__ . '/config.php';

$reset = in_array('--reset', $argv, true);
$root = db(false);
$exists = (bool)$root->query("SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = " . $root->quote(DB_NAME))->fetchColumn();
if ($exists && !$reset) {
    $n = $root->query('SELECT COUNT(*) FROM `' . DB_NAME . '`.soal')->fetchColumn();
    exit("Database " . DB_NAME . " sudah ada ($n soal). Tidak ada yang diubah. Pakai --reset untuk membuat ulang (riwayat akan terhapus).\n");
}
if ($exists) $root->exec('DROP DATABASE `' . DB_NAME . '`');
$root->exec('CREATE DATABASE `' . DB_NAME . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
$pdo = db();

$pdo->exec(<<<SQL
CREATE TABLE soal (
  id INT UNSIGNED PRIMARY KEY,
  kategori ENUM('TWK','TIU','TKP') NOT NULL,
  teks MEDIUMTEXT NOT NULL,
  opsi_a TEXT NOT NULL, opsi_b TEXT NOT NULL, opsi_c TEXT NOT NULL, opsi_d TEXT NOT NULL, opsi_e TEXT NOT NULL,
  kunci TINYINT NULL COMMENT '0..4 untuk TWK/TIU',
  skor_tkp CHAR(5) NULL COMMENT 'skor opsi A..E untuk TKP, mis. 52413',
  pembahasan TEXT NULL,
  sumber VARCHAR(200) NOT NULL,
  nomor_sumber INT NOT NULL,
  opsi_tetap TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = urutan opsi tidak boleh diacak (mis. "A dan B benar")',
  soal_2026 TINYINT(1) NOT NULL DEFAULT 0,
  ditandai_salah TINYINT(1) NOT NULL DEFAULT 0,
  INDEX (kategori)
) ENGINE=InnoDB;

CREATE TABLE paket (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nama VARCHAR(60) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE paket_soal (
  paket_id INT UNSIGNED NOT NULL,
  urutan SMALLINT UNSIGNED NOT NULL,
  soal_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (paket_id, urutan),
  UNIQUE KEY uniq_soal (soal_id),
  FOREIGN KEY (paket_id) REFERENCES paket(id),
  FOREIGN KEY (soal_id) REFERENCES soal(id)
) ENGINE=InnoDB;

CREATE TABLE sesi (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  jenis ENUM('paket','acak') NOT NULL,
  paket_id INT UNSIGNED NULL,
  mulai DATETIME NOT NULL,
  batas DATETIME NOT NULL,
  selesai DATETIME NULL,
  waktu_habis TINYINT(1) NOT NULL DEFAULT 0,
  skor_twk SMALLINT NULL, skor_tiu SMALLINT NULL, skor_tkp SMALLINT NULL, total SMALLINT NULL,
  lulus TINYINT(1) NULL,
  FOREIGN KEY (paket_id) REFERENCES paket(id)
) ENGINE=InnoDB;

CREATE TABLE sesi_soal (
  sesi_id INT UNSIGNED NOT NULL,
  urutan SMALLINT UNSIGNED NOT NULL,
  soal_id INT UNSIGNED NOT NULL,
  urutan_opsi CHAR(5) NOT NULL COMMENT 'opsi asli yang tampil di posisi A..E, mis. 31402',
  jawaban TINYINT NULL COMMENT 'indeks opsi asli 0..4',
  ragu TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (sesi_id, urutan),
  FOREIGN KEY (sesi_id) REFERENCES sesi(id) ON DELETE CASCADE,
  FOREIGN KEY (soal_id) REFERENCES soal(id)
) ENGINE=InnoDB;
SQL);

$bank = json_decode(file_get_contents(__DIR__ . '/data/bank.json'), true, 512, JSON_THROW_ON_ERROR);
$ins = $pdo->prepare('INSERT INTO soal (id,kategori,teks,opsi_a,opsi_b,opsi_c,opsi_d,opsi_e,kunci,skor_tkp,pembahasan,sumber,nomor_sumber,opsi_tetap,soal_2026)
                      VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
$pdo->beginTransaction();
foreach ($bank as $q) {
    $ins->execute([
        $q['i'], $q['c'], $q['s'], $q['o'][0], $q['o'][1], $q['o'][2], $q['o'][3], $q['o'][4],
        isset($q['a']) ? $q['a'] : null,
        isset($q['k']) ? implode('', $q['k']) : null,
        $q['e'] ?? null, $q['src'], $q['n'], empty($q['f']) ? 0 : 1, empty($q['y']) ? 0 : 1,
    ]);
}
$pdo->commit();

// Paket: setiap kategori diacak lalu dipotong; jumlah paket dibatasi kategori yang paling sedikit.
mt_srand(2026);
$perCat = [];
foreach (array_keys(SKD) as $cat) {
    $ids = $pdo->query("SELECT id FROM soal WHERE kategori = '$cat' ORDER BY id")->fetchAll(PDO::FETCH_COLUMN);
    // Fisher-Yates dengan seed tetap agar paket sama setiap kali install ulang
    for ($i = count($ids) - 1; $i > 0; $i--) { $j = mt_rand(0, $i); [$ids[$i], $ids[$j]] = [$ids[$j], $ids[$i]]; }
    $perCat[$cat] = $ids;
}
$jumlahPaket = min(array_map(fn($c) => intdiv(count($perCat[$c]), SKD[$c]['jumlah']), array_keys(SKD)));
$insP = $pdo->prepare('INSERT INTO paket (nama) VALUES (?)');
$insPS = $pdo->prepare('INSERT INTO paket_soal (paket_id, urutan, soal_id) VALUES (?,?,?)');
$pdo->beginTransaction();
for ($p = 0; $p < $jumlahPaket; $p++) {
    $insP->execute(['Paket ' . ($p + 1)]);
    $pid = (int)$pdo->lastInsertId();
    $u = 0;
    foreach (SKD as $cat => $cfg) {
        foreach (array_slice($perCat[$cat], $p * $cfg['jumlah'], $cfg['jumlah']) as $sid) $insPS->execute([$pid, ++$u, $sid]);
    }
}
$pdo->commit();

$c = $pdo->query('SELECT kategori, COUNT(*) n FROM soal GROUP BY kategori')->fetchAll(PDO::FETCH_KEY_PAIR);
echo "Database " . DB_NAME . " siap.\n";
echo "Soal: TWK {$c['TWK']}, TIU {$c['TIU']}, TKP {$c['TKP']} (total " . array_sum($c) . ")\n";
echo "Paket tryout baru tanpa soal berulang: $jumlahPaket paket x 110 soal\n";
foreach (SKD as $cat => $cfg) {
    $sisa = $c[$cat] - $jumlahPaket * $cfg['jumlah'];
    echo "  $cat tidak masuk paket: $sisa soal\n";
}

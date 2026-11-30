<?php
// Membuat / memperbarui database tryout_skd_2026 dari data/bank.json.
//   php install.php          → buat database jika belum ada; jika sudah ada, sinkronkan bank soal
//                              (perbaikan teks, soal rusak dinonaktifkan, paket diperbaiki). Riwayat tetap aman.
//   php install.php --reset  → hapus database dan buat ulang dari awal (SEMUA riwayat hilang).
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Jalankan dari command line.'); }
require __DIR__ . '/config.php';

$reset = in_array('--reset', $argv, true);
$bankFile = __DIR__ . '/data/bank.json';
$bankHash = md5_file($bankFile);
$root = db(false);
$exists = (bool)$root->query("SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = " . $root->quote(DB_NAME))->fetchColumn();

if ($exists && $reset) { $root->exec('DROP DATABASE `' . DB_NAME . '`'); $exists = false; }
if (!$exists) {
    $root->exec('CREATE DATABASE `' . DB_NAME . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    createSchema(db());
}
$pdo = db();
migrate($pdo);

$stored = $pdo->query("SELECT nilai FROM meta WHERE kunci = 'bank_hash'")->fetchColumn();
if ($stored === $bankHash) {
    echo "Database " . DB_NAME . " sudah memakai bank soal terbaru. Tidak ada yang diubah.\n";
    exit;
}

$bank = json_decode(file_get_contents($bankFile), true, 512, JSON_THROW_ON_ERROR);
syncBank($pdo, $bank);
$paketBaru = (int)$pdo->query('SELECT COUNT(*) FROM paket')->fetchColumn() === 0;
if ($paketBaru) buildPackages($pdo); else { shrinkPackages($pdo); repairPackages($pdo); growPackages($pdo); }
sebarFigural($pdo);
$pdo->prepare("REPLACE INTO meta (kunci, nilai) VALUES ('bank_hash', ?)")->execute([$bankHash]);
summary($pdo);

// ---------------------------------------------------------------------------

function createSchema(PDO $pdo): void {
    $pdo->exec(<<<SQL
CREATE TABLE soal (
  id INT UNSIGNED PRIMARY KEY,
  kategori ENUM('TWK','TIU','TKP','SKB') NOT NULL,
  teks MEDIUMTEXT NOT NULL,
  opsi_a TEXT NOT NULL, opsi_b TEXT NOT NULL, opsi_c TEXT NOT NULL, opsi_d TEXT NOT NULL, opsi_e TEXT NOT NULL,
  kunci TINYINT NULL COMMENT '0..4 untuk TWK/TIU',
  skor_tkp CHAR(5) NULL COMMENT 'skor opsi A..E untuk TKP, mis. 52413',
  pembahasan TEXT NULL,
  sumber VARCHAR(200) NOT NULL,
  nomor_sumber INT NOT NULL,
  opsi_tetap TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = urutan opsi tidak boleh diacak (mis. "A dan B benar")',
  soal_2026 TINYINT(1) NOT NULL DEFAULT 0,
  aktif TINYINT(1) NOT NULL DEFAULT 1 COMMENT '0 = soal rusak/tidak lengkap, tidak dipakai lagi',
  alasan_nonaktif VARCHAR(200) NULL,
  ditandai_salah TINYINT(1) NOT NULL DEFAULT 0,
  gambar VARCHAR(80) NULL COMMENT 'nama file di assets/soal/',
  figural TINYINT(1) NOT NULL DEFAULT 0,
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
  jenis ENUM('paket','acak','skb') NOT NULL,
  paket_id INT UNSIGNED NULL,
  mulai DATETIME NOT NULL,
  batas DATETIME NOT NULL,
  selesai DATETIME NULL,
  waktu_habis TINYINT(1) NOT NULL DEFAULT 0,
  skor_twk SMALLINT NULL, skor_tiu SMALLINT NULL, skor_tkp SMALLINT NULL, skor_skb SMALLINT NULL COMMENT 'jumlah benar (SKB)',
  total SMALLINT NULL COMMENT 'SKD: total 0..550; SKB: nilai 0..100',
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
}

/** Tambahkan kolom/tabel baru pada database versi lama. */
function migrate(PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS meta (kunci VARCHAR(40) PRIMARY KEY, nilai VARCHAR(200) NOT NULL) ENGINE=InnoDB");
    // "ADD COLUMN IF NOT EXISTS" hanya ada di MariaDB; dicek lewat information_schema agar jalan juga di MySQL 8
    addColumn($pdo, 'soal', 'aktif', "TINYINT(1) NOT NULL DEFAULT 1 AFTER soal_2026");
    addColumn($pdo, 'soal', 'alasan_nonaktif', "VARCHAR(200) NULL AFTER aktif");
    addColumn($pdo, 'soal', 'gambar', "VARCHAR(80) NULL COMMENT 'nama file di assets/soal/'");
    addColumn($pdo, 'soal', 'figural', "TINYINT(1) NOT NULL DEFAULT 0");
    // tryout SKB: kategori soal, jenis sesi, dan kolom jumlah benar SKB
    $pdo->exec("ALTER TABLE soal MODIFY kategori ENUM('TWK','TIU','TKP','SKB') NOT NULL");
    $pdo->exec("ALTER TABLE sesi MODIFY jenis ENUM('paket','acak','skb') NOT NULL");
    addColumn($pdo, 'sesi', 'skor_skb', "SMALLINT NULL COMMENT 'jumlah benar (SKB)' AFTER skor_tkp");
}

function addColumn(PDO $pdo, string $table, string $column, string $definition): void {
    $st = $pdo->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?');
    $st->execute([$table, $column]);
    if (!(int)$st->fetchColumn()) $pdo->exec("ALTER TABLE `$table` ADD COLUMN `$column` $definition");
}

/** Masukkan/perbarui soal. ID tidak pernah berubah, jadi riwayat sesi tetap merujuk soal yang sama. */
function syncBank(PDO $pdo, array $bank): void {
    $st = $pdo->prepare('INSERT INTO soal (id,kategori,teks,opsi_a,opsi_b,opsi_c,opsi_d,opsi_e,kunci,skor_tkp,pembahasan,sumber,nomor_sumber,opsi_tetap,soal_2026,aktif,alasan_nonaktif,gambar,figural)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)
        ON DUPLICATE KEY UPDATE kategori=VALUES(kategori), teks=VALUES(teks), opsi_a=VALUES(opsi_a), opsi_b=VALUES(opsi_b), opsi_c=VALUES(opsi_c),
          opsi_d=VALUES(opsi_d), opsi_e=VALUES(opsi_e), kunci=VALUES(kunci), skor_tkp=VALUES(skor_tkp), pembahasan=VALUES(pembahasan),
          sumber=VALUES(sumber), nomor_sumber=VALUES(nomor_sumber), opsi_tetap=VALUES(opsi_tetap), soal_2026=VALUES(soal_2026),
          aktif=VALUES(aktif), alasan_nonaktif=VALUES(alasan_nonaktif), gambar=VALUES(gambar), figural=VALUES(figural)');
    $pdo->beginTransaction();
    $ids = [];
    foreach ($bank as $q) {
        $ids[] = (int)$q['i'];
        $st->execute([
            $q['i'], $q['c'], $q['s'], $q['o'][0], $q['o'][1], $q['o'][2], $q['o'][3], $q['o'][4],
            isset($q['a']) ? $q['a'] : null,
            isset($q['k']) ? implode('', $q['k']) : null,
            $q['e'] ?? null, $q['src'], $q['n'], empty($q['f']) ? 0 : 1, empty($q['y']) ? 0 : 1,
            empty($q['x']) ? 1 : 0, empty($q['x']) ? null : implode(', ', $q['x']),
            $q['g'] ?? null, empty($q['fg']) ? 0 : 1,
        ]);
        if (!empty($q['g']) && !is_file(__DIR__ . '/assets/soal/' . $q['g'])) echo "PERINGATAN: gambar {$q['g']} tidak ditemukan di assets/soal/.\n";
    }
    // soal yang sudah tidak ada di bank → nonaktif
    $in = implode(',', $ids);
    $pdo->exec("UPDATE soal SET aktif = 0, alasan_nonaktif = 'tidak ada di bank terbaru' WHERE id NOT IN ($in)");
    $pdo->commit();
}

/** Paket baru: setiap kategori diacak (seed tetap) lalu dipotong; jumlah paket dibatasi kategori tersedikit. */
function buildPackages(PDO $pdo): void {
    mt_srand(2026);
    $perCat = [];
    foreach (array_keys(SKD) as $cat) {
        // soal figural disebar terpisah oleh sebarFigural() agar setiap paket kebagian merata
        $ids = $pdo->query("SELECT id FROM soal WHERE kategori = '$cat' AND aktif = 1 AND figural = 0 ORDER BY id")->fetchAll(PDO::FETCH_COLUMN);
        for ($i = count($ids) - 1; $i > 0; $i--) { $j = mt_rand(0, $i); [$ids[$i], $ids[$j]] = [$ids[$j], $ids[$i]]; }
        $perCat[$cat] = $ids;
    }
    $n = min(array_map(fn($c) => intdiv(count($perCat[$c]), SKD[$c]['jumlah']), array_keys(SKD)));
    $insP = $pdo->prepare('INSERT INTO paket (nama) VALUES (?)');
    $insPS = $pdo->prepare('INSERT INTO paket_soal (paket_id, urutan, soal_id) VALUES (?,?,?)');
    $pdo->beginTransaction();
    for ($p = 0; $p < $n; $p++) {
        $insP->execute(['Paket ' . ($p + 1)]);
        $pid = (int)$pdo->lastInsertId();
        $u = 0;
        foreach (SKD as $cat => $cfg)
            foreach (array_slice($perCat[$cat], $p * $cfg['jumlah'], $cfg['jumlah']) as $sid) $insPS->execute([$pid, ++$u, $sid]);
    }
    $pdo->commit();
}

/** Jika soal aktif tidak lagi cukup untuk semua paket, hapus paket yang belum pernah dikerjakan
 *  (mulai dari nomor terbesar) agar setiap paket tetap berisi 110 soal aktif yang unik. */
function shrinkPackages(PDO $pdo): void {
    $aktif = $pdo->query('SELECT kategori, COUNT(*) FROM soal WHERE aktif = 1 GROUP BY kategori')->fetchAll(PDO::FETCH_KEY_PAIR);
    $maks = min(array_map(fn($c) => intdiv((int)($aktif[$c] ?? 0), SKD[$c]['jumlah']), array_keys(SKD)));
    $paket = $pdo->query('SELECT id FROM paket ORDER BY id DESC')->fetchAll(PDO::FETCH_COLUMN);
    $lebih = count($paket) - $maks;
    if ($lebih <= 0) return;
    $dipakai = array_flip($pdo->query('SELECT DISTINCT paket_id FROM sesi WHERE paket_id IS NOT NULL')->fetchAll(PDO::FETCH_COLUMN));
    $hapus = [];
    foreach ($paket as $id) {
        if ($lebih <= 0) break;
        if (!isset($dipakai[$id])) { $hapus[] = (int)$id; $lebih--; }
    }
    if (!$hapus) return;
    $in = implode(',', $hapus);
    $pdo->beginTransaction();
    $pdo->exec("DELETE FROM paket_soal WHERE paket_id IN ($in)");
    $pdo->exec("DELETE FROM paket WHERE id IN ($in)");
    $pdo->commit();
    echo 'Paket dikurangi: ' . count($hapus) . " paket yang belum pernah dikerjakan dihapus (soal aktif hanya cukup untuk $maks paket).\n";
}

/** Ganti soal nonaktif di paket yang sudah ada dengan soal aktif yang belum dipakai paket mana pun
 *  (diutamakan yang belum pernah dikerjakan). Paket lain tidak berubah. */
function repairPackages(PDO $pdo): void {
    $bad = $pdo->query('SELECT ps.paket_id, ps.urutan, s.kategori FROM paket_soal ps JOIN soal s ON s.id = ps.soal_id
                        WHERE s.aktif = 0 ORDER BY ps.paket_id, ps.urutan')->fetchAll();
    if (!$bad) return;
    $seen = array_flip($pdo->query('SELECT DISTINCT soal_id FROM sesi_soal')->fetchAll(PDO::FETCH_COLUMN));
    $pool = [];
    foreach (array_keys(SKD) as $cat) {
        $ids = $pdo->query("SELECT id FROM soal WHERE kategori = '$cat' AND aktif = 1 AND ditandai_salah = 0 AND figural = 0
                            AND id NOT IN (SELECT soal_id FROM paket_soal) ORDER BY RAND()")->fetchAll(PDO::FETCH_COLUMN);
        usort($ids, fn($a, $b) => isset($seen[$a]) <=> isset($seen[$b]));   // belum pernah dikerjakan dulu
        $pool[$cat] = $ids;
    }
    $upd = $pdo->prepare('UPDATE paket_soal SET soal_id = ? WHERE paket_id = ? AND urutan = ?');
    $pdo->beginTransaction();
    $diganti = 0; $kurang = 0;
    foreach ($bad as $b) {
        $new = array_shift($pool[$b['kategori']]);
        if ($new === null) { $kurang++; continue; }
        $upd->execute([$new, $b['paket_id'], $b['urutan']]);
        $diganti++;
    }
    $pdo->commit();
    echo "Paket diperbaiki: $diganti soal rusak diganti" . ($kurang ? ", $kurang tidak ada penggantinya" : '') . ".\n";
}

/** Tambah paket baru bila bank soal bertambah: dibentuk dari soal aktif yang belum dipakai paket mana pun
 *  (diutamakan yang belum pernah dikerjakan). Paket lama tidak berubah. */
function growPackages(PDO $pdo): void {
    $seen = array_flip($pdo->query('SELECT DISTINCT soal_id FROM sesi_soal')->fetchAll(PDO::FETCH_COLUMN));
    mt_srand(crc32('paket-' . (int)$pdo->query('SELECT COUNT(*) FROM paket')->fetchColumn()));
    $pool = [];
    foreach (array_keys(SKD) as $cat) {
        $ids = $pdo->query("SELECT id FROM soal WHERE kategori = '$cat' AND aktif = 1 AND ditandai_salah = 0 AND figural = 0
                            AND id NOT IN (SELECT soal_id FROM paket_soal) ORDER BY id")->fetchAll(PDO::FETCH_COLUMN);
        for ($i = count($ids) - 1; $i > 0; $i--) { $j = mt_rand(0, $i); [$ids[$i], $ids[$j]] = [$ids[$j], $ids[$i]]; }
        usort($ids, fn($a, $b) => isset($seen[$a]) <=> isset($seen[$b]));
        $pool[$cat] = $ids;
    }
    $n = min(array_map(fn($c) => intdiv(count($pool[$c]), SKD[$c]['jumlah']), array_keys(SKD)));
    if ($n <= 0) return;
    $mulai = (int)$pdo->query('SELECT COUNT(*) FROM paket')->fetchColumn();
    $insP = $pdo->prepare('INSERT INTO paket (nama) VALUES (?)');
    $insPS = $pdo->prepare('INSERT INTO paket_soal (paket_id, urutan, soal_id) VALUES (?,?,?)');
    $pdo->beginTransaction();
    for ($p = 0; $p < $n; $p++) {
        $insP->execute(['Paket ' . ($mulai + $p + 1)]);
        $pid = (int)$pdo->lastInsertId();
        $u = 0;
        foreach (SKD as $cat => $cfg)
            foreach (array_slice($pool[$cat], $p * $cfg['jumlah'], $cfg['jumlah']) as $sid) $insPS->execute([$pid, ++$u, $sid]);
    }
    $pdo->commit();
    echo "Paket ditambah: $n paket baru dari soal yang belum dipakai.\n";
}

/** Sebar soal figural (bergambar) secara merata ke paket yang belum pernah dikerjakan. Soal figural
 *  menggantikan slot TIU non-figural paling akhir, sehingga muncul di ujung bagian TIU seperti pada SKD
 *  (verbal → numerik → figural). Paket yang sudah pernah dikerjakan tidak diubah. */
function sebarFigural(PDO $pdo): void {
    $paket = $pdo->query('SELECT id FROM paket WHERE id NOT IN (SELECT paket_id FROM sesi WHERE paket_id IS NOT NULL) ORDER BY id')
                 ->fetchAll(PDO::FETCH_COLUMN);
    if (!$paket) return;
    $dipakaiLama = 'SELECT ps.soal_id FROM paket_soal ps WHERE ps.paket_id IN (SELECT paket_id FROM sesi WHERE paket_id IS NOT NULL)';
    $total = (int)$pdo->query("SELECT COUNT(*) FROM soal WHERE figural = 1 AND kategori = 'TIU' AND aktif = 1 AND ditandai_salah = 0
                               AND id NOT IN ($dipakaiLama)")->fetchColumn();
    $bebas = $pdo->query("SELECT id FROM soal WHERE figural = 1 AND kategori = 'TIU' AND aktif = 1 AND ditandai_salah = 0
                          AND id NOT IN (SELECT soal_id FROM paket_soal) ORDER BY RAND()")->fetchAll(PDO::FETCH_COLUMN);
    $dasar = intdiv($total, count($paket)); $sisa = $total % count($paket);
    $upd = $pdo->prepare('UPDATE paket_soal SET soal_id = ? WHERE paket_id = ? AND urutan = ?');
    $figDi = fn($pid) => $pdo->query("SELECT ps.urutan, ps.soal_id FROM paket_soal ps JOIN soal s ON s.id = ps.soal_id
                                      WHERE ps.paket_id = $pid AND s.figural = 1 ORDER BY ps.urutan")->fetchAll(PDO::FETCH_KEY_PAIR);
    // jatah tiap paket: paket yang sudah punya figural lebih banyak mendapat jatah "+1" lebih dulu (agar perpindahan minimal)
    $punya = []; foreach ($paket as $pid) $punya[$pid] = count($figDi($pid));
    $urut = $paket; usort($urut, fn($a, $b) => $punya[$b] <=> $punya[$a] ?: $a <=> $b);
    $target = []; foreach ($urut as $k => $pid) $target[$pid] = min(10, $dasar + ($k < $sisa ? 1 : 0));
    $pengganti = $pdo->query("SELECT id FROM soal WHERE kategori = 'TIU' AND figural = 0 AND aktif = 1 AND ditandai_salah = 0
                              AND id NOT IN (SELECT soal_id FROM paket_soal) ORDER BY RAND()")->fetchAll(PDO::FETCH_COLUMN);
    $pindah = 0; $ditambah = 0;
    $pdo->beginTransaction();
    // 1) paket yang kelebihan: kembalikan figural ke pool, slotnya diisi soal TIU biasa yang belum dipakai
    foreach ($paket as $pid) {
        $lebih = $punya[$pid] - $target[$pid];
        if ($lebih <= 0) continue;
        foreach (array_slice($figDi($pid), 0, $lebih, true) as $u => $sid) {
            $ganti = array_shift($pengganti);
            if ($ganti === null) break;
            $upd->execute([$ganti, $pid, $u]); $bebas[] = $sid; $pindah++;
        }
    }
    // 2) paket yang kekurangan: isi slot TIU biasa paling akhir dengan figural, satu per putaran agar merata
    for ($putaran = 1; $putaran <= 10 && $bebas; $putaran++) {
        foreach ($paket as $pid) {
            if (!$bebas) break;
            $ada = count($figDi($pid));
            if ($ada >= $target[$pid] || $ada >= $putaran) continue;
            $u = $pdo->query("SELECT ps.urutan FROM paket_soal ps JOIN soal s ON s.id = ps.soal_id
                              WHERE ps.paket_id = $pid AND s.kategori = 'TIU' AND s.figural = 0 ORDER BY ps.urutan DESC LIMIT 1")->fetchColumn();
            if ($u === false) continue;
            $upd->execute([array_shift($bebas), $pid, $u]); $ditambah++;
        }
    }
    $pdo->commit();
    if ($ditambah || $pindah) echo "Soal figural bergambar disebar merata ke " . count($paket) . " paket yang belum dikerjakan ($ditambah ditempatkan, $pindah dipindah).\n";
}

function summary(PDO $pdo): void {
    $c = $pdo->query('SELECT kategori, SUM(aktif) aktif, SUM(1 - aktif) nonaktif FROM soal GROUP BY kategori')->fetchAll(PDO::FETCH_UNIQUE);
    $paket = (int)$pdo->query('SELECT COUNT(*) FROM paket')->fetchColumn();
    $rusak = (int)$pdo->query('SELECT COUNT(*) FROM paket_soal ps JOIN soal s ON s.id = ps.soal_id WHERE s.aktif = 0')->fetchColumn();
    echo "Database " . DB_NAME . " siap.\n";
    foreach ($c as $k => $v) echo "  $k: {$v['aktif']} soal aktif, {$v['nonaktif']} dinonaktifkan\n";
    echo "Paket tryout: $paket paket x 110 soal" . ($rusak ? " (masih ada $rusak soal nonaktif di paket)" : '') . "\n";
}

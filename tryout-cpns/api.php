<?php
// API JSON untuk aplikasi tryout. Semua penilaian dan batas waktu dihitung di server.
require __DIR__ . '/config.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

const LETTERS = 'ABCDE';
const GRACE_DETIK = 5; // toleransi jaringan setelah waktu habis

function out($data, int $code = 200): void {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}
function fail(string $pesan, int $code = 400): void { out(['error' => $pesan], $code); }
function body(): array {
    $raw = file_get_contents('php://input');
    $d = $raw ? json_decode($raw, true) : null;
    return is_array($d) ? $d : [];
}
function nowSql(): string { return date('Y-m-d H:i:s'); }

function opsi(array $s): array { return [$s['opsi_a'], $s['opsi_b'], $s['opsi_c'], $s['opsi_d'], $s['opsi_e']]; }

function poin(array $s, ?int $jawab): int {
    if ($jawab === null) return 0;
    if ($s['kategori'] === 'TKP') return (int)$s['skor_tkp'][$jawab];
    return $jawab === (int)$s['kunci'] ? 5 : 0;
}

/** Menilai dan menutup sesi (idempoten). */
function tutupSesi(int $id, bool $waktuHabis = false): array {
    $pdo = db();
    $sesi = $pdo->query("SELECT * FROM sesi WHERE id = $id")->fetch();
    if (!$sesi) fail('Sesi tidak ditemukan.', 404);
    if ($sesi['selesai']) return $sesi;
    $rows = $pdo->query("SELECT ss.jawaban, s.kategori, s.kunci, s.skor_tkp FROM sesi_soal ss JOIN soal s ON s.id = ss.soal_id WHERE ss.sesi_id = $id")->fetchAll();
    $selesai = $waktuHabis ? $sesi['batas'] : nowSql();
    if ($sesi['jenis'] === 'skb') {
        // SKB: nilai = persentase jawaban benar (0..100); tidak ada ambang batas resmi yang diumumkan
        $benar = 0;
        foreach ($rows as $r) if (poin($r, $r['jawaban'] === null ? null : (int)$r['jawaban']) === 5) $benar++;
        $nilai = $rows ? (int)round($benar * 100 / count($rows)) : 0;
        $st = $pdo->prepare('UPDATE sesi SET selesai=?, waktu_habis=?, skor_skb=?, total=?, lulus=NULL WHERE id=? AND selesai IS NULL');
        $st->execute([$selesai, $waktuHabis ? 1 : 0, $benar, $nilai, $id]);
        return $pdo->query("SELECT * FROM sesi WHERE id = $id")->fetch();
    }
    $skor = ['TWK' => 0, 'TIU' => 0, 'TKP' => 0];
    foreach ($rows as $r) $skor[$r['kategori']] += poin($r, $r['jawaban'] === null ? null : (int)$r['jawaban']);
    $lulus = 1;
    foreach (SKD as $k => $cfg) if ($skor[$k] < $cfg['ambang']) $lulus = 0;
    $st =$pdo->prepare('UPDATE sesi SET selesai=?, waktu_habis=?, skor_twk=?, skor_tiu=?, skor_tkp=?, total=?, lulus=? WHERE id=? AND selesai IS NULL');
    $st->execute([$selesai, $waktuHabis ? 1 : 0, $skor['TWK'], $skor['TIU'], $skor['TKP'], array_sum($skor), $lulus, $id]);
    return $pdo->query("SELECT * FROM sesi WHERE id = $id")->fetch();
}

/** Tutup otomatis sesi yang waktunya sudah lewat. */
function tutupYangKedaluwarsa(): void {
    // waktu dihitung dari PHP (bukan NOW() MySQL) agar zona waktunya selalu sama dengan saat sesi dibuat
    $st = db()->prepare('SELECT id FROM sesi WHERE selesai IS NULL AND batas < ?');
    $st->execute([date('Y-m-d H:i:s', time() - GRACE_DETIK)]);
    $ids = $st->fetchAll(PDO::FETCH_COLUMN);
    foreach ($ids as $id) tutupSesi((int)$id, true);
}

function sisaDetik(array $sesi): int { return max(0, strtotime($sesi['batas']) - time()); }

function ringkasSesi(array $s): array {
    return [
        'id' => (int)$s['id'], 'jenis' => $s['jenis'], 'paket_id' => $s['paket_id'] ? (int)$s['paket_id'] : null,
        'mulai' => $s['mulai'], 'selesai' => $s['selesai'], 'waktu_habis' => (bool)$s['waktu_habis'],
        'durasi' => $s['selesai'] ? strtotime($s['selesai']) - strtotime($s['mulai']) : null,
        'skor' => ['TWK' => $s['skor_twk'] === null ? null : (int)$s['skor_twk'], 'TIU' => $s['skor_tiu'] === null ? null : (int)$s['skor_tiu'], 'TKP' => $s['skor_tkp'] === null ? null : (int)$s['skor_tkp'],
                   'SKB' => $s['skor_skb'] === null ? null : (int)$s['skor_skb']],
        'total' => $s['total'] === null ? null : (int)$s['total'], 'lulus' => $s['lulus'] === null ? null : (bool)$s['lulus'],
    ];
}

/** Soal yang pernah dikerjakan di sesi yang sudah selesai, per kategori. */
function poolPernah(): array {
    $rows = db()->query("SELECT DISTINCT s.id, s.kategori FROM sesi_soal ss JOIN sesi x ON x.id = ss.sesi_id JOIN soal s ON s.id = ss.soal_id
                         WHERE x.selesai IS NOT NULL AND s.ditandai_salah = 0 AND s.aktif = 1")->fetchAll();
    $pool = ['TWK' => [], 'TIU' => [], 'TKP' => [], 'SKB' => []];
    foreach ($rows as $r) $pool[$r['kategori']][] = (int)$r['id'];
    return $pool;
}

function durasiSesi(string $jenis): int { return $jenis === 'skb' ? SKB['durasi'] : DURASI_DETIK; }

function buatSesi(string $jenis, ?int $paketId, array $soalIds): int {
    $pdo = db();
    // hanya satu ujian aktif: ujian lain yang masih terbuka ditutup dan dinilai
    foreach ($pdo->query('SELECT id FROM sesi WHERE selesai IS NULL')->fetchAll(PDO::FETCH_COLUMN) as $old) tutupSesi((int)$old);
    $tetap = [];
    if ($soalIds) {
        $in = implode(',', array_map('intval', $soalIds));
        $tetap = $pdo->query("SELECT id, opsi_tetap FROM soal WHERE id IN ($in)")->fetchAll(PDO::FETCH_KEY_PAIR);
    }
    $pdo->beginTransaction();
    $now = time();
    $st = $pdo->prepare('INSERT INTO sesi (jenis, paket_id, mulai, batas) VALUES (?,?,?,?)');
    $st->execute([$jenis, $paketId, date('Y-m-d H:i:s', $now), date('Y-m-d H:i:s', $now + durasiSesi($jenis))]);
    $sid = (int)$pdo->lastInsertId();
    $ins = $pdo->prepare('INSERT INTO sesi_soal (sesi_id, urutan, soal_id, urutan_opsi) VALUES (?,?,?,?)');
    foreach (array_values($soalIds) as $i => $qid) {
        $ord = [0, 1, 2, 3, 4];
        if (empty($tetap[$qid])) shuffle($ord);
        $ins->execute([$sid, $i + 1, $qid, implode('', $ord)]);
    }
    $pdo->commit();
    return $sid;
}

$aksi = $_GET['aksi'] ?? '';
try {
    $pdo = db();
} catch (PDOException $e) {
    fail('Tidak bisa terhubung ke MySQL. Pastikan MySQL XAMPP sudah berjalan dan install.php sudah dijalankan.', 503);
}

try {
switch ($aksi) {

case 'beranda': {
    tutupYangKedaluwarsa();
    $paket = $pdo->query("SELECT p.id, p.nama,
            (SELECT COUNT(*) FROM sesi s WHERE s.paket_id = p.id AND s.selesai IS NOT NULL) AS dikerjakan,
            (SELECT MAX(total) FROM sesi s WHERE s.paket_id = p.id AND s.selesai IS NOT NULL) AS terbaik,
            (SELECT total FROM sesi s WHERE s.paket_id = p.id AND s.selesai IS NOT NULL ORDER BY s.id DESC LIMIT 1) AS terakhir,
            (SELECT lulus FROM sesi s WHERE s.paket_id = p.id AND s.selesai IS NOT NULL ORDER BY s.id DESC LIMIT 1) AS lulus_terakhir,
            (SELECT id FROM sesi s WHERE s.paket_id = p.id AND s.selesai IS NOT NULL ORDER BY s.id DESC LIMIT 1) AS sesi_terakhir
        FROM paket p ORDER BY p.id")->fetchAll();
    foreach ($paket as &$p) foreach (['id', 'dikerjakan', 'terbaik', 'terakhir', 'sesi_terakhir'] as $k) $p[$k] = $p[$k] === null ? null : (int)$p[$k];
    unset($p);
    $pool = poolPernah();
    $semua = $pdo->query("SELECT kategori, COUNT(*) FROM soal WHERE ditandai_salah = 0 AND aktif = 1 GROUP BY kategori")->fetchAll(PDO::FETCH_KEY_PAIR);
    $riwayat = array_map('ringkasSesi', $pdo->query('SELECT * FROM sesi WHERE selesai IS NOT NULL ORDER BY id DESC LIMIT 100')->fetchAll());
    $aktif = $pdo->query('SELECT * FROM sesi WHERE selesai IS NULL ORDER BY id DESC LIMIT 1')->fetch();
    out([
        'skd' => SKD, 'skb' => SKB, 'durasi' => DURASI_DETIK, 'paket' => $paket,
        'pool_pernah' => array_map('count', $pool), 'pool_semua' => array_map('intval', $semua),
        'riwayat' => $riwayat,
        'aktif' => $aktif ? ['id' => (int)$aktif['id'], 'jenis' => $aktif['jenis'], 'paket_id' => $aktif['paket_id'] ? (int)$aktif['paket_id'] : null, 'sisa' => sisaDetik($aktif)] : null,
        'ditandai' => (int)$pdo->query('SELECT COUNT(*) FROM soal WHERE ditandai_salah = 1')->fetchColumn(),
    ]);
}

case 'mulai': {
    $b = body();
    if (($b['jenis'] ?? '') === 'paket') {
        $pid = (int)($b['paket_id'] ?? 0);
        $ids = $pdo->query("SELECT soal_id FROM paket_soal WHERE paket_id = $pid ORDER BY urutan")->fetchAll(PDO::FETCH_COLUMN);
        if (count($ids) !== 110) fail('Paket tidak ditemukan.', 404);
        out(['sesi_id' => buatSesi('paket', $pid, array_map('intval', $ids))]);
    }
    if (($b['jenis'] ?? '') === 'acak') {
        $sumber = ($b['sumber'] ?? 'pernah') === 'semua' ? 'semua' : 'pernah';
        $pool = $sumber === 'pernah' ? poolPernah() : null;
        $ids = [];
        foreach (SKD as $cat => $cfg) {
            if ($sumber === 'pernah') {
                $c = $pool[$cat];
                if (count($c) < $cfg['jumlah']) fail("Soal $cat yang pernah dikerjakan baru " . count($c) . ", butuh {$cfg['jumlah']}. Kerjakan paket tryout dulu.");
                shuffle($c);
                $ids = array_merge($ids, array_slice($c, 0, $cfg['jumlah']));
            } else {
                $ids = array_merge($ids, array_map('intval', $pdo->query("SELECT id FROM soal WHERE kategori = '$cat' AND ditandai_salah = 0 AND aktif = 1 ORDER BY RAND() LIMIT {$cfg['jumlah']}")->fetchAll(PDO::FETCH_COLUMN)));
            }
        }
        out(['sesi_id' => buatSesi('acak', null, $ids)]);
    }
    if (($b['jenis'] ?? '') === 'skb') {
        // soal yang belum pernah keluar di tryout SKB yang selesai diutamakan, sisanya acak
        $n = (int)SKB['jumlah'];
        $ids = array_map('intval', $pdo->query("SELECT s.id FROM soal s WHERE s.kategori = 'SKB' AND s.aktif = 1 AND s.ditandai_salah = 0
            ORDER BY s.id IN (SELECT ss.soal_id FROM sesi_soal ss JOIN sesi x ON x.id = ss.sesi_id WHERE x.jenis = 'skb' AND x.selesai IS NOT NULL), RAND()
            LIMIT $n")->fetchAll(PDO::FETCH_COLUMN));
        if (count($ids) < $n) fail('Bank soal SKB baru berisi ' . count($ids) . " soal aktif, butuh $n. Jalankan install.php untuk memuat bank soal SKB.");
        shuffle($ids);
        out(['sesi_id' => buatSesi('skb', null, $ids)]);
    }
    fail('Jenis tryout tidak dikenal.');
}

case 'sesi': {
    $id = (int)($_GET['id'] ?? 0);
    $sesi = $pdo->query("SELECT * FROM sesi WHERE id = $id")->fetch();
    if (!$sesi) fail('Sesi tidak ditemukan.', 404);
    if (!$sesi['selesai'] && time() > strtotime($sesi['batas']) + GRACE_DETIK) $sesi = tutupSesi($id, true);
    if ($sesi['selesai']) out(['selesai' => true, 'id' => $id]);
    $rows = $pdo->query("SELECT ss.urutan, ss.urutan_opsi, ss.jawaban, ss.ragu, s.kategori, s.teks, s.gambar, s.opsi_a, s.opsi_b, s.opsi_c, s.opsi_d, s.opsi_e
                         FROM sesi_soal ss JOIN soal s ON s.id = ss.soal_id WHERE ss.sesi_id = $id ORDER BY ss.urutan")->fetchAll();
    $soal = [];
    foreach ($rows as $r) {
        $o = opsi($r);
        $ord = array_map('intval', str_split($r['urutan_opsi']));
        $soal[] = [
            'no' => (int)$r['urutan'], 'kategori' => $r['kategori'], 'teks' => $r['teks'], 'gambar' => $r['gambar'],
            'opsi' => array_map(fn($i) => $o[$i], $ord),
            // jawaban dikirim sebagai posisi tampilan (0..4), bukan indeks asli
            'jawab' => $r['jawaban'] === null ? null : array_search((int)$r['jawaban'], $ord, true),
            'ragu' => (bool)$r['ragu'],
        ];
    }
    out(['selesai' => false, 'id' => $id, 'jenis' => $sesi['jenis'], 'paket_id' => $sesi['paket_id'] ? (int)$sesi['paket_id'] : null,
         'sisa' => sisaDetik($sesi), 'durasi' => durasiSesi($sesi['jenis']), 'soal' => $soal]);
}

case 'jawab': {
    $b = body();
    $id = (int)($b['sesi_id'] ?? 0); $no = (int)($b['no'] ?? 0);
    $sesi = $pdo->query("SELECT * FROM sesi WHERE id = $id")->fetch();
    if (!$sesi) fail('Sesi tidak ditemukan.', 404);
    if ($sesi['selesai']) fail('Ujian sudah selesai.', 409);
    if (time() > strtotime($sesi['batas']) + GRACE_DETIK) { tutupSesi($id, true); fail('Waktu habis.', 409); }
    $row = $pdo->query("SELECT urutan_opsi FROM sesi_soal WHERE sesi_id = $id AND urutan = $no")->fetch();
    if (!$row) fail('Nomor soal tidak ada.', 404);
    $sets = []; $vals = [];
    if (array_key_exists('pilih', $b)) {
        $pos = $b['pilih'];
        if ($pos === null) { $sets[] = 'jawaban = NULL'; }
        else {
            $pos = (int)$pos;
            if ($pos < 0 || $pos > 4) fail('Pilihan tidak valid.');
            $sets[] = 'jawaban = ?'; $vals[] = (int)$row['urutan_opsi'][$pos];
        }
    }
    if (array_key_exists('ragu', $b)) { $sets[] = 'ragu = ?'; $vals[] = $b['ragu'] ? 1 : 0; }
    if ($sets) {
        $vals[] = $id; $vals[] = $no;
        $pdo->prepare('UPDATE sesi_soal SET ' . implode(', ', $sets) . ' WHERE sesi_id = ? AND urutan = ?')->execute($vals);
    }
    out(['ok' => true, 'sisa' => sisaDetik($sesi)]);
}

case 'selesai': {
    $b = body();
    $id = (int)($b['sesi_id'] ?? 0);
    $sesi = $pdo->query("SELECT * FROM sesi WHERE id = $id")->fetch();
    if (!$sesi) fail('Sesi tidak ditemukan.', 404);
    $habis = !$sesi['selesai'] && time() > strtotime($sesi['batas']);
    out(ringkasSesi(tutupSesi($id, $habis)));
}

case 'hasil': {
    $id = (int)($_GET['id'] ?? 0);
    $sesi = $pdo->query("SELECT * FROM sesi WHERE id = $id")->fetch();
    if (!$sesi) fail('Sesi tidak ditemukan.', 404);
    if (!$sesi['selesai']) fail('Ujian belum selesai.', 409);
    $rows = $pdo->query("SELECT ss.urutan, ss.urutan_opsi, ss.jawaban, ss.ragu, s.* FROM sesi_soal ss JOIN soal s ON s.id = ss.soal_id
                         WHERE ss.sesi_id = $id ORDER BY ss.urutan")->fetchAll();
    $soal = []; $benar = ['TWK' => 0, 'TIU' => 0, 'TKP' => 0, 'SKB' => 0]; $kosong = ['TWK' => 0, 'TIU' => 0, 'TKP' => 0, 'SKB' => 0];
    foreach ($rows as $r) {
        $o = opsi($r);
        $ord = array_map('intval', str_split($r['urutan_opsi']));
        $j = $r['jawaban'] === null ? null : (int)$r['jawaban'];
        $p = poin($r, $j);
        if ($j === null) $kosong[$r['kategori']]++;
        elseif ($p === 5) $benar[$r['kategori']]++;
        $soal[] = [
            'no' => (int)$r['urutan'], 'soal_id' => (int)$r['id'], 'kategori' => $r['kategori'], 'teks' => $r['teks'], 'gambar' => $r['gambar'],
            'opsi' => array_map(fn($i) => $o[$i], $ord),
            'jawab' => $j === null ? null : array_search($j, $ord, true),
            'kunci' => $r['kategori'] === 'TKP' ? null : array_search((int)$r['kunci'], $ord, true),
            'skor_opsi' => $r['kategori'] === 'TKP' ? array_map(fn($i) => (int)$r['skor_tkp'][$i], $ord) : null,
            'poin' => $p, 'ragu' => (bool)$r['ragu'], 'pembahasan' => $r['pembahasan'],
            'sumber' => $r['sumber'], 'nomor_sumber' => (int)$r['nomor_sumber'], 'ditandai_salah' => (bool)$r['ditandai_salah'],
        ];
    }
    $nama = $sesi['paket_id'] ? $pdo->query('SELECT nama FROM paket WHERE id = ' . (int)$sesi['paket_id'])->fetchColumn() : null;
    $jumlahPaket = (int)$pdo->query('SELECT COUNT(*) FROM paket')->fetchColumn();
    out(['sesi' => ringkasSesi($sesi) + ['nama_paket' => $nama], 'jumlah_paket' => $jumlahPaket, 'benar' => $benar, 'kosong' => $kosong, 'soal' => $soal, 'skd' => SKD, 'skb' => SKB]);
}

case 'tandai': {
    $b = body();
    $st = $pdo->prepare('UPDATE soal SET ditandai_salah = ? WHERE id = ?');
    $st->execute([!empty($b['nilai']) ? 1 : 0, (int)($b['soal_id'] ?? 0)]);
    out(['ok' => true]);
}

default:
    fail('Aksi tidak dikenal.', 404);
}
} catch (PDOException $e) {
    fail('Kesalahan database: ' . $e->getMessage(), 500);
}

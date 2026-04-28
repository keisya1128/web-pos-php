<?php
require_once '../config/database.php';
checkLogin();
checkRole([2, 3]); // Laporan hanya untuk Admin Perusahaan & Admin Cabang

$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// ===== Session =====
$perusahaan_id = (int)($_SESSION['perusahaan_id'] ?? 0);
$toko_id_sess  = (int)($_SESSION['toko_id'] ?? 0);
$user_role     = (int)($_SESSION['role'] ?? 0);

// ===== Helpers =====
function e($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function rp($n){ return 'Rp '.number_format((float)$n,0,',','.'); }

// ===== Defaults (tanggal) =====
$today = date('Y-m-d');
$default_from = date('Y-m-01'); // awal bulan
$default_to   = $today;

$d1 = isset($_GET['d1']) && $_GET['d1'] !== '' ? $_GET['d1'] : $default_from;
$d2 = isset($_GET['d2']) && $_GET['d2'] !== '' ? $_GET['d2'] : $default_to;

// validasi tanggal sederhana
$dt1 = DateTime::createFromFormat('Y-m-d', $d1) ?: new DateTime($default_from);
$dt2 = DateTime::createFromFormat('Y-m-d', $d2) ?: new DateTime($default_to);
$d1_full = $dt1->format('Y-m-d').' 00:00:00';
$d2_full = $dt2->format('Y-m-d').' 23:59:59';

// ===== Filters lain =====
$toko_filter      = isset($_GET['toko']) && $_GET['toko']!=='' ? (int)$_GET['toko'] : 0;
$pelanggan_filter = isset($_GET['pelanggan']) && $_GET['pelanggan']!=='' ? (int)$_GET['pelanggan'] : 0;
$metode_filter    = isset($_GET['metode']) && $_GET['metode']!=='' ? (int)$_GET['metode'] : 0;
$kasir_filter     = isset($_GET['kasir']) && $_GET['kasir']!=='' ? (int)$_GET['kasir'] : 0;
$keyword          = trim($_GET['q'] ?? '');

// ===== Dropdown data =====
// Toko
if ($user_role === 2) {
    $st = $pdo->prepare("SELECT id_toko, nama_toko FROM toko WHERE id_perusahaan=? ORDER BY nama_toko");
    $st->execute([$perusahaan_id]);
    $toko_list = $st->fetchAll(PDO::FETCH_ASSOC);
} else {
    $st = $pdo->prepare("SELECT id_toko, nama_toko FROM toko WHERE id_toko=? AND id_perusahaan=?");
    $st->execute([$toko_id_sess, $perusahaan_id]);
    $toko_list = $st->fetchAll(PDO::FETCH_ASSOC);
    $toko_filter = $toko_id_sess; // paksa
}

// Pelanggan
$st = $pdo->prepare("SELECT id_pelanggan, nama_pelanggan FROM pelanggan WHERE id_perusahaan=? AND status='active' ORDER BY nama_pelanggan");
$st->execute([$perusahaan_id]);
$pelanggan_list = $st->fetchAll(PDO::FETCH_ASSOC);

// Metode bayar
$st = $pdo->prepare("SELECT id_metode_bayar, nama_metode FROM metode_bayar WHERE id_perusahaan=? AND status='active' ORDER BY nama_metode");
$st->execute([$perusahaan_id]);
$metode_list = $st->fetchAll(PDO::FETCH_ASSOC);

// Kasir (user role 3/4 biasanya)
$st = $pdo->prepare("SELECT id_user, nama_lengkap FROM users WHERE id_perusahaan=? AND status='active' ORDER BY nama_lengkap");
$st->execute([$perusahaan_id]);
$kasir_list = $st->fetchAll(PDO::FETCH_ASSOC);

// ===== Build WHERE =====
$where = ["p.id_perusahaan = :pid", "p.tanggal_penjualan BETWEEN :d1 AND :d2"];
$params = [':pid'=>$perusahaan_id, ':d1'=>$d1_full, ':d2'=>$d2_full];

if ($user_role === 3 && $toko_filter > 0) {
    $where[] = "p.id_toko = :tid";
    $params[':tid'] = $toko_filter;
}
if ($user_role === 2 && $toko_filter > 0) {
    $where[] = "p.id_toko = :tid";
    $params[':tid'] = $toko_filter;
}
if ($pelanggan_filter > 0) {
    $where[] = "p.id_pelanggan = :plg";
    $params[':plg'] = $pelanggan_filter;
}
if ($metode_filter > 0) {
    $where[] = "p.id_metode_bayar = :mb";
    $params[':mb'] = $metode_filter;
}
if ($kasir_filter > 0) {
    $where[] = "p.created_by = :kasir";
    $params[':kasir'] = $kasir_filter;
}
if ($keyword !== '') {
    $where[] = "(p.no_struk LIKE :kw OR COALESCE(pl.nama_pelanggan,'') LIKE :kw)";
    $params[':kw'] = '%'.$keyword.'%';
}
$whereSql = implode(' AND ', $where);

// ===== Base FROM (biar dipakai ulang) =====
$baseFrom = "
  FROM penjualan p
  JOIN toko t ON t.id_toko = p.id_toko
  LEFT JOIN pelanggan pl ON pl.id_pelanggan = p.id_pelanggan
  LEFT JOIN metode_bayar mb ON mb.id_metode_bayar = p.id_metode_bayar
  LEFT JOIN users u ON u.id_user = p.created_by
";

// ===== Export CSV =====
if (isset($_GET['export']) && $_GET['export']==='csv') {
    $q = $pdo->prepare("
        SELECT p.no_struk, p.tanggal_penjualan, t.nama_toko, COALESCE(pl.nama_pelanggan,'Umum') AS pelanggan,
               mb.nama_metode, u.nama_lengkap AS kasir,
               p.total_barang, p.total_harga, p.diskon, p.grand_total, p.jumlah_bayar, p.kembalian
        $baseFrom
        WHERE $whereSql
        ORDER BY p.tanggal_penjualan DESC, p.id_penjualan DESC
    ");
    $q->execute($params);
    $rows = $q->fetchAll(PDO::FETCH_ASSOC);

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=laporan-penjualan-'.date('Ymd-His').'.csv');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['No Struk','Tanggal','Toko','Pelanggan','Metode Bayar','Kasir','Total Barang','Total Harga','Diskon','Grand Total','Bayar','Kembalian']);
    foreach ($rows as $r) {
        fputcsv($out, [
            $r['no_struk'],
            date('Y-m-d H:i:s', strtotime($r['tanggal_penjualan'])),
            $r['nama_toko'],
            $r['pelanggan'],
            $r['nama_metode'],
            $r['kasir'],
            (int)$r['total_barang'],
            $r['total_harga'],
            $r['diskon'],
            $r['grand_total'],
            $r['jumlah_bayar'],
            $r['kembalian'],
        ]);
    }
    fclose($out);
    exit;
}

// ===== Summary =====
$qSum = $pdo->prepare("
    SELECT 
      COUNT(*) AS trx,
      COALESCE(SUM(p.total_barang),0) AS total_barang,
      COALESCE(SUM(p.total_harga),0)  AS total_harga,
      COALESCE(SUM(p.diskon),0)       AS diskon,
      COALESCE(SUM(p.grand_total),0)  AS grand_total,
      COALESCE(SUM(p.jumlah_bayar),0) AS jumlah_bayar,
      COALESCE(SUM(p.kembalian),0)    AS kembalian
    $baseFrom
    WHERE $whereSql
");
$qSum->execute($params);
$sum = $qSum->fetch(PDO::FETCH_ASSOC) ?: [
    'trx'=>0,'total_barang'=>0,'total_harga'=>0,'diskon'=>0,'grand_total'=>0,'jumlah_bayar'=>0,'kembalian'=>0
];

// Breakdown metode bayar
$qMB = $pdo->prepare("
    SELECT COALESCE(mb.nama_metode,'(Tidak Ditentukan)') AS metode, COALESCE(SUM(p.grand_total),0) AS total
    $baseFrom
    WHERE $whereSql
    GROUP BY mb.nama_metode
    ORDER BY total DESC
");
$qMB->execute($params);
$by_metode = $qMB->fetchAll(PDO::FETCH_ASSOC);

// ===== Pagination =====
$perpage = 50;
$page = max(1, (int)($_GET['page'] ?? 1));
$qCount = $pdo->prepare("SELECT COUNT(*) $baseFrom WHERE $whereSql");
$qCount->execute($params);
$totalRows = (int)$qCount->fetchColumn();
$totalPages = max(1, (int)ceil($totalRows / $perpage));
$offset = ($page - 1) * $perpage;

// Data list
$qList = $pdo->prepare("
    SELECT p.*, t.nama_toko, COALESCE(pl.nama_pelanggan,'Umum') AS nama_pelanggan,
           COALESCE(mb.nama_metode,'-') AS nama_metode, u.nama_lengkap AS kasir
    $baseFrom
    WHERE $whereSql
    ORDER BY p.tanggal_penjualan DESC, p.id_penjualan DESC
    LIMIT :lim OFFSET :off
");
foreach ($params as $k=>$v) { $qList->bindValue($k, $v); }
$qList->bindValue(':lim', $perpage, PDO::PARAM_INT);
$qList->bindValue(':off', $offset, PDO::PARAM_INT);
$qList->execute();
$rows = $qList->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Laporan Penjualan</title>
<style>
    body { font-family: Arial, sans-serif; background:#f8fafc; margin:0; }
    .wrap { max-width:1200px; margin:0 auto; padding:20px; }
    .card { background:#fff; border:1px solid #e5e7eb; border-radius:10px; padding:16px; margin-bottom:16px; box-shadow:0 2px 8px rgba(0,0,0,.04); }
    .title { font-size:20px; font-weight:700; color:#0f172a; margin:0 0 12px; }
    .grid { display:grid; gap:12px; }
    .grid-4 { grid-template-columns: repeat(4, 1fr); }
    .grid-3 { grid-template-columns: repeat(3, 1fr); }
    .grid-2 { grid-template-columns: repeat(2, 1fr); }
    label { font-size:12px; color:#64748b; font-weight:600; display:block; margin-bottom:6px; }
    input, select { width:100%; padding:10px; border:1px solid #e5e7eb; border-radius:8px; }
    .actions { display:flex; gap:8px; margin-top:8px; flex-wrap:wrap; }
    .btn { padding:10px 14px; border-radius:8px; border:1px solid transparent; cursor:pointer; font-weight:700; }
    .btn-primary { background:#0ea5e9; color:#fff; }
    .btn-secondary { background:#fff; color:#0f172a; border-color:#e5e7eb; }
    .btn-success { background:#22c55e; color:#fff; }
    .summary-cards { display:grid; grid-template-columns: repeat(6, 1fr); gap:12px; }
    .sum { background:#f8fafc; border:1px solid #e5e7eb; padding:12px; border-radius:8px; }
    .sum .k { font-size:12px; color:#64748b; }
    .sum .v { font-weight:800; color:#0f172a; margin-top:6px; }
    table { width:100%; border-collapse:collapse; }
    th, td { padding:10px; border-bottom:1px solid #e5e7eb; text-align:left; font-size:14px; }
    th { background:#f8fafc; color:#64748b; font-weight:700; }
    .right { text-align:right; }
    .muted { color:#64748b; font-size:12px; }
    .pagination { display:flex; gap:6px; margin-top:10px; flex-wrap:wrap; }
    .page { padding:8px 12px; border:1px solid #e5e7eb; border-radius:8px; background:#fff; color:#0f172a; text-decoration:none; }
    .page.active { background:#0ea5e9; color:#fff; border-color:#0ea5e9; }
    @media (max-width: 900px){ .grid-4, .grid-3 { grid-template-columns:1fr; } .summary-cards { grid-template-columns:1fr 1fr; } }
</style>
</head>
<body>
<div class="wrap">
    <div class="card">
        <div class="title">Laporan Penjualan</div>
        <form method="GET" class="grid grid-4">
            <div>
                <label>Dari Tanggal</label>
                <input type="date" name="d1" value="<?= e($dt1->format('Y-m-d')) ?>">
            </div>
            <div>
                <label>Sampai Tanggal</label>
                <input type="date" name="d2" value="<?= e($dt2->format('Y-m-d')) ?>">
            </div>
            <div>
                <label>Pelanggan</label>
                <select name="pelanggan">
                    <option value="">Semua</option>
                    <?php foreach($pelanggan_list as $p): ?>
                        <option value="<?= (int)$p['id_pelanggan'] ?>" <?= $pelanggan_filter===(int)$p['id_pelanggan']?'selected':'' ?>>
                            <?= e($p['nama_pelanggan']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label>Metode Bayar</label>
                <select name="metode">
                    <option value="">Semua</option>
                    <?php foreach($metode_list as $m): ?>
                        <option value="<?= (int)$m['id_metode_bayar'] ?>" <?= $metode_filter===(int)$m['id_metode_bayar']?'selected':'' ?>>
                            <?= e($m['nama_metode']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <?php if ($user_role === 2): ?>
            <div>
                <label>Toko</label>
                <select name="toko">
                    <option value="">Semua</option>
                    <?php foreach($toko_list as $t): ?>
                        <option value="<?= (int)$t['id_toko'] ?>" <?= $toko_filter===(int)$t['id_toko']?'selected':'' ?>>
                            <?= e($t['nama_toko']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php else: ?>
            <div>
                <label>Toko</label>
                <input type="text" value="<?= e($toko_list[0]['nama_toko'] ?? '-') ?>" readonly>
            </div>
            <?php endif; ?>

            <div>
                <label>Kasir</label>
                <select name="kasir">
                    <option value="">Semua</option>
                    <?php foreach($kasir_list as $k): ?>
                        <option value="<?= (int)$k['id_user'] ?>" <?= $kasir_filter===(int)$k['id_user']?'selected':'' ?>>
                            <?= e($k['nama_lengkap']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div>
                <label>Keyword (No Struk / Nama Pelanggan)</label>
                <input type="text" name="q" value="<?= e($keyword) ?>" placeholder="Cari…">
            </div>

            <div class="actions" style="grid-column: 1 / -1;">
                <button class="btn btn-primary" type="submit">Terapkan Filter</button>
                <a class="btn btn-secondary" href="index.php">Reset</a>
                <a class="btn btn-success" href="?<?= e(http_build_query(array_merge($_GET, ['export'=>'csv']))) ?>">Export CSV</a>
            </div>
        </form>
        <div class="muted" style="margin-top:6px;">
            Menampilkan periode <strong><?= e($dt1->format('d/m/Y')) ?></strong> s.d. <strong><?= e($dt2->format('d/m/Y')) ?></strong>
            <?= $user_role===3 ? ' • Toko: <strong>'.e($toko_list[0]['nama_toko'] ?? '-').'</strong>' : '' ?>
        </div>
    </div>

    <div class="card">
        <div class="title" style="margin-bottom:10px;">Ringkasan</div>
        <div class="summary-cards">
            <div class="sum"><div class="k">Transaksi</div><div class="v"><?= (int)$sum['trx'] ?></div></div>
            <div class="sum"><div class="k">Total Barang</div><div class="v"><?= (int)$sum['total_barang'] ?></div></div>
            <div class="sum"><div class="k">Total Harga (Bruto)</div><div class="v"><?= rp($sum['total_harga']) ?></div></div>
            <div class="sum"><div class="k">Diskon</div><div class="v"><?= rp($sum['diskon']) ?></div></div>
            <div class="sum"><div class="k">Grand Total</div><div class="v"><?= rp($sum['grand_total']) ?></div></div>
            <div class="sum"><div class="k">Bayar – Kembalian</div><div class="v"><?= rp($sum['jumlah_bayar']) ?> / <?= rp($sum['kembalian']) ?></div></div>
        </div>

        <?php if (!empty($by_metode)): ?>
            <div style="margin-top:12px;">
                <div class="muted">Breakdown per Metode Bayar:</div>
                <div class="grid grid-3" style="margin-top:8px;">
                    <?php foreach($by_metode as $bm): ?>
                        <div class="sum">
                            <div class="k"><?= e($bm['metode']) ?></div>
                            <div class="v"><?= rp($bm['total']) ?></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <div class="card">
        <div class="title">Daftar Transaksi</div>
        <div class="muted" style="margin-bottom:8px;">Total data: <?= (int)$totalRows ?> | Halaman <?= (int)$page ?>/<?= (int)$totalPages ?></div>

        <div style="overflow:auto;">
            <table>
                <thead>
                    <tr>
                        <th>Tanggal</th>
                        <th>No Struk</th>
                        <?php if ($user_role===2): ?><th>Toko</th><?php endif; ?>
                        <th>Pelanggan</th>
                        <th>Kasir</th>
                        <th>Metode</th>
                        <th class="right">Barang</th>
                        <th class="right">Bruto</th>
                        <th class="right">Diskon</th>
                        <th class="right">Grand</th>
                        <th class="right">Bayar</th>
                        <th class="right">Kembalian</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($rows)): ?>
                    <tr><td colspan="<?= $user_role===2?13:12 ?>" class="muted" style="text-align:center;padding:16px;">Tidak ada data</td></tr>
                <?php else: foreach($rows as $r): ?>
                    <tr>
                        <td><?= e(date('d/m/Y H:i', strtotime($r['tanggal_penjualan']))) ?></td>
                        <td><strong><?= e($r['no_struk']) ?></strong></td>
                        <?php if ($user_role===2): ?><td><?= e($r['nama_toko']) ?></td><?php endif; ?>
                        <td><?= e($r['nama_pelanggan']) ?></td>
                        <td><?= e($r['kasir']) ?></td>
                        <td><?= e($r['nama_metode']) ?></td>
                        <td class="right"><?= (int)$r['total_barang'] ?></td>
                        <td class="right"><?= rp($r['total_harga']) ?></td>
                        <td class="right"><?= rp($r['diskon']) ?></td>
                        <td class="right"><strong><?= rp($r['grand_total']) ?></strong></td>
                        <td class="right"><?= rp($r['jumlah_bayar']) ?></td>
                        <td class="right">
                            <?php if ((float)$r['kembalian'] >= 0): ?>
                                <?= rp($r['kembalian']) ?>
                            <?php else: ?>
                                <span style="color:#dc2626;">Kurang <?= rp(abs($r['kembalian'])) ?></span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <a class="btn btn-secondary" href="detail.php?id=<?= (int)$r['id_penjualan'] ?>">Detail</a>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>

        <?php if ($totalPages > 1): ?>
        <div class="pagination">
            <?php
                // Buat URL dasar tanpa 'page'
                $qs = $_GET; unset($qs['page']);
                $base = '?'.http_build_query($qs);
                for ($i=1; $i<=$totalPages; $i++):
            ?>
                <a class="page <?= $i===$page?'active':'' ?>" href="<?= $base.'&page='.$i ?>"><?= $i ?></a>
            <?php endfor; ?>
        </div>
        <?php endif; ?>
    </div>
</div>
</body>
</html>

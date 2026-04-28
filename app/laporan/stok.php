<?php
require_once '../config/database.php';
checkLogin();
checkRole([2,3]); // kalau ingin kasir view-only, ganti ke [2,3,4]

$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$perusahaan_id = (int)($_SESSION['perusahaan_id'] ?? 0);
$toko_id_sess  = (int)($_SESSION['toko_id'] ?? 0);
$user_role     = (int)($_SESSION['role'] ?? 0);

function e($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function rp($n){ return 'Rp '.number_format((float)$n,0,',','.'); }

// ===== Dropdowns
if ($user_role === 2) {
    $st = $pdo->prepare("SELECT id_toko, nama_toko FROM toko WHERE id_perusahaan=? ORDER BY nama_toko");
    $st->execute([$perusahaan_id]);
    $toko_list = $st->fetchAll(PDO::FETCH_ASSOC);
} else {
    $st = $pdo->prepare("SELECT id_toko, nama_toko FROM toko WHERE id_toko=? AND id_perusahaan=?");
    $st->execute([$toko_id_sess, $perusahaan_id]);
    $toko_list = $st->fetchAll(PDO::FETCH_ASSOC);
}

$st = $pdo->prepare("SELECT id_supplier, nama_supplier FROM supplier WHERE id_perusahaan=? AND status='active' ORDER BY nama_supplier");
$st->execute([$perusahaan_id]);
$supplier_list = $st->fetchAll(PDO::FETCH_ASSOC);

$st = $pdo->prepare("SELECT id_kategori, nama_kategori FROM kategori WHERE id_perusahaan=? ORDER BY nama_kategori");
$st->execute([$perusahaan_id]);
$kategori_list = $st->fetchAll(PDO::FETCH_ASSOC);

// ===== Filters
$toko_filter   = ($user_role===2) ? (int)($_GET['toko'] ?? 0) : $toko_id_sess;
$supp_filter   = isset($_GET['supplier']) && $_GET['supplier']!=='' ? (int)$_GET['supplier'] : 0;
$kat_filter    = isset($_GET['kategori']) && $_GET['kategori']!=='' ? (int)$_GET['kategori'] : 0;
$low_only      = isset($_GET['low']) && $_GET['low']==='1';
$keyword       = trim($_GET['q'] ?? '');

// ===== Filter Tanggal
$start_date = $_GET['start_date'] ?? '';
$end_date = $_GET['end_date'] ?? '';

// Validasi tanggal
if ($start_date && !DateTime::createFromFormat('Y-m-d', $start_date)) {
    $start_date = '';
}
if ($end_date && !DateTime::createFromFormat('Y-m-d', $end_date)) {
    $end_date = '';
}

if ($start_date && !$end_date) {
    $end_date = $start_date;
}
if ($end_date && !$start_date) {
    $start_date = $end_date;
}

// ===== PERBAIKAN: Filter berdasarkan toko yang dipilih
$whereB = ["b.id_perusahaan=:pid","b.status='active'"];
$paramsB = [':pid'=>$perusahaan_id];

// Filter utama: hanya barang yang ada stoknya di toko yang dipilih
if ($toko_filter > 0) {
    // Jika memilih toko tertentu, hanya tampilkan barang yang ada di toko tersebut
    $whereB[] = "EXISTS (SELECT 1 FROM stok s WHERE s.id_barang = b.id_barang AND s.id_toko = :toko_id)";
    $paramsB[':toko_id'] = $toko_filter;
} else if ($user_role === 2) {
    // Jika admin memilih "Semua Toko", tampilkan semua barang perusahaan
    // Tidak perlu filter tambahan
} else {
    // Untuk non-admin (role 3,4), default ke toko mereka sendiri
    $whereB[] = "EXISTS (SELECT 1 FROM stok s WHERE s.id_barang = b.id_barang AND s.id_toko = :toko_id)";
    $paramsB[':toko_id'] = $toko_id_sess;
    $toko_filter = $toko_id_sess; // force ke toko mereka
}

if ($supp_filter>0){ $whereB[]="b.id_supplier=:sid"; $paramsB[':sid']=$supp_filter; }
if ($kat_filter>0){ $whereB[]="b.id_kategori=:kid"; $paramsB[':kid']=$kat_filter; }
if ($keyword!==''){ $whereB[]="(b.nama_barang LIKE :kw OR b.kode_barang LIKE :kw OR b.barcode LIKE :kw)"; $paramsB[':kw']='%'.$keyword.'%'; }

// Tambahkan filter tanggal jika ada
if ($start_date && $end_date) {
    $whereB[] = "DATE(b.created_at) BETWEEN :start_date AND :end_date";
    $paramsB[':start_date'] = $start_date;
    $paramsB[':end_date'] = $end_date;
}

$whereBarang = implode(' AND ', $whereB);

// ===== PERBAIKAN: Stok agregat dengan data lengkap
if ($toko_filter > 0) {
    // Stok hanya dari toko yang dipilih
    $stokAgg = "
        SELECT 
            s.id_barang, 
            s.stok_akhir AS total_stok,
            s.stok_masuk,
            s.stok_keluar, 
            s.stok_akhir,
            s.last_update
        FROM stok s
        WHERE s.id_toko = :tid
    ";
    $paramsB[':tid'] = $toko_filter;
} else if ($user_role === 2) {
    // Admin melihat semua toko - jumlahkan stok dari semua toko perusahaan
    $stokAgg = "
        SELECT 
            s.id_barang, 
            SUM(s.stok_akhir) AS total_stok,
            SUM(s.stok_masuk) AS stok_masuk,
            SUM(s.stok_keluar) AS stok_keluar,
            SUM(s.stok_akhir) AS stok_akhir,
            MAX(s.last_update) AS last_update
        FROM stok s
        JOIN toko tk ON tk.id_toko = s.id_toko
        WHERE tk.id_perusahaan = :pid_stok
        GROUP BY s.id_barang
    ";
    $paramsB[':pid_stok'] = $perusahaan_id;
} else {
    // Untuk non-admin, default ke toko mereka
    $stokAgg = "
        SELECT 
            s.id_barang, 
            s.stok_akhir AS total_stok,
            s.stok_masuk,
            s.stok_keluar,
            s.stok_akhir,
            s.last_update
        FROM stok s
        WHERE s.id_toko = :tid
    ";
    $paramsB[':tid'] = $toko_id_sess;
}

// ===== Query utama untuk data barang
// ===== PERBAIKAN: Query utama dengan data stok masuk & keluar
$sql = "
    SELECT 
      b.id_barang, b.kode_barang, b.nama_barang, b.minimal_stok, b.created_at,
      COALESCE(sat.nama_satuan,'-') AS nama_satuan,
      COALESCE(supp.nama_supplier,'-') AS nama_supplier,
      COALESCE(kat.nama_kategori,'-') AS nama_kategori,
      COALESCE(st.total_stok,0) AS total_stok,
      COALESCE(st.stok_masuk,0) AS stok_masuk,
      COALESCE(st.stok_keluar,0) AS stok_keluar,
      COALESCE(st.stok_akhir,0) AS stok_akhir,
      COALESCE(st.last_update, b.created_at) AS last_update,
      b.harga_jual
    FROM barang b
    LEFT JOIN satuan   sat  ON sat.id_satuan = b.id_satuan
    LEFT JOIN supplier supp ON supp.id_supplier = b.id_supplier
    LEFT JOIN kategori kat  ON kat.id_kategori = b.id_kategori
    LEFT JOIN (
        $stokAgg
    ) st ON st.id_barang = b.id_barang
    WHERE $whereBarang
";
if ($low_only) { $sql .= " AND COALESCE(st.total_stok,0) <= COALESCE(b.minimal_stok,0)"; }
$sql .= " ORDER BY b.created_at DESC, b.nama_barang";

$stmt = $pdo->prepare($sql);
$stmt->execute($paramsB);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

// ===== Query untuk riwayat stok (masuk/keluar)
$riwayat_stok = [];
$total_masuk = 0;
$total_keluar = 0;

if (!empty($rows)) {
    $barang_ids = array_column($rows, 'id_barang');
    $placeholders = str_repeat('?,', count($barang_ids) - 1) . '?';
    
    // Query untuk stok masuk (pembelian_barang)
    $sql_masuk = "
        SELECT 
            pb.id_barang,
            p.tanggal_pembelian as tanggal,
            'MASUK' as jenis,
            pb.jumlah as qty,
            CONCAT('PEMBELIAN - ', p.no_faktur) as keterangan,
            p.tanggal_pembelian as created_at
        FROM pembelian_barang pb
        JOIN pembelian p ON p.id_pembelian = pb.id_pembelian
        WHERE pb.id_barang IN ($placeholders)
        AND p.id_perusahaan = ?
        AND p.status = 'completed'
    ";
    
    $params_masuk = array_merge($barang_ids, [$perusahaan_id]);
    if ($toko_filter > 0) {
        $sql_masuk .= " AND p.id_toko = ?";
        $params_masuk[] = $toko_filter;
    }
    
    // Query untuk stok keluar (penjualan_barang) - SESUAIKAN DENGAN TABEL ANDA
    $sql_keluar = "
        SELECT 
            pj.id_barang,
            pj.created_at as tanggal,
            'KELUAR' as jenis,
            pj.jumlah as qty,
            CONCAT('PENJUALAN - ', pj.no_faktur) as keterangan,
            pj.created_at as created_at
        FROM penjualan_barang pj
        WHERE pj.id_barang IN ($placeholders)
        AND pj.id_perusahaan = ?
    ";
    
    $params_keluar = array_merge($barang_ids, [$perusahaan_id]);
    if ($toko_filter > 0) {
        $sql_keluar .= " AND pj.id_toko = ?";
        $params_keluar[] = $toko_filter;
    }
    
    // Gabungkan query
    $sql_riwayat = "
        ($sql_masuk)
        UNION ALL
        ($sql_keluar)
        ORDER BY created_at DESC, id_barang
    ";
    
    $params_riwayat = array_merge($params_masuk, $params_keluar);
    
    try {
        $stmt_riwayat = $pdo->prepare($sql_riwayat);
        $stmt_riwayat->execute($params_riwayat);
        $riwayat_data = $stmt_riwayat->fetchAll(PDO::FETCH_ASSOC);
        
        // Kelompokkan riwayat berdasarkan id_barang dan hitung total
        foreach ($riwayat_data as $riwayat) {
            $id_barang = $riwayat['id_barang'];
            if (!isset($riwayat_stok[$id_barang])) {
                $riwayat_stok[$id_barang] = [];
            }
            $riwayat_stok[$id_barang][] = $riwayat;
            
            // Hitung total masuk/keluar
            if ($riwayat['jenis'] === 'MASUK') {
                $total_masuk += (int)$riwayat['qty'];
            } else {
                $total_keluar += (int)$riwayat['qty'];
            }
        }
    } catch (Exception $e) {
        // Handle error jika tabel penjualan_barang tidak ada
        error_log("Error fetching stock history: " . $e->getMessage());
    }
}

// ===== Export CSV
if (isset($_GET['export']) && $_GET['export']==='csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=laporan-stok-'.date('Ymd-His').'.csv');
    $out = fopen('php://output', 'w');
    
    // Tentukan nama toko untuk header CSV
    $toko_name = "Semua Toko";
    if ($toko_filter > 0) {
        foreach($toko_list as $t) {
            if ((int)$t['id_toko'] === $toko_filter) {
                $toko_name = $t['nama_toko'];
                break;
            }
        }
    }
    
    fputcsv($out, ['Laporan Stok - ' . $toko_name]);
    fputcsv($out, ['Periode:', $start_date . ' s/d ' . $end_date]);
    fputcsv($out, []); // empty line
    
    // Header utama
    fputcsv($out, ['Kode','Nama Barang','Supplier','Kategori','Satuan','Stok Akhir','Minimal Stok','Harga Jual','Status Stok','Tanggal Input']);
    
    foreach($rows as $r){
        $stok = (int)$r['total_stok'];
        $min = (int)($r['minimal_stok']??0);
        $status = 'AMAN';
        if ($stok <= 0) {
            $status = 'HABIS';
        } elseif ($stok <= $min) {
            $status = 'RENDAH';
        } elseif ($stok <= $min * 1.5) {
            $status = 'HATI-HATI';
        }
        
        fputcsv($out, [
            $r['kode_barang'],
            $r['nama_barang'],
            $r['nama_supplier'],
            $r['nama_kategori'],
            $r['nama_satuan'], 
            $stok, 
            $min, 
            $r['harga_jual'],
            $status,
            $r['created_at']
        ]);
    }
    
    // Tambahkan summary
    fputcsv($out, []); // empty line
    fputcsv($out, ['SUMMARY:']);
    fputcsv($out, ['Total Barang', $total_items]);
    fputcsv($out, ['Stok Rendah', $low_stock_count]);
    fputcsv($out, ['Total Stok Masuk', $total_masuk]);
    fputcsv($out, ['Total Stok Keluar', $total_keluar]);
    fputcsv($out, ['Net Movement', $total_masuk - $total_keluar]);
    
    fclose($out); 
    exit;
}

// Hitung statistik
$total_items = count($rows);
$low_stock_count = 0;
$total_stock_quantity = 0;
$items_today = 0;
$today = date('Y-m-d');

foreach($rows as $r) {
    $stok = (int)$r['total_stok'];
    $min = (int)($r['minimal_stok']??0);
    if ($stok <= $min) {
        $low_stock_count++;
    }
    $total_stock_quantity += $stok;
    
    if (date('Y-m-d', strtotime($r['created_at'])) === $today) {
        $items_today++;
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Laporan Stok</title>
<style>
:root {
    /* Palet warna Emerald Green */
    --primary-50: #ecfdf5;
    --primary-100: #d1fae5;
    --primary-200: #a7f3d0;
    --primary-300: #6ee7b7;
    --primary-400: #34d399;
    --primary-500: #10b981;
    --primary-600: #059669;
    --primary-700: #047857;
    --primary-800: #065f46;
    --primary-900: #064e3b;
    
    /* Warna lebih pekat untuk stok rendah */
    --danger-50: #fee2e2;
    --danger-100: #fecaca;
    --danger-200: #fca5a5;
    --danger-300: #f87171;
    --danger-400: #ef4444;
    --danger-500: #dc2626;
    --danger-600: #b91c1c;
    --danger-700: #991b1b;
    --danger-800: #7f1d1d;
    --danger-900: #450a0a;
    
    --warning-50: #fffbeb;
    --warning-100: #fef3c7;
    --warning-200: #fde68a;
    --warning-300: #fcd34d;
    --warning-400: #fbbf24;
    --warning-500: #f59e0b;
    --warning-600: #d97706;
    --warning-700: #b45309;
    --warning-800: #92400e;
    --warning-900: #78350f;
    
    --secondary: #64748b;
    --light: #f8fafc;
    --dark: #1e293b;
    --border: #e5e7eb;
    --card-shadow: 0 2px 4px 0 rgba(0, 0, 0, 0.1), 0 1px 2px 0 rgba(0, 0, 0, 0.06);
}

* {
    box-sizing: border-box;
    margin: 0;
    padding: 0;
}

body {
    font-family: 'Segoe UI', system-ui, -apple-system, sans-serif;
    background: var(--primary-50);
    color: var(--dark);
    line-height: 1.5;
    font-size: 16px;
}

.wrap {
    max-width: 1400px;
    margin: 0 auto;
    padding: 20px;
}

.card {
    background: #fff;
    border: 1px solid var(--primary-200);
    border-radius: 10px;
    padding: 24px;
    margin-bottom: 24px;
    box-shadow: var(--card-shadow);
}

.title {
    font-size: 22px;
    font-weight: 700;
    margin: 0 0 20px;
    color: var(--primary-800);
    display: flex;
    align-items: center;
    gap: 10px;
}

.title::before {
    content: "📊";
    font-size: 24px;
}

.grid {
    display: grid;
    gap: 20px;
}

.grid-4 {
    grid-template-columns: repeat(4, 1fr);
}

.grid-3 {
    grid-template-columns: repeat(3, 1fr);
}

.grid-2 {
    grid-template-columns: repeat(2, 1fr);
}

.form-group {
    margin-bottom: 16px;
}

.form-group label {
    font-size: 14px;
    color: var(--primary-700);
    font-weight: 600;
    margin-bottom: 8px;
    display: block;
}

.form-control {
    width: 100%;
    padding: 12px 14px;
    border: 1px solid var(--primary-300);
    border-radius: 8px;
    font-size: 15px;
    background: #fff;
    transition: all 0.2s;
}

.form-control:focus {
    outline: none;
    border-color: var(--primary-500);
    box-shadow: 0 0 0 3px var(--primary-100);
}

.date-inputs {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 12px;
}

.actions {
    display: flex;
    gap: 12px;
    margin-top: 20px;
    flex-wrap: wrap;
}

.btn {
    padding: 12px 18px;
    border-radius: 8px;
    border: 1px solid transparent;
    cursor: pointer;
    font-weight: 600;
    font-size: 14px;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    transition: all 0.2s;
    text-decoration: none;
}

.btn-primary {
    background: var(--primary-500);
    color: #fff;
}

.btn-primary:hover {
    background: var(--primary-600);
}

.btn-secondary {
    background: #fff;
    border-color: var(--primary-300);
    color: var(--primary-700);
}

.btn-secondary:hover {
    background: var(--primary-50);
}

.btn-success {
    background: var(--primary-500);
    color: #fff;
}

.btn-success:hover {
    background: var(--primary-600);
}

.btn-warning {
    background: var(--warning-500);
    color: #fff;
}

.btn-warning:hover {
    background: var(--warning-600);
}

.btn-info {
    background: #3b82f6;
    color: #fff;
    border: 1px solid #2563eb;
}

.btn-info:hover {
    background: #2563eb;
}

table {
    width: 100%;
    border-collapse: collapse;
    font-size: 14px;
    background: #fff;
    border-radius: 8px;
    overflow: hidden;
    table-layout: fixed;
}

th, td {
    padding: 14px 16px;
    border-bottom: 1px solid var(--primary-200);
    text-align: left;
    word-wrap: break-word;
}

/* Perbaikan lebar kolom untuk 12 kolom */
th:nth-child(1), td:nth-child(1) { width: 7%; }    /* KODE */
th:nth-child(2), td:nth-child(2) { width: 18%; }   /* NAMA BARANG */
th:nth-child(3), td:nth-child(3) { width: 10%; }   /* SUPPLIER */
th:nth-child(4), td:nth-child(4) { width: 10%; }   /* KATEGORI */
th:nth-child(5), td:nth-child(5) { width: 7%; }    /* SATUAN */
th:nth-child(6), td:nth-child(6) { width: 7%; }    /* STOK MASUK */
th:nth-child(7), td:nth-child(7) { width: 7%; }    /* STOK KELUAR */
th:nth-child(8), td:nth-child(8) { width: 7%; }    /* STOK AKHIR */
th:nth-child(9), td:nth-child(9) { width: 7%; }    /* MINIMAL */
th:nth-child(10), td:nth-child(10) { width: 10%; } /* HARGA */
th:nth-child(11), td:nth-child(11) { width: 8%; }  /* TANGGAL UPDATE */
th:nth-child(12), td:nth-child(12) { width: 8%; }  /* STATUS */

th {
    background: var(--primary-50);
    color: var(--primary-700);
    font-weight: 600;
    font-size: 13px;
    text-transform: uppercase;
    letter-spacing: 0.3px;
}

.right {
    text-align: right;
}

.center {
    text-align: center;
}

.badge {
    padding: 7px 13px;
    border-radius: 14px;
    font-size: 12px;
    font-weight: 700;
    display: inline-block;
    text-transform: uppercase;
    letter-spacing: 0.3px;
}

.badge-danger {
    background: var(--danger-500) !important;
    color: white !important;
    border: 1px solid var(--danger-600);
    box-shadow: 0 1px 3px rgba(220, 38, 38, 0.3);
}

.badge-success {
    background: var(--primary-400);
    color: white;
    border: 1px solid var(--primary-500);
}

.badge-warning {
    background: var(--warning-400);
    color: white;
    border: 1px solid var(--warning-500);
}

.stats-card {
    text-align: center;
    padding: 20px;
    border-radius: 10px;
    background: #fff;
    border: 1px solid var(--primary-200);
    transition: transform 0.2s;
}

.stats-card:hover {
    transform: translateY(-2px);
}

.stats-card.low-stock {
    border-color: var(--danger-300);
    background: var(--danger-50);
}

.stats-icon {
    font-size: 22px;
    margin-bottom: 10px;
    color: var(--primary-600);
}

.stats-card.low-stock .stats-icon {
    color: var(--danger-600);
}

.stats-value {
    font-size: 24px;
    font-weight: 700;
    margin: 8px 0;
    color: var(--primary-700);
}

.stats-card.low-stock .stats-value {
    color: var(--danger-700);
}

.stats-label {
    font-size: 13px;
    color: var(--primary-600);
    font-weight: 600;
}

.stats-card.low-stock .stats-label {
    color: var(--danger-600);
}

.low-stock-row {
    background: linear-gradient(135deg, var(--danger-100) 0%, var(--danger-200) 100%) !important;
    border-left: 5px solid var(--danger-500) !important;
    position: relative;
}

.low-stock-row::before {
    content: "⚠️";
    position: absolute;
    left: 6px;
    top: 50%;
    transform: translateY(-50%);
    font-size: 13px;
}

.low-stock-row:hover {
    background: linear-gradient(135deg, var(--danger-200) 0%, var(--danger-300) 100%) !important;
    border-left-color: var(--danger-600) !important;
}

.low-stock-row td {
    border-color: var(--danger-300);
}

.low-stock-row td:first-child {
    padding-left: 28px;
}

tr:hover {
    background-color: var(--primary-50);
}

.checkbox-container {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-top: 16px;
    padding: 12px;
    background: var(--primary-50);
    border-radius: 8px;
    border: 1px solid var(--primary-200);
}

.checkbox-container input[type="checkbox"] {
    width: 18px;
    height: 18px;
    accent-color: var(--primary-500);
}

.checkbox-container label {
    margin: 0;
    color: var(--primary-700);
    font-weight: 600;
    font-size: 14px;
}

.filter-summary {
    background: var(--primary-100);
    border-radius: 8px;
    padding: 12px 16px;
    margin-bottom: 20px;
    font-size: 14px;
    color: var(--primary-700);
    border: 1px solid var(--primary-200);
}

.empty-state {
    text-align: center;
    padding: 50px 20px;
    color: var(--primary-600);
}

.empty-state-icon {
    font-size: 45px;
    margin-bottom: 16px;
    opacity: 0.5;
}

.empty-state-title {
    font-size: 18px;
    font-weight: 600;
    margin-bottom: 8px;
}

.empty-state-desc {
    font-size: 14px;
    margin-bottom: 20px;
    opacity: 0.7;
}

.date-badge {
    background: var(--primary-100);
    color: var(--primary-700);
    padding: 5px 12px;
    border-radius: 12px;
    font-size: 12px;
    font-weight: 600;
    border: 1px solid var(--primary-300);
}

.quick-date-buttons {
    display: flex;
    gap: 10px;
    margin-top: 12px;
}

.quick-date-buttons .btn {
    padding: 10px 12px;
    font-size: 13px;
    flex: 1;
}

.stock-low {
    color: var(--danger-700) !important;
    font-weight: 700;
    background: var(--danger-200);
    padding: 5px 9px;
    border-radius: 6px;
    border: 1px solid var(--danger-300);
    font-size: 14px;
}

.stock-warning {
    color: var(--warning-700);
    font-weight: 700;
    background: var(--warning-100);
    padding: 5px 9px;
    border-radius: 6px;
    border: 1px solid var(--warning-200);
    font-size: 14px;
}

.header-actions {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 20px;
}

.back-btn {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 10px 16px;
    background: var(--primary-100);
    color: var(--primary-700);
    text-decoration: none;
    border-radius: 8px;
    border: 1px solid var(--primary-300);
    font-weight: 600;
    font-size: 14px;
    transition: all 0.2s;
}

.back-btn:hover {
    background: var(--primary-200);
    transform: translateY(-1px);
}

/* CSS untuk Riwayat Stok */
.riwayat-section {
    margin-top: 30px;
    border-top: 2px solid var(--primary-200);
    padding-top: 20px;
}

.riwayat-title {
    font-size: 18px;
    font-weight: 600;
    color: var(--primary-700);
    margin-bottom: 15px;
    display: flex;
    align-items: center;
    gap: 8px;
}

.riwayat-table {
    font-size: 13px;
    margin-top: 10px;
    width: 100%;
    border-collapse: collapse;
}

.riwayat-table th {
    background: var(--primary-100);
    padding: 8px 12px;
    font-size: 12px;
    border: 1px solid var(--primary-200);
}

.riwayat-table td {
    padding: 8px 12px;
    border-bottom: 1px solid var(--primary-100);
    border: 1px solid var(--primary-200);
}

.badge-masuk {
    background: var(--primary-500);
    color: white;
    padding: 4px 8px;
    border-radius: 6px;
    font-size: 11px;
    font-weight: 600;
}

.badge-keluar {
    background: var(--danger-500);
    color: white;
    padding: 4px 8px;
    border-radius: 6px;
    font-size: 11px;
    font-weight: 600;
}

.toggle-riwayat {
    background: none;
    border: none;
    color: var(--primary-600);
    cursor: pointer;
    font-size: 12px;
    display: flex;
    align-items: center;
    gap: 4px;
    margin-top: 8px;
    padding: 8px 12px;
    border-radius: 6px;
    transition: all 0.2s;
}

.toggle-riwayat:hover {
    background: var(--primary-100);
    color: var(--primary-800);
}

.riwayat-container {
    display: none;
    margin-top: 10px;
    overflow-x: auto;
}

.riwayat-container.show {
    display: block;
}

.stock-movement {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 15px;
    margin-bottom: 20px;
}

.stock-movement-card {
    background: #fff;
    border: 1px solid var(--primary-200);
    border-radius: 8px;
    padding: 15px;
    text-align: center;
    transition: transform 0.2s;
}

.stock-movement-card:hover {
    transform: translateY(-2px);
}

.stock-movement-card.masuk {
    border-color: var(--primary-300);
    background: var(--primary-50);
}

.stock-movement-card.keluar {
    border-color: var(--danger-300);
    background: var(--danger-50);
}

.stock-movement-card.net {
    border-color: var(--warning-300);
    background: var(--warning-50);
}

.stock-movement-value {
    font-size: 20px;
    font-weight: 700;
    margin: 8px 0;
}

.stock-movement-card.masuk .stock-movement-value {
    color: var(--primary-700);
}

.stock-movement-card.keluar .stock-movement-value {
    color: var(--danger-700);
}

.stock-movement-card.net .stock-movement-value {
    color: var(--warning-700);
}

.stock-movement-label {
    font-size: 12px;
    color: var(--primary-600);
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.stock-movement-icon {
    font-size: 18px;
    margin-bottom: 5px;
}

.riwayat-summary {
    background: var(--primary-50);
    border-radius: 8px;
    padding: 15px;
    margin-bottom: 20px;
    border: 1px solid var(--primary-200);
}

.riwayat-summary h4 {
    margin: 0 0 10px 0;
    color: var(--primary-700);
    font-size: 16px;
}

.riwayat-stats {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 10px;
    font-size: 13px;
}

.riwayat-stat-item {
    display: flex;
    justify-content: space-between;
    padding: 5px 0;
    border-bottom: 1px solid var(--primary-200);
}

.riwayat-stat-value {
    font-weight: 600;
    color: var(--primary-700);
}

.stock-danger {
    color: var(--danger-700) !important;
    font-weight: 700;
    background: var(--danger-200);
    padding: 5px 9px;
    border-radius: 6px;
    border: 1px solid var(--danger-300);
    font-size: 14px;
}

.negative-stock-row {
    background: linear-gradient(135deg, var(--danger-200) 0%, var(--danger-300) 100%) !important;
    border-left: 5px solid var(--danger-600) !important;
    position: relative;
}

.negative-stock-row::before {
    content: "🚨";
    position: absolute;
    left: 6px;
    top: 50%;
    transform: translateY(-50%);
    font-size: 13px;
}

/* Tambahkan di CSS section */
.grid-6 {
    grid-template-columns: repeat(6, 1fr);
}

/* Style khusus untuk stats card berdasarkan jenis */
.stats-card.masuk {
    border-color: var(--primary-300);
    background: var(--primary-50);
}

.stats-card.keluar {
    border-color: var(--danger-300);
    background: var(--danger-50);
}

.stats-card.net {
    border-color: var(--warning-300);
    background: var(--warning-50);
}

.stats-card.masuk .stats-value {
    color: var(--primary-700);
}

.stats-card.keluar .stats-value {
    color: var(--danger-700);
}

.stats-card.net .stats-value {
    color: var(--warning-700);
}

.stats-card.masuk .stats-icon {
    color: var(--primary-600);
}

.stats-card.keluar .stats-icon {
    color: var(--danger-600);
}

.stats-card.net .stats-icon {
    color: var(--warning-600);
}

@media (max-width: 1024px) {
    .grid-4 {
        grid-template-columns: repeat(2, 1fr);
    }
    
    .grid-3 {
        grid-template-columns: repeat(2, 1fr);
    }
    
    .stock-movement {
        grid-template-columns: repeat(2, 1fr);
    }
    
    table {
        table-layout: auto;
    }
    
    th:nth-child(n), td:nth-child(n) {
        width: auto;
    }
}

@media (max-width: 768px) {
    .grid-4, .grid-3, .grid-2 {
        grid-template-columns: 1fr;
    }
    
    .stock-movement {
        grid-template-columns: 1fr;
    }
    
    .wrap {
        padding: 16px;
    }
    
    .card {
        padding: 20px;
    }
    
    .actions {
        flex-direction: column;
    }
    
    .btn {
        justify-content: center;
    }
    
    th, td {
        padding: 12px 14px;
    }
    
    .date-inputs {
        grid-template-columns: 1fr;
    }
    
    .header-actions {
        flex-direction: column;
        gap: 15px;
        align-items: flex-start;
    }
    
    th:nth-child(3), td:nth-child(3),
    th:nth-child(4), td:nth-child(4),
    th:nth-child(5), td:nth-child(5) {
        display: none;
    }
    
    .riwayat-stats {
        grid-template-columns: 1fr;
    }
}

@media print {
    .card:first-child, .stats-container, .actions, .back-btn, .toggle-riwayat {
        display: none;
    }
    
    .card {
        box-shadow: none;
        border: 1px solid #000;
    }
    
    .low-stock-row {
        background: #fee2e2 !important;
        border-left: 3px solid #dc2626 !important;
    }
    
    .riwayat-container {
        display: block !important;
    }
}

@media (max-width: 1200px) {
    .grid-6 {
        grid-template-columns: repeat(3, 1fr);
    }
}

@media (max-width: 768px) {
    .grid-6 {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media (max-width: 480px) {
    .grid-6 {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 768px) {
    /* Sembunyikan kolom yang kurang penting di mobile */
    th:nth-child(3), td:nth-child(3), /* SUPPLIER */
    th:nth-child(4), td:nth-child(4), /* KATEGORI */
    th:nth-child(5), td:nth-child(5), /* SATUAN */
    th:nth-child(9), td:nth-child(9) { /* MINIMAL */
        display: none;
    }
    
    /* Adjust width untuk kolom yang tersisa */
    th:nth-child(2), td:nth-child(2) { width: 25%; } /* NAMA BARANG lebih lebar */
}

</style>
</head>
<body>
<div class="wrap">
    <div class="header-actions">
        <a href="javascript:history.back()" class="back-btn">
            <span>←</span> Kembali
        </a>
        <div class="title">Laporan Stok Barang</div>
    </div>
    
    <div class="card">
        <form method="GET" class="grid grid-4">
            <?php if ($user_role===2): ?>
            <div class="form-group">
                <label>Toko</label>
                <select name="toko" class="form-control">
                    <option value="0" <?= $toko_filter===0?'selected':'' ?>>Semua Toko</option>
                    <?php foreach($toko_list as $t): ?>
                        <option value="<?= (int)$t['id_toko'] ?>" <?= $toko_filter===(int)$t['id_toko']?'selected':'' ?>><?= e($t['nama_toko']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php else: ?>
            <div class="form-group">
                <label>Toko</label>
                <input type="text" class="form-control" value="<?= e($toko_list[0]['nama_toko'] ?? '-') ?>" readonly>
                <input type="hidden" name="toko" value="<?= $toko_id_sess ?>">
            </div>
            <?php endif; ?>

            <div class="form-group">
                <label>Supplier</label>
                <select name="supplier" class="form-control">
                    <option value="">Semua Supplier</option>
                    <?php foreach($supplier_list as $s): ?>
                        <option value="<?= (int)$s['id_supplier'] ?>" <?= $supp_filter===(int)$s['id_supplier']?'selected':'' ?>><?= e($s['nama_supplier']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div class="form-group">
                <label>Kategori</label>
                <select name="kategori" class="form-control">
                    <option value="">Semua Kategori</option>
                    <?php foreach($kategori_list as $k): ?>
                        <option value="<?= (int)$k['id_kategori'] ?>" <?= $kat_filter===(int)$k['id_kategori']?'selected':'' ?>><?= e($k['nama_kategori']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div class="form-group">
                <label>Pencarian</label>
                <input type="text" name="q" class="form-control" value="<?= e($keyword) ?>" placeholder="Nama, Kode, Barcode">
            </div>
            
            <div class="form-group">
                <label>Tanggal Input</label>
                <div class="date-inputs">
                    <input type="date" name="start_date" class="form-control" value="<?= e($start_date) ?>">
                    <input type="date" name="end_date" class="form-control" value="<?= e($end_date) ?>">
                </div>
                <div class="quick-date-buttons">
                    <button type="button" class="btn btn-secondary" onclick="setQuickDate('today')">Hari Ini</button>
                    <button type="button" class="btn btn-secondary" onclick="setQuickDate('week')">Minggu</button>
                    <button type="button" class="btn btn-secondary" onclick="setQuickDate('month')">Bulan</button>
                </div>
            </div>
            
            <div style="grid-column:1/-1;">
                <div class="checkbox-container">
                    <input type="checkbox" id="low-stock" name="low" value="1" <?= $low_only?'checked':'' ?>>
                    <label for="low-stock">Tampilkan hanya stok rendah</label>
                </div>
                <div class="actions">
                    <button class="btn btn-primary">
                        <span>🔍</span> Terapkan Filter
                    </button>
                    <a class="btn btn-secondary" href="stok.php">
                        <span>🔄</span> Reset
                    </a>
                    <a class="btn btn-success" href="?<?= e(http_build_query(array_merge($_GET,['export'=>'csv']))) ?>">
                        <span>📥</span> Export CSV
                    </a>
                    <button type="button" class="btn btn-warning" onclick="window.print()">
                        <span>🖨️</span> Cetak
                    </button>
                </div>
            </div>
        </form>
        
        <?php if (!empty($_GET)): ?>
        <div class="filter-summary">
            Filter aktif: 
            <?php
            $filters = [];
            if ($toko_filter > 0) {
                $toko_name = "Semua Toko";
                foreach($toko_list as $t) {
                    if ((int)$t['id_toko'] === $toko_filter) {
                        $toko_name = $t['nama_toko'];
                        break;
                    }
                }
                $filters[] = "Toko: " . e($toko_name);
            }
            if ($supp_filter > 0) {
                $supp_name = "";
                foreach($supplier_list as $s) {
                    if ((int)$s['id_supplier'] === $supp_filter) {
                        $supp_name = $s['nama_supplier'];
                        break;
                    }
                }
                $filters[] = "Supplier: " . e($supp_name);
            }
            if ($kat_filter > 0) {
                $kat_name = "";
                foreach($kategori_list as $k) {
                    if ((int)$k['id_kategori'] === $kat_filter) {
                        $kat_name = $k['nama_kategori'];
                        break;
                    }
                }
                $filters[] = "Kategori: " . e($kat_name);
            }
            if ($keyword !== '') {
                $filters[] = "Kata kunci: " . e($keyword);
            }
            if ($start_date && $end_date) {
                $filters[] = "Tanggal: " . date('d/m/Y', strtotime($start_date)) . " - " . date('d/m/Y', strtotime($end_date));
            }
            if ($low_only) {
                $filters[] = "Stok rendah";
            }
            echo implode(" • ", $filters);
            ?>
        </div>
        <?php endif; ?>
    </div>

    <div class="card">
        <div style="overflow:auto;">
            <table>
                <thead>
                    <tr>
                        <th>KODE</th>
                        <th>NAMA BARANG</th>
                        <th>SUPPLIER</th>
                        <th>KATEGORI</th>
                        <th>SATUAN</th>
                        <th class="right">STOK MASUK</th>
                        <th class="right">STOK KELUAR</th>
                        <th class="right">STOK AKHIR</th>
                        <th class="right">MINIMAL</th>
                        <th class="right">HARGA</th>
                        <th class="center">TANGGAL UPDATE</th>
                        <th class="center">STATUS</th>
                    </tr>
                </thead>
                <tbody>
                <?php if(empty($rows)): ?>
                    <tr>
                        <td colspan="12" class="empty-state"> <!-- Diubah dari 10 ke 12 kolom -->
                            <div class="empty-state-icon">📭</div>
                            <div class="empty-state-title">Tidak ada data stok</div>
                            <div class="empty-state-desc">Tidak ada data yang sesuai dengan filter</div>
                            <div style="margin-top: 20px;">
                                <a href="stok.php" class="btn btn-primary">Reset Filter</a>
                            </div>
                        </td>
                    </tr>
                <?php else: 
                    foreach($rows as $r):
                    $stok_akhir = (int)$r['stok_akhir']; 
                    $stok_masuk = (int)$r['stok_masuk'];
                    $stok_keluar = (int)$r['stok_keluar'];
                    $min = (int)($r['minimal_stok']??0); 
                    $low = ($stok_akhir <= $min);
                    $warning = ($stok_akhir <= $min * 1.5 && $stok_akhir > $min);
                    $class = $low ? 'low-stock-row' : '';
                    $last_update = date('d/m/Y H:i', strtotime($r['last_update']));
                    $is_today = date('Y-m-d', strtotime($r['last_update'])) === $today;
                    $id_barang = $r['id_barang'];
                    $has_riwayat = isset($riwayat_stok[$id_barang]);
                ?>
                    <tr class="<?= $class ?>">
                        <td><strong><?= e($r['kode_barang']) ?></strong></td>
                        <td><?= e($r['nama_barang']) ?></td>
                        <td><?= e($r['nama_supplier']) ?></td>
                        <td><?= e($r['nama_kategori']) ?></td>
                        <td><?= e($r['nama_satuan']) ?></td>
                        
                        <!-- STOK MASUK -->
                        <td class="right">
                            <span style="color: var(--primary-600); font-weight: 600;">
                                +<?= $stok_masuk ?>
                            </span>
                        </td>
                        
                        <!-- STOK KELUAR -->
                        <td class="right">
                            <span style="color: var(--danger-600); font-weight: 600;">
                                -<?= $stok_keluar ?>
                            </span>
                        </td>
                        
                        <!-- STOK AKHIR -->
                        <td class="right">
                            <?php if ($stok_akhir < 0): ?>
                                <span class="stock-danger"><?= $stok_akhir ?></span>
                            <?php elseif ($low): ?>
                                <span class="stock-low"><?= $stok_akhir ?></span>
                            <?php elseif ($warning): ?>
                                <span class="stock-warning"><?= $stok_akhir ?></span>
                            <?php else: ?>
                                <strong><?= $stok_akhir ?></strong>
                            <?php endif; ?>
                        </td>
                        
                        <td class="right"><?= $min ?></td>
                        <td class="right"><strong><?= rp($r['harga_jual']) ?></strong></td>
                        
                        <!-- TANGGAL UPDATE -->
                        <td class="center">
                            <span class="date-badge" title="Terakhir update: <?= $last_update ?>">
                                <?= date('d/m/Y', strtotime($r['last_update'])) ?>
                            </span>
                        </td>
                        
                        <td class="center">
                            <?php if ($stok_akhir < 0): ?>
                                <span class="badge badge-danger">STOK NEGATIF</span>
                            <?php elseif ($low): ?>
                                <span class="badge badge-danger">STOK RENDAH</span>
                            <?php elseif ($warning): ?>
                                <span class="badge badge-warning">HATI-HATI</span>
                            <?php else: ?>
                                <span class="badge badge-success">AMAN</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    
                    <?php if ($has_riwayat): ?>
                    <!-- Riwayat detail (toggle) tetap sama -->
                    <?php endif; ?>
                    
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const resetBtn = document.querySelector('a[href="stok.php"]');
    if (resetBtn) {
        resetBtn.addEventListener('click', function(e) {
            if (!confirm('Reset semua filter?')) {
                e.preventDefault();
            }
        });
    }
    
    const startDateInput = document.querySelector('input[name="start_date"]');
    const endDateInput = document.querySelector('input[name="end_date"]');
    
    if (startDateInput && !startDateInput.value) {
        const thirtyDaysAgo = new Date();
        thirtyDaysAgo.setDate(thirtyDaysAgo.getDate() - 30);
        startDateInput.value = thirtyDaysAgo.toISOString().split('T')[0];
    }
    
    if (endDateInput && !endDateInput.value) {
        endDateInput.value = new Date().toISOString().split('T')[0];
    }
});

function setQuickDate(range) {
    const today = new Date();
    const startDateInput = document.querySelector('input[name="start_date"]');
    const endDateInput = document.querySelector('input[name="end_date"]');
    
    let startDate = new Date();
    
    switch(range) {
        case 'today':
            startDate = today;
            break;
        case 'week':
            startDate.setDate(today.getDate() - 7);
            break;
        case 'month':
            startDate.setMonth(today.getMonth() - 1);
            break;
    }
    
    startDateInput.value = startDate.toISOString().split('T')[0];
    endDateInput.value = today.toISOString().split('T')[0];
}

function toggleRiwayat(id_barang) {
    const container = document.getElementById('riwayat-' + id_barang);
    const button = container.previousElementSibling;
    
    if (container.classList.contains('show')) {
        container.classList.remove('show');
        button.innerHTML = '<span>📋</span> Lihat Riwayat Stok (' + container.querySelector('tbody').children.length + ' transaksi)';
    } else {
        container.classList.add('show');
        button.innerHTML = '<span>📋</span> Sembunyikan Riwayat';
    }
}

// Auto-expand riwayat untuk barang dengan stok rendah
document.addEventListener('DOMContentLoaded', function() {
    const lowStockRows = document.querySelectorAll('.low-stock-row');
    lowStockRows.forEach(row => {
        const toggleBtn = row.nextElementSibling?.querySelector('.toggle-riwayat');
        if (toggleBtn) {
            const containerId = toggleBtn.getAttribute('onclick').match(/\d+/)[0];
            toggleRiwayat(containerId);
        }
    });
});
</script>
</body>
</html>
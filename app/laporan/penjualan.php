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
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Laporan Penjualan</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<style>
    :root {
        /* Palet warna Emerald Green */
        --primary-50:    #ecfdf5;
        --primary-100:   #d1fae5;
        --primary-200:   #a7f3d0;
        --primary-300:   #6ee7b7;
        --primary-400:   #34d399;
        --primary-500:   #10b981;
        --primary-600:   #059669;
        --primary-700:   #047857;
        --primary-800:   #065f46;
        --primary-900:   #064e3b;

        /* Extended Colors */
        --primary-950:   #022c22;
        --primary-25:    #f0fdf9;
        
        /* Gradients */
        --gradient-primary: linear-gradient(135deg, var(--primary-500) 0%, var(--primary-700) 100%);
        --gradient-primary-light: linear-gradient(135deg, var(--primary-400) 0%, var(--primary-600) 100%);
        --gradient-primary-dark: linear-gradient(135deg, var(--primary-600) 0%, var(--primary-800) 100%);
        --gradient-emerald: linear-gradient(135deg, var(--primary-300) 0%, var(--primary-500) 100%);
        
        /* Semantic Colors */
        --success:       var(--primary-500);
        --success-light: var(--primary-400);
        --success-dark:  var(--primary-600);
        
        --info:          #0ea5e9;
        --info-light:    #38bdf8;
        --info-dark:     #0284c7;
        
        --warning:       #f59e0b;
        --warning-light: #fbbf24;
        --warning-dark:  #d97706;
        
        --danger:        #ef4444;
        --danger-light:  #f87171;
        --danger-dark:   #dc2626;
        
        /* Neutral Colors */
        --white:         #ffffff;
        --black:         #000000;
        --transparent:   transparent;
        
        /* Gray Scale */
        --gray-50:       #f8fafc;
        --gray-100:      #f1f5f9;
        --gray-200:      #e2e8f0;
        --gray-300:      #cbd5e1;
        --gray-400:      #94a3b8;
        --gray-500:      #64748b;
        --gray-600:      #475569;
        --gray-700:      #334155;
        --gray-800:      #1e293b;
        --gray-900:      #0f172a;
        
        /* Background Colors */
        --bg-primary:    var(--primary-50);
        --bg-secondary:  var(--white);
        --bg-tertiary:   var(--gray-50);
        --bg-dark:       var(--primary-900);
        
        /* Text Colors */
        --text-primary:   var(--gray-900);
        --text-secondary: var(--gray-600);
        --text-tertiary:  var(--gray-400);
        --text-inverse:   var(--white);
        --text-success:   var(--primary-700);
        --text-danger:    var(--danger);
        --text-warning:   var(--warning-dark);
        
        /* Border Colors */
        --border-primary:   var(--primary-200);
        --border-secondary: var(--gray-200);
        --border-dark:      var(--primary-300);
        
        /* Shadow Colors */
        --shadow-light:   0 1px 3px 0 rgba(6, 95, 70, 0.1), 0 1px 2px 0 rgba(6, 95, 70, 0.06);
        --shadow-medium:  0 4px 6px -1px rgba(6, 95, 70, 0.1), 0 2px 4px -1px rgba(6, 95, 70, 0.06);
        --shadow-large:   0 10px 15px -3px rgba(6, 95, 70, 0.1), 0 4px 6px -2px rgba(6, 95, 70, 0.05);
        --shadow-xl:      0 20px 25px -5px rgba(6, 95, 70, 0.1), 0 10px 10px -5px rgba(6, 95, 70, 0.04);
        
        /* Component Specific */
        --button-primary-bg:    var(--primary-500);
        --button-primary-hover: var(--primary-600);
        --button-primary-text:  var(--white);
        
        --button-secondary-bg:    var(--primary-50);
        --button-secondary-hover: var(--primary-100);
        --button-secondary-text:  var(--primary-700);
        
        --card-bg:        var(--white);
        --card-border:    var(--primary-100);
        --card-shadow:    var(--shadow-light);
        
        --input-bg:       var(--white);
        --input-border:   var(--primary-200);
        --input-focus:    var(--primary-500);
        
        --table-header-bg:    var(--primary-50);
        --table-border:       var(--primary-100);
        --table-row-hover:    var(--primary-25);
        
        /* Status Colors */
        --status-success-bg:    var(--primary-50);
        --status-success-text:  var(--primary-700);
        --status-success-border:var(--primary-200);
        
        --status-warning-bg:    #fffbeb;
        --status-warning-text:  #92400e;
        --status-warning-border:#fcd34d;
        
        --status-danger-bg:     #fef2f2;
        --status-danger-text:   #991b1b;
        --status-danger-border: #fecaca;
        
        --status-info-bg:       #eff6ff;
        --status-info-text:     #1e40af;
        --status-info-border:   #93c5fd;
    }
    
    * {
        box-sizing: border-box;
        margin: 0;
        padding: 0;
    }
    
    body {
        font-family: 'Inter', 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        background: linear-gradient(135deg, var(--primary-50) 0%, var(--gray-50) 100%);
        color: var(--text-primary);
        line-height: 1.6;
        min-height: 100vh;
    }
    
    .container {
        max-width: 1600px;
        margin: 0 auto;
        padding: 24px;
    }
    
    .header-section {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 24px;
        padding: 24px;
        background: var(--white);
        border-radius: 16px;
        box-shadow: var(--shadow-medium);
        border: 1px solid var(--border-primary);
    }
    
    .header-title {
        display: flex;
        align-items: center;
        gap: 16px;
    }
    
    .header-icon {
        width: 60px;
        height: 60px;
        background: var(--gradient-primary);
        border-radius: 14px;
        display: flex;
        align-items: center;
        justify-content: center;
        color: var(--white);
        font-size: 24px;
        box-shadow: var(--shadow-medium);
    }
    
    .title-text h1 {
        font-size: 28px;
        font-weight: 700;
        color: var(--primary-800);
        margin-bottom: 4px;
    }
    
    .title-text p {
        color: var(--gray-600);
        font-size: 14px;
    }
    
    .back-btn {
        display: inline-flex;
        align-items: center;
        gap: 10px;
        padding: 14px 24px;
        background: var(--white);
        color: var(--primary-600);
        text-decoration: none;
        border-radius: 12px;
        border: 2px solid var(--primary-500);
        font-weight: 600;
        font-size: 14px;
        transition: all 0.3s ease;
        box-shadow: var(--shadow-light);
    }
    
    .back-btn:hover {
        background: var(--primary-500);
        color: var(--white);
        transform: translateY(-2px);
        box-shadow: var(--shadow-medium);
    }
    
    .card {
        background: var(--card-bg);
        border-radius: 16px;
        box-shadow: var(--card-shadow);
        padding: 28px;
        margin-bottom: 28px;
        transition: all 0.3s ease;
        border: 1px solid var(--card-border);
    }
    
    .card:hover {
        box-shadow: var(--shadow-medium);
        transform: translateY(-2px);
    }
    
    .card-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 24px;
        padding-bottom: 20px;
        border-bottom: 2px solid var(--border-primary);
    }
    
    .card-title {
        font-size: 22px;
        font-weight: 700;
        color: var(--primary-800);
        display: flex;
        align-items: center;
        gap: 12px;
    }
    
    .card-title i {
        color: var(--primary-500);
        background: var(--primary-50);
        padding: 10px;
        border-radius: 10px;
    }
    
    .filter-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
        gap: 20px;
        margin-bottom: 20px;
    }
    
    .form-group {
        margin-bottom: 20px;
    }
    
    .form-label {
        display: block;
        font-size: 14px;
        font-weight: 600;
        color: var(--primary-700);
        margin-bottom: 10px;
        padding-left: 4px;
    }
    
    .form-control {
        width: 100%;
        padding: 14px 18px;
        border: 2px solid var(--input-border);
        border-radius: 12px;
        font-size: 15px;
        transition: all 0.3s ease;
        background: var(--input-bg);
        color: var(--text-primary);
    }
    
    .form-control:focus {
        outline: none;
        border-color: var(--input-focus);
        box-shadow: 0 0 0 4px var(--primary-100);
        transform: translateY(-1px);
    }
    
    .btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 10px;
        padding: 14px 24px;
        border-radius: 12px;
        border: none;
        font-weight: 600;
        font-size: 15px;
        cursor: pointer;
        transition: all 0.3s ease;
        text-decoration: none;
    }
    
    .btn-primary {
        background: var(--gradient-primary);
        color: var(--button-primary-text);
        box-shadow: var(--shadow-medium);
    }
    
    .btn-primary:hover {
        transform: translateY(-2px);
        box-shadow: var(--shadow-large);
    }
    
    .btn-secondary {
        background: var(--button-secondary-bg);
        color: var(--button-secondary-text);
        border: 2px solid var(--primary-300);
        box-shadow: var(--shadow-light);
    }
    
    .btn-secondary:hover {
        background: var(--button-secondary-hover);
        border-color: var(--primary-400);
        transform: translateY(-2px);
        box-shadow: var(--shadow-medium);
    }
    
    .btn-success {
        background: var(--gradient-primary);
        color: var(--white);
        box-shadow: var(--shadow-medium);
    }
    
    .btn-success:hover {
        transform: translateY(-2px);
        box-shadow: var(--shadow-large);
    }
    
    .btn-group {
        display: flex;
        gap: 16px;
        flex-wrap: wrap;
        margin-top: 20px;
    }
    
    .summary-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
        gap: 20px;
        margin-bottom: 24px;
    }
    
    .summary-card {
        background: var(--white);
        border-radius: 14px;
        padding: 24px;
        text-align: center;
        box-shadow: var(--shadow-light);
        transition: all 0.3s ease;
        border-left: 5px solid var(--primary-500);
        position: relative;
        overflow: hidden;
    }
    
    .summary-card::before {
        content: '';
        position: absolute;
        top: 0;
        left: 0;
        right: 0;
        height: 4px;
        background: var(--gradient-primary);
    }
    
    .summary-card:hover {
        transform: translateY(-5px);
        box-shadow: var(--shadow-medium);
    }
    
    .summary-card.primary::before { background: var(--gradient-primary); }
    .summary-card.success::before { background: var(--gradient-primary); }
    .summary-card.warning::before { background: linear-gradient(135deg, var(--warning) 0%, var(--warning-dark) 100%); }
    .summary-card.danger::before { background: linear-gradient(135deg, var(--danger) 0%, var(--danger-dark) 100%); }
    .summary-card.info::before { background: linear-gradient(135deg, var(--info) 0%, var(--info-dark) 100%); }
    
    .summary-card .icon {
        width: 60px;
        height: 60px;
        margin: 0 auto 16px;
        border-radius: 14px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 24px;
        color: var(--white);
    }
    
    .summary-card.primary .icon { background: var(--gradient-primary); }
    .summary-card.success .icon { background: var(--gradient-primary); }
    .summary-card.warning .icon { background: linear-gradient(135deg, var(--warning) 0%, var(--warning-dark) 100%); }
    .summary-card.danger .icon { background: linear-gradient(135deg, var(--danger) 0%, var(--danger-dark) 100%); }
    .summary-card.info .icon { background: linear-gradient(135deg, var(--info) 0%, var(--info-dark) 100%); }
    
    .summary-card .title {
        font-size: 14px;
        color: var(--gray-600);
        margin-bottom: 8px;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }
    
    .summary-card .value {
        font-size: 28px;
        font-weight: 800;
        color: var(--primary-800);
        line-height: 1.2;
    }
    
    .breakdown-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
        gap: 16px;
        margin-top: 20px;
    }
    
    .breakdown-item {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding: 18px 20px;
        background: var(--primary-50);
        border-radius: 12px;
        border-left: 4px solid var(--primary-500);
        transition: all 0.3s ease;
    }
    
    .breakdown-item:hover {
        transform: translateX(5px);
        background: var(--white);
        box-shadow: var(--shadow-light);
    }
    
    .breakdown-label {
        font-weight: 600;
        color: var(--primary-700);
        font-size: 14px;
    }
    
    .breakdown-value {
        font-weight: 700;
        color: var(--primary-600);
        font-size: 15px;
    }
    
    .table-container {
        overflow-x: auto;
        border-radius: 14px;
        box-shadow: var(--shadow-light);
        background: var(--white);
        border: 1px solid var(--table-border);
    }
    
    .data-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 14px;
    }
    
    .data-table th {
        background: var(--gradient-primary);
        color: var(--white);
        padding: 18px 16px;
        text-align: left;
        font-weight: 600;
        position: sticky;
        top: 0;
        font-size: 13px;
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }
    
    .data-table td {
        padding: 16px;
        border-bottom: 1px solid var(--table-border);
        background: var(--white);
    }
    
    .data-table tr:last-child td {
        border-bottom: none;
    }
    
    .data-table tr:hover td {
        background: var(--table-row-hover);
    }
    
    .text-right {
        text-align: right;
    }
    
    .text-center {
        text-align: center;
    }
    
    .badge {
        display: inline-block;
        padding: 6px 12px;
        border-radius: 20px;
        font-size: 12px;
        font-weight: 600;
        letter-spacing: 0.3px;
    }
    
    .badge-success {
        background: var(--status-success-bg);
        color: var(--status-success-text);
        border: 1px solid var(--status-success-border);
    }
    
    .badge-warning {
        background: var(--status-warning-bg);
        color: var(--status-warning-text);
        border: 1px solid var(--status-warning-border);
    }
    
    .badge-danger {
        background: var(--status-danger-bg);
        color: var(--status-danger-text);
        border: 1px solid var(--status-danger-border);
    }
    
    .pagination {
        display: flex;
        justify-content: center;
        gap: 8px;
        margin-top: 28px;
        flex-wrap: wrap;
    }
    
    .page-item {
        display: inline-block;
    }
    
    .page-link {
        display: flex;
        align-items: center;
        justify-content: center;
        width: 44px;
        height: 44px;
        border-radius: 10px;
        background: var(--white);
        color: var(--text-primary);
        text-decoration: none;
        font-weight: 600;
        border: 2px solid var(--border-primary);
        transition: all 0.3s ease;
    }
    
    .page-link:hover {
        background: var(--primary-500);
        color: var(--white);
        border-color: var(--primary-500);
        transform: translateY(-1px);
    }
    
    .page-link.active {
        background: var(--gradient-primary);
        color: var(--white);
        border-color: var(--primary-500);
    }
    
    .info-text {
        font-size: 14px;
        color: var(--gray-600);
        margin-top: 12px;
        padding: 12px 16px;
        background: var(--primary-50);
        border-radius: 10px;
        border-left: 4px solid var(--primary-500);
    }
    
    .empty-state {
        text-align: center;
        padding: 60px 20px;
        color: var(--gray-500);
    }
    
    .empty-state i {
        font-size: 64px;
        margin-bottom: 20px;
        color: var(--primary-200);
        opacity: 0.5;
    }
    
    .empty-state p {
        font-size: 16px;
        margin-bottom: 20px;
    }
    
    .loading {
        display: inline-block;
        width: 20px;
        height: 20px;
        border: 3px solid rgba(255, 255, 255, 0.3);
        border-radius: 50%;
        border-top-color: #fff;
        animation: spin 1s ease-in-out infinite;
    }
    
    @keyframes spin {
        to { transform: rotate(360deg); }
    }
    
    /* Responsive styles */
    @media (max-width: 1200px) {
        .container {
            padding: 20px;
        }
        
        .card {
            padding: 24px;
        }
        
        .filter-grid {
            grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
        }
    }
    
    @media (max-width: 768px) {
        .header-section {
            flex-direction: column;
            align-items: flex-start;
            gap: 20px;
        }
        
        .header-title {
            flex-direction: column;
            text-align: center;
            width: 100%;
        }
        
        .filter-grid {
            grid-template-columns: 1fr;
        }
        
        .summary-grid {
            grid-template-columns: repeat(2, 1fr);
        }
        
        .btn-group {
            flex-direction: column;
        }
        
        .btn {
            width: 100%;
            justify-content: center;
        }
        
        .card-header {
            flex-direction: column;
            align-items: flex-start;
            gap: 16px;
        }
    }
    
    @media (max-width: 576px) {
        .container {
            padding: 16px;
        }
        
        .card {
            padding: 20px;
        }
        
        .summary-grid {
            grid-template-columns: 1fr;
        }
        
        .data-table {
            font-size: 12px;
        }
        
        .data-table th,
        .data-table td {
            padding: 12px 8px;
        }
        
        .header-icon {
            width: 50px;
            height: 50px;
            font-size: 20px;
        }
        
        .title-text h1 {
            font-size: 24px;
        }
    }
</style>
</head>
<body>
<div class="container">
    <!-- Header Section -->
    <div class="header-section">
        <div class="header-title">
            <div class="header-icon">
                <i class="fas fa-chart-line"></i>
            </div>
            <div class="title-text">
                <h1>Laporan Penjualan</h1>
                <p>Analisis dan monitoring performa penjualan toko</p>
            </div>
        </div>
        <a href="javascript:history.back()" class="back-btn">
            <i class="fas fa-arrow-left"></i>
            Kembali
        </a>
    </div>

    <!-- Filter Card -->
    <div class="card">
        <div class="card-header">
            <h2 class="card-title"><i class="fas fa-filter"></i> Filter Laporan</h2>
        </div>
        
        <form method="GET" id="filterForm">
            <div class="filter-grid">
                <div class="form-group">
                    <label class="form-label">Dari Tanggal</label>
                    <input type="date" name="d1" value="<?= e($dt1->format('Y-m-d')) ?>" class="form-control">
                </div>
                
                <div class="form-group">
                    <label class="form-label">Sampai Tanggal</label>
                    <input type="date" name="d2" value="<?= e($dt2->format('Y-m-d')) ?>" class="form-control">
                </div>
                
                <div class="form-group">
                    <label class="form-label">Pelanggan</label>
                    <select name="pelanggan" class="form-control">
                        <option value="">Semua Pelanggan</option>
                        <?php foreach($pelanggan_list as $p): ?>
                            <option value="<?= (int)$p['id_pelanggan'] ?>" <?= $pelanggan_filter===(int)$p['id_pelanggan']?'selected':'' ?>>
                                <?= e($p['nama_pelanggan']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="form-group">
                    <label class="form-label">Metode Bayar</label>
                    <select name="metode" class="form-control">
                        <option value="">Semua Metode</option>
                        <?php foreach($metode_list as $m): ?>
                            <option value="<?= (int)$m['id_metode_bayar'] ?>" <?= $metode_filter===(int)$m['id_metode_bayar']?'selected':'' ?>>
                                <?= e($m['nama_metode']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <?php if ($user_role === 2): ?>
                <div class="form-group">
                    <label class="form-label">Toko</label>
                    <select name="toko" class="form-control">
                        <option value="">Semua Toko</option>
                        <?php foreach($toko_list as $t): ?>
                            <option value="<?= (int)$t['id_toko'] ?>" <?= $toko_filter===(int)$t['id_toko']?'selected':'' ?>>
                                <?= e($t['nama_toko']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php else: ?>
                <div class="form-group">
                    <label class="form-label">Toko</label>
                    <input type="text" value="<?= e($toko_list[0]['nama_toko'] ?? '-') ?>" class="form-control" readonly>
                </div>
                <?php endif; ?>

                <div class="form-group">
                    <label class="form-label">Kasir</label>
                    <select name="kasir" class="form-control">
                        <option value="">Semua Kasir</option>
                        <?php foreach($kasir_list as $k): ?>
                            <option value="<?= (int)$k['id_user'] ?>" <?= $kasir_filter===(int)$k['id_user']?'selected':'' ?>>
                                <?= e($k['nama_lengkap']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label class="form-label">Pencarian</label>
                    <input type="text" name="q" value="<?= e($keyword) ?>" placeholder="No Struk / Nama Pelanggan..." class="form-control">
                </div>
            </div>
            
            <div class="btn-group">
                <button type="submit" class="btn btn-primary" id="applyFilter">
                    <i class="fas fa-filter"></i> Terapkan Filter
                </button>
                <a href="index.php" class="btn btn-secondary">
                    <i class="fas fa-redo"></i> Reset Filter
                </a>
                <a href="?<?= e(http_build_query(array_merge($_GET, ['export'=>'csv']))) ?>" class="btn btn-success">
                    <i class="fas fa-file-export"></i> Export CSV
                </a>
            </div>
        </form>
        
        <div class="info-text">
            <i class="fas fa-info-circle"></i> Menampilkan periode 
            <strong><?= e($dt1->format('d/m/Y')) ?></strong> s.d. <strong><?= e($dt2->format('d/m/Y')) ?></strong>
            <?= $user_role===3 ? ' • Toko: <strong>'.e($toko_list[0]['nama_toko'] ?? '-').'</strong>' : '' ?>
        </div>
    </div>

    <!-- Summary Card -->
    <div class="card">
        <div class="card-header">
            <h2 class="card-title"><i class="fas fa-chart-pie"></i> Ringkasan Penjualan</h2>
        </div>
        
        <div class="summary-grid">
            <div class="summary-card primary">
                <div class="icon">
                    <i class="fas fa-shopping-cart"></i>
                </div>
                <div class="title">Total Transaksi</div>
                <div class="value"><?= (int)$sum['trx'] ?></div>
            </div>
            
            <div class="summary-card success">
                <div class="icon">
                    <i class="fas fa-cubes"></i>
                </div>
                <div class="title">Total Barang</div>
                <div class="value"><?= (int)$sum['total_barang'] ?></div>
            </div>
            
            <div class="summary-card warning">
                <div class="icon">
                    <i class="fas fa-chart-bar"></i>
                </div>
                <div class="title">Total Harga (Bruto)</div>
                <div class="value"><?= rp($sum['total_harga']) ?></div>
            </div>
            
            <div class="summary-card danger">
                <div class="icon">
                    <i class="fas fa-tag"></i>
                </div>
                <div class="title">Total Diskon</div>
                <div class="value"><?= rp($sum['diskon']) ?></div>
            </div>
            
            <div class="summary-card info">
                <div class="icon">
                    <i class="fas fa-money-bill-wave"></i>
                </div>
                <div class="title">Grand Total</div>
                <div class="value"><?= rp($sum['grand_total']) ?></div>
            </div>
            
            <div class="summary-card primary">
                <div class="icon">
                    <i class="fas fa-cash-register"></i>
                </div>
                <div class="title">Bayar / Kembalian</div>
                <div class="value"><?= rp($sum['jumlah_bayar']) ?> / <?= rp($sum['kembalian']) ?></div>
            </div>
        </div>

        <?php if (!empty($by_metode)): ?>
            <div>
                <h3 style="margin-bottom: 16px; font-size: 18px; color: var(--primary-800); display: flex; align-items: center; gap: 10px;">
                    <i class="fas fa-credit-card" style="color: var(--primary-500);"></i> Breakdown per Metode Bayar
                </h3>
                <div class="breakdown-grid">
                    <?php foreach($by_metode as $bm): ?>
                        <div class="breakdown-item">
                            <span class="breakdown-label"><?= e($bm['metode']) ?></span>
                            <span class="breakdown-value"><?= rp($bm['total']) ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <!-- Data Table Card -->
    <div class="card">
        <div class="card-header">
            <h2 class="card-title"><i class="fas fa-table"></i> Daftar Transaksi</h2>
            <div class="info-text">
                <i class="fas fa-database"></i> Total data: <strong><?= (int)$totalRows ?></strong> | 
                Halaman <strong><?= (int)$page ?></strong>/<strong><?= (int)$totalPages ?></strong>
            </div>
        </div>
        
        <div class="table-container">
            <?php if (empty($rows)): ?>
                <div class="empty-state">
                    <i class="fas fa-inbox"></i>
                    <p>Tidak ada data transaksi untuk ditampilkan</p>
                    <p class="info-text" style="display: inline-block; margin-top: 10px;">
                        Coba ubah filter pencarian Anda
                    </p>
                </div>
            <?php else: ?>
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Tanggal</th>
                            <th>No Struk</th>
                            <?php if ($user_role===2): ?><th>Toko</th><?php endif; ?>
                            <th>Pelanggan</th>
                            <th>Kasir</th>
                            <th>Metode</th>
                            <th class="text-right">Barang</th>
                            <th class="text-right">Bruto</th>
                            <th class="text-right">Diskon</th>
                            <th class="text-right">Grand</th>
                            <th class="text-right">Bayar</th>
                            <th class="text-right">Kembalian</th>
                            <th class="text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach($rows as $r): ?>
                        <tr>
                            <td><strong><?= e(date('d/m/Y H:i', strtotime($r['tanggal_penjualan']))) ?></strong></td>
                            <td><strong style="color: var(--primary-600);"><?= e($r['no_struk']) ?></strong></td>
                            <?php if ($user_role===2): ?><td><?= e($r['nama_toko']) ?></td><?php endif; ?>
                            <td><?= e($r['nama_pelanggan']) ?></td>
                            <td><span style="font-weight: 600;"><?= e($r['kasir']) ?></span></td>
                            <td><span class="badge badge-success"><?= e($r['nama_metode']) ?></span></td>
                            <td class="text-right"><strong><?= (int)$r['total_barang'] ?></strong></td>
                            <td class="text-right"><?= rp($r['total_harga']) ?></td>
                            <td class="text-right" style="color: var(--danger);"><?= rp($r['diskon']) ?></td>
                            <td class="text-right"><strong style="color: var(--success); font-size: 15px;"><?= rp($r['grand_total']) ?></strong></td>
                            <td class="text-right"><?= rp($r['jumlah_bayar']) ?></td>
                            <td class="text-right">
                                <?php if ((float)$r['kembalian'] >= 0): ?>
                                    <span class="badge badge-success"><?= rp($r['kembalian']) ?></span>
                                <?php else: ?>
                                    <span class="badge badge-danger">Kurang <?= rp(abs($r['kembalian'])) ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="text-center">
                                <a class="btn btn-secondary" href="../penjualan/detail.php?id=<?= (int)$r['id_penjualan'] ?>" style="padding: 10px 14px; font-size: 13px; border-radius: 10px;">
                                    <i class="fas fa-eye"></i> Detail
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>

        <?php if ($totalPages > 1): ?>
        <div class="pagination">
            <?php
                // Buat URL dasar tanpa 'page'
                $qs = $_GET; unset($qs['page']);
                $base = '?'.http_build_query($qs);
                
                // Previous button
                if ($page > 1): 
            ?>
                <div class="page-item">
                    <a class="page-link" href="<?= $base.'&page='.($page-1) ?>">
                        <i class="fas fa-chevron-left"></i>
                    </a>
                </div>
            <?php endif; ?>
            
            <?php
                // Calculate page range to display
                $startPage = max(1, $page - 2);
                $endPage = min($totalPages, $page + 2);
                
                // Show first page if needed
                if ($startPage > 1): 
            ?>
                <div class="page-item">
                    <a class="page-link" href="<?= $base.'&page=1' ?>">1</a>
                </div>
                <?php if ($startPage > 2): ?>
                    <div class="page-item">
                        <span class="page-link" style="background: transparent; border: none; color: var(--gray-500);">...</span>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
            
            <?php for ($i = $startPage; $i <= $endPage; $i++): ?>
                <div class="page-item">
                    <a class="page-link <?= $i===$page?'active':'' ?>" href="<?= $base.'&page='.$i ?>"><?= $i ?></a>
                </div>
            <?php endfor; ?>
            
            <?php
                // Show last page if needed
                if ($endPage < $totalPages): 
            ?>
                <?php if ($endPage < $totalPages - 1): ?>
                    <div class="page-item">
                        <span class="page-link" style="background: transparent; border: none; color: var(--gray-500);">...</span>
                    </div>
                <?php endif; ?>
                <div class="page-item">
                    <a class="page-link" href="<?= $base.'&page='.$totalPages ?>"><?= $totalPages ?></a>
                </div>
            <?php endif; ?>
            
            <?php
                // Next button
                if ($page < $totalPages): 
            ?>
                <div class="page-item">
                    <a class="page-link" href="<?= $base.'&page='.($page+1) ?>">
                        <i class="fas fa-chevron-right"></i>
                    </a>
                </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </div>
</div>

<script>
    // Simple loading indicator for form submission
    document.getElementById('filterForm').addEventListener('submit', function() {
        const submitBtn = document.getElementById('applyFilter');
        submitBtn.innerHTML = '<div class="loading"></div> Memproses...';
        submitBtn.disabled = true;
    });
    
    // Add some interactivity to summary cards
    document.querySelectorAll('.summary-card').forEach(card => {
        card.addEventListener('click', function() {
            this.style.transform = 'scale(1.05)';
            setTimeout(() => {
                this.style.transform = '';
            }, 200);
        });
    });
    
    // Add hover effects to table rows
    document.querySelectorAll('.data-table tr').forEach(row => {
        row.addEventListener('mouseenter', function() {
            this.style.transform = 'translateX(5px)';
        });
        row.addEventListener('mouseleave', function() {
            this.style.transform = 'translateX(0)';
        });
    });
</script>
</body>
</html>
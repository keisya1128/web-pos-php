<?php
require_once '../config/database.php';
checkLogin();
checkRole([2,3]); // Admin Perusahaan & Admin Cabang

$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// ===== Session
$perusahaan_id = (int)($_SESSION['perusahaan_id'] ?? 0);
$toko_id_sess  = (int)($_SESSION['toko_id'] ?? 0);
$user_role     = (int)($_SESSION['role'] ?? 0);
$nama_user     = $_SESSION['nama_lengkap'] ?? 'User';

// ===== Helpers
function e($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function rp($n){ return 'Rp '.number_format((float)$n,0,',','.'); }

// ===== Default tanggal
$today = date('Y-m-d');
$d1 = $_GET['d1'] ?? date('Y-m-01');
$d2 = $_GET['d2'] ?? $today;
$dt1 = DateTime::createFromFormat('Y-m-d', $d1) ?: new DateTime(date('Y-m-01'));
$dt2 = DateTime::createFromFormat('Y-m-d', $d2) ?: new DateTime($today);
$d1_full = $dt1->format('Y-m-d').' 00:00:00';
$d2_full = $dt2->format('Y-m-d').' 23:59:59';

// ===== Filters
$toko_filter   = isset($_GET['toko']) && $_GET['toko']!=='' ? (int)$_GET['toko'] : 0;
$supp_filter   = isset($_GET['supplier']) && $_GET['supplier']!=='' ? (int)$_GET['supplier'] : 0;
$user_filter   = isset($_GET['user']) && $_GET['user']!=='' ? (int)$_GET['user'] : 0;
$keyword       = trim($_GET['q'] ?? '');
$hpp_report    = isset($_GET['hpp_report']) && $_GET['hpp_report'] == '1';

// ===== Dropdowns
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

$st = $pdo->prepare("SELECT id_supplier, nama_supplier FROM supplier WHERE id_perusahaan=? AND status='active' ORDER BY nama_supplier");
$st->execute([$perusahaan_id]);
$supplier_list = $st->fetchAll(PDO::FETCH_ASSOC);

$st = $pdo->prepare("SELECT id_user, nama_lengkap FROM users WHERE id_perusahaan=? AND status='active' ORDER BY nama_lengkap");
$st->execute([$perusahaan_id]);
$user_list = $st->fetchAll(PDO::FETCH_ASSOC);

// ===== WHERE
$where = ["p.id_perusahaan = :pid", "p.tanggal_pembelian BETWEEN :d1 AND :d2"];
$params = [':pid'=>$perusahaan_id, ':d1'=>$d1_full, ':d2'=>$d2_full];

if ($toko_filter > 0) { $where[]="p.id_toko=:tid"; $params[':tid']=$toko_filter; }
if ($supp_filter > 0){ $where[]="p.id_supplier=:sid"; $params[':sid']=$supp_filter; }
if ($user_filter > 0){ $where[]="p.created_by=:uid"; $params[':uid']=$user_filter; }
if ($keyword !== '') { $where[]="(p.no_faktur LIKE :kw)"; $params[':kw'] = '%'.$keyword.'%'; }
$whereSql = implode(' AND ', $where);

// ===== Base FROM
$baseFrom = "
  FROM pembelian p
  JOIN toko t ON t.id_toko = p.id_toko
  JOIN supplier s ON s.id_supplier = p.id_supplier
  LEFT JOIN users u ON u.id_user = p.created_by
";

// ===== Fungsi untuk menghitung HPP FIFO
function calculateFIFOHPP($pdo, $perusahaan_id, $toko_filter, $d1_full, $d2_full) {
    $hppData = [];
    
    // Query untuk mendapatkan semua penjualan dalam periode
    $salesQuery = "
        SELECT pj.id_penjualan, pjd.id_barang, pjd.qty, pj.tanggal_penjualan, pj.id_toko
        FROM penjualan pj
        JOIN penjualan_detail pjd ON pj.id_penjualan = pjd.id_penjualan
        WHERE pj.id_perusahaan = :pid 
        AND pj.tanggal_penjualan BETWEEN :d1 AND :d2
        AND pj.status = 'completed'
    ";
    
    $salesParams = [':pid' => $perusahaan_id, ':d1' => $d1_full, ':d2' => $d2_full];
    
    if ($toko_filter > 0) {
        $salesQuery .= " AND pj.id_toko = :tid";
        $salesParams[':tid'] = $toko_filter;
    }
    
    $salesQuery .= " ORDER BY pj.tanggal_penjualan, pj.id_penjualan";
    
    $stmt = $pdo->prepare($salesQuery);
    $stmt->execute($salesParams);
    $sales = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    foreach ($sales as $sale) {
        $barang_id = $sale['id_barang'];
        $qty_sold = $sale['qty'];
        $toko_id = $sale['id_toko'];
        
        if (!isset($hppData[$barang_id])) {
            // Ambil informasi barang
            $barangStmt = $pdo->prepare("
                SELECT b.nama_barang, s.nama_satuan 
                FROM barang b 
                JOIN satuan s ON b.id_satuan = s.id_satuan 
                WHERE b.id_barang = ?
            ");
            $barangStmt->execute([$barang_id]);
            $barangInfo = $barangStmt->fetch(PDO::FETCH_ASSOC);
            
            $hppData[$barang_id] = [
                'nama_barang' => $barangInfo['nama_barang'] ?? 'Unknown',
                'satuan' => $barangInfo['nama_satuan'] ?? 'pcs',
                'layers' => [],
                'total_hpp' => 0,
                'total_qty_sold' => 0,
                'total_pembelian' => 0,
                'jumlah_transaksi_pembelian' => 0,
                'jumlah_transaksi_penjualan' => 0
            ];
        }
        
        $hppData[$barang_id]['jumlah_transaksi_penjualan']++;
        
        // Ambil pembelian untuk barang ini (FIFO - urut dari yang paling lama)
        $purchaseQuery = "
            SELECT pd.harga_beli, pd.qty as qty_purchased, p.tanggal_pembelian, p.no_faktur, p.id_pembelian
            FROM pembelian_detail pd
            JOIN pembelian p ON pd.id_pembelian = p.id_pembelian
            WHERE pd.id_barang = :barang_id
            AND p.id_perusahaan = :pid
            AND p.tanggal_pembelian <= :sale_date
            AND p.status = 'completed'
        ";
        
        if ($toko_filter > 0) {
            $purchaseQuery .= " AND p.id_toko = :tid";
        }
        
        $purchaseQuery .= " ORDER BY p.tanggal_pembelian ASC, p.id_pembelian ASC";
        
        $purchaseParams = [
            ':barang_id' => $barang_id,
            ':pid' => $perusahaan_id,
            ':sale_date' => $sale['tanggal_penjualan']
        ];
        
        if ($toko_filter > 0) {
            $purchaseParams[':tid'] = $toko_filter;
        }
        
        $purchaseStmt = $pdo->prepare($purchaseQuery);
        $purchaseStmt->execute($purchaseParams);
        $purchases = $purchaseStmt->fetchAll(PDO::FETCH_ASSOC);
        
        $remaining_qty = $qty_sold;
        $sale_hpp = 0;
        
        foreach ($purchases as $purchase) {
            if ($remaining_qty <= 0) break;
            
            $available_qty = $purchase['qty_purchased'];
            $use_qty = min($available_qty, $remaining_qty);
            
            $layer_key = $purchase['id_pembelian'] . '_' . $purchase['harga_beli'];
            
            if (!isset($hppData[$barang_id]['layers'][$layer_key])) {
                $hppData[$barang_id]['layers'][$layer_key] = [
                    'id_pembelian' => $purchase['id_pembelian'],
                    'tanggal_pembelian' => $purchase['tanggal_pembelian'],
                    'no_faktur' => $purchase['no_faktur'],
                    'harga_beli' => $purchase['harga_beli'],
                    'qty_purchased' => $purchase['qty_purchased'],
                    'qty_used' => 0,
                    'subtotal_hpp' => 0
                ];
            }
            
            $layer_hpp = $use_qty * $purchase['harga_beli'];
            
            $hppData[$barang_id]['layers'][$layer_key]['qty_used'] += $use_qty;
            $hppData[$barang_id]['layers'][$layer_key]['subtotal_hpp'] += $layer_hpp;
            
            $sale_hpp += $layer_hpp;
            $remaining_qty -= $use_qty;
        }
        
        $hppData[$barang_id]['total_hpp'] += $sale_hpp;
        $hppData[$barang_id]['total_qty_sold'] += $qty_sold;
    }
    
    // Hitung total pembelian dan jumlah transaksi untuk setiap barang
    foreach ($hppData as $barang_id => &$data) {
        // Ambil semua pembelian untuk barang ini dalam periode
        $totalPurchaseQuery = "
            SELECT SUM(pd.qty) as total_qty, COUNT(DISTINCT p.id_pembelian) as total_transaksi
            FROM pembelian_detail pd
            JOIN pembelian p ON pd.id_pembelian = p.id_pembelian
            WHERE pd.id_barang = :barang_id
            AND p.id_perusahaan = :pid
            AND p.tanggal_pembelian BETWEEN :d1 AND :d2
            AND p.status = 'completed'
        ";
        
        $totalPurchaseParams = [
            ':barang_id' => $barang_id,
            ':pid' => $perusahaan_id,
            ':d1' => $d1_full,
            ':d2' => $d2_full
        ];
        
        if ($toko_filter > 0) {
            $totalPurchaseQuery .= " AND p.id_toko = :tid";
            $totalPurchaseParams[':tid'] = $toko_filter;
        }
        
        $totalPurchaseStmt = $pdo->prepare($totalPurchaseQuery);
        $totalPurchaseStmt->execute($totalPurchaseParams);
        $totalPurchase = $totalPurchaseStmt->fetch(PDO::FETCH_ASSOC);
        
        $data['total_pembelian'] = (int)($totalPurchase['total_qty'] ?? 0);
        $data['jumlah_transaksi_pembelian'] = (int)($totalPurchase['total_transaksi'] ?? 0);
        
        // Hitung jumlah layer yang aktif (digunakan untuk HPP)
        $data['jumlah_layer_aktif'] = count($data['layers']);
    }
    
    return $hppData;
}

// ===== Fungsi untuk mendapatkan analisis perbandingan harga
function getPriceComparisonAnalysis($pdo, $perusahaan_id, $toko_filter, $d1_full, $d2_full) {
    $analysisData = [];
    
    // Query untuk mendapatkan semua barang yang ada pembelian dalam periode
    $barangQuery = "
        SELECT DISTINCT b.id_barang, b.nama_barang, s.nama_satuan
        FROM pembelian_detail pd
        JOIN pembelian p ON pd.id_pembelian = p.id_pembelian
        JOIN barang b ON pd.id_barang = b.id_barang
        JOIN satuan s ON b.id_satuan = s.id_satuan
        WHERE p.id_perusahaan = :pid
        AND p.tanggal_pembelian BETWEEN :d1 AND :d2
        AND p.status = 'completed'
    ";
    
    if ($toko_filter > 0) {
        $barangQuery .= " AND p.id_toko = :tid";
    }
    
    $barangQuery .= " ORDER BY b.nama_barang";
    
    $barangParams = [':pid' => $perusahaan_id, ':d1' => $d1_full, ':d2' => $d2_full];
    if ($toko_filter > 0) {
        $barangParams[':tid'] = $toko_filter;
    }
    
    $stmt = $pdo->prepare($barangQuery);
    $stmt->execute($barangParams);
    $barangList = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    foreach ($barangList as $barang) {
        $barang_id = $barang['id_barang'];
        
        // Ambil semua pembelian untuk barang ini dalam periode, urut dari terlama
        $purchaseQuery = "
            SELECT pd.harga_beli, pd.qty, p.tanggal_pembelian, p.no_faktur, p.id_pembelian
            FROM pembelian_detail pd
            JOIN pembelian p ON pd.id_pembelian = p.id_pembelian
            WHERE pd.id_barang = :barang_id
            AND p.id_perusahaan = :pid
            AND p.tanggal_pembelian BETWEEN :d1 AND :d2
            AND p.status = 'completed'
        ";
        
        if ($toko_filter > 0) {
            $purchaseQuery .= " AND p.id_toko = :tid";
        }
        
        $purchaseQuery .= " ORDER BY p.tanggal_pembelian ASC";
        
        $purchaseParams = [
            ':barang_id' => $barang_id,
            ':pid' => $perusahaan_id,
            ':d1' => $d1_full,
            ':d2' => $d2_full
        ];
        
        if ($toko_filter > 0) {
            $purchaseParams[':tid'] = $toko_filter;
        }
        
        $purchaseStmt = $pdo->prepare($purchaseQuery);
        $purchaseStmt->execute($purchaseParams);
        $purchases = $purchaseStmt->fetchAll(PDO::FETCH_ASSOC);
        
        if (count($purchases) > 0) {
            $harga_pertama = $purchases[0]['harga_beli'];
            $harga_terakhir = $purchases[count($purchases)-1]['harga_beli'];
            $selisih = $harga_terakhir - $harga_pertama;
            $persentase_perubahan = $harga_pertama > 0 ? ($selisih / $harga_pertama) * 100 : 0;
            
            // Hitung total quantity pembelian
            $total_qty_pembelian = array_sum(array_column($purchases, 'qty'));
            
            $analysisData[$barang_id] = [
                'nama_barang' => $barang['nama_barang'],
                'satuan' => $barang['nama_satuan'],
                'harga_pertama' => $harga_pertama,
                'harga_terakhir' => $harga_terakhir,
                'selisih' => $selisih,
                'persentase_perubahan' => $persentase_perubahan,
                'trend' => $selisih > 0 ? 'NAIK' : ($selisih < 0 ? 'TURUN' : 'STABIL'),
                'jumlah_transaksi_pembelian' => count($purchases),
                'total_qty_pembelian' => $total_qty_pembelian,
                'detail_pembelian' => $purchases
            ];
        }
    }
    
    return $analysisData;
}

// ===== Hitung HPP FIFO jika diminta
$fifoData = [];
if ($hpp_report) {
    $fifoData = calculateFIFOHPP($pdo, $perusahaan_id, $toko_filter, $d1_full, $d2_full);
}

// ===== Dapatkan analisis perbandingan harga
$priceAnalysis = getPriceComparisonAnalysis($pdo, $perusahaan_id, $toko_filter, $d1_full, $d2_full);

// ===== Export CSV
if (isset($_GET['export'])) {
    if ($_GET['export'] === 'csv') {
        if ($hpp_report) {
            // Export Laporan HPP FIFO
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename=laporan-hpp-fifo-'.date('Ymd-His').'.csv');
            $out = fopen('php://output', 'w');
            
            // Header informasi
            if ($toko_filter > 0) {
                $tokoName = $pdo->prepare("SELECT nama_toko FROM toko WHERE id_toko = ?");
                $tokoName->execute([$toko_filter]);
                $toko_nama = $tokoName->fetchColumn();
                fputcsv($out, ['Laporan HPP FIFO - Toko: ' . $toko_nama]);
            } else {
                fputcsv($out, ['Laporan HPP FIFO - Semua Toko']);
            }
            fputcsv($out, ['Periode: ' . $d1 . ' sampai ' . $d2]);
            fputcsv($out, ['']); // Empty row
            
            // Header tabel
            fputcsv($out, ['Barang', 'Satuan', 'Tanggal Pembelian', 'No Faktur', 'Harga Beli', 'Qty Dibeli', 'Qty Terpakai', 'Sisa Stok', 'Subtotal HPP', 'Total Qty Terjual', 'Total HPP', 'Total Qty Pembelian', 'Jml Transaksi Pembelian', 'Jml Transaksi Penjualan', 'Jml Layer Aktif']);
            
            $total_all_hpp = 0;
            $total_all_qty_sold = 0;
            $total_all_pembelian = 0;
            $total_all_transaksi_pembelian = 0;
            $total_all_transaksi_penjualan = 0;
            $total_all_layer_aktif = 0;
            
            foreach ($fifoData as $barang_id => $data) {
                $first_row = true;
                $layers = $data['layers'];
                
                if (!empty($layers)) {
                    foreach ($layers as $layer_key => $layer) {
                        $sisa_stok = $layer['qty_purchased'] - $layer['qty_used'];
                        
                        if ($first_row) {
                            fputcsv($out, [
                                $data['nama_barang'],
                                $data['satuan'],
                                date('d/m/Y', strtotime($layer['tanggal_pembelian'])),
                                $layer['no_faktur'],
                                $layer['harga_beli'],
                                $layer['qty_purchased'],
                                $layer['qty_used'],
                                $sisa_stok,
                                $layer['subtotal_hpp'],
                                $data['total_qty_sold'],
                                $data['total_hpp'],
                                $data['total_pembelian'],
                                $data['jumlah_transaksi_pembelian'],
                                $data['jumlah_transaksi_penjualan'],
                                $data['jumlah_layer_aktif']
                            ]);
                            $first_row = false;
                        } else {
                            fputcsv($out, [
                                '', // Barang (kosong untuk row berikutnya)
                                '', // Satuan
                                date('d/m/Y', strtotime($layer['tanggal_pembelian'])),
                                $layer['no_faktur'],
                                $layer['harga_beli'],
                                $layer['qty_purchased'],
                                $layer['qty_used'],
                                $sisa_stok,
                                $layer['subtotal_hpp'],
                                '', // Total Qty Terjual (kosong untuk row berikutnya)
                                '', // Total HPP (kosong untuk row berikutnya)
                                '', // Total Pembelian (kosong untuk row berikutnya)
                                '', // Jml Transaksi Pembelian (kosong untuk row berikutnya)
                                '', // Jml Transaksi Penjualan (kosong untuk row berikutnya)
                                ''  // Jml Layer Aktif (kosong untuk row berikutnya)
                            ]);
                        }
                    }
                } else {
                    // Tidak ada layer
                    fputcsv($out, [
                        $data['nama_barang'],
                        $data['satuan'],
                        'Tidak ada pembelian',
                        '',
                        0,
                        0,
                        0,
                        0,
                        0,
                        $data['total_qty_sold'],
                        $data['total_hpp'],
                        $data['total_pembelian'],
                        $data['jumlah_transaksi_pembelian'],
                        $data['jumlah_transaksi_penjualan'],
                        $data['jumlah_layer_aktif']
                    ]);
                }
                
                $total_all_hpp += $data['total_hpp'];
                $total_all_qty_sold += $data['total_qty_sold'];
                $total_all_pembelian += $data['total_pembelian'];
                $total_all_transaksi_pembelian += $data['jumlah_transaksi_pembelian'];
                $total_all_transaksi_penjualan += $data['jumlah_transaksi_penjualan'];
                $total_all_layer_aktif += $data['jumlah_layer_aktif'];
                
                fputcsv($out, []); // Empty row between items
            }
            
            // Total keseluruhan
            fputcsv($out, []);
            fputcsv($out, ['TOTAL KESELURUHAN', '', '', '', '', '', '', '', '', $total_all_qty_sold, $total_all_hpp, $total_all_pembelian, $total_all_transaksi_pembelian, $total_all_transaksi_penjualan, $total_all_layer_aktif]);
            
            fclose($out); 
            exit;
        } else {
            // Export Laporan Pembelian biasa
            $q = $pdo->prepare("
                SELECT p.no_faktur, p.tanggal_pembelian, t.nama_toko, s.nama_supplier, u.nama_lengkap AS input_by,
                       p.total_barang, p.total_harga, p.status
                $baseFrom
                WHERE $whereSql
                ORDER BY p.tanggal_pembelian DESC, p.id_pembelian DESC
            ");
            $q->execute($params);
            $rows = $q->fetchAll(PDO::FETCH_ASSOC);

            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename=laporan-pembelian-'.date('Ymd-His').'.csv');
            $out = fopen('php://output', 'w');
            fputcsv($out, ['No Faktur','Tanggal','Toko','Supplier','Input By','Total Barang','Total Harga','Status']);
            foreach($rows as $r){
                fputcsv($out, [
                    $r['no_faktur'],
                    date('Y-m-d H:i:s', strtotime($r['tanggal_pembelian'])),
                    $r['nama_toko'],
                    $r['nama_supplier'],
                    $r['input_by'],
                    (int)$r['total_barang'],
                    $r['total_harga'],
                    strtoupper($r['status'])
                ]);
            }
            fclose($out); 
            exit;
        }
    } elseif ($_GET['export'] === 'price_analysis') {
        // Export Analisis Perbandingan Harga
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename=analisis-perbandingan-harga-'.date('Ymd-His').'.csv');
        $out = fopen('php://output', 'w');
        
        fputcsv($out, ['Laporan Analisis Perbandingan Harga Beli']);
        fputcsv($out, ['Periode: ' . $d1 . ' sampai ' . $d2]);
        fputcsv($out, ['']);
        
        fputcsv($out, ['Barang', 'Satuan', 'Harga Pertama', 'Harga Terakhir', 'Selisih', 'Persentase Perubahan', 'Trend', 'Jumlah Transaksi Pembelian', 'Total Qty Pembelian']);
        
        foreach ($priceAnalysis as $analysis) {
            fputcsv($out, [
                $analysis['nama_barang'],
                $analysis['satuan'],
                $analysis['harga_pertama'],
                $analysis['harga_terakhir'],
                $analysis['selisih'],
                round($analysis['persentase_perubahan'], 2) . '%',
                $analysis['trend'],
                $analysis['jumlah_transaksi_pembelian'],
                $analysis['total_qty_pembelian']
            ]);
        }
        
        fclose($out);
        exit;
    }
}

// ===== Summary
$qSum = $pdo->prepare("
    SELECT COUNT(*) AS trx,
           COALESCE(SUM(p.total_barang),0) AS total_barang,
           COALESCE(SUM(p.total_harga),0)  AS total_harga
    $baseFrom
    WHERE $whereSql
");
$qSum->execute($params);
$sum = $qSum->fetch(PDO::FETCH_ASSOC) ?: ['trx'=>0,'total_barang'=>0,'total_harga'=>0];

// Breakdown per supplier
$qSupp = $pdo->prepare("
    SELECT s.nama_supplier, COALESCE(SUM(p.total_harga),0) AS total
    $baseFrom
    WHERE $whereSql
    GROUP BY s.nama_supplier
    ORDER BY total DESC
");
$qSupp->execute($params);
$by_supplier = $qSupp->fetchAll(PDO::FETCH_ASSOC);

// ===== Pagination + List
$perpage = 50;
$page = max(1, (int)($_GET['page'] ?? 1));
$qCount = $pdo->prepare("SELECT COUNT(*) $baseFrom WHERE $whereSql");
$qCount->execute($params);
$totalRows  = (int)$qCount->fetchColumn();
$totalPages = max(1, (int)ceil($totalRows/$perpage));
$offset     = ($page-1)*$perpage;

$qList = $pdo->prepare("
    SELECT p.*, t.nama_toko, s.nama_supplier, u.nama_lengkap AS input_by
    $baseFrom
    WHERE $whereSql
    ORDER BY p.tanggal_pembelian DESC, p.id_pembelian DESC
    LIMIT :lim OFFSET :off
");
foreach($params as $k=>$v){ $qList->bindValue($k,$v); }
$qList->bindValue(':lim',$perpage,PDO::PARAM_INT);
$qList->bindValue(':off',$offset,PDO::PARAM_INT);
$qList->execute();
$rows = $qList->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>Laporan Pembelian</title>
    <style>
        /* ==========================
           TEMA EMERALD GREEN YANG SOFT
           - Warna sesuai dashboard admin (emerald green)
           - Lebih soft dan natural
           - Glassmorphism effect
           ========================== */

        :root{
            /* Palet warna Emerald Green (sesuai dashboard) - lebih soft */
            --primary-50:  #ecfdf5;
            --primary-100: #d1fae5;
            --primary-200: #a7f3d0;
            --primary-300: #6ee7b7;
            --primary-400: #34d399;
            --primary-500: #10b981;
            --primary-600: #059669;
            --primary-700: #047857;
            --primary-800: #065f46;
            --primary-900: #064e3b;

            /* Warna netral yang harmonis */
            --gray-50:  #f8fafc;
            --gray-100: #f1f5f9;
            --gray-200: #e2e8f0;
            --gray-300: #cbd5e1;
            --gray-400: #94a3b8;
            --gray-500: #64748b;
            --gray-600: #475569;
            --gray-700: #334155;
            --gray-800: #1e293b;
            --gray-900: #0f172a;

            /* Background dinamis yang soft */
            --bg-page: linear-gradient(135deg, #ecfdf5 0%, #d1fae5 30%, #f8fafc 100%);
            
            /* Sidebar glassmorphism yang soft */
            --sb-bg: rgba(255, 255, 255, 0.9);
            --sb-border: rgba(255, 255, 255, 0.4);
            --sb-shadow: 0 8px 32px rgba(5, 150, 105, 0.08);
            
            /* Header */
            --hd-bar: rgba(255, 255, 255, 0.85);
            --hd-border: rgba(255, 255, 255, 0.6);
            --hd-shadow: 0 4px 20px rgba(5, 150, 105, 0.06);
            
            /* Cards */
            --card-bg: rgba(255, 255, 255, 0.85);
            --card-border: rgba(255, 255, 255, 0.7);
            --card-shadow: 0 8px 30px rgba(5, 150, 105, 0.1);
            --card-shadow-hover: 0 15px 40px rgba(5, 150, 105, 0.15);
            
            --danger: #ef4444;
            --success: #16a34a;
            --warning: #f59e0b;
            --info: #06b6d4;
        }

        *{margin:0;padding:0;box-sizing:border-box}
        html,body{height:100%}
        body{
            font-family: 'Inter', ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background: var(--bg-page);
            color: var(--gray-800);
            line-height: 1.6;
            -webkit-font-smoothing: antialiased;
            -moz-osx-font-smoothing: grayscale;
        }

        .nav-toggle{display:none}
        .app{display:flex; min-height:100vh; position:relative;}

        /* === Scrollbar sidebar diseragamkan (emerald green) === */
        .sidebar::-webkit-scrollbar { width: 6px; }
        .sidebar::-webkit-scrollbar-track { background: transparent; }
        .sidebar::-webkit-scrollbar-thumb { background: rgba(16, 185, 129, .3); border-radius: 6px; }
        .sidebar::-webkit-scrollbar-thumb:hover { background: rgba(16, 185, 129, .5); }
        .sidebar { scrollbar-width: thin; scrollbar-color: rgba(16, 185, 129, .5) transparent; }

        /* ===== Sidebar ===== */
        .sidebar{
            width: 280px; position: fixed; inset: 0 auto 0 0;
            background: var(--sb-bg); backdrop-filter: blur(20px); -webkit-backdrop-filter: blur(20px);
            color: var(--gray-800); border-right: 1px solid var(--sb-border); box-shadow: var(--sb-shadow);
            overflow-y:auto; z-index:60;
        }
        .brand{
            padding:20px 16px; 
            border-bottom:1px solid rgba(16, 185, 129, 0.1); 
            display:flex; align-items:center; gap:12px;
        }
        .brand-logo{
            width:42px;height:42px;border-radius:12px;
            display:grid;place-items:center;
            background: linear-gradient(135deg, var(--primary-500), var(--primary-600));
            box-shadow: 0 4px 12px rgba(16, 185, 129, 0.25);
        }
        .brand-logo::before{
            content:"K";font-weight:800;color:#fff;font-size:20px;letter-spacing:.3px
        }
        .brand h2{
            font-size:1.15rem;font-weight:800;letter-spacing:.2px;
            background: linear-gradient(135deg, var(--primary-600), var(--primary-800));
            -webkit-background-clip:text;-webkit-text-fill-color:transparent
        }
        .userbox{
            padding:16px;
            border-bottom:1px dashed rgba(16, 185, 129, 0.15);
            color:var(--gray-600);
            font-size:.92rem
        }
        .userbox .name{
            color:var(--primary-700);
            font-weight:700;
            margin-bottom:2px
        }

        .nav-title{
            padding:16px 16px 6px;
            color:var(--primary-600);
            text-transform:uppercase;
            font-size:.72rem;
            letter-spacing:.12em;
            font-weight:600
        }
        .nav{padding:6px 8px 16px}
        .nav a{
            display:flex;align-items:center;gap:12px;
            text-decoration:none;
            color:var(--gray-700);
            padding:12px 14px;
            margin:4px 6px;
            border-radius:12px;
            transition: all 0.25s cubic-bezier(0.4, 0, 0.2, 1);
            font-weight:500
        }
        .nav a:hover{
            background:rgba(16, 185, 129, .08);
            transform:translateX(4px);
            color:var(--primary-700)
        }
        .nav a.active{
            background:rgba(16, 185, 129, .15);
            color:var(--primary-700);
            box-shadow:0 4px 12px rgba(16, 185, 129, .15)
        }
        .nav a.logout{
            color:var(--danger);
            border-top:1px dashed rgba(239,68,68,.2);
            margin-top:12px;
        }
        .nav a.logout:hover{
            background:rgba(239,68,68,.08);
            color:#dc2626;
        }
        .icon{width:20px;height:20px;display:grid;place-items:center}
        .icon svg{width:18px;height:18px;stroke:currentColor}

        /* ===== Main & Topbar ===== */
        .main{flex:1; min-height:100vh; margin-left:280px; display:flex; flex-direction:column;}
        .topbar{
            position:sticky; top:0; z-index:50; background:transparent;
        }
        .topbar-inner{
            background: var(--hd-bar); 
            backdrop-filter: blur(16px); -webkit-backdrop-filter: blur(16px);
            border:1px solid var(--hd-border); 
            box-shadow: var(--hd-shadow);
            margin:16px 20px; border-radius:16px; padding:16px 20px;
            display:flex; align-items:center; justify-content:space-between;
        }
        .left{display:flex; align-items:center; gap:16px}
        .hamburger{
            display:none; cursor:pointer; 
            padding:10px; border-radius:12px; 
            border:1px solid var(--gray-200); 
            color:var(--gray-700); 
            background:rgba(255,255,255,.7);
            transition: all 0.2s ease;
        }
        .hamburger:hover{
            background:var(--primary-50); 
            border-color:var(--primary-200); 
            color:var(--primary-600)
        }
        .page-title{
            font-size:1.5rem;
            font-weight:800;
            color:var(--primary-800);
            letter-spacing:.2px
        }
        .greet{
            color:var(--gray-600);
            font-size:.9rem;
            font-weight:500
        }

        .content{flex:1; padding:20px 20px 32px;}

        /* ===== Cards ===== */
        .card{
            background: var(--card-bg); 
            backdrop-filter: blur(12px); -webkit-backdrop-filter: blur(12px);
            border:1px solid var(--card-border); 
            border-radius:20px; 
            padding:24px; 
            box-shadow: var(--card-shadow);
            position:relative; 
            overflow:hidden; 
            margin-bottom:20px;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }
        .card:hover{
            box-shadow: var(--card-shadow-hover);
        }
        .card::before{
            content:""; 
            position:absolute; 
            inset:auto -20% -30% auto; 
            width:180px; 
            height:180px; 
            border-radius:50%;
            background: radial-gradient(closest-side, rgba(16, 185, 129, 0.08), transparent 70%); 
            transform: rotate(15deg);
        }
        .section-title{
            font-weight:800; 
            font-size:1.1rem; 
            color:var(--primary-700); 
            margin-bottom:14px
        }

        /* ===== Grid ===== */
        .grid{display:grid; gap:14px}
        .grid-2{grid-template-columns:1fr 1fr}
        .grid-3{grid-template-columns:1fr 1fr 1fr}
        .grid-4{grid-template-columns:repeat(4,1fr)}

        /* ===== Form ===== */
        .form-group{display:flex; flex-direction:column; gap:6px}
        label{font-size:.85rem; color:var(--gray-600); font-weight:600}
        input,textarea,select{
            width:100%; 
            padding:.75rem 1rem; 
            border:1px solid var(--gray-200); 
            border-radius:12px; 
            background:#fff; 
            outline:none; 
            transition:.2s; 
            color:var(--gray-800)
        }
        input:focus,textarea:focus,select:focus{
            border-color: var(--primary-300); 
            box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.12); 
            background: rgba(255,255,255,0.95)
        }

        .actions{display:flex; gap:10px; flex-wrap:wrap; align-items:center}

        .btn{
            display:inline-flex; 
            align-items:center; 
            gap:.5rem; 
            padding:.7rem 1rem; 
            border-radius:12px; 
            border:1px solid transparent; 
            cursor:pointer; 
            text-decoration:none; 
            font-weight:700; 
            font-size:.9rem; 
            transition:.2s
        }
        .btn-primary{background:var(--primary-600); color:#fff}
        .btn-primary:hover{background:var(--primary-700); transform:translateY(-1px)}
        .btn-success{background:var(--primary-500); color:#fff}
        .btn-success:hover{background:var(--primary-600); transform:translateY(-1px)}
        .btn-danger{background:var(--danger); color:#fff}
        .btn-danger:hover{background:#dc2626; transform:translateY(-1px)}
        .btn-ghost{
            background:rgba(255,255,255,.8); 
            border:1px solid var(--gray-200); 
            color:var(--gray-800); 
            border-radius:999px;
        }
        .btn-ghost:hover{
            box-shadow:0 2px 8px rgba(5, 150, 105, .12); 
            border-color:var(--primary-300); 
            transform:translateY(-1px)
        }
        .btn-warning{
            background:var(--warning); 
            color:#fff;
        }
        .btn-warning:hover{
            background:#eab308; 
            transform:translateY(-1px)
        }
        .btn-info{
            background:var(--info); 
            color:#fff;
        }
        .btn-info:hover{
            background:#0891b2; 
            transform:translateY(-1px)
        }

        /* ===== Table ===== */
        .table-wrap{
            border:1px solid var(--card-border); 
            border-radius:20px; 
            overflow:hidden; 
            background: var(--card-bg);
            backdrop-filter: blur(12px); -webkit-backdrop-filter: blur(12px); 
            box-shadow: var(--card-shadow)
        }
        table{width:100%; border-collapse:collapse}
        thead th{
            background: linear-gradient(135deg, rgba(16, 185, 129, .06), rgba(5, 150, 105, .08)); 
            text-align:left; 
            font-size:.85rem; 
            color:var(--gray-600); 
            padding:1rem; 
            border-bottom:1px solid var(--gray-200); 
            font-weight:800; 
            letter-spacing:.3px
        }
        tbody td{
            padding:1rem; 
            border-bottom:1px solid var(--gray-200); 
            vertical-align:top; 
            color:var(--gray-800)
        }
        tbody tr:hover{background: rgba(16, 185, 129, .06)} 
        tbody tr:last-child td{border-bottom:none}

        /* ===== Chips status ===== */
        .chip{
            display:inline-flex;
            align-items:center;
            gap:.5rem;
            font-size:.75rem;
            padding:.5rem .75rem;
            border-radius:999px;
            border:1px solid;
            font-weight:600
        }
        .chip-success{
            color:var(--primary-700); 
            background:var(--primary-50); 
            border-color:var(--primary-200)
        }
        .chip-danger{
            color:#dc2626; 
            background:#fef2f2; 
            border-color:#fecaca
        }

        /* ===== Summary Cards ===== */
        .summary-grid{
            display:grid;
            grid-template-columns:repeat(3,1fr);
            gap:16px;
            margin-bottom:20px
        }
        .summary-card{
            background: var(--card-bg);
            border:1px solid var(--card-border);
            border-radius:16px;
            padding:20px;
            text-align:center;
            box-shadow: var(--card-shadow);
            transition: all 0.3s ease;
        }
        .summary-card:hover{
            transform:translateY(-2px);
            box-shadow: var(--card-shadow-hover);
        }
        .summary-number{
            font-size:2rem;
            font-weight:800;
            color:var(--primary-700);
            margin-bottom:8px
        }
        .summary-label{
            font-size:.9rem;
            color:var(--gray-600);
            font-weight:600
        }

        /* ===== Pagination ===== */
        .pagination{
            display:flex;
            gap:8px;
            margin-top:20px;
            justify-content:center;
            flex-wrap:wrap
        }
        .page-link{
            padding:8px 12px;
            border:1px solid var(--gray-200);
            border-radius:8px;
            text-decoration:none;
            color:var(--gray-700);
            font-weight:600;
            transition:all 0.2s ease
        }
        .page-link:hover{
            background:var(--primary-50);
            border-color:var(--primary-300)
        }
        .page-link.active{
            background:var(--primary-600);
            color:#fff;
            border-color:var(--primary-600)
        }

        /* ===== Layer HPP Styles ===== */
        .layer-row {
            background: rgba(16, 185, 129, .03);
            border-left: 3px solid var(--primary-300);
        }
        .layer-row td {
            padding-left: 2rem;
            font-size: 0.9rem;
        }
        .layer-info {
            display: flex;
            gap: 1rem;
            align-items: center;
        }
        .layer-badge {
            background: var(--primary-100);
            color: var(--primary-700);
            padding: 0.25rem 0.5rem;
            border-radius: 6px;
            font-size: 0.75rem;
            font-weight: 600;
        }

        /* ===== Price Analysis Styles ===== */
        .trend-up {
            color: var(--danger);
            font-weight: bold;
        }
        .trend-down {
            color: var(--success);
            font-weight: bold;
        }
        .trend-stable {
            color: var(--gray-500);
            font-weight: bold;
        }

        /* ===== Overlay & Responsive ===== */
        .overlay{
            display:none; 
            position:fixed; 
            inset:0; 
            background:rgba(6, 31, 23, .5); 
            backdrop-filter:blur(4px); 
            z-index:40
        }
        @media (max-width:768px){
            .sidebar{
                transform:translateX(-100%); 
                transition: transform 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            }
            .nav-toggle:checked ~ .app .sidebar{transform:translateX(0)}
            .nav-toggle:checked ~ .overlay{display:block}
            .main{margin-left:0}
            .hamburger{display:block}
            .grid-2,.grid-3,.grid-4{grid-template-columns:1fr}
            .summary-grid{grid-template-columns:1fr}
            .toolbar{flex-direction:column; align-items:stretch}
            table{display:block; overflow-x:auto}
        }
        @media (min-width:769px) and (max-width:1024px){
            .sidebar{width:260px} 
            .main{margin-left:260px}
        }

        /* Animasi */
        @keyframes fadeIn{
            from{opacity:0; transform:translateY(10px)} 
            to{opacity:1; transform:translateY(0)}
        }
        .content > *{animation: fadeIn .5s ease-out}
        *{transition: color .2s ease, background-color .2s ease, border-color .2s ease}
    </style>
</head>
<body>
    <!-- Toggle untuk sidebar di mobile -->
    <input type="checkbox" id="nav-toggle" class="nav-toggle" />

    <div class="app">
        <?php
            // === Sidebar via PARTIAL (seragam) ===
            $BASE_PATH    = '../';
            $ACTIVE_MENU  = 'laporan-pembelian';
            $role         = $user_role;
            $nama_lengkap = $nama_user;
            include dirname(__DIR__) . '/partials/sidebar.php';
        ?>

        <!-- Overlay untuk mobile -->
        <label class="overlay" for="nav-toggle" aria-hidden="true"></label>

        <!-- Main -->
        <main class="main">
            <header class="topbar" role="banner">
                <div class="topbar-inner">
                    <div class="left">
                        <label class="hamburger" for="nav-toggle" aria-label="Buka menu">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M3 6h18M3 12h18M3 18h18"/></svg>
                        </label>
                        <div>
                            <div class="page-title">
                                <?= $hpp_report ? 'Laporan HPP FIFO' : 'Laporan Pembelian' ?>
                            </div>
                            <div class="greet">Halo, <?= e($nama_user) ?></div>
                        </div>
                    </div>
                </div>
            </header>

            <section class="content">
                <!-- Filter Section -->
                <div class="card">
                    <h3 class="section-title">Filter Laporan</h3>
                    <form method="GET" class="grid grid-4">
                        <div class="form-group">
                            <label for="d1">Dari Tanggal</label>
                            <input type="date" id="d1" name="d1" value="<?= e($dt1->format('Y-m-d')) ?>">
                        </div>
                        <div class="form-group">
                            <label for="d2">Sampai Tanggal</label>
                            <input type="date" id="d2" name="d2" value="<?= e($dt2->format('Y-m-d')) ?>">
                        </div>
                        <?php if($user_role===2): ?>
                        <div class="form-group">
                            <label for="toko">Toko</label>
                            <select id="toko" name="toko">
                                <option value="">Semua Toko</option>
                                <?php foreach($toko_list as $t): ?>
                                    <option value="<?= (int)$t['id_toko'] ?>" <?= $toko_filter===(int)$t['id_toko']?'selected':'' ?>><?= e($t['nama_toko']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <?php else: ?>
                        <div class="form-group">
                            <label for="toko">Toko</label>
                            <input type="text" id="toko" value="<?= e($toko_list[0]['nama_toko']??'-') ?>" readonly>
                        </div>
                        <?php endif; ?>
                        <div class="form-group">
                            <label for="supplier">Supplier</label>
                            <select id="supplier" name="supplier">
                                <option value="">Semua Supplier</option>
                                <?php foreach($supplier_list as $s): ?>
                                    <option value="<?= (int)$s['id_supplier'] ?>" <?= $supp_filter===(int)$s['id_supplier']?'selected':'' ?>><?= e($s['nama_supplier']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="user">Input By</label>
                            <select id="user" name="user">
                                <option value="">Semua User</option>
                                <?php foreach($user_list as $u): ?>
                                    <option value="<?= (int)$u['id_user'] ?>" <?= $user_filter===(int)$u['id_user']?'selected':'' ?>><?= e($u['nama_lengkap']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="q">Pencarian (No Faktur)</label>
                            <input type="text" id="q" name="q" value="<?= e($keyword) ?>" placeholder="Cari no faktur...">
                        </div>
                        <div class="form-group">
                            <label for="hpp_report">Jenis Laporan</label>
                            <select id="hpp_report" name="hpp_report">
                                <option value="0" <?= !$hpp_report ? 'selected' : '' ?>>Laporan Pembelian</option>
                                <option value="1" <?= $hpp_report ? 'selected' : '' ?>>Laporan HPP FIFO</option>
                            </select>
                        </div>
                        <div class="actions" style="grid-column:1/-1;">
                            <button type="submit" class="btn btn-primary">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                    <path d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                                </svg>
                                Terapkan Filter
                            </button>
                            <a class="btn btn-ghost" href="pembelian.php">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                    <path d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                                </svg>
                                Reset
                            </a>
                            <a class="btn btn-success" href="?<?= e(http_build_query(array_merge($_GET,['export'=>'csv']))) ?>">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                    <path d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                                </svg>
                                Export CSV
                            </a>
                            <?php if($hpp_report): ?>
                            <a class="btn btn-warning" href="#" onclick="window.print()">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                    <path d="M6 9V2a2 2 0 012-2h8a2 2 0 012 2v7"/>
                                    <path d="M6 18H4a2 2 0 01-2-2v-5a2 2 0 012-2h16a2 2 0 012 2v5a2 2 0 01-2 2h-2"/>
                                    <path d="M6 14h12v8a2 2 0 01-2 2H8a2 2 0 01-2-2v-8z"/>
                                </svg>
                                Cetak Laporan
                            </a>
                            <?php endif; ?>
                            
                            <!-- Tambahan: Export Analisis Perbandingan Harga -->
                            <a class="btn btn-info" href="?<?= e(http_build_query(array_merge($_GET,['export'=>'price_analysis']))) ?>">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                    <path d="M12 20V10M18 20V4M6 20v-4"/>
                                </svg>
                                Export Analisis Harga
                            </a>
                        </div>
                    </form>
                </div>

                <?php if($hpp_report): ?>
                <!-- Laporan HPP FIFO -->
                <div class="card">
                    <h3 class="section-title">Laporan HPP Berdasarkan FIFO</h3>
                    <div style="background: var(--primary-50); padding: 1rem; border-radius: 12px; border: 1px solid var(--primary-200); margin-bottom:1rem">
                        <small><b>Keterangan:</b> 
                        <br><b>Jumlah Transaksi Pembelian:</b> Berapa kali barang dibeli dalam periode
                        <br><b>Jumlah Transaksi Penjualan:</b> Berapa kali barang terjual dalam periode  
                        <br><b>Jumlah Layer Aktif:</b> Berapa lapis pembelian yang digunakan untuk HPP
                        </small>
                    </div>

                    <?php if(empty($fifoData)): ?>
                        <div style="text-align:center; padding:2rem; color:var(--gray-500)">
                            Tidak ada data penjualan untuk periode yang dipilih.
                        </div>
                    <?php else: ?>
                        <div class="table-wrap">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Barang</th>
                                        <th>Satuan</th>
                                        <th>Layer Pembelian</th>
                                        <th style="text-align:right">Harga Beli</th>
                                        <th style="text-align:right">Qty Dibeli</th>
                                        <th style="text-align:right">Qty Terpakai</th>
                                        <th style="text-align:right">Sisa Stok</th>
                                        <th style="text-align:right">Subtotal HPP</th>
                                        <th style="text-align:right">Total Qty Terjual</th>
                                        <th style="text-align:right">Total HPP</th>
                                        <th style="text-align:right">Total Qty Pembelian</th>
                                        <th style="text-align:center">Jml Transaksi Pembelian</th>
                                        <th style="text-align:center">Jml Transaksi Penjualan</th>
                                        <th style="text-align:center">Jml Layer Aktif</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php 
                                    $total_all_hpp = 0;
                                    $total_all_qty_sold = 0;
                                    $total_all_pembelian = 0;
                                    $total_all_transaksi_pembelian = 0;
                                    $total_all_transaksi_penjualan = 0;
                                    $total_all_layer_aktif = 0;
                                    ?>
                                    <?php foreach($fifoData as $barang_id => $data): ?>
                                        <?php 
                                        $total_all_hpp += $data['total_hpp'];
                                        $total_all_qty_sold += $data['total_qty_sold'];
                                        $total_all_pembelian += $data['total_pembelian'];
                                        $total_all_transaksi_pembelian += $data['jumlah_transaksi_pembelian'];
                                        $total_all_transaksi_penjualan += $data['jumlah_transaksi_penjualan'];
                                        $total_all_layer_aktif += $data['jumlah_layer_aktif'];
                                        ?>
                                        <tr style="background: rgba(16, 185, 129, .08); font-weight: 600;">
                                            <td><?= e($data['nama_barang']) ?></td>
                                            <td><?= e($data['satuan']) ?></td>
                                            <td colspan="6">Detail Layer Pembelian:</td>
                                            <td style="text-align:right"><?= (int)$data['total_qty_sold'] ?></td>
                                            <td style="text-align:right; font-weight:800;"><?= rp($data['total_hpp']) ?></td>
                                            <td style="text-align:right"><?= (int)$data['total_pembelian'] ?></td>
                                            <td style="text-align:center"><?= (int)$data['jumlah_transaksi_pembelian'] ?></td>
                                            <td style="text-align:center"><?= (int)$data['jumlah_transaksi_penjualan'] ?></td>
                                            <td style="text-align:center"><?= (int)$data['jumlah_layer_aktif'] ?></td>
                                        </tr>
                                        <?php if(empty($data['layers'])): ?>
                                            <tr class="layer-row">
                                                <td colspan="14" style="text-align:center; color:var(--gray-500)">
                                                    Tidak ada data pembelian untuk barang ini
                                                </td>
                                            </tr>
                                        <?php else: ?>
                                            <?php foreach($data['layers'] as $layer_key => $layer): ?>
                                                <?php 
                                                $sisa_stok = $layer['qty_purchased'] - $layer['qty_used'];
                                                $sisa_class = $sisa_stok < 0 ? 'trend-up' : ($sisa_stok > 0 ? 'trend-down' : 'trend-stable');
                                                ?>
                                                <tr class="layer-row">
                                                    <td colspan="2"></td>
                                                    <td>
                                                        <div class="layer-info">
                                                            <span class="layer-badge"><?= date('d/m/Y', strtotime($layer['tanggal_pembelian'])) ?></span>
                                                            <?= e($layer['no_faktur']) ?>
                                                        </div>
                                                    </td>
                                                    <td style="text-align:right"><?= rp($layer['harga_beli']) ?></td>
                                                    <td style="text-align:right"><?= (int)$layer['qty_purchased'] ?></td>
                                                    <td style="text-align:right"><?= (int)$layer['qty_used'] ?></td>
                                                    <td style="text-align:right" class="<?= $sisa_class ?>"><?= (int)$sisa_stok ?></td>
                                                    <td style="text-align:right"><?= rp($layer['subtotal_hpp']) ?></td>
                                                    <td colspan="6"></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                        <tr style="border-bottom: 2px solid var(--primary-300);">
                                            <td colspan="14"></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                                <tfoot>
                                    <tr style="background: var(--primary-100); font-weight: 800;">
                                        <td colspan="8" style="text-align:right">Total Keseluruhan:</td>
                                        <td style="text-align:right"><?= $total_all_qty_sold ?></td>
                                        <td style="text-align:right"><?= rp($total_all_hpp) ?></td>
                                        <td style="text-align:right"><?= $total_all_pembelian ?></td>
                                        <td style="text-align:center"><?= $total_all_transaksi_pembelian ?></td>
                                        <td style="text-align:center"><?= $total_all_transaksi_penjualan ?></td>
                                        <td style="text-align:center"><?= $total_all_layer_aktif ?></td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Analisis Perbandingan Harga -->
                <div class="card">
                    <h3 class="section-title">Analisis Perbandingan Harga Beli</h3>
                    <div style="background: var(--primary-50); padding: 1rem; border-radius: 12px; border: 1px solid var(--primary-200); margin-bottom:1rem">
                        <small><b>Keterangan:</b> Analisis ini menunjukkan perbandingan harga beli pertama dan terakhir dalam periode yang dipilih, serta trend perubahannya.</small>
                    </div>

                    <?php if(empty($priceAnalysis)): ?>
                        <div style="text-align:center; padding:2rem; color:var(--gray-500)">
                            Tidak ada data pembelian untuk periode yang dipilih.
                        </div>
                    <?php else: ?>
                        <div class="table-wrap">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Barang</th>
                                        <th>Satuan</th>
                                        <th style="text-align:right">Harga Pertama</th>
                                        <th style="text-align:right">Harga Terakhir</th>
                                        <th style="text-align:right">Selisih</th>
                                        <th style="text-align:center">Perubahan</th>
                                        <th style="text-align:center">Trend</th>
                                        <th style="text-align:center">Jumlah Transaksi Pembelian</th>
                                        <th style="text-align:center">Total Qty Pembelian</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach($priceAnalysis as $analysis): ?>
                                        <tr>
                                            <td><strong><?= e($analysis['nama_barang']) ?></strong></td>
                                            <td><?= e($analysis['satuan']) ?></td>
                                            <td style="text-align:right"><?= rp($analysis['harga_pertama']) ?></td>
                                            <td style="text-align:right"><?= rp($analysis['harga_terakhir']) ?></td>
                                            <td style="text-align:right">
                                                <?php if($analysis['selisih'] != 0): ?>
                                                    <?= rp($analysis['selisih']) ?>
                                                <?php else: ?>
                                                    <span style="color:var(--gray-500)">-</span>
                                                <?php endif; ?>
                                            </td>
                                            <td style="text-align:center">
                                                <?php if($analysis['persentase_perubahan'] != 0): ?>
                                                    <span class="<?= $analysis['persentase_perubahan'] > 0 ? 'trend-up' : 'trend-down' ?>">
                                                        <?= number_format($analysis['persentase_perubahan'], 2) ?>%
                                                    </span>
                                                <?php else: ?>
                                                    <span class="trend-stable">0%</span>
                                                <?php endif; ?>
                                            </td>
                                            <td style="text-align:center">
                                                <span class="<?= 
                                                    $analysis['trend'] === 'NAIK' ? 'trend-up' : 
                                                    ($analysis['trend'] === 'TURUN' ? 'trend-down' : 'trend-stable')
                                                ?>">
                                                    <?= $analysis['trend'] ?>
                                                </span>
                                            </td>
                                            <td style="text-align:center"><?= $analysis['jumlah_transaksi_pembelian'] ?></td>
                                            <td style="text-align:center"><?= $analysis['total_qty_pembelian'] ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>

                <?php else: ?>
                <!-- Laporan Pembelian Biasa -->
                <!-- Summary Section -->
                <div class="summary-grid">
                    <div class="summary-card">
                        <div class="summary-number"><?= (int)$sum['trx'] ?></div>
                        <div class="summary-label">Total Transaksi</div>
                    </div>
                    <div class="summary-card">
                        <div class="summary-number"><?= (int)$sum['total_barang'] ?></div>
                        <div class="summary-label">Total Barang</div>
                    </div>
                    <div class="summary-card">
                        <div class="summary-number"><?= rp($sum['total_harga']) ?></div>
                        <div class="summary-label">Total Nilai</div>
                    </div>
                </div>

                <?php if(!empty($by_supplier)): ?>
                <div class="card">
                    <h3 class="section-title">Top Supplier</h3>
                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>Nama Supplier</th>
                                    <th style="text-align:right">Total Pembelian</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach($by_supplier as $bs): ?>
                                    <tr>
                                        <td><?= e($bs['nama_supplier']) ?></td>
                                        <td style="text-align:right;font-weight:600;"><?= rp($bs['total']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Data Table -->
                <div class="card">
                    <h3 class="section-title">Daftar Pembelian</h3>
                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>Tanggal</th>
                                    <th>No Faktur</th>
                                    <?php if($user_role===2): ?><th>Toko</th><?php endif; ?>
                                    <th>Supplier</th>
                                    <th>Input By</th>
                                    <th style="text-align:right">Total Barang</th>
                                    <th style="text-align:right">Total Harga</th>
                                    <th>Status</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php if(empty($rows)): ?>
                                <tr>
                                    <td colspan="<?= $user_role===2?9:8 ?>" style="text-align:center;color:var(--gray-500);padding:2rem">
                                        Tidak ada data pembelian untuk periode yang dipilih.
                                    </td>
                                </tr>
                            <?php else: foreach($rows as $r): ?>
                                <tr>
                                    <td><?= e(date('d/m/Y', strtotime($r['tanggal_pembelian']))) ?></td>
                                    <td><strong><?= e($r['no_faktur']) ?></strong></td>
                                    <?php if($user_role===2): ?><td><?= e($r['nama_toko']) ?></td><?php endif; ?>
                                    <td><?= e($r['nama_supplier']) ?></td>
                                    <td><?= e($r['input_by']) ?></td>
                                    <td style="text-align:right"><?= (int)$r['total_barang'] ?></td>
                                    <td style="text-align:right;font-weight:600;"><?= rp($r['total_harga']) ?></td>
                                    <td>
                                        <span class="chip <?= strtolower($r['status'])==='completed'?'chip-success':'chip-danger' ?>">
                                            <?= strtoupper(e($r['status'])) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <a class="btn btn-ghost" href="../pembelian/detail.php?id=<?= (int)$r['id_pembelian'] ?>">
                                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                                <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/>
                                                <circle cx="12" cy="12" r="3"/>
                                            </svg>
                                            Detail
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <?php if($totalPages>1): ?>
                    <div class="pagination">
                        <?php 
                        $qs=$_GET; 
                        unset($qs['page']); 
                        $base='?'.http_build_query($qs);
                        for($i=1;$i<=$totalPages;$i++): 
                        ?>
                            <a class="page-link <?= $i===$page?'active':'' ?>" href="<?= $base.'&page='.$i ?>"><?= $i ?></a>
                        <?php endfor; ?>
                    </div>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
            </section>
        </main>
    </div>
</body>
</html>
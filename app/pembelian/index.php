<?php
require_once '../config/database.php';
checkLogin();
checkRole([2, 3]); // Admin perusahaan & admin cabang

$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// ===== Session
$perusahaan_id = (int)($_SESSION['perusahaan_id'] ?? 0);
$toko_id       = (int)($_SESSION['toko_id'] ?? 0);
$user_role     = (int)($_SESSION['role'] ?? 0);
$user_id       = (int)($_SESSION['user_id'] ?? 0);
$nama_user     = $_SESSION['nama_lengkap'] ?? 'User';

// Default markup hanya untuk preview (tidak disimpan)
$defaultMarkup = 30;

/* Helpers */
if (!function_exists('e'))     { function e($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); } }
if (!function_exists('rupiah')){ function rupiah($n){ return 'Rp '.number_format((float)$n,0,',','.'); } }

// PERBAIKAN: Fungsi untuk membersihkan format angka dari pemisah ribuan
function cleanNumber($number) {
    if (is_numeric($number)) return (float)$number;
    
    // Hapus semua karakter non-digit kecuali koma dan titik
    $clean = preg_replace('/[^\d,.-]/', '', (string)$number);
    
    // Jika ada koma sebagai pemisah desimal, ganti dengan titik
    $clean = str_replace(',', '.', $clean);
    
    // Hapus semua titik kecuali yang terakhir (untuk desimal)
    if (substr_count($clean, '.') > 1) {
        $parts = explode('.', $clean);
        $last = array_pop($parts);
        $clean = implode('', $parts) . '.' . $last;
    }
    
    return (float)$clean;
}

// FUNGSI BARU: Ambil harga jual saat ini dari barang
function getCurrentSellingPrice($pdo, $id_barang, $perusahaan_id) {
    $stmt = $pdo->prepare("SELECT harga_jual FROM barang WHERE id_barang = ? AND id_perusahaan = ?");
    $stmt->execute([$id_barang, $perusahaan_id]);
    $result = $stmt->fetchColumn();
    return $result ? (float)$result : 0;
}

// Filter supplier (wajib dipilih sebelum daftar barang tampil)
$supplier_filter = isset($_GET['supplier']) ? (int)$_GET['supplier'] : 0;

/* =========================
 * CREATE (Simpan Pembelian)
 * ========================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['tambah'])) {
    try {
        if (!$perusahaan_id || !$user_id) throw new Exception('Sesi tidak valid.');

        // DEBUG: Lihat data yang diterima
        error_log("=== DEBUG PEMBELIAN ===");
        error_log("Data POST: " . print_r($_POST, true));

        // Toko by role
        if ($user_role === 3) {
            $id_toko_input = $toko_id;
        } else {
            $id_toko_input = (int)($_POST['id_toko'] ?? 0);
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM toko WHERE id_toko = ? AND id_perusahaan = ?");
            $stmt->execute([$id_toko_input, $perusahaan_id]);
            if ($stmt->fetchColumn() == 0) throw new Exception('Toko tidak valid.');
        }

        // Supplier wajib valid & aktif
        $id_supplier = (int)($_POST['id_supplier'] ?? 0);
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM supplier WHERE id_supplier = ? AND id_perusahaan = ? AND status = 'active'");
        $stmt->execute([$id_supplier, $perusahaan_id]);
        if ($stmt->fetchColumn() == 0) throw new Exception('Supplier tidak valid / tidak aktif.');

        // Ambil item
        $barang_items = $_POST['barang'] ?? [];
        if (!is_array($barang_items) || count($barang_items) === 0) throw new Exception('Keranjang kosong.');

        // DEBUG: Lihat data barang
        error_log("Data barang items: " . print_r($barang_items, true));

        // Konsolidasi + validasi
        $consolidated = [];
        $barang_data = []; // Simpan data barang untuk update harga_jual nanti
        
        foreach ($barang_items as $it) {
            $idb = (int)($it['id_barang'] ?? 0);
            $qty = (int)($it['qty'] ?? 0);
            $hb_input = trim($it['harga_beli'] ?? '0');
            $hb = cleanNumber($hb_input);
            
            // CEK HARGA JUAL MANUAL
            $hj_manual = null;
            if (isset($it['harga_jual']) && $it['harga_jual'] !== '') {
                $hj_manual = cleanNumber($it['harga_jual']);
            }
            
            error_log("Barang ID $idb: Qty=$qty, HargaInput='$hb_input', HargaClean=$hb, HJManual=" . ($hj_manual ?? 'NULL'));

            if ($idb <= 0 || $qty <= 0 || $hb <= 0) throw new Exception('Qty/Harga beli harus > 0.');

            if (!isset($consolidated[$idb])) {
                $consolidated[$idb] = ['qty' => 0, 'harga_beli' => $hb, 'harga_jual_manual' => $hj_manual];
                
                // LOGIKA BARU: Tentukan harga jual berdasarkan kondisi harga beli atau input manual
                $harga_jual_sekarang = getCurrentSellingPrice($pdo, $idb, $perusahaan_id);
                $harga_beli_terakhir = 0;
                
                // Ambil harga beli terakhir dari pembelian sebelumnya
                $stmt_hb = $pdo->prepare("
                    SELECT pd.harga_beli 
                    FROM pembelian_detail pd 
                    JOIN pembelian p ON p.id_pembelian = pd.id_pembelian 
                    WHERE pd.id_barang = ? AND p.id_perusahaan = ? 
                    ORDER BY p.tanggal_pembelian DESC, p.id_pembelian DESC 
                    LIMIT 1
                ");
                $stmt_hb->execute([$idb, $perusahaan_id]);
                $harga_beli_terakhir = $stmt_hb->fetchColumn();
                $harga_beli_terakhir = $harga_beli_terakhir ? (float)$harga_beli_terakhir : 0;
                
                error_log("Barang ID $idb: HB sekarang=$hb, HB terakhir=$harga_beli_terakhir, HJ sekarang=$harga_jual_sekarang, HJ Manual=" . ($hj_manual ?? 'NULL'));
                
                // LOGIKA UTAMA: Prioritaskan harga jual manual jika ada input
                if ($hj_manual !== null && $hj_manual > 0) {
                    // Gunakan harga jual manual dari input user
                    $harga_jual_baru = $hj_manual;
                    error_log("Menggunakan HJ MANUAL untuk barang ID $idb: $harga_jual_baru");
                } else if ($harga_beli_terakhir > 0 && $hb > $harga_beli_terakhir) {
                    // Harga beli NAIK - hitung harga jual baru berdasarkan markup
                    $stmt_barang = $pdo->prepare("SELECT persentase_markup FROM barang WHERE id_barang = ? AND id_perusahaan = ?");
                    $stmt_barang->execute([$idb, $perusahaan_id]);
                    $barang_info = $stmt_barang->fetch(PDO::FETCH_ASSOC);
                    
                    $markup = $barang_info['persentase_markup'] ?? $defaultMarkup;
                    $harga_jual_baru = $hb * (1 + ($markup / 100));
                    error_log("Harga beli NAIK - HJ baru: $harga_jual_baru (markup: $markup%)");
                } else {
                    // Harga beli TURUN atau SAMA - pertahankan harga jual sekarang
                    $harga_jual_baru = $harga_jual_sekarang;
                    error_log("Harga beli TURUN/SAMA - HJ tetap: $harga_jual_baru");
                }
                
                // Jika tidak ada harga jual sebelumnya (barang baru), hitung normal
                if ($harga_jual_baru <= 0) {
                    $stmt_barang = $pdo->prepare("SELECT persentase_markup FROM barang WHERE id_barang = ? AND id_perusahaan = ?");
                    $stmt_barang->execute([$idb, $perusahaan_id]);
                    $barang_info = $stmt_barang->fetch(PDO::FETCH_ASSOC);
                    
                    $markup = $barang_info['persentase_markup'] ?? $defaultMarkup;
                    $harga_jual_baru = $hb * (1 + ($markup / 100));
                    error_log("Barang baru - HJ baru: $harga_jual_baru (markup: $markup%)");
                }
                
                $barang_data[$idb] = [
                    'harga_beli' => $hb,
                    'harga_jual' => $harga_jual_baru,
                    'harga_beli_terakhir' => $harga_beli_terakhir
                ];
            }
            $consolidated[$idb]['qty'] += $qty;
            $consolidated[$idb]['harga_beli'] = $hb; // gunakan terakhir
        }

        // Validasi barang milik perusahaan & hitung total
        $stmtB = $pdo->prepare("SELECT COUNT(*) FROM barang WHERE id_barang = ? AND id_perusahaan = ?");
        $total_barang = 0; $total_harga = 0.0;
        foreach ($consolidated as $idb => $row) {
            $stmtB->execute([$idb, $perusahaan_id]);
            if ($stmtB->fetchColumn() == 0) throw new Exception('Barang tidak valid.');
            $total_barang += (int)$row['qty'];
            $total_harga  += ((int)$row['qty'] * (float)$row['harga_beli']);
        }
        if ($total_barang <= 0) throw new Exception('Total barang tidak boleh nol.');

        $pdo->beginTransaction();

        // Generate no_faktur harian
        $prefix = 'FAK-'.date('Ymd').'-';
        $stmt = $pdo->prepare("SELECT no_faktur FROM pembelian WHERE id_perusahaan = ? AND no_faktur LIKE ? ORDER BY id_pembelian DESC LIMIT 1");
        $stmt->execute([$perusahaan_id, $prefix.'%']);
        $last = $stmt->fetchColumn();
        $counter = $last ? ((int)substr($last, strlen($prefix)) + 1) : 1;
        $no_faktur = $prefix . str_pad((string)$counter, 4, '0', STR_PAD_LEFT);

        // Insert header
        $tanggal_pembelian = $_POST['tanggal_pembelian'] ?? date('Y-m-d');
        $catatan = trim($_POST['catatan'] ?? '') ?: null;
        $stmt = $pdo->prepare("
            INSERT INTO pembelian
            (id_perusahaan, id_toko, id_supplier, no_faktur, tanggal_pembelian, total_barang, total_harga, status, catatan, created_by)
            VALUES (?,?,?,?,?,?,?,?,?,?)
        ");
        $stmt->execute([
            $perusahaan_id, $id_toko_input, $id_supplier, $no_faktur, $tanggal_pembelian,
            $total_barang, $total_harga, 'completed', $catatan, $user_id
        ]);
        $id_pembelian = (int)$pdo->lastInsertId();

        // Insert detail (stok naik via trigger AFTER INSERT)
        $stmtD = $pdo->prepare("INSERT INTO pembelian_detail (id_pembelian, id_barang, qty, harga_beli, subtotal) VALUES (?,?,?,?,?)");
        
        // PERBAIKAN: Update harga_beli dan harga_jual di tabel barang dengan logika baru
        $stmtUpdateHarga = $pdo->prepare("UPDATE barang SET harga_beli = ?, harga_jual = ? WHERE id_barang = ? AND id_perusahaan = ?");
        
        foreach ($consolidated as $idb => $row) {
            $qty = (int)$row['qty']; 
            $hb = (float)$row['harga_beli'];
            $stmtD->execute([$id_pembelian, $idb, $qty, $hb, $qty*$hb]);
            
            // UPDATE HARGA DI BARANG - DENGAN LOGIKA BARU
            if (isset($barang_data[$idb])) {
                $harga_jual = $barang_data[$idb]['harga_jual'];
                $stmtUpdateHarga->execute([$hb, $harga_jual, $idb, $perusahaan_id]);
                error_log("Update harga barang ID $idb: HB=$hb, HJ=$harga_jual");
            }
            
            error_log("Insert detail: Barang ID $idb, Qty=$qty, HargaBeli=$hb, Subtotal=" . ($qty*$hb));
        }

        $pdo->commit();
        header('Location: index.php?success=1&supplier='.urlencode($id_supplier));
        exit();
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $error = $e->getMessage();
        error_log("Error pembelian: " . $e->getMessage());
    }
}

/* =========== Dropdowns =========== */
$stmt = $pdo->prepare("SELECT * FROM supplier WHERE id_perusahaan = ? AND status='active' ORDER BY nama_supplier");
$stmt->execute([$perusahaan_id]);
$supplier = $stmt->fetchAll(PDO::FETCH_ASSOC);

if ($user_role === 2) {
    $stmt = $pdo->prepare("SELECT * FROM toko WHERE id_perusahaan = ? ORDER BY nama_toko");
    $stmt->execute([$perusahaan_id]);
    $toko_list = $stmt->fetchAll(PDO::FETCH_ASSOC);
} else {
    $stmt = $pdo->prepare("SELECT * FROM toko WHERE id_toko = ? ORDER BY nama_toko");
    $stmt->execute([$toko_id]);
    $toko_list = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/* ===== Daftar Barang setelah pilih supplier ===== */
// Agregasi stok by role
if ($user_role === 3 && $toko_id) {
    $stokAggSql = "SELECT s.id_barang, SUM(s.stok_akhir) AS total_stok FROM stok s WHERE s.id_toko = :tid GROUP BY s.id_barang";
    $stokParams = [':tid' => $toko_id];
} else {
    $stokAggSql = "
        SELECT s.id_barang, SUM(s.stok_akhir) AS total_stok
        FROM stok s 
        JOIN toko tk ON tk.id_toko = s.id_toko
        WHERE tk.id_perusahaan = :pid 
        GROUP BY s.id_barang
    ";
    $stokParams = [':pid' => $perusahaan_id];
}

$barang = [];
if ($supplier_filter > 0) {
    // PERBAIKAN UTAMA: Filter barang berdasarkan toko yang dipilih
    if ($user_role === 3) {
        // Admin cabang: hanya lihat barang untuk tokonya
        $sqlBarang = "
            SELECT 
                b.id_barang, 
                b.nama_barang, 
                b.id_supplier, 
                b.harga_jual AS harga_jual_sekarang,
                COALESCE(b.persentase_markup, :default_markup) AS persentase_markup, 
                sat.nama_satuan,
                COALESCE(st.total_stok, 0) AS total_stok, 
                lp.harga_beli_terakhir
            FROM barang b
            JOIN satuan sat ON sat.id_satuan = b.id_satuan
            LEFT JOIN ($stokAggSql) st ON st.id_barang = b.id_barang
            LEFT JOIN (
                SELECT pd.id_barang, pd.harga_beli AS harga_beli_terakhir
                FROM pembelian_detail pd
                JOIN pembelian p ON p.id_pembelian = pd.id_pembelian
                WHERE p.id_perusahaan = :pid_b
                AND (pd.id_barang, p.tanggal_pembelian, p.id_pembelian) IN (
                    SELECT pd2.id_barang, MAX(p2.tanggal_pembelian), MAX(p2.id_pembelian)
                    FROM pembelian_detail pd2
                    JOIN pembelian p2 ON p2.id_pembelian = pd2.id_pembelian
                    WHERE p2.id_perusahaan = :pid_b
                    GROUP BY pd2.id_barang
                )
            ) lp ON lp.id_barang = b.id_barang
            WHERE b.id_perusahaan = :pid_b 
            AND b.status = 'active' 
            AND b.id_supplier = :sid
            AND (b.id_toko = :toko_id OR b.id_toko IS NULL)
            ORDER BY b.nama_barang
        ";
        
        $paramsBarang = array_merge(
            $stokParams, 
            [
                ':pid_b' => $perusahaan_id, 
                ':sid' => $supplier_filter,
                ':default_markup' => $defaultMarkup,
                ':toko_id' => $toko_id
            ]
        );
    } else {
        // Admin perusahaan: lihat semua barang perusahaan
        $sqlBarang = "
            SELECT 
                b.id_barang, 
                b.nama_barang, 
                b.id_supplier, 
                b.harga_jual AS harga_jual_sekarang,
                COALESCE(b.persentase_markup, :default_markup) AS persentase_markup, 
                sat.nama_satuan,
                COALESCE(st.total_stok, 0) AS total_stok, 
                lp.harga_beli_terakhir
            FROM barang b
            JOIN satuan sat ON sat.id_satuan = b.id_satuan
            LEFT JOIN ($stokAggSql) st ON st.id_barang = b.id_barang
            LEFT JOIN (
                SELECT pd.id_barang, pd.harga_beli AS harga_beli_terakhir
                FROM pembelian_detail pd
                JOIN pembelian p ON p.id_pembelian = pd.id_pembelian
                WHERE p.id_perusahaan = :pid_b
                AND (pd.id_barang, p.tanggal_pembelian, p.id_pembelian) IN (
                    SELECT pd2.id_barang, MAX(p2.tanggal_pembelian), MAX(p2.id_pembelian)
                    FROM pembelian_detail pd2
                    JOIN pembelian p2 ON p2.id_pembelian = pd2.id_pembelian
                    WHERE p2.id_perusahaan = :pid_b
                    GROUP BY pd2.id_barang
                )
            ) lp ON lp.id_barang = b.id_barang
            WHERE b.id_perusahaan = :pid_b 
            AND b.status = 'active' 
            AND b.id_supplier = :sid
            ORDER BY b.nama_barang
        ";
        
        $paramsBarang = array_merge(
            $stokParams, 
            [
                ':pid_b' => $perusahaan_id, 
                ':sid' => $supplier_filter,
                ':default_markup' => $defaultMarkup
            ]
        );
    }
    
    $stmt = $pdo->prepare($sqlBarang);
    $stmt->execute($paramsBarang);
    $barang = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// ===== Riwayat Pembelian
if ($user_role === 2) {
    $stmt = $pdo->prepare("
        SELECT p.*, t.nama_toko, s.nama_supplier, u.nama_lengkap AS created_by_name
        FROM pembelian p
        JOIN toko t ON t.id_toko = p.id_toko
        JOIN supplier s ON s.id_supplier = p.id_supplier
        JOIN users u ON u.id_user = p.created_by
        WHERE p.id_perusahaan = ?
        ORDER BY p.tanggal_pembelian DESC, p.id_pembelian DESC
    ");
    $stmt->execute([$perusahaan_id]);
} else {
    $stmt = $pdo->prepare("
        SELECT p.*, t.nama_toko, s.nama_supplier, u.nama_lengkap AS created_by_name
        FROM pembelian p
        JOIN toko t ON t.id_toko = p.id_toko
        JOIN supplier s ON s.id_supplier = p.id_supplier
        JOIN users u ON u.id_user = p.created_by
        WHERE p.id_perusahaan = ? AND p.id_toko = ?
        ORDER BY p.tanggal_pembelian DESC, p.id_pembelian DESC
    ");
    $stmt->execute([$perusahaan_id, $toko_id]);
}
$pembelian = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>Manajemen Pembelian</title>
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

        /* ===== Sidebar (pakai partial) ===== */
        .sidebar{
            width: 280px;
            position: fixed; inset: 0 auto 0 0;
            background: var(--sb-bg);
            backdrop-filter: blur(20px); -webkit-backdrop-filter: blur(20px);
            color: var(--gray-800);
            border-right: 1px solid var(--sb-border);
            box-shadow: var(--sb-shadow);
            overflow-y:auto; z-index:60;
        }

        .main{flex:1; min-height:100vh; margin-left:280px; display:flex; flex-direction:column;}
        .topbar{position:sticky; top:0; z-index:50; background:transparent;}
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

        .card{
            background: var(--card-bg);
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
            border:1px solid var(--card-border);
            border-radius:20px;
            padding:24px;
            box-shadow: var(--card-shadow);
            position:relative; overflow:hidden; margin-bottom:20px;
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
            margin:0
        }

        .grid-2{display:grid; grid-template-columns:1fr 1fr; gap:14px}
        .grid-3{display:grid; grid-template-columns:1fr 1fr 1fr; gap:14px}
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
            background: rgba(255,255,255,0.95);
        }
        textarea{resize:vertical; min-height:80px}
        small{font-size:.78rem;color:var(--gray-500)}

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
            transition:.2s;
        }
        .btn-success{background:var(--primary-500); color:#fff}
        .btn-success:hover{background:var(--primary-600); transform:translateY(-1px)}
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

        .table-wrap{
            border:1px solid var(--card-border); 
            border-radius:20px; 
            overflow:hidden; 
            background: var(--card-bg); 
            box-shadow: var(--card-shadow);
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

        .alert{
            border:1px solid; 
            padding:1rem; 
            border-radius:12px; 
            margin-bottom:1rem; 
            display:flex; 
            align-items:center; 
            gap:.75rem; 
            background:#ecfeff; 
            border-color:#bae6fd; 
            color:#075985;
        }
        .alert-error{
            background:#fef2f2; 
            border-color:#fecaca; 
            color:#dc2626;
        }
        .close{
            margin-left:auto; 
            cursor:pointer; 
            opacity:.6; 
            padding:.25rem; 
            border-radius:6px;
        }
        .close:hover{
            opacity:1; 
            background:rgba(5, 150, 105, .08);
        }

        .barang-grid{display:grid; grid-template-columns:repeat(auto-fill,minmax(260px,1fr)); gap:12px}
        .barang-item{
            border:1px solid var(--gray-200); 
            border-radius:12px; 
            padding:12px; 
            background:#fff; 
            cursor:pointer;
            transition: all 0.2s ease;
        }
        .barang-item:hover{
            background:var(--primary-50); 
            border-color:var(--primary-200);
            transform: translateY(-2px);
        }

        /* Input harga dengan format ribuan */
        .currency-input {
            text-align: right;
            font-family: monospace;
            width: 120px !important;
            padding: 8px 12px !important;
            border: 1px solid var(--gray-300) !important;
            border-radius: 8px !important;
            background: white !important;
            transition: all 0.2s ease !important;
        }
        .currency-input:focus {
            border-color: var(--primary-400) !important;
            box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.1) !important;
            background: rgba(255, 255, 255, 0.95) !important;
        }
        .currency-input::placeholder {
            text-align: left;
            font-family: inherit;
            color: var(--gray-400);
        }

        /* Style untuk input number juga konsisten */
        input[type="number"] {
            padding: 8px 12px !important;
            border: 1px solid var(--gray-300) !important;
            border-radius: 8px !important;
            background: white !important;
            transition: all 0.2s ease !important;
        }
        input[type="number"]:focus {
            border-color: var(--primary-400) !important;
            box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.1) !important;
        }

        /* Responsive & overlay */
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
            .grid-2,.grid-3{grid-template-columns:1fr}
            .barang-grid{grid-template-columns:1fr}
            table{display:block; overflow-x:auto}
            .currency-input{width: 100px !important;}
        }
        @media (min-width:769px) and (max-width:1024px){
            .sidebar{width:260px}
            .main{margin-left:260px}
        }
        @keyframes fadeIn{from{opacity:0; transform:translateY(10px)} to{opacity:1; transform:translateY(0)}}
        .content > *{animation: fadeIn .5s ease-out}
        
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
            background:linear-gradient(135deg,var(--primary-600),var(--primary-800));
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

    </style>
</head>
<body>
    <!-- Toggle untuk sidebar di mobile -->
    <input type="checkbox" id="nav-toggle" class="nav-toggle" />

    <div class="app">
        <?php
            // Sidebar partial agar seragam
            $BASE_PATH   = '../';
            $ACTIVE_MENU = 'pembelian';
            include dirname(__DIR__) . '/partials/sidebar.php';
        ?>

        <!-- Overlay mobile -->
        <label class="overlay" for="nav-toggle" aria-hidden="true"></label>

        <!-- Main -->
        <main class="main">
            <header class="topbar" role="banner">
                <div class="topbar-inner">
                    <div class="left">
                        <label class="hamburger" for="nav-toggle" aria-label="Buka menu">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                <path d="M3 6h18M3 12h18M3 18h18"/>
                            </svg>
                        </label>
                        <div>
                            <div class="page-title">Manajemen Pembelian</div>
                            <div class="greet">Halo, <?= e($nama_user) ?></div>
                        </div>
                    </div>
                    <div>
                        <a class="btn btn-ghost" href="../dashboard.php">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                <path d="M15 18l-6-6 6-6"/>
                            </svg>
                            Kembali
                        </a>
                    </div>
                </div>
            </header>

            <section class="content">
                <?php if (isset($_GET['success'])): ?>
                    <div class="alert">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                            <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/>
                            <path d="M22 4L12 14.01l-3-3"/>
                        </svg>
                        Pembelian tersimpan.
                        <span class="close" onclick="this.closest('.alert').remove()">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                <path d="M18 6L6 18M6 6l12 12"/>
                            </svg>
                        </span>
                    </div>
                <?php endif; ?>
                <?php if (!empty($error)): ?>
                    <div class="alert alert-error">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                            <path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/>
                            <path d="M12 9v4"/>
                            <path d="M12 17h.01"/>
                        </svg>
                        <?= e($error) ?>
                        <span class="close" onclick="this.closest('.alert').remove()">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                <path d="M18 6L6 18M6 6l12 12"/>
                            </svg>
                        </span>
                    </div>
                <?php endif; ?>

                <!-- Form Pembelian -->
                <div class="card">
                    <h3 class="section-title">Tambah Pembelian</h3>
                    <div style="background: var(--primary-50); padding: 1rem; border-radius: 12px; border: 1px solid var(--primary-200); margin-bottom:1rem">
                        <small><b>Catatan:</b> Harga beli bisa diinput dengan format ribuan (contoh: 55.000 atau 55000). 
                        <b>LOGIKA HARGA JUAL:</b> Harga jual akan tetap jika harga beli turun, dan naik jika harga beli naik. 
                        <b>HARGA JUAL MANUAL:</b> Bisa diinput manual untuk override harga jual otomatis.</small>
                    </div>

                    <form method="POST" id="form-pembelian" onsubmit="return validateBeforeSubmit()">
                        <input type="hidden" name="tambah" value="1">

                        <div class="grid-3">
                            <div class="form-group">
                                <label for="tanggal_pembelian">Tanggal</label>
                                <input type="date" id="tanggal_pembelian" name="tanggal_pembelian" value="<?= e(date('Y-m-d')) ?>" required>
                            </div>
                            <div class="form-group">
                                <label for="id_toko">Toko</label>
                                <select id="id_toko" name="id_toko" <?= ($user_role===3?'disabled':'') ?> required>
                                    <?php foreach ($toko_list as $t): ?>
                                        <option value="<?= (int)$t['id_toko'] ?>" <?= ((int)$t['id_toko']===$toko_id?'selected':'') ?>>
                                            <?= e($t['nama_toko']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <?php if ($user_role===3): ?><input type="hidden" name="id_toko" value="<?= (int)$toko_id ?>"><?php endif; ?>
                            </div>
                            <div class="form-group">
                                <label for="id_supplier">Supplier</label>
                                <select id="id_supplier" name="id_supplier" required onchange="filterBySupplier(this.value)">
                                    <option value="">- Pilih Supplier -</option>
                                    <?php foreach ($supplier as $s): ?>
                                        <option value="<?= (int)$s['id_supplier'] ?>" <?= ((int)$s['id_supplier']===$supplier_filter?'selected':'') ?>>
                                            <?= e($s['nama_supplier']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>

                        <div class="form-group" style="margin-top:10px">
                            <label for="catatan">Catatan</label>
                            <textarea id="catatan" name="catatan" rows="2" placeholder="Opsional"></textarea>
                        </div>

                        <h4 style="margin: 16px 0 8px">1) Pilih Barang (muncul setelah pilih supplier)</h4>
                        <?php if ($supplier_filter <= 0): ?>
                            <div style="background: var(--primary-50); padding:.75rem 1rem; border:1px solid var(--primary-200); border-radius:12px; color:var(--primary-800)">
                                Pilih supplier terlebih dahulu untuk menampilkan daftar barang.
                            </div>
                        <?php else: ?>
                            <div style="background: var(--primary-50); padding:.75rem 1rem; border:1px solid var(--primary-200); border-radius:12px; color:var(--primary-800); margin-bottom:10px">
                                <small>
                                    <b>Info:</b> Menampilkan barang untuk <?= e($user_role === 3 ? 'toko ini' : 'semua toko') ?> dengan supplier yang dipilih.
                                    <?php if ($user_role === 3): ?>
                                        <br>Barang global perusahaan juga ditampilkan.
                                    <?php endif; ?>
                                </small>
                            </div>
                        <?php endif; ?>

                        <div class="barang-grid" style="margin-top:10px">
                            <?php foreach ($barang as $it): 
                                $hb_last = $it['harga_beli_terakhir'] !== null ? (float)$it['harga_beli_terakhir'] : 0.0;
                                $hj_sekarang = $it['harga_jual_sekarang'] !== null ? (float)$it['harga_jual_sekarang'] : 0.0;
                                $mk      = ($it['persentase_markup'] ?? null) !== null ? (float)$it['persentase_markup'] : (float)$defaultMarkup;
                                $hj_prev = $hb_last>0 ? round($hb_last*(1+$mk/100),0) : 0;
                            ?>
                                <div class="barang-item"
                                     data-id="<?= (int)$it['id_barang'] ?>"
                                     data-nama="<?= e($it['nama_barang']) ?>"
                                     data-satuan="<?= e($it['nama_satuan']) ?>"
                                     data-hblast="<?= $hb_last ?>"
                                     data-hjsekarang="<?= $hj_sekarang ?>"
                                     data-mk="<?= $mk ?>"
                                     onclick="addItemFromCard(this)">
                                    <b><?= e($it['nama_barang']) ?></b><br>
                                    <small>Stok: <?= (int)$it['total_stok'] ?> <?= e($it['nama_satuan']) ?></small><br>
                                    <small>HB terakhir: <?= $hb_last>0?rupiah($hb_last):'-' ?></small><br>
                                    <small>HJ sekarang: <?= $hj_sekarang>0?rupiah($hj_sekarang):'-' ?></small>
                                </div>
                            <?php endforeach; ?>
                        </div>

                        <h4 style="margin: 16px 0 8px">2) Keranjang Pembelian</h4>
                        <div id="cart-wrap" style="background: var(--primary-50); padding:1rem; border:1px solid var(--primary-200); border-radius:12px; color:var(--primary-800)">Belum ada item. Klik kartu barang untuk menambah.</div>
                        <div id="cart-table" style="display:none">
                            <div class="table-wrap">
                                <table>
                                    <thead>
                                        <tr>
                                            <th>Barang</th>
                                            <th>Satuan</th>
                                            <th>Harga Beli (wajib)</th>
                                            <th>Markup (%)</th>
                                            <th>Harga Jual</th>
                                            <th>Qty</th>
                                            <th>Subtotal</th>
                                            <th>Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody id="cart-body"></tbody>
                                    <tfoot>
                                        <tr>
                                            <th colspan="5" style="text-align:right">Total</th>
                                            <th><input type="number" id="total_barang" name="total_barang" value="0" readonly style="border:none;background:transparent;font-weight:bold"></th>
                                            <th><input type="text" id="total_harga"  name="total_harga"  value="0" readonly style="border:none;background:transparent;font-weight:bold;text-align:right"></th>
                                            <th></th>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>
                        </div>

                        <div id="cart-hidden-inputs"></div>

                        <div style="margin-top:1rem">
                            <button type="submit" class="btn btn-success">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                    <path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/>
                                    <polyline points="17 21 17 13 7 13 7 21"/>
                                    <polyline points="7 3 7 8 15 8"/>
                                </svg>
                                Simpan Pembelian
                            </button>
                        </div>
                    </form>
                </div>

                <!-- Riwayat Pembelian -->
                <div class="card">
                    <h3 class="section-title">Riwayat Pembelian</h3>
                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>No Faktur</th>
                                    <th>Tanggal</th>
                                    <?php if ($user_role===2): ?><th>Toko</th><?php endif; ?>
                                    <th>Supplier</th>
                                    <th>Total Barang</th>
                                    <th>Total Harga</th>
                                    <th>Input By</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($pembelian as $p): ?>
                                    <tr>
                                        <td><strong><?= e($p['no_faktur']) ?></strong></td>
                                        <td><?= e(date('d/m/Y', strtotime($p['tanggal_pembelian']))) ?></td>
                                        <?php if ($user_role===2): ?><td><?= e($p['nama_toko']) ?></td><?php endif; ?>
                                        <td><?= e($p['nama_supplier']) ?></td>
                                        <td><?= (int)$p['total_barang'] ?></td>
                                        <td><?= rupiah($p['total_harga']) ?></td>
                                        <td><?= e($p['created_by_name']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                <?php if (empty($pembelian)): ?>
                                    <tr>
                                        <td colspan="<?= $user_role===2?7:6 ?>" style="text-align:center;color:var(--gray-500);padding:2rem">
                                            Belum ada data.
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>
        </main>
    </div>

    <script>
    // === JS asli kamu: logika keranjang & validasi ===
    let cart = []; // {id, nama, satuan, hb, mk, hj, hjDisplay, hjManual, qty, subtotal, hbLast, hjSekarang}

    function filterBySupplier(val){
        if (val) {
            const params = new URLSearchParams(window.location.search);
            params.set('supplier', val);
            window.location.href = 'index.php?' + params.toString();
        }
    }

    function addItemFromCard(el){
        const id  = parseInt(el.dataset.id,10);
        const nm  = el.dataset.nama || '';
        const sat = el.dataset.satuan || '';
        const hbL = parseFloat(el.dataset.hblast) || 0;
        const hjS = parseFloat(el.dataset.hjsekarang) || 0;
        const mk  = parseFloat(el.dataset.mk) || 0;

        const exist = cart.find(i => i.id === id);
        if (exist){
            exist.qty++;
            exist.subtotal = exist.qty * (parseFloat(cleanCurrency(exist.hb)) || 0);
        } else {
            // Format harga jual untuk tampilan awal
            const hjDisplay = hjS > 0 ? formatCurrencyInput(hjS.toString()) : '';
            
            cart.push({ 
                id, 
                nama: nm, 
                satuan: sat, 
                hb: hbL > 0 ? formatCurrencyInput(hbL.toString()) : '', 
                mk, 
                hj: hjS, // Nilai numerik untuk perhitungan
                hjDisplay: hjDisplay, // Nilai yang diformat untuk tampilan
                hjManual: false, // Flag apakah HJ diinput manual
                qty: 1, 
                subtotal: 0, 
                hbLast: hbL,
                hjSekarang: hjS
            });
        }
        renderCart();
    }

    function removeItem(idx){
        cart.splice(idx,1);
        renderCart();
    }

    // Format input harga dengan pemisah ribuan
    function formatCurrencyInput(value) {
        // Hapus semua karakter selain angka
        let cleanValue = value.replace(/[^\d]/g, '');
        
        // Format dengan pemisah ribuan
        if (cleanValue.length > 0) {
            return parseInt(cleanValue, 10).toLocaleString('id-ID');
        }
        
        return '';
    }

    // Bersihkan format sebelum perhitungan
    function cleanCurrency(value) {
        return value.replace(/[^\d]/g, '');
    }

    function updateHB(idx, val){
        const it = cart[idx];
        // Format input dengan pemisah ribuan
        const formattedValue = formatCurrencyInput(val);
        it.hb = formattedValue;
        
        // Reset flag manual jika harga beli diubah
        it.hjManual = false;
        
        // Hitung dengan nilai yang sudah dibersihkan
        const cleanValue = cleanCurrency(formattedValue);
        const hb = parseFloat(cleanValue);
        calcDerived(it, hb);
        renderCart();
    }

    function updateMK(idx, val){
        const it = cart[idx];
        const mk = parseFloat(val);
        it.mk = isNaN(mk) ? 0 : mk;
        
        // Reset flag manual jika markup diubah
        it.hjManual = false;
        
        const cleanHB = cleanCurrency(it.hb);
        const hb = parseFloat(cleanHB);
        calcDerived(it, hb);
        renderCart();
    }

    // FUNGSI BARU: Update harga jual manual
    function updateHJ(idx, val) {
        const it = cart[idx];
        // Format input dengan pemisah ribuan
        const formattedValue = formatCurrencyInput(val);
        
        // Simpan nilai yang sudah diformat untuk tampilan
        it.hjDisplay = formattedValue;
        
        // Untuk perhitungan, gunakan nilai yang dibersihkan
        const cleanValue = cleanCurrency(formattedValue);
        const hj = parseFloat(cleanValue);
        
        if (!isNaN(hj) && hj > 0) {
            it.hj = hj;
            it.hjManual = true; // Set flag bahwa HJ diinput manual
            
            // Hitung markup berdasarkan harga beli dan harga jual baru
            const cleanHB = cleanCurrency(it.hb);
            const hbNum = parseFloat(cleanHB);
            
            if (!isNaN(hbNum) && hbNum > 0) {
                const markup = ((hj - hbNum) / hbNum) * 100;
                it.mk = Math.round(markup * 100) / 100; // Bulatkan 2 desimal
            }
        } else {
            it.hjManual = false;
        }
        
        renderCart();
    }

    function updateQty(idx, val){
        const it = cart[idx];
        const q = parseInt(val,10);
        it.qty = isNaN(q) || q<1 ? 1 : q;
        
        // Hitung ulang dengan harga beli yang sudah diformat
        const cleanHB = cleanCurrency(it.hb);
        const hb = parseFloat(cleanHB);
        calcDerived(it, hb);
        renderCart();
    }

    // LOGIKA BARU: Harga jual hanya naik jika harga beli naik, atau gunakan manual
    function calcDerived(it, hbNum = null){
        if (hbNum === null) {
            const cleanHB = cleanCurrency(it.hb);
            hbNum = parseFloat(cleanHB);
        }
        
        const mkNum = parseFloat(it.mk) || 0;
        
        if (!isNaN(hbNum) && hbNum > 0) {
            // Jika harga jual sudah diinput manual, pertahankan nilai tersebut
            if (it.hjManual && it.hj > 0) {
                // Hitung markup berdasarkan harga jual manual
                const markup = ((it.hj - hbNum) / hbNum) * 100;
                it.mk = Math.round(markup * 100) / 100;
            } else {
                // LOGIKA OTOMATIS: Harga jual hanya naik jika harga beli naik
                const hbLast = parseFloat(it.hbLast) || 0;
                const hjSekarang = parseFloat(it.hjSekarang) || 0;
                
                if (hbNum > hbLast && hbLast > 0) {
                    // Harga beli NAIK - hitung harga jual baru berdasarkan markup
                    it.hj = Math.round(hbNum * (1 + mkNum / 100));
                    it.hjManual = false;
                } else {
                    // Harga beli TURUN atau SAMA - pertahankan harga jual sekarang
                    it.hj = hjSekarang > 0 ? hjSekarang : Math.round(hbNum * (1 + mkNum / 100));
                    it.hjManual = false;
                }
                
                // Update display value
                it.hjDisplay = it.hj > 0 ? formatCurrencyInput(it.hj.toString()) : '';
            }
            
            it.subtotal = it.qty * hbNum;
        } else {
            it.hj = 0;
            it.hjDisplay = '';
            it.subtotal = 0;
        }
    }

    function renderCart(){
        const wrap = document.getElementById('cart-wrap');
        const tbl  = document.getElementById('cart-table');
        const body = document.getElementById('cart-body');
        const hidd = document.getElementById('cart-hidden-inputs');
        const tBarang = document.getElementById('total_barang');
        const tHarga  = document.getElementById('total_harga');

        if (cart.length === 0){
            wrap.style.display='block';
            tbl.style.display='none';
            wrap.textContent='Belum ada item. Klik kartu barang untuk menambah.';
            hidd.innerHTML=''; 
            tBarang.value=0; 
            tHarga.value='0';
            return;
        }

        wrap.style.display='none';
        tbl.style.display='block';

        body.innerHTML=''; 
        hidd.innerHTML=''; // Clear dulu semua hidden inputs
        let tb=0, th=0;

        cart.forEach((it, idx) => {
            tb += it.qty;
            th += it.subtotal;

            // Tentukan nilai yang akan ditampilkan di input HJ
            const hjValue = it.hjDisplay || (it.hj > 0 ? formatCurrencyInput(it.hj.toString()) : '');

            const tr = document.createElement('tr');
            tr.innerHTML = `
                <td>
                    <b>${it.nama}</b><br>
                    <small style="color:var(--gray-500)">
                        HB terakhir: ${it.hbLast > 0 ? formatRp(it.hbLast) : '-'}
                        ${it.hjSekarang > 0 ? `<br>HJ sekarang: ${formatRp(it.hjSekarang)}` : ''}
                    </small>
                </td>
                <td>${it.satuan}</td>
                <td>
                    <input type="text" 
                           class="currency-input"
                           value="${it.hb}" 
                           placeholder="wajib"
                           oninput="updateHB(${idx}, this.value)" 
                           style="width:120px">
                </td>
                <td>
                    <input type="number" 
                           step="0.01" 
                           value="${it.mk}" 
                           oninput="updateMK(${idx}, this.value)" 
                           style="width:90px"
                           title="Markup percentage">
                </td>
                <td>
                    <input type="text" 
                           class="currency-input"
                           value="${hjValue}" 
                           placeholder="otomatis"
                           oninput="updateHJ(${idx}, this.value)"
                           onfocus="this.closest('tr').querySelector('small')?.remove()"
                           style="width:120px">
                </td>
                <td>
                    <input type="number" 
                           min="1" 
                           value="${it.qty}" 
                           oninput="updateQty(${idx}, this.value)" 
                           style="width:80px">
                </td>
                <td>${it.subtotal > 0 ? formatRp(it.subtotal) : '-'}</td>
                <td>
                    <button type="button" class="btn btn-ghost" onclick="removeItem(${idx})">Hapus</button>
                </td>
            `;
            body.appendChild(tr);

            // Simpan data untuk form submission
            const cleanHB = cleanCurrency(it.hb);
            const hbNum = parseFloat(cleanHB);
            const hjNum = it.hj; // Sudah dalam format numerik
            
            if (!isNaN(hbNum) && hbNum > 0 && it.qty > 0) {
                const hiddenInputs = `
                    <input type="hidden" name="barang[${idx}][id_barang]" value="${it.id}">
                    <input type="hidden" name="barang[${idx}][qty]" value="${it.qty}">
                    <input type="hidden" name="barang[${idx}][harga_beli]" value="${cleanHB}">
                    <input type="hidden" name="barang[${idx}][harga_jual]" value="${hjNum}">
                `;
                hidd.innerHTML += hiddenInputs;
            }
        });

        tBarang.value = tb;
        tHarga.value = formatRp(th);
    }

    function formatRp(n){ 
        const num = parseFloat(n) || 0;
        return 'Rp ' + num.toLocaleString('id-ID');
    }

    function validateBeforeSubmit(){
        if (cart.length===0){ 
            alert('Keranjang kosong.'); 
            return false; 
        }
        
        // Pastikan hidden inputs sudah ter-update
        renderCart(); // Pindahkan ke sini untuk memastikan data tersinkronisasi
        
        let hasError = false;
        for (const it of cart){
            const cleanHB = cleanCurrency(it.hb);
            const hbNum = parseFloat(cleanHB);
            
            if (it.hb === '' || isNaN(hbNum) || hbNum <= 0){ 
                alert(`Harga Beli untuk "${it.nama}" harus > 0.`); 
                hasError = true;
            }
            if (!(parseInt(it.qty,10)>0)){ 
                alert(`Qty untuk "${it.nama}" harus > 0.`); 
                hasError = true;
            }
        }
        
        if (hasError) return false;
        
        // Final render untuk memastikan data tersimpan dengan benar 
        renderCart();
        
        // Debug: lihat data yang akan dikirim
        console.log("Data yang akan dikirim:", document.getElementById('cart-hidden-inputs').innerHTML);
        
        return true;
    }

    // Auto-format input harga saat halaman dimuat
    document.addEventListener('DOMContentLoaded', function() {
        // Format semua input harga beli yang sudah ada nilai
        const hargaInputs = document.querySelectorAll('.currency-input');
        hargaInputs.forEach(input => {
            if (input.value && input.value !== '0') {
                input.value = formatCurrencyInput(input.value);
            }
        });
    });
    </script>
</body>
</html>
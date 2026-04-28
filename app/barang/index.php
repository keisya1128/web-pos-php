<?php
require_once '../config/database.php';
checkLogin();
// Modifikasi: Kasir (role 4) juga bisa akses, tapi hanya view
checkRole([2, 3, 4]); // Admin perusahaan, admin cabang, dan kasir (view only)

$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// ===== Session
$perusahaan_id = $_SESSION['perusahaan_id'] ?? null;
$user_role     = (int)($_SESSION['role'] ?? 0);
$toko_id       = $_SESSION['toko_id'] ?? null;
$nama_user     = $_SESSION['nama_lengkap'] ?? 'User';

// Tentukan apakah user hanya bisa view (kasir)
$is_view_only = ($user_role === 4);

/* Helpers */
if (!function_exists('e')) {
    function e($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
}
if (!function_exists('rupiah')) {
    function rupiah($n){ return 'Rp '.number_format((float)$n,0,',','.'); }
}

// =======================
// Generate kode barang otomatis - HANYA untuk role yang bisa tambah
// =======================
function generateKodeBarang($pdo, $perusahaan_id, $toko_id = null) {
    // Jika admin cabang, generate kode berdasarkan toko
    if ($toko_id) {
        $stmt = $pdo->prepare("
            SELECT kode_barang FROM barang 
            WHERE id_perusahaan = ? AND id_toko = ?
            ORDER BY id_barang DESC 
            LIMIT 1
        ");
        $stmt->execute([$perusahaan_id, $toko_id]);
    } else {
        // Admin perusahaan - lihat semua barang perusahaan
        $stmt = $pdo->prepare("
            SELECT kode_barang FROM barang 
            WHERE id_perusahaan = ? 
            ORDER BY id_barang DESC 
            LIMIT 1
        ");
        $stmt->execute([$perusahaan_id]);
    }
    
    $lastBarang = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($lastBarang && preg_match('/BRG-(\d+)/', $lastBarang['kode_barang'], $matches)) {
        $nextNumber = (int)$matches[1] + 1;
        return 'BRG-' . str_pad($nextNumber, 3, '0', STR_PAD_LEFT);
    }
    
    return 'BRG-001';
}

// =======================
// Generate barcode otomatis YANG LEBIH SIMPLE DAN AMAN
// =======================
function generateBarcode($pdo, $perusahaan_id, $toko_id = null) {
    // Cari barcode tertinggi yang numerik
    $sql = "
        SELECT barcode FROM barang 
        WHERE id_perusahaan = ? 
        AND barcode IS NOT NULL 
        AND barcode REGEXP '^[0-9]+$'
        ORDER BY CAST(barcode AS UNSIGNED) DESC 
        LIMIT 1
    ";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$perusahaan_id]);
    $lastBarcode = $stmt->fetch(PDO::FETCH_ASSOC);
    
    $startBarcode = 100001; // Start dari 100001
    
    if ($lastBarcode && is_numeric($lastBarcode['barcode'])) {
        $nextBarcode = (int)$lastBarcode['barcode'] + 1;
    } else {
        $nextBarcode = $startBarcode;
    }
    
    // Pastikan barcode minimal 6 digit
    return str_pad($nextBarcode, 6, '0', STR_PAD_LEFT);
}

// Generate kode dan barcode otomatis untuk form - HANYA untuk role yang bisa tambah
$kode_barang_otomatis = '';
$barcode_otomatis = '';
if (!$is_view_only) {
    $kode_barang_otomatis = generateKodeBarang($pdo, $perusahaan_id, $toko_id);
    $barcode_otomatis = generateBarcode($pdo, $perusahaan_id, $toko_id);
}

/* ==========================================
   CREATE (Tambah Barang) - SOLUSI SIMPLE & ROBUST
   ========================================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['tambah']) && !$is_view_only) {
    $id_supplier = (int)($_POST['id_supplier'] ?? 0);
    $id_satuan   = (int)($_POST['id_satuan'] ?? 0);
    $id_kategori = ($_POST['id_kategori'] ?? '') !== '' ? (int)$_POST['id_kategori'] : null;
    $id_kelompok = ($_POST['id_kelompok'] ?? '') !== '' ? (int)$_POST['id_kelompok'] : null;

    $kode_barang = trim($_POST['kode_barang'] ?? '');
    $barcode     = trim($_POST['barcode'] ?? '');
    $nama_barang = trim($_POST['nama_barang'] ?? '');
    $deskripsi   = trim($_POST['deskripsi'] ?? '');

    // Validasi dasar
    if (!$perusahaan_id || !$id_supplier || !$id_satuan || $kode_barang === '' || $nama_barang === '') {
        header('Location: index.php?error=' . urlencode('invalid_input'));
        exit();
    }

    // Tentukan id_toko untuk barang
    $id_toko_param = ($user_role === 3 && $toko_id) ? $toko_id : null;

    // SOLUSI: Cek duplikat dengan query yang lebih spesifik
    $cek_duplikat = $pdo->prepare("
        SELECT COUNT(*) as total FROM barang 
        WHERE id_perusahaan = :pid 
        AND kode_barang = :kode
        AND (id_toko = :tid OR (:tid IS NULL AND id_toko IS NULL))
    ");
    $cek_duplikat->execute([
        ':pid' => $perusahaan_id, 
        ':tid' => $id_toko_param, 
        ':kode' => $kode_barang
    ]);
    
    $result = $cek_duplikat->fetch(PDO::FETCH_ASSOC);
    if ($result['total'] > 0) {
        // Jika duplikat, generate kode baru
        $kode_barang = generateKodeBarang($pdo, $perusahaan_id, $toko_id);
    }

    // Handle barcode
    if ($barcode === '') {
        $barcode_param = generateBarcode($pdo, $perusahaan_id, $toko_id);
    } else {
        $barcode_param = $barcode;
        
        // Cek duplikat barcode
        $cek_barcode = $pdo->prepare("
            SELECT COUNT(*) as total FROM barang 
            WHERE id_perusahaan = :pid 
            AND barcode = :barcode
        ");
        $cek_barcode->execute([':pid' => $perusahaan_id, ':barcode' => $barcode_param]);
        
        $result_barcode = $cek_barcode->fetch(PDO::FETCH_ASSOC);
        if ($result_barcode['total'] > 0) {
            $barcode_param = generateBarcode($pdo, $perusahaan_id, $toko_id);
        }
    }

    $deskripsi_param = ($deskripsi === '') ? null : $deskripsi;
    $defaultMarkup = 30;
    $markup_param = (float)$defaultMarkup;
    $minimal_stok_param = 0;

    // SOLUSI: Gunakan approach INSERT dengan error handling sederhana
    try {
        $stmt = $pdo->prepare("
            INSERT INTO barang 
            (id_perusahaan, id_toko, id_supplier, id_satuan, id_kategori, id_kelompok,
             kode_barang, barcode, nama_barang, deskripsi,
             harga_beli, persentase_markup, harga_jual, minimal_stok, status)
            VALUES
            (:pid, :tid, :sid, :satid, :kid, :klid,
             :kode, :barcode, :nama, :desk,
             :hbeli0, :markup, :hjual0, :minstok, 'active')
        ");
        
        $success = $stmt->execute([
            ':pid'     => $perusahaan_id,
            ':tid'     => $id_toko_param,
            ':sid'     => $id_supplier,
            ':satid'   => $id_satuan,
            ':kid'     => $id_kategori,
            ':klid'    => $id_kelompok,
            ':kode'    => $kode_barang,
            ':barcode' => $barcode_param,
            ':nama'    => $nama_barang,
            ':desk'    => $deskripsi_param,
            ':hbeli0'  => 0,
            ':markup'  => $markup_param,
            ':hjual0'  => 0,
            ':minstok' => $minimal_stok_param,
        ]);

        if ($success) {
            header('Location: index.php?success=1');
            exit();
        } else {
            throw new PDOException("Insert gagal tanpa error message");
        }

    } catch (PDOException $e) {
        // SOLUSI: Jika masih error, coba dengan kode dan barcode yang benar-benar fresh
        try {
            $kode_fresh = generateKodeBarang($pdo, $perusahaan_id, $toko_id);
            $barcode_fresh = generateBarcode($pdo, $perusahaan_id, $toko_id);
            
            $stmt = $pdo->prepare("
                INSERT INTO barang 
                (id_perusahaan, id_toko, id_supplier, id_satuan, id_kategori, id_kelompok,
                 kode_barang, barcode, nama_barang, deskripsi,
                 harga_beli, persentase_markup, harga_jual, minimal_stok, status)
                VALUES
                (:pid, :tid, :sid, :satid, :kid, :klid,
                 :kode, :barcode, :nama, :desk,
                 :hbeli0, :markup, :hjual0, :minstok, 'active')
            ");
            
            $success = $stmt->execute([
                ':pid'     => $perusahaan_id,
                ':tid'     => $id_toko_param,
                ':sid'     => $id_supplier,
                ':satid'   => $id_satuan,
                ':kid'     => $id_kategori,
                ':klid'    => $id_kelompok,
                ':kode'    => $kode_fresh,
                ':barcode' => $barcode_fresh,
                ':nama'    => $nama_barang,
                ':desk'    => $deskripsi_param,
                ':hbeli0'  => 0,
                ':markup'  => $markup_param,
                ':hjual0'  => 0,
                ':minstok' => $minimal_stok_param,
            ]);
            
            if ($success) {
                header('Location: index.php?success=1&auto_fix=1');
                exit();
            } else {
                header('Location: index.php?error=' . urlencode('gagal_menyimpan'));
                exit();
            }
            
        } catch (PDOException $e2) {
            header('Location: index.php?error=' . urlencode('db_error_final: ' . $e2->getMessage()));
            exit();
        }
    }
}

/* ============= DELETE Barang ============= */
$delete_id = filter_input(INPUT_GET, 'delete', FILTER_VALIDATE_INT);
if ($delete_id && !$is_view_only) {
    try {
        $check_usage = $pdo->prepare("
            SELECT 
                (SELECT COUNT(*) FROM pembelian_detail WHERE id_barang = ?) as count_pembelian,
                (SELECT COUNT(*) FROM penjualan_detail WHERE id_barang = ?) as count_penjualan,
                (SELECT COUNT(*) FROM stok WHERE id_barang = ?) as count_stok
        ");
        $check_usage->execute([$delete_id, $delete_id, $delete_id]);
        $usage = $check_usage->fetch(PDO::FETCH_ASSOC);
        
        if ($usage['count_pembelian'] > 0 || $usage['count_penjualan'] > 0 || $usage['count_stok'] > 0) {
            $stmt = $pdo->prepare("UPDATE barang SET status = 'inactive' WHERE id_barang = :id AND id_perusahaan = :pid");
            $stmt->execute([':id' => $delete_id, ':pid' => $perusahaan_id]);
            header('Location: index.php?success=2');
            exit();
        } else {
            $stmt = $pdo->prepare("DELETE FROM barang WHERE id_barang = :id AND id_perusahaan = :pid");
            $stmt->execute([':id' => $delete_id, ':pid' => $perusahaan_id]);
            header('Location: index.php?success=1');
            exit();
        }
    } catch (PDOException $e) {
        header('Location: index.php?error=' . urlencode('cannot_delete'));
        exit();
    }
}

/* ================ Dropdown master ================ */
$stmt = $pdo->prepare("SELECT * FROM supplier WHERE id_perusahaan = ? AND status = 'active' ORDER BY nama_supplier");
$stmt->execute([$perusahaan_id]);
$supplier = $stmt->fetchAll(PDO::FETCH_ASSOC);

// SATUAN - Filter by toko untuk admin cabang
if ($user_role === 3 && $toko_id) {
    $stmt = $pdo->prepare("
        SELECT * FROM satuan 
        WHERE id_perusahaan = ? 
        AND (id_toko = ? OR id_toko IS NULL)
        ORDER BY nama_satuan
    ");
    $stmt->execute([$perusahaan_id, $toko_id]);
} else {
    $stmt = $pdo->prepare("SELECT * FROM satuan WHERE id_perusahaan = ? ORDER BY nama_satuan");
    $stmt->execute([$perusahaan_id]);
}
$satuan = $stmt->fetchAll(PDO::FETCH_ASSOC);

// KATEGORI - Filter by toko untuk admin cabang
if ($user_role === 3 && $toko_id) {
    $stmt = $pdo->prepare("
        SELECT * FROM kategori 
        WHERE id_perusahaan = ? 
        AND (id_toko = ? OR id_toko IS NULL)
        ORDER BY nama_kategori
    ");
    $stmt->execute([$perusahaan_id, $toko_id]);
} else {
    $stmt = $pdo->prepare("SELECT * FROM kategori WHERE id_perusahaan = ? ORDER BY nama_kategori");
    $stmt->execute([$perusahaan_id]);
}
$kategori = $stmt->fetchAll(PDO::FETCH_ASSOC);

// KELOMPOK - PERBAIKAN BESAR: Filter dan hilangkan duplikasi
if ($user_role === 3 && $toko_id) {
    // Untuk admin cabang: ambil kelompok spesifik toko + global, hilangkan duplikasi nama
    $stmt = $pdo->prepare("
        SELECT k1.* 
        FROM kelompok k1
        WHERE k1.id_perusahaan = ? 
        AND (k1.id_toko = ? OR k1.id_toko IS NULL)
        AND k1.id_kelompok = (
            SELECT k2.id_kelompok 
            FROM kelompok k2 
            WHERE k2.id_perusahaan = k1.id_perusahaan 
            AND LOWER(k2.nama_kelompok) = LOWER(k1.nama_kelompok)
            AND (k2.id_toko = ? OR k2.id_toko IS NULL)
            ORDER BY 
                CASE WHEN k2.id_toko = ? THEN 0 ELSE 1 END, -- Prioritaskan yang spesifik toko
                k2.id_kelompok DESC
            LIMIT 1
        )
        ORDER BY 
            CASE WHEN k1.id_toko = ? THEN 0 ELSE 1 END, -- Prioritaskan yang spesifik toko
            k1.nama_kelompok
    ");
    $stmt->execute([$perusahaan_id, $toko_id, $toko_id, $toko_id, $toko_id]);
} else {
    // Untuk admin perusahaan: ambil semua kelompok tanpa duplikasi nama
    $stmt = $pdo->prepare("
        SELECT k1.* 
        FROM kelompok k1
        WHERE k1.id_perusahaan = ?
        AND k1.id_kelompok = (
            SELECT k2.id_kelompok 
            FROM kelompok k2 
            WHERE k2.id_perusahaan = k1.id_perusahaan 
            AND LOWER(k2.nama_kelompok) = LOWER(k1.nama_kelompok)
            ORDER BY 
                k2.id_toko DESC, -- Prioritaskan yang ada id_toko (spesifik)
                k2.id_kelompok DESC
            LIMIT 1
        )
        ORDER BY k1.nama_kelompok
    ");
    $stmt->execute([$perusahaan_id]);
}
$kelompok = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Ambil info toko untuk ditampilkan
$toko_info = null;
if ($toko_id) {
    $stmt = $pdo->prepare("SELECT nama_toko FROM toko WHERE id_toko = ?");
    $stmt->execute([$toko_id]);
    $toko_info = $stmt->fetch(PDO::FETCH_ASSOC);
}

// ========== QUERY BARU: Ambil data barang HANYA dari toko yang login ==========
/* ==== QUERY SEDERHANA UNTUK TAMPILAN DENGAN DATA STOK ==== */
if ($user_role === 3 && $toko_id) {
    // Admin Cabang - ambil data barang HANYA untuk toko tertentu + stok dari toko tersebut
    $sqlBarang = "
        SELECT 
            b.*,
            COALESCE(supp.nama_supplier, '-') AS nama_supplier,
            COALESCE(sat.nama_satuan, '-') AS nama_satuan,
            COALESCE(kat.nama_kategori, '-') AS nama_kategori, 
            COALESCE(kel.nama_kelompok, '-') AS nama_kelompok,
            COALESCE(t.nama_toko, 'Toko') AS nama_toko,
            COALESCE(s.stok_akhir, 0) AS jumlah_stok
        FROM barang b
        LEFT JOIN supplier supp ON b.id_supplier = supp.id_supplier
        LEFT JOIN satuan sat ON b.id_satuan = sat.id_satuan
        LEFT JOIN kategori kat ON b.id_kategori = kat.id_kategori
        LEFT JOIN kelompok kel ON b.id_kelompok = kel.id_kelompok  
        LEFT JOIN toko t ON b.id_toko = t.id_toko
        LEFT JOIN stok s ON b.id_barang = s.id_barang AND s.id_toko = ?
        WHERE b.id_perusahaan = ?
        AND b.status = 'active'
        AND b.id_toko = ?  -- HANYA barang dari toko ini
        ORDER BY b.id_barang DESC
    ";
    $paramsBarang = [$toko_id, $perusahaan_id, $toko_id];
} else if ($user_role === 4 && $toko_id) {
    // Kasir - ambil data barang HANYA untuk toko tertentu + stok dari toko tersebut
    $sqlBarang = "
        SELECT 
            b.*,
            COALESCE(supp.nama_supplier, '-') AS nama_supplier,
            COALESCE(sat.nama_satuan, '-') AS nama_satuan,
            COALESCE(kat.nama_kategori, '-') AS nama_kategori, 
            COALESCE(kel.nama_kelompok, '-') AS nama_kelompok,
            COALESCE(t.nama_toko, 'Toko') AS nama_toko,
            COALESCE(s.stok_akhir, 0) AS jumlah_stok
        FROM barang b
        LEFT JOIN supplier supp ON b.id_supplier = supp.id_supplier
        LEFT JOIN satuan sat ON b.id_satuan = sat.id_satuan
        LEFT JOIN kategori kat ON b.id_kategori = kat.id_kategori
        LEFT JOIN kelompok kel ON b.id_kelompok = kel.id_kelompok  
        LEFT JOIN toko t ON b.id_toko = t.id_toko
        LEFT JOIN stok s ON b.id_barang = s.id_barang AND s.id_toko = ?
        WHERE b.id_perusahaan = ?
        AND b.status = 'active'
        AND b.id_toko = ?  -- HANYA barang dari toko ini
        ORDER BY b.id_barang DESC
    ";
    $paramsBarang = [$toko_id, $perusahaan_id, $toko_id];
} else {
    // Admin Perusahaan - ambil semua data barang + stok dari semua toko
    $sqlBarang = "
        SELECT 
            b.*,
            COALESCE(supp.nama_supplier, '-') AS nama_supplier,
            COALESCE(sat.nama_satuan, '-') AS nama_satuan,
            COALESCE(kat.nama_kategori, '-') AS nama_kategori,
            COALESCE(kel.nama_kelompok, '-') AS nama_kelompok, 
            COALESCE(t.nama_toko, 'Global') AS nama_toko,
            COALESCE(SUM(s.stok_akhir), 0) AS jumlah_stok
        FROM barang b
        LEFT JOIN supplier supp ON b.id_supplier = supp.id_supplier
        LEFT JOIN satuan sat ON b.id_satuan = sat.id_satuan
        LEFT JOIN kategori kat ON b.id_kategori = kat.id_kategori
        LEFT JOIN kelompok kel ON b.id_kelompok = kel.id_kelompok
        LEFT JOIN toko t ON b.id_toko = t.id_toko
        LEFT JOIN stok s ON b.id_barang = s.id_barang
        WHERE b.id_perusahaan = ?
        AND b.status = 'active'
        GROUP BY b.id_barang
        ORDER BY b.id_barang DESC
    ";
    $paramsBarang = [$perusahaan_id];
}

try {
    $stmt = $pdo->prepare($sqlBarang);
    $stmt->execute($paramsBarang);
    $barang = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
} catch (PDOException $e) {
    error_log("ERROR - Query barang gagal: " . $e->getMessage());
    $barang = [];
    
    // Fallback: coba query tanpa join
    try {
        if (($user_role === 3 || $user_role === 4) && $toko_id) {
            $fallback_sql = "SELECT * FROM barang WHERE id_perusahaan = ? AND status = 'active' AND id_toko = ?";
            $fallback_stmt = $pdo->prepare($fallback_sql);
            $fallback_stmt->execute([$perusahaan_id, $toko_id]);
        } else {
            $fallback_sql = "SELECT * FROM barang WHERE id_perusahaan = ? AND status = 'active'";
            $fallback_stmt = $pdo->prepare($fallback_sql);
            $fallback_stmt->execute([$perusahaan_id]);
        }
        $barang = $fallback_stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Tambahkan data default untuk fallback
        foreach ($barang as &$item) {
            $item['jumlah_stok'] = 0;
            $item['nama_supplier'] = '-';
            $item['nama_satuan'] = '-';
            $item['nama_kategori'] = '-';
            $item['nama_kelompok'] = '-';
            $item['nama_toko'] = $item['id_toko'] ? 'Toko' : 'Global';
        }
        
    } catch (PDOException $e2) {
        error_log("ERROR - Fallback query juga gagal: " . $e2->getMessage());
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title><?= $is_view_only ? 'Lihat Stok Barang' : 'Manajemen Barang' ?></title>
    <style>
        :root{
            --primary-50:  #ecfdf5; --primary-100: #d1fae5; --primary-200: #a7f3d0;
            --primary-300: #6ee7b7; --primary-400: #34d399; --primary-500: #10b981;
            --primary-600: #059669; --primary-700: #047857; --primary-800: #065f46;
            --primary-900: #064e3b; --gray-50:  #f8fafc; --gray-100: #f1f5f9;
            --gray-200: #e2e8f0; --gray-300: #cbd5e1; --gray-400: #94a3b8;
            --gray-500: #64748b; --gray-600: #475569; --gray-700: #334155;
            --gray-800: #1e293b; --gray-900: #0f172a; --bg-page: linear-gradient(135deg, #ecfdf5 0%, #d1fae5 30%, #f8fafc 100%);
            --sb-bg: rgba(255, 255, 255, 0.9); --sb-border: rgba(255, 255, 255, 0.4);
            --sb-shadow: 0 8px 32px rgba(5, 150, 105, 0.08); --hd-bar: rgba(255, 255, 255, 0.85);
            --hd-border: rgba(255, 255, 255, 0.6); --hd-shadow: 0 4px 20px rgba(5, 150, 105, 0.06);
            --card-bg: rgba(255, 255, 255, 0.85); --card-border: rgba(255, 255, 255, 0.7);
            --card-shadow: 0 8px 30px rgba(5, 150, 105, 0.1); --card-shadow-hover: 0 15px 40px rgba(5, 150, 105, 0.15);
            --danger: #ef4444; --success: #16a34a; --warning: #f59e0b;
        }
        *{margin:0;padding:0;box-sizing:border-box} html,body{height:100%}
        body{ font-family: 'Inter', ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background: var(--bg-page); color: var(--gray-800); line-height: 1.6; -webkit-font-smoothing: antialiased; }
        .nav-toggle{display:none} .app{display:flex; min-height:100vh; position:relative;}
        .sidebar{ width: 280px; position: fixed; inset: 0 auto 0 0; background: var(--sb-bg); 
            backdrop-filter: blur(20px); -webkit-backdrop-filter: blur(20px); color: var(--gray-800); 
            border-right: 1px solid var(--sb-border); box-shadow: var(--sb-shadow); overflow-y:auto; z-index:60; }
        .brand{ padding:20px 16px; border-bottom:1px solid rgba(16, 185, 129, 0.1); 
            display:flex; align-items:center; gap:12px; }
        .brand-logo{ width:42px;height:42px;border-radius:12px; display:grid;place-items:center;
            background: linear-gradient(135deg, var(--primary-500), var(--primary-600));
            box-shadow: 0 4px 12px rgba(16, 185, 129, 0.25); }
        .brand-logo::before{ content:"K";font-weight:800;color:#fff;font-size:20px }
        .brand h2{ font-size:1.15rem;font-weight:800;letter-spacing:.2px;
            background: linear-gradient(135deg, var(--primary-600), var(--primary-800));
            -webkit-background-clip:text; -webkit-text-fill-color:transparent; }
        .userbox{ padding:16px; border-bottom:1px dashed rgba(16, 185, 129, 0.15);
            color:var(--gray-600); font-size:.92rem }
        .userbox .name{ color:var(--primary-700); font-weight:700; margin-bottom:2px }
        .nav-title{ padding:16px 16px 6px; color:var(--primary-600); text-transform:uppercase;
            font-size:.72rem; letter-spacing:.12em; font-weight:600 }
        .nav{padding:6px 8px 16px}
        .nav a{ display:flex;align-items:center;gap:12px; text-decoration:none; color:var(--gray-700);
            padding:12px 14px; margin:4px 6px; border-radius:12px; transition: all 0.25s cubic-bezier(0.4, 0, 0.2, 1);
            font-weight:500 }
        .nav a:hover{ background:rgba(16, 185, 129, .08); transform:translateX(4px); color:var(--primary-700) }
        .nav a.active{ background:rgba(16, 185, 129, .15); color:var(--primary-700);
            box-shadow:0 4px 12px rgba(16, 185, 129, .15) }
        .nav a.logout{ color:var(--danger); border-top:1px dashed rgba(239,68,68,.2); margin-top:12px; }
        .nav a.logout:hover{ background:rgba(239,68,68,.08); color:#dc2626; }
        .icon{width:20px;height:20px;display:grid;place-items:center} .icon svg{width:18px;height:18px;stroke:currentColor}
        .main{flex:1; min-height:100vh; margin-left:280px; display:flex; flex-direction:column;}
        .topbar{ position:sticky; top:0; z-index:50; background:transparent; }
        .topbar-inner{ background: var(--hd-bar); backdrop-filter: blur(16px); -webkit-backdrop-filter: blur(16px);
            border:1px solid var(--hd-border); box-shadow: var(--hd-shadow); margin:16px 20px; 
            border-radius:16px; padding:16px 20px; display:flex; align-items:center; justify-content:space-between; }
        .left{display:flex; align-items:center; gap:16px}
        .hamburger{ display:none; cursor:pointer; padding:10px; border-radius:12px; 
            border:1px solid var(--gray-200); color:var(--gray-700); background:rgba(255,255,255,.7);
            transition: all 0.2s ease; }
        .hamburger:hover{ background:var(--primary-50); border-color:var(--primary-200); color:var(--primary-600) }
        .page-title{ font-size:1.5rem; font-weight:800; color:var(--primary-800); letter-spacing:.2px }
        .greet{ color:var(--gray-600); font-size:.9rem; font-weight:500 }
        .content{flex:1; padding:20px 20px 32px;}
        .card{ background: var(--card-bg); backdrop-filter: blur(12px); -webkit-backdrop-filter: blur(12px);
            border:1px solid var(--card-border); border-radius:20px; padding:24px; box-shadow: var(--card-shadow);
            position:relative; overflow:hidden; margin-bottom:20px; transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1); }
        .card:hover{ box-shadow: var(--card-shadow-hover); }
        .card::before{ content:""; position:absolute; inset:auto -20% -30% auto; width:180px; height:180px; 
            border-radius:50%; background: radial-gradient(closest-side, rgba(16, 185, 129, 0.08), transparent 70%); 
            transform: rotate(15deg); }
        .section-title{ font-weight:800; font-size:1.1rem; color:var(--primary-700); margin:0 }
        .grid-2{display:grid; grid-template-columns:1fr 1fr; gap:14px}
        .grid-3{display:grid; grid-template-columns:1fr 1fr 1fr; gap:14px}
        .grid-4{display:grid; grid-template-columns:1fr 1fr 1fr 1fr; gap:14px}
        .form-group{display:flex; flex-direction:column; gap:6px}
        label{font-size:.85rem; color:var(--gray-600); font-weight:600}
        input,textarea,select{ width:100%; padding:.75rem 1rem; border:1px solid var(--gray-200); 
            border-radius:12px; background:#fff; outline:none; transition:.2s; color:var(--gray-800) }
        input:focus,textarea:focus,select:focus{ border-color: var(--primary-300);
            box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.12); background: rgba(255,255,255,0.95); }
        textarea{resize:vertical; min-height:80px} small{font-size:.78rem;color:var(--gray-500)}
        .btn{ display:inline-flex; align-items:center; gap:.5rem; padding:.7rem 1rem; border-radius:12px; 
            border:1px solid transparent; cursor:pointer; text-decoration:none; font-weight:700; 
            font-size:.9rem; transition:.2s; }
        .btn-primary{background:var(--primary-600); color:#fff} .btn-primary:hover{background:var(--primary-700); transform:translateY(-1px)}
        .btn-success{background:var(--primary-500); color:#fff} .btn-success:hover{background:var(--primary-600); transform:translateY(-1px)}
        .btn-danger{background:var(--danger); color:#fff} .btn-danger:hover{background:#dc2626; transform:translateY(-1px)}
        .btn-ghost{ background:rgba(255,255,255,.8); border:1px solid var(--gray-200); color:var(--gray-800); border-radius:999px; }
        .btn-ghost:hover{ box-shadow:0 2px 8px rgba(5, 150, 105, .12); border-color:var(--primary-300); transform:translateY(-1px) }
        .toolbar{ display:flex; gap:1rem; align-items:center; justify-content:space-between; 
            margin-bottom:10px; flex-wrap:wrap }
        .search{ display:flex; align-items:center; gap:.5rem; background: rgba(255,255,255,0.7); 
            border:1px solid var(--gray-200); border-radius:14px; padding:.6rem .9rem; min-width:260px;
            transition: all 0.2s ease; }
        .search:focus-within{ background: rgba(255,255,255,0.9); border-color: var(--primary-300); 
            box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.1) }
        .search input{border:none; outline:none; width:100%; background:transparent; color:var(--gray-800)}
        .table-wrap{ border:1px solid var(--card-border); border-radius:20px; overflow:hidden; 
            background: var(--card-bg); backdrop-filter: blur(12px); -webkit-backdrop-filter: blur(12px);
            box-shadow: var(--card-shadow); }
        table{width:100%; border-collapse:collapse}
        thead th{ background: linear-gradient(135deg, rgba(16, 185, 129, .06), rgba(5, 150, 105, .08)); 
            text-align:left; font-size:.85rem; color:var(--gray-600); padding:1rem; 
            border-bottom:1px solid var(--gray-200); font-weight:800; letter-spacing:.3px }
        tbody td{ padding:1rem; border-bottom:1px solid var(--gray-200); vertical-align:top; color:var(--gray-800) }
        tbody tr:hover{background: rgba(16, 185, 129, .06)} tbody tr:last-child td{border-bottom:none}
        .chip{ display:inline-flex; align-items:center; gap:.5rem; font-size:.75rem;
            padding:.5rem .75rem; border-radius:999px; border:1px solid; font-weight:600 }
        .chip-success{ color:var(--primary-700); background:var(--primary-50); border-color:var(--primary-200) }
        .chip-warning{ color:#d97706; background:#fffbeb; border-color:#fed7aa }
        .chip-danger{ color:#dc2626; background:#fef2f2; border-color:#fecaca }
        .alert{ border:1px solid; padding:1rem; border-radius:12px; margin-bottom:1rem; 
            display:flex; align-items:center; gap:.75rem; background:#ecfeff; 
            border-color:#bae6fd; color:#075985 }
        .alert-error{ background:#fef2f2; border-color:#fecaca; color:#dc2626 }
        .close{ margin-left:auto; cursor:pointer; opacity:.6; padding:.25rem; border-radius:6px; }
        .close:hover{ opacity:1; background:rgba(5, 150, 105, .08); }
        .modal{ position: fixed; inset:0; display:none; z-index:80; align-items:center; 
            justify-content:center; padding:16px }
        .modal.show{display:flex} .modal .backdrop{ position:absolute; inset:0; 
            background:rgba(6, 31, 23, .55); backdrop-filter: blur(4px) }
        .modal-dialog{ position:relative; width:100%; max-width: 640px; z-index:1; background: var(--card-bg);
            border:1px solid var(--card-border); border-radius:16px; box-shadow: var(--card-shadow);
            overflow:hidden; animation: modalIn .2s ease-out; }
        .modal-header, .modal-footer{ padding:12px 16px; background: rgba(255,255,255,.7);
            display:flex; align-items:center; gap:12px; }
        .modal-header{ border-bottom:1px solid var(--gray-200); justify-content:space-between }
        .modal-title{ font-weight:800; color:var(--primary-800) }
        .modal-close{ border:1px solid var(--gray-200); background:#fff; cursor:pointer; 
            border-radius:10px; padding:6px }
        .modal-close:hover{ background: var(--primary-50); border-color: var(--primary-300) }
        .modal-footer{ border-top:1px solid var(--gray-200); justify-content:flex-end }
        .modal-body{ padding:16px; max-height: calc(85vh - 96px); overflow:auto; }
        @media (max-width:768px){ .modal-dialog{max-width: 94vw;} .grid-2,.grid-3,.grid-4{grid-template-columns:1fr} }
        .overlay{ display:none; position:fixed; inset:0; background:rgba(6, 31, 23, .5); 
            backdrop-filter:blur(4px); z-index:40 }
        @media (max-width:768px){ .sidebar{ transform:translateX(-100%); transition: transform 0.3s cubic-bezier(0.4, 0, 0.2, 1); }
            .nav-toggle:checked ~ .app .sidebar{transform:translateX(0)} .nav-toggle:checked ~ .overlay{display:block}
            .main{margin-left:0} .hamburger{display:block} .grid-2,.grid-3,.grid-4{grid-template-columns:1fr}
            .toolbar{flex-direction:column; align-items:stretch} .search{min-width:auto} table{display:block; overflow-x:auto} }
        @media (min-width:769px) and (max-width:1024px){ .sidebar{width:260px} .main{margin-left:260px} }
        @keyframes fadeIn{ from{opacity:0; transform:translateY(10px)} to{opacity:1; transform:translateY(0)} }
        .content > *{animation: fadeIn .5s ease-out} *{transition: color .2s ease, background-color .2s ease, border-color .2s ease}
        .view-only-notice { background: linear-gradient(135deg, var(--primary-100), var(--primary-50));
            border: 1px solid var(--primary-200); border-radius: 12px; padding: 16px; margin-bottom: 20px;
            color: var(--primary-800); font-weight: 500; }
        .view-only-notice svg { color: var(--primary-600); }
        .actions .btn { pointer-events: none; opacity: 0.6; }
        .toko-info { background: linear-gradient(135deg, var(--primary-50), var(--primary-100));
            border: 1px solid var(--primary-200); border-radius: 12px; padding: 12px 16px;
            margin-bottom: 16px; color: var(--primary-800); font-weight: 500; display: flex;
            align-items: center; gap: 8px; }
        .toko-info svg { color: var(--primary-600); }
        .info-toko { background: var(--primary-100); padding: 4px 8px; border-radius: 6px; 
            font-size: 0.75rem; color: var(--primary-700); }
        .barcode-auto { background: var(--primary-50); border: 1px dashed var(--primary-300); }
        .kelompok-info { font-size: 0.75rem; color: var(--gray-500); margin-top: 2px; }
    </style>
</head>
<body>
    <input type="checkbox" id="nav-toggle" class="nav-toggle" />

    <div class="app">
        <?php
            $BASE_PATH   = '../';
            $ACTIVE_MENU = 'barang';
            include dirname(__DIR__) . '/partials/sidebar.php';
        ?>

        <label class="overlay" for="nav-toggle" aria-hidden="true"></label>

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
                            <div class="page-title"><?= $is_view_only ? 'Lihat Stok Barang' : 'Manajemen Barang' ?></div>
                            <div class="greet">Halo, <?= e($nama_user) ?></div>
                        </div>
                    </div>
                </div>
            </header>

            <section class="content">
                <?php if ($is_view_only): ?>
                <div class="view-only-notice">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                        <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/>
                        <circle cx="12" cy="12" r="3"/>
                    </svg>
                    Anda login sebagai Kasir. Hanya dapat melihat data stok barang.
                </div>
                <?php endif; ?>

                <?php if ($user_role === 3 && $toko_info): ?>
                <div class="toko-info">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                        <path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/>
                        <polyline points="9 22 9 12 15 12 15 22"/>
                    </svg>
                    Toko: <?= e($toko_info['nama_toko']) ?> - Menampilkan barang toko ini saja
                </div>
                <?php endif; ?>

                <?php if (isset($_GET['success'])): ?>
                    <div class="alert">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                            <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/>
                            <path d="M22 4L12 14.01l-3-3"/>
                        </svg>
                        <?php if ($_GET['success'] == '2'): ?>
                            Barang berhasil dinonaktifkan (tidak dapat dihapus karena sudah digunakan di transaksi).
                        <?php else: ?>
                            Aksi berhasil dilakukan.
                        <?php endif; ?>
                        <span class="close" onclick="this.closest('.alert').remove()">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                <path d="M18 6L6 18M6 6l12 12"/>
                            </svg>
                        </span>
                    </div>
                <?php elseif (isset($_GET['error'])): ?>
                    <div class="alert alert-error">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                            <path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/>
                            <path d="M12 9v4"/>
                            <path d="M12 17h.01"/>
                        </svg>
                        Terjadi kesalahan: <?= e($_GET['error']) ?>
                        <span class="close" onclick="this.closest('.alert').remove()">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                <path d="M18 6L6 18M6 6l12 12"/>
                            </svg>
                        </span>
                    </div>
                <?php endif; ?>

                <!-- Debug Info -->
                <div style="background: #f3f4f6; border: 1px solid #d1d5db; border-radius: 8px; padding: 12px; margin-bottom: 16px; font-size: 12px; color: #6b7280;">
                    <strong>Debug Info:</strong><br>
                    Perusahaan ID: <?= $perusahaan_id ?> | 
                    Role: <?= $user_role ?> | 
                    Toko ID: <?= $toko_id ?? 'NULL' ?> | 
                    Nama Toko: <?= $toko_info['nama_toko'] ?? 'NULL' ?> | 
                    Total Barang Ditampilkan: <?= count($barang) ?>
                </div>

                <!-- DAFTAR BARANG + Toolbar -->
                <div class="card">
                    <div class="toolbar">
                        <h3 class="section-title"><?= $is_view_only ? 'Daftar Stok Barang' : 'Daftar Barang' ?></h3>
                        <div style="display:flex; align-items:center; gap:.75rem; margin-left:auto;">
                            <div class="search">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                    <circle cx="11" cy="11" r="8"/><path d="M21 21l-4.3-4.3"/>
                                </svg>
                                <input type="text" id="q" placeholder="Cari kode/nama/supplier...">
                            </div>
                            <?php if (!$is_view_only): ?>
                            <button type="button" id="btnOpenTambah" class="btn btn-success" style="white-space:nowrap;">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                    <path d="M12 5v14M5 12h14"/>
                                </svg>
                                Tambah Barang
                            </button>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="table-wrap">
                        <table id="tbl">
                            <thead>
                                <tr>
                                    <th>Kode</th>
                                    <th>Nama Barang</th>
                                    <th>Supplier</th>
                                    <th>Toko</th>
                                    <th>Barcode</th>
                                    <th>Harga Beli</th>
                                    <th>Harga Jual</th>
                                    <th>Jumlah Stok</th>
                                    <th>Status</th>
                                    <?php if (!$is_view_only): ?>
                                    <th style="min-width:200px">Aksi</th>
                                    <?php endif; ?>
                                </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($barang as $b): ?>
                                <tr>
                                    <td><strong><?= e($b['kode_barang']) ?></strong></td>
                                    <td><?= e($b['nama_barang']) ?></td>
                                    <td><?= e($b['nama_supplier']) ?></td>
                                    <td>
                                        <?php if ($b['id_toko']): ?>
                                            <span class="info-toko"><?= e($b['nama_toko'] ?? 'Toko') ?></span>
                                        <?php else: ?>
                                            <span style="color: var(--gray-500); font-size: 0.8rem;">Global</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><code><?= e($b['barcode'] ?? '-') ?></code></td>
                                    <td><?= $b['harga_beli'] !== null ? rupiah($b['harga_beli']) : '-' ?></td>
                                    <td><?= $b['harga_jual'] !== null ? rupiah($b['harga_jual']) : '-' ?></td>
                                    <td>
                                        <?php
                                        $stok = (int)($b['jumlah_stok'] ?? 0);
                                        $chip_class = 'chip-success';
                                        if ($stok <= 0) {
                                            $chip_class = 'chip-danger';
                                        } elseif ($stok <= 10) {
                                            $chip_class = 'chip-warning';
                                        }
                                        ?>
                                        <span class="chip <?= $chip_class ?>">
                                            <?= $stok ?>
                                        </span>
                                    </td>
                                    <td>
                                        <span class="chip <?= ($b['status'] === 'active') ? 'chip-success' : 'chip-danger' ?>">
                                            <?= strtoupper(e($b['status'])) ?>
                                        </span>
                                    </td>
                                    <?php if (!$is_view_only): ?>
                                    <td>
                                        <div class="actions">
                                            <a href="edit.php?id=<?= (int)$b['id_barang'] ?>" class="btn btn-primary">
                                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                                    <path d="M12 20h9"/>
                                                    <path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4 12.5-12.5z"/>
                                                </svg>
                                                Edit
                                            </a>
                                            <a href="index.php?delete=<?= (int)$b['id_barang'] ?>" class="btn btn-danger" onclick="return confirmDelete(<?= (int)$b['id_barang'] ?>, '<?= e($b['nama_barang']) ?>')">
                                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                                    <polyline points="3 6 5 6 21 6"/>
                                                    <path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/>
                                                </svg>
                                                Hapus
                                            </a>
                                        </div>
                                    </td>
                                    <?php endif; ?>
                                </tr>
                            <?php endforeach; ?>
                            <?php if (empty($barang)): ?>
                                <tr>
                                    <td colspan="<?= $is_view_only ? 9 : 10 ?>" style="text-align:center;color:var(--gray-500);padding:2rem">
                                        <div style="margin-bottom: 1rem;">
                                            <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" style="color: var(--gray-400);">
                                                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                                                <polyline points="14 2 14 8 20 8"/>
                                                <line x1="16" y1="13" x2="8" y2="13"/>
                                                <line x1="16" y1="17" x2="8" y2="17"/>
                                                <polyline points="10 9 9 9 8 9"/>
                                            </svg>
                                        </div>
                                        Belum ada data barang.
                                        <?php if (!$is_view_only): ?>
                                        <div style="margin-top: 1rem;">
                                            <button type="button" id="btnOpenTambahEmpty" class="btn btn-success">
                                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                                    <path d="M12 5v14M5 12h14"/>
                                                </svg>
                                                Tambah Barang Pertama
                                            </button>
                                        </div>
                                        <?php endif; ?>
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

    <!-- MODAL: Tambah Barang -->
    <?php if (!$is_view_only): ?>
    <div class="modal" id="modalTambah" aria-hidden="true" role="dialog" aria-modal="true">
      <div class="backdrop" data-close></div>
      <div class="modal-dialog" role="document">
        <div class="modal-header">
          <div class="modal-title">Tambah Barang Baru</div>
          <button class="modal-close" type="button" title="Tutup" data-close>
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor">
              <path d="M18 6L6 18M6 6l12 12"/>
            </svg>
          </button>
        </div>
        <form id="formTambah" method="POST" autocomplete="off">
          <input type="hidden" name="tambah" value="1">
          <div class="modal-body">
            <?php if ($user_role === 3 && $toko_info): ?>
            <div class="toko-info" style="margin-bottom: 16px;">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                    <path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/>
                    <polyline points="9 22 9 12 15 12 15 22"/>
                </svg>
                Barang akan ditambahkan untuk toko: <strong><?= e($toko_info['nama_toko']) ?></strong>
            </div>
            <?php endif; ?>
            <div class="grid-2">
                <div class="form-group">
                    <label for="kode_barang">Kode Barang</label>
                    <div style="display: flex; gap: 8px; align-items: center;">
                        <input type="text" id="kode_barang" name="kode_barang" required 
                               value="<?= e($kode_barang_otomatis) ?>" style="flex: 1;" readonly>
                        <button type="button" class="btn btn-ghost" id="btnGenerateKode" 
                                style="padding: 8px 12px; font-size: 12px; white-space: nowrap;">
                            Generate
                        </button>
                    </div>
                    <small>Kode barang otomatis</small>
                </div>
                <div class="form-group">
                    <label for="barcode">Barcode</label>
                    <div style="display: flex; gap: 8px; align-items: center;">
                        <input type="text" id="barcode" name="barcode" 
                               value="<?= e($barcode_otomatis) ?>" style="flex: 1;" class="barcode-auto">
                        <button type="button" class="btn btn-ghost" id="btnGenerateBarcode" 
                                style="padding: 8px 12px; font-size: 12px; white-space: nowrap;">
                            Generate
                        </button>
                    </div>
                    <small>Barcode otomatis, kosongkan untuk generate otomatis</small>
                </div>
            </div>
            <div class="grid-2">
                <div class="form-group">
                    <label for="id_kelompok">Kelompok</label>
                    <select id="id_kelompok" name="id_kelompok">
                        <option value="">- Pilih Kelompok -</option>
                        <?php foreach ($kelompok as $kl): ?>
                            <option value="<?= (int)$kl['id_kelompok'] ?>">
                                <?= e($kl['nama_kelompok']) ?>
                                <?php if ($kl['id_toko'] && $toko_info): ?>
                                    <span class="kelompok-info">(Toko: <?= e($toko_info['nama_toko']) ?>)</span>
                                <?php elseif (!$kl['id_toko']): ?>
                                    <span class="kelompok-info">(Global Perusahaan)</span>
                                <?php endif; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="id_kategori">Kategori</label>
                    <select id="id_kategori" name="id_kategori">
                        <option value="">- Pilih Kategori -</option>
                        <?php foreach ($kategori as $k): ?>
                            <option value="<?= (int)$k['id_kategori'] ?>"><?= e($k['nama_kategori']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="grid-2">
                <div class="form-group">
                    <label for="nama_barang">Nama Barang</label>
                    <input type="text" id="nama_barang" name="nama_barang" required placeholder="Nama Barang">
                </div>
                <div class="form-group">
                    <label for="deskripsi">Deskripsi</label>
                    <textarea id="deskripsi" name="deskripsi" rows="2" placeholder="Deskripsi barang (opsional)"></textarea>
                </div>
            </div>
            <div class="grid-2">
                <div class="form-group">
                    <label for="id_supplier">Supplier</label>
                    <select id="id_supplier" name="id_supplier" required>
                        <option value="">- Pilih Supplier -</option>
                        <?php foreach ($supplier as $s): ?>
                            <option value="<?= (int)$s['id_supplier'] ?>"><?= e($s['nama_supplier']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="id_satuan">Satuan</label>
                    <select id="id_satuan" name="id_satuan" required>
                        <option value="">- Pilih Satuan -</option>
                        <?php foreach ($satuan as $st): ?>
                            <option value="<?= (int)$st['id_satuan'] ?>"><?= e($st['nama_satuan']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div style="background: var(--primary-50); padding: 1rem; border-radius: 12px; border: 1px solid var(--primary-200); margin-top:.5rem">
                <small><b>Catatan:</b> 
                - Barcode akan digenerate otomatis jika dikosongkan<br>
                - Harga & stok tidak diisi di sini. Harga beli berasal dari <b>nota pembelian</b>, stok bertambah saat pembelian.
                </small>
            </div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-ghost" data-close>Batalkan</button>
            <button type="submit" class="btn btn-success" id="btnSimpanTambah">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                <path d="M12 5v14M5 12h14"/>
              </svg>
              Simpan
            </button>
          </div>
        </form>
      </div>
    </div>
    <?php endif; ?>

    <script>
    // Pencarian baris tabel
    (function(){
        const input = document.getElementById('q');
        if (!input) return;
        const rows = Array.from(document.querySelectorAll('#tbl tbody tr'));
        input.addEventListener('input', function(){
            const q = this.value.trim().toLowerCase();
            rows.forEach(tr => {
                const text = tr.innerText.toLowerCase();
                tr.style.display = text.includes(q) ? '' : 'none';
            });
        });
    })();

    // Modal Tambah
    <?php if (!$is_view_only): ?>
    (function(){
        const modal   = document.getElementById('modalTambah');
        const openBtn = document.getElementById('btnOpenTambah');
        const openBtnEmpty = document.getElementById('btnOpenTambahEmpty');
        const form    = document.getElementById('formTambah');
        const btnSave = document.getElementById('btnSimpanTambah');

        function openModal(){
            if(!modal) return;
            modal.classList.add('show');
            modal.setAttribute('aria-hidden', 'false');
            document.body.style.overflow = 'hidden';
            const first = modal.querySelector('input,select,textarea');
            setTimeout(()=> first && first.focus(), 50);
        }

        function closeModal(){
            if(!modal) return;
            modal.classList.remove('show');
            modal.setAttribute('aria-hidden', 'true');
            document.body.style.overflow = '';
        }

        // Tombol open/close
        openBtn && openBtn.addEventListener('click', openModal);
        openBtnEmpty && openBtnEmpty.addEventListener('click', openModal);
        modal && modal.querySelectorAll('[data-close]').forEach(el => el.addEventListener('click', closeModal));
        document.addEventListener('keydown', (e) => {
            if(e.key === 'Escape' && modal && modal.classList.contains('show')) closeModal();
        });

        // Generate kode barang otomatis
        document.getElementById('btnGenerateKode').addEventListener('click', function() {
            const currentKode = document.getElementById('kode_barang').value;
            if (currentKode && currentKode.startsWith('BRG-')) {
                const currentNum = parseInt(currentKode.split('-')[1]);
                const nextNum = currentNum + 1;
                const newKode = 'BRG-' + nextNum.toString().padStart(3, '0');
                document.getElementById('kode_barang').value = newKode;
            }
        });

        // Generate barcode otomatis - SIMPLE DAN AMAN
        document.getElementById('btnGenerateBarcode').addEventListener('click', function() {
            const currentBarcode = document.getElementById('barcode').value;
            if (currentBarcode && /^\d+$/.test(currentBarcode)) {
                // Jika sudah ada angka, tambah 1
                const nextBarcode = (parseInt(currentBarcode) + 1).toString().padStart(6, '0');
                document.getElementById('barcode').value = nextBarcode;
            } else {
                // Jika kosong atau tidak valid, mulai dari 100001
                document.getElementById('barcode').value = '100001';
            }
        });

        // Validasi sebelum submit
        form && form.addEventListener('submit', function(e){
            const supplier = form.querySelector('#id_supplier');
            const satuan   = form.querySelector('#id_satuan');
            const kode     = form.querySelector('#kode_barang');
            const nama     = form.querySelector('#nama_barang');

            if (!supplier.value || !satuan.value || kode.value.trim() === '' || nama.value.trim() === '') {
                e.preventDefault();
                alert('Harap isi semua field wajib: Supplier, Satuan, Kode Barang, dan Nama Barang.');
                return;
            }

            // Jika barcode kosong, set ke null (akan digenerate otomatis di PHP)
            const barcodeInput = form.querySelector('#barcode');
            if (barcodeInput.value.trim() === '') {
                barcodeInput.value = ''; // Biarkan kosong, akan digenerate di PHP
            }

            // Cegah double submit
            if(btnSave){ 
                btnSave.disabled = true; 
                btnSave.style.opacity = .8; 
                btnSave.innerHTML = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M12 2a10 10 0 1 0 10 10h-10V2z"/></svg> Menyimpan...'; 
            }
        });
    })();
    <?php endif; ?>

    // Fungsi konfirmasi hapus
    function confirmDelete(id, nama) {
        return confirm(`Apakah Anda yakin ingin menghapus barang "${nama}"?\n\nJika barang sudah pernah digunakan di transaksi, maka status akan diubah menjadi nonaktif.`);
    }
    </script>

</body>
</html>
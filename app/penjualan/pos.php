<?php
require_once '../config/database.php';
checkLogin();
checkRole([3, 4]); // Admin cabang & Kasir

$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// ===== Session
$perusahaan_id = (int)($_SESSION['perusahaan_id'] ?? 0);
$toko_id       = (int)($_SESSION['toko_id'] ?? 0);
$user_id       = (int)($_SESSION['user_id'] ?? 0);

// ===== Helpers
function e($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function rp($n){ return 'Rp '.number_format((float)$n,0,',','.'); }

// ===== FUNGSI TAMBAH POIN MEMBER
function addPointsFromTransaction($pdo, $member_id, $total_belanja, $transaction_id, $id_toko) {
    // Dapatkan data member
    $sql = "SELECT * FROM members WHERE id = ? AND id_toko = ?";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$member_id, $id_toko]);
    $member = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$member || $member['status'] !== 'active') {
        return false;
    }
    
    // Config level member
    $level_config = [
        'bronze' => ['bonus_poin' => 1.0],
        'silver' => ['bonus_poin' => 1.2],
        'gold' => ['bonus_poin' => 1.5],
        'platinum' => ['bonus_poin' => 2.0]
    ];
    
    $current_level = $member['level'] ?? 'bronze';
    $bonus_multiplier = $level_config[$current_level]['bonus_poin'] ?? 1.0;
    
    // Hitung poin yang didapat (1 poin per Rp 1.000, dikali bonus multiplier)
    $poin_didapat = floor(($total_belanja / 1000) * $bonus_multiplier);
    
    if ($poin_didapat > 0) {
        // Update total poin di tabel members
        $new_total_poin = $member['total_poin'] + $poin_didapat;
        
        $sql = "UPDATE members SET total_poin = ? WHERE id = ?";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$new_total_poin, $member_id]);
        
        // Update level jika diperlukan
        updateMemberLevel($pdo, $member_id, $new_total_poin);
        
        // CATAT DI TABEL member_transactions
        $sql = "INSERT INTO member_transactions 
                (member_id, transaction_id, poin_earned, poin_redeemed, total_poin_after, transaction_date) 
                VALUES (?, ?, ?, 0, ?, NOW())";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$member_id, $transaction_id, $poin_didapat, $new_total_poin]);
        
        return $poin_didapat;
    }
    
    return 0;
}

function updateMemberLevel($pdo, $member_id, $total_poin) {
    $level_config = [
        'bronze' => ['min_poin' => 0, 'max_poin' => 999, 'diskon' => 2],
        'silver' => ['min_poin' => 1000, 'max_poin' => 4999, 'diskon' => 4],
        'gold' => ['min_poin' => 5000, 'max_poin' => 9999, 'diskon' => 7],
        'platinum' => ['min_poin' => 10000, 'max_poin' => 999999, 'diskon' => 10]
    ];
    
    $new_level = 'bronze';
    foreach ($level_config as $level => $config) {
        if ($total_poin >= $config['min_poin'] && $total_poin <= $config['max_poin']) {
            $new_level = $level;
            break;
        }
    }
    
    // Update level dan diskon di database
    $sql = "UPDATE members SET level = ?, diskon_percent = ? WHERE id = ?";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$new_level, $level_config[$new_level]['diskon'], $member_id]);
    
    return $new_level;
}

// ===== Data barang (yang stok > 0 di toko ini) + kelompok barang
$sqlBarang = "
    SELECT b.id_barang, b.nama_barang, b.harga_jual, s.stok_akhir, sat.nama_satuan, 
           b.kode_barang, b.barcode, k.nama_kelompok, b.id_kelompok
    FROM barang b
    JOIN stok s    ON s.id_barang = b.id_barang AND s.id_toko = :tid
    JOIN satuan sat ON sat.id_satuan = b.id_satuan
    LEFT JOIN kelompok k ON k.id_kelompok = b.id_kelompok
    WHERE b.id_perusahaan = :pid AND s.stok_akhir > 0
    ORDER BY b.nama_barang
";
$stmt = $pdo->prepare($sqlBarang);
$stmt->execute([':pid'=>$perusahaan_id, ':tid'=>$toko_id]);
$barang = $stmt->fetchAll(PDO::FETCH_ASSOC);

// ===== Data kelompok barang untuk dropdown
$sqlKelompokBarang = "
    SELECT DISTINCT k.id_kelompok, k.nama_kelompok
    FROM kelompok k
    JOIN barang b ON b.id_kelompok = k.id_kelompok
    JOIN stok s ON s.id_barang = b.id_barang AND s.id_toko = ?
    WHERE b.id_perusahaan = ? AND s.stok_akhir > 0
    ORDER BY k.nama_kelompok
";
$stmt = $pdo->prepare($sqlKelompokBarang);
$stmt->execute([$toko_id, $perusahaan_id]);
$kelompok_barang_list = $stmt->fetchAll(PDO::FETCH_ASSOC);

// ===== Data pelanggan/member
$sqlPelanggan = "
    SELECT 
        m.id as id_pelanggan, 
        m.nama_member as nama_pelanggan, 
        m.kode_member as kode_pelanggan, 
        m.no_telepon as telepon, 
        m.level as tipe_member,
        m.diskon_percent as diskon,
        m.total_poin as poin,
        m.alamat
    FROM members m
    WHERE m.id_toko = ? 
    AND m.status = 'active'
    ORDER BY m.nama_member
";
$stmt = $pdo->prepare($sqlPelanggan);
$stmt->execute([$toko_id]);
$pelanggan_list = $stmt->fetchAll(PDO::FETCH_ASSOC);

// ===== Metode bayar
$stmt = $pdo->prepare("SELECT id_metode_bayar, nama_metode FROM metode_bayar WHERE id_perusahaan = ? ORDER BY nama_metode");
$stmt->execute([$perusahaan_id]);
$metode_bayar = $stmt->fetchAll(PDO::FETCH_ASSOC);

// ===== Jenis transaksi
$stmt = $pdo->prepare("SELECT id_jenis_transaksi, nama_jenis FROM jenis_transaksi WHERE id_perusahaan = ? ORDER BY nama_jenis");
$stmt->execute([$perusahaan_id]);
$jenis_transaksi = $stmt->fetchAll(PDO::FETCH_ASSOC);

// ===== Data untuk popup struk (jika ada transaksi berhasil)
$struk_data = null;
if (isset($_SESSION['last_transaction_data'])) {
    $struk_data = $_SESSION['last_transaction_data'];
    unset($_SESSION['last_transaction_data']);
}

// ===== Proses transaksi - PERBAIKAN: CEK DOUBLE SUBMIT
if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['proses_transaksi'])) {
    
    // ✅ PERBAIKAN 1: Cek jika sudah ada session transaksi yang sama
    $current_transaction_key = md5(serialize($_POST['barang']) . $_POST['total_harga'] . $_POST['id_pelanggan']);
    
    if (isset($_SESSION['last_transaction_key']) && $_SESSION['last_transaction_key'] === $current_transaction_key) {
        // Transaksi sama dalam waktu singkat, anggap double submit
        error_log("DOUBLE SUBMIT DETECTED - Redirecting without processing");
        if (isset($_SESSION['last_transaction_id'])) {
            header('Location: detail.php?id='.$_SESSION['last_transaction_id']);
            exit();
        }
    }
    
    try {
        // DEBUG: Log data yang diterima
        error_log("=== DEBUG TRANSAKSI ===");
        error_log("ID Pelanggan dari POST: " . ($_POST['id_pelanggan'] ?? 'NULL'));
        error_log("Total Harga (POST): " . ($_POST['total_harga'] ?? 'NULL'));
        error_log("Diskon dari POST: " . ($_POST['diskon'] ?? 'NULL'));
        
        $pdo->beginTransaction();

        $items = $_POST['barang'] ?? [];
        if (!is_array($items) || count($items)===0) { 
            throw new Exception('Keranjang kosong.'); 
        }

        // Hitung ulang untuk validasi
        $total_barang = 0;
        $total_harga  = 0.0;

        // Validasi stok & harga di server
        $stmtBarang = $pdo->prepare("
            SELECT b.id_barang, b.nama_barang, b.harga_jual, s.stok_akhir
            FROM barang b
            JOIN stok s ON s.id_barang=b.id_barang AND s.id_toko=?
            WHERE b.id_barang=? AND b.id_perusahaan=?
            LIMIT 1
        ");

        // Ambil nama barang untuk struk
        $barang_names = [];
        foreach ($items as $row) {
            $id  = (int)($row['id_barang'] ?? 0);
            $qty = max(0, (int)($row['qty'] ?? 0));
            $hj  = (float)($row['harga_jual'] ?? 0);

            if ($id<=0 || $qty<=0 || $hj<=0) continue;

            $stmtBarang->execute([$toko_id, $id, $perusahaan_id]);
            $b = $stmtBarang->fetch(PDO::FETCH_ASSOC);
            if (!$b) throw new Exception('Barang tidak valid.');
            if ($qty > (int)$b['stok_akhir']) throw new Exception('Stok tidak mencukupi untuk '.$b['nama_barang']);

            $subtotal = $qty * $hj;
            $total_barang += $qty;
            $total_harga  += $subtotal;
            
            // Simpan nama barang untuk struk
            $barang_names[$id] = $b['nama_barang'];
        }

        if ($total_barang===0 || $total_harga<=0) throw new Exception('Total tidak valid.');

        // Diskon dari member
        $id_pelanggan = !empty($_POST['id_pelanggan']) ? (int)$_POST['id_pelanggan'] : null;
        $diskon_persen = 0.0;
        
        if ($id_pelanggan) {
            $q = $pdo->prepare("
                SELECT COALESCE(m.diskon_percent,0)
                FROM members m
                WHERE m.id=? AND m.id_toko=? LIMIT 1
            ");
            $q->execute([$id_pelanggan, $toko_id]);
            $diskon_persen = (float)$q->fetchColumn();
        }

        $diskon_amount = round(($total_harga * $diskon_persen)/100, 0);
        $grand_total   = $total_harga - $diskon_amount;

        $id_metode_bayar = (int)($_POST['id_metode_bayar'] ?? 0);
        $id_jenis_transaksi = (int)($_POST['id_jenis_transaksi'] ?? 1); // Default to PENJUALAN
        $jumlah_bayar    = (float)($_POST['jumlah_bayar'] ?? 0);
        $kembalian       = $jumlah_bayar - $grand_total;

        // Validasi pembayaran
        if ($id_metode_bayar <= 0) {
            throw new Exception('Pilih metode bayar.');
        }
        if ($id_jenis_transaksi <= 0) {
            throw new Exception('Pilih jenis transaksi.');
        }
        if ($jumlah_bayar < $grand_total) {
            throw new Exception('Jumlah bayar kurang dari total.');
        }

        // ✅ PERBAIKAN 2: Generate no struk tanpa LOCK TABLES
        $prefix = 'STR-'.date('Ymd').'-';
        
        // Cari nomor struk terakhir dengan cara yang lebih aman
        $q = $pdo->prepare("SELECT no_struk FROM penjualan WHERE id_perusahaan=? AND no_struk LIKE ? ORDER BY id_penjualan DESC LIMIT 1");
        $q->execute([$perusahaan_id, $prefix.'%']);
        $last = $q->fetchColumn();
        $counter = $last ? ((int)substr($last, strlen($prefix))+1) : 1;
        $no_struk = $prefix . str_pad((string)$counter, 4, '0', STR_PAD_LEFT);

        // Insert header
        $stmt = $pdo->prepare("
            INSERT INTO penjualan
            (id_perusahaan, id_toko, id_pelanggan, id_metode_bayar, id_jenis_transaksi, no_struk, tanggal_penjualan,
             total_barang, total_harga, diskon, grand_total, jumlah_bayar, kembalian, status, created_by)
            VALUES
            (?, ?, ?, ?, ?, ?, NOW(), ?, ?, ?, ?, ?, ?, 'completed', ?)
        ");
        $stmt->execute([
            $perusahaan_id, $toko_id, $id_pelanggan, $id_metode_bayar, $id_jenis_transaksi, $no_struk,
            $total_barang, $total_harga, $diskon_amount, $grand_total, $jumlah_bayar, $kembalian, $user_id
        ]);
        $id_penjualan = (int)$pdo->lastInsertId();

        // Insert detail
        $insD = $pdo->prepare("INSERT INTO penjualan_detail (id_penjualan, id_barang, qty, harga_jual, subtotal) VALUES (?,?,?,?,?)");
        foreach ($items as $row) {
            $id  = (int)$row['id_barang'];
            $qty = max(0, (int)$row['qty']);
            $hj  = (float)$row['harga_jual'];
            if ($id<=0 || $qty<=0 || $hj<=0) continue;
            
            $insD->execute([$id_penjualan, $id, $qty, $hj, $qty*$hj]);
            
            // Update stok
            $updStok = $pdo->prepare("UPDATE stok SET stok_akhir = stok_akhir - ? WHERE id_barang = ? AND id_toko = ?");
            $updStok->execute([$qty, $id, $toko_id]);
        }

        $pdo->commit();
        
        // ✅ PERBAIKAN 4: Simpan transaction key untuk cegah double submit
        $_SESSION['last_transaction_key'] = $current_transaction_key;
        $_SESSION['last_transaction_id'] = $id_penjualan;
        
        // ✅ TAMBAH POIN MEMBER SETELAH TRANSAKSI BERHASIL
        $poin_ditambahkan = 0;
        if ($id_pelanggan > 0) {
            $poin_ditambahkan = addPointsFromTransaction($pdo, $id_pelanggan, $grand_total, $id_penjualan, $toko_id);
        }
        
        // ✅ SIMPAN DATA STRUK UNTUK POPUP
        $struk_items = [];
        foreach ($items as $row) {
            $id = (int)$row['id_barang'];
            $struk_items[] = [
                'nama_barang' => $barang_names[$id] ?? 'Barang',
                'qty' => $row['qty'],
                'harga_jual' => $row['harga_jual'],
                'subtotal' => $row['qty'] * $row['harga_jual']
            ];
        }
        
        $_SESSION['last_transaction_data'] = [
            'id_penjualan' => $id_penjualan,
            'no_struk' => $no_struk,
            'tanggal_penjualan' => date('d/m/Y H:i'),
            'total_barang' => $total_barang,
            'total_harga' => $total_harga,
            'diskon_amount' => $diskon_amount,
            'grand_total' => $grand_total,
            'jumlah_bayar' => $jumlah_bayar,
            'kembalian' => $kembalian,
            'poin_ditambahkan' => $poin_ditambahkan,
            'items' => $struk_items
        ];
        
        // DEBUG setelah commit
        error_log("Transaksi berhasil. ID Penjualan: " . $id_penjualan);
        
        // Redirect ke halaman yang sama untuk menampilkan popup
        header('Location: pos.php');
        exit();
        
    } catch (Exception $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $error = $ex->getMessage();
        error_log("Error transaksi: " . $error);
        $error_message = $error;
    }
}

// ✅ PERBAIKAN 5: Clear session transaction data jika halaman diakses via GET (bukan submit)
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    unset($_SESSION['last_transaction_key']);
}
?>

<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>POS - Kasir</title>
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
            
            --secondary: #475569;
            --success: #10b981;
            --warning: #d97706;
            --danger: #dc2626;
            --light: #f8fafc;
            --dark: #1e293b;
            --gray: #64748b;
            --gray-light: #e2e8f0;
            --border: #cbd5e1;
            --shadow: 0 1px 2px 0 rgba(0, 0, 0, 0.05);
            --shadow-md: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', system-ui, -apple-system, sans-serif;
            background: linear-gradient(135deg, var(--primary-50) 0%, var(--primary-100) 100%);
            min-height: 100vh;
            color: var(--dark);
            line-height: 1.4;
            font-size: 14px;
        }

        .app-container {
            max-width: 1400px;
            margin: 0 auto;
            padding: 16px;
            display: grid;
            grid-template-columns: 1fr 360px;
            gap: 16px;
            min-height: calc(100vh - 32px);
        }

        /* Header Styles */
        .header {
            background: white;
            border-radius: 10px;
            padding: 16px 20px;
            margin-bottom: 16px;
            box-shadow: var(--shadow-md);
            border: 1px solid var(--primary-200);
            grid-column: 1 / -1;
        }

        .header h1 {
            color: var(--primary-800);
            font-size: 20px;
            font-weight: 700;
            margin-bottom: 6px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .header h1::before {
            content: '🛒';
            font-size: 22px;
            color: var(--primary-600);
        }

        .user-info {
            background: var(--primary-500);
            color: white;
            padding: 6px 14px;
            border-radius: 16px;
            font-size: 13px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            margin-bottom: 6px;
        }

        .store-info {
            color: var(--secondary);
            font-size: 13px;
            display: flex;
            gap: 16px;
            align-items: center;
            flex-wrap: wrap;
        }

        .store-info .badge {
            background: var(--primary-600);
            color: white;
            padding: 3px 10px;
            border-radius: 16px;
            font-size: 11px;
            font-weight: 600;
        }

        /* Main Content */
        .main-content {
            display: grid;
            grid-template-rows: auto 1fr;
            gap: 16px;
        }

        .card {
            background: white;
            border-radius: 10px;
            padding: 18px;
            box-shadow: var(--shadow-md);
            border: 1px solid var(--primary-100);
        }

        .card-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 16px;
            padding-bottom: 12px;
            border-bottom: 2px solid var(--primary-100);
        }

        .card-header h3 {
            color: var(--primary-800);
            font-size: 16px;
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .card-header h3::before {
            font-size: 16px;
        }

        .search-section .card-header h3::before { content: '🔍'; }
        .cart-section .card-header h3::before { content: '🛒'; }
        .member-section .card-header h3::before { content: '👥'; }
        .payment-section .card-header h3::before { content: '💳'; }

        /* Search Section */
        .kelompok-barang-section {
            margin-bottom: 12px;
        }

        .kelompok-barang-label {
            font-weight: 600;
            margin-bottom: 6px;
            color: var(--dark);
            font-size: 13px;
            display: block;
        }

        .kelompok-barang-select {
            width: 100%;
            padding: 10px 12px;
            border: 1px solid var(--primary-200);
            border-radius: 6px;
            font-size: 13px;
            background: white;
            box-shadow: var(--shadow);
            cursor: pointer;
        }

        .kelompok-barang-select:focus {
            outline: none;
            border-color: var(--primary-500);
            box-shadow: 0 0 0 2px var(--primary-100);
        }

        .search-box {
            position: relative;
            margin-bottom: 12px;
        }

        .search-input {
            width: 100%;
            padding: 12px 100px 12px 16px;
            border: 2px solid var(--primary-200);
            border-radius: 8px;
            font-size: 14px;
            transition: all 0.2s ease;
            background: white;
            box-shadow: var(--shadow);
        }

        .search-input:focus {
            outline: none;
            border-color: var(--primary-500);
            box-shadow: 0 0 0 3px var(--primary-100);
        }

        .search-btn {
            position: absolute;
            right: 6px;
            top: 50%;
            transform: translateY(-50%);
            background: var(--primary-500);
            color: white;
            border: none;
            border-radius: 6px;
            padding: 8px 16px;
            cursor: pointer;
            transition: all 0.2s ease;
            font-weight: 600;
            font-size: 13px;
            box-shadow: var(--shadow);
        }

        .search-btn:hover {
            background: var(--primary-600);
        }

        .search-help {
            color: var(--gray);
            font-size: 11px;
            margin-top: 6px;
            text-align: center;
            background: var(--primary-50);
            padding: 6px;
            border-radius: 5px;
            border-left: 3px solid var(--primary-400);
        }

        .results-grid {
            background: white;
            border-radius: 8px;
            border: 1px solid var(--primary-200);
            max-height: 250px;
            overflow-y: auto;
            margin-top: 12px;
            box-shadow: var(--shadow);
        }

        .result-item {
            padding: 12px;
            border-bottom: 1px solid var(--primary-100);
            cursor: pointer;
            transition: all 0.2s ease;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .result-item:hover {
            background: var(--primary-50);
            border-left: 3px solid var(--primary-400);
        }

        .result-item:last-child {
            border-bottom: none;
        }

        .item-info h4 {
            font-weight: 600;
            margin-bottom: 4px;
            color: var(--dark);
            font-size: 14px;
        }

        .item-meta {
            display: flex;
            gap: 10px;
            font-size: 11px;
            color: var(--gray);
        }

        .item-price {
            font-weight: 700;
            color: var(--primary-600);
            font-size: 14px;
            background: var(--primary-50);
            padding: 4px 8px;
            border-radius: 5px;
        }

        /* Cart Section */
        .cart-count {
            background: var(--primary-500);
            color: white;
            padding: 4px 10px;
            border-radius: 16px;
            font-size: 11px;
            font-weight: 700;
        }

        .cart-items {
            flex: 1;
            overflow-y: auto;
            max-height: 320px;
        }

        .cart-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 12px;
            border-bottom: 1px solid var(--primary-100);
            background: white;
            border-radius: 8px;
            margin-bottom: 6px;
            transition: all 0.2s ease;
            box-shadow: var(--shadow);
            border-left: 3px solid var(--primary-400);
        }

        .cart-item:hover {
            box-shadow: var(--shadow-md);
        }

        .item-details {
            flex: 1;
        }

        .item-details h4 {
            font-weight: 600;
            margin-bottom: 4px;
            color: var(--dark);
            font-size: 14px;
        }

        .item-price-qty {
            display: flex;
            gap: 10px;
            font-size: 13px;
            color: var(--gray);
        }

        .item-price-qty .price {
            color: var(--primary-600);
            font-weight: 600;
        }

        .item-actions {
            display: flex;
            gap: 6px;
            align-items: center;
        }

        .qty-btn {
            background: var(--primary-50);
            border: 1px solid var(--primary-200);
            border-radius: 6px;
            padding: 6px 10px;
            cursor: pointer;
            transition: all 0.2s ease;
            font-weight: 700;
            color: var(--primary-700);
            font-size: 12px;
            box-shadow: var(--shadow);
        }

        .qty-btn:hover {
            background: var(--primary-500);
            color: white;
        }

        .qty-display {
            padding: 6px 12px;
            background: white;
            border: 1px solid var(--primary-300);
            border-radius: 6px;
            font-weight: 700;
            min-width: 40px;
            text-align: center;
            color: var(--primary-700);
            font-size: 13px;
        }

        .delete-btn {
            background: var(--danger);
            color: white;
            border: none;
            border-radius: 6px;
            padding: 6px 10px;
            cursor: pointer;
            transition: all 0.2s ease;
            font-size: 12px;
            box-shadow: var(--shadow);
        }

        .delete-btn:hover {
            background: #b91c1c;
        }

        /* Member Section */
        .member-section.active {
            background: var(--primary-50);
            border: 2px solid var(--primary-300);
        }

        .member-search {
            display: flex;
            gap: 6px;
            margin-bottom: 12px;
        }

        .member-input {
            flex: 1;
            padding: 10px 12px;
            border: 1px solid var(--primary-200);
            border-radius: 6px;
            font-size: 13px;
            transition: all 0.2s ease;
        }

        .member-input:focus {
            outline: none;
            border-color: var(--primary-500);
            box-shadow: 0 0 0 2px var(--primary-100);
        }

        .member-btn {
            background: var(--primary-500);
            color: white;
            border: none;
            border-radius: 6px;
            padding: 10px 16px;
            cursor: pointer;
            transition: all 0.2s ease;
            font-weight: 600;
            font-size: 13px;
            box-shadow: var(--shadow);
        }

        .member-btn:hover {
            background: var(--primary-600);
        }

        .member-details {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 8px;
            margin-top: 12px;
        }

        .member-detail {
            background: white;
            padding: 8px;
            border-radius: 6px;
            border: 1px solid var(--primary-200);
            box-shadow: var(--shadow);
        }

        .member-label {
            font-size: 10px;
            color: var(--gray);
            text-transform: uppercase;
            font-weight: 700;
            margin-bottom: 2px;
            letter-spacing: 0.3px;
        }

        .member-value {
            font-size: 12px;
            font-weight: 600;
            color: var(--dark);
        }

        .member-value.diskon {
            color: var(--primary-600);
        }

        .member-value.poin {
            color: var(--warning);
        }

        .clear-member {
            background: var(--danger);
            color: white;
            border: none;
            border-radius: 6px;
            padding: 10px 12px;
            cursor: pointer;
            transition: all 0.2s ease;
            margin-top: 12px;
            width: 100%;
            font-weight: 600;
            font-size: 12px;
            box-shadow: var(--shadow);
        }

        .clear-member:hover {
            background: #b91c1c;
        }

        /* Payment Section */
        .form-group {
            margin-bottom: 12px;
        }

        .form-label {
            display: block;
            font-weight: 600;
            margin-bottom: 6px;
            color: var(--dark);
            font-size: 13px;
        }

        .form-select, .form-input {
            width: 100%;
            padding: 10px 12px;
            border: 1px solid var(--primary-200);
            border-radius: 6px;
            font-size: 13px;
            transition: all 0.2s ease;
            background: white;
            box-shadow: var(--shadow);
        }

        .form-select:focus, .form-input:focus {
            outline: none;
            border-color: var(--primary-500);
            box-shadow: 0 0 0 2px var(--primary-100);
        }

        .summary {
            background: var(--primary-50);
            border-radius: 8px;
            padding: 16px;
            margin: 16px 0;
            border: 1px solid var(--primary-200);
            box-shadow: var(--shadow);
        }

        .summary-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 6px 0;
            border-bottom: 1px solid var(--primary-100);
            font-size: 13px;
        }

        .summary-row:last-child {
            border-bottom: none;
        }

        .summary-total {
            font-weight: 700;
            font-size: 15px;
            color: var(--primary-800);
            border-top: 2px solid var(--primary-300);
            padding-top: 8px;
            background: var(--primary-100);
            margin: 0 -16px;
            padding: 8px 16px;
            border-radius: 0 0 6px 6px;
        }

        .kembalian-section {
            background: var(--primary-500);
            color: white;
            padding: 14px;
            border-radius: 8px;
            text-align: center;
            margin: 12px 0;
            transition: all 0.2s ease;
            box-shadow: var(--shadow-md);
            border: 1px solid var(--primary-400);
        }

        .kembalian-section.negative {
            background: var(--danger);
        }

        .kembalian-label {
            font-size: 12px;
            margin-bottom: 4px;
            font-weight: 600;
            opacity: 0.9;
        }

        .kembalian-value {
            font-size: 20px;
            font-weight: 800;
        }

        .submit-btn {
            width: 100%;
            background: var(--primary-600);
            color: white;
            border: none;
            border-radius: 8px;
            padding: 14px;
            font-size: 15px;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.2s ease;
            box-shadow: var(--shadow-md);
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .submit-btn:hover {
            background: var(--primary-700);
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(5, 150, 105, 0.3);
        }

        .submit-btn:disabled {
            background: var(--gray);
            cursor: not-allowed;
            transform: none;
            box-shadow: none;
        }

        /* Empty States */
        .empty-state {
            text-align: center;
            padding: 30px 16px;
            color: var(--gray);
        }

        .empty-state i {
            font-size: 36px;
            margin-bottom: 12px;
            opacity: 0.5;
        }

        /* Messages */
        .error-message {
            background: #fef2f2;
            color: var(--danger);
            padding: 12px;
            border-radius: 8px;
            border: 1px solid #fecaca;
            margin-bottom: 16px;
            border-left: 4px solid var(--danger);
            font-size: 13px;
        }

        .warning-box {
            background: #fffbeb;
            color: #92400e;
            padding: 12px;
            border-radius: 8px;
            border: 1px solid #fed7aa;
            margin-bottom: 16px;
            border-left: 4px solid var(--warning);
            font-size: 13px;
        }

        /* Popup Struk Styles */
        .struk-popup-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.7);
            display: none;
            justify-content: center;
            align-items: center;
            z-index: 1000;
            backdrop-filter: blur(5px);
        }

        .struk-popup {
            background: white;
            border-radius: 12px;
            width: 90%;
            max-width: 400px;
            max-height: 90vh;
            overflow-y: auto;
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.3);
            animation: popupSlideIn 0.3s ease-out;
        }

        @keyframes popupSlideIn {
            from {
                opacity: 0;
                transform: translateY(-30px) scale(0.9);
            }
            to {
                opacity: 1;
                transform: translateY(0) scale(1);
            }
        }

        .struk-header {
            background: linear-gradient(135deg, var(--primary-600), var(--primary-700));
            color: white;
            padding: 20px;
            text-align: center;
            border-radius: 12px 12px 0 0;
        }

        .struk-header h2 {
            margin: 0;
            font-size: 18px;
            font-weight: 700;
        }

        .struk-content {
            padding: 20px;
        }

        .struk-info {
            margin-bottom: 15px;
        }

        .struk-row {
            display: flex;
            justify-content: space-between;
            margin-bottom: 5px;
            font-size: 13px;
        }

        .struk-label {
            font-weight: 600;
            color: var(--dark);
        }

        .struk-value {
            color: var(--secondary);
        }

        .struk-items {
            margin: 15px 0;
            border-top: 1px solid var(--border);
            border-bottom: 1px solid var(--border);
            padding: 10px 0;
        }

        .struk-item {
            display: flex;
            justify-content: space-between;
            margin-bottom: 8px;
            font-size: 12px;
        }

        .item-name {
            flex: 1;
            font-weight: 500;
        }

        .item-qty {
            margin: 0 10px;
            color: var(--gray);
        }

        .item-subtotal {
            font-weight: 600;
            color: var(--primary-600);
        }

        .struk-totals {
            background: var(--primary-50);
            padding: 15px;
            border-radius: 8px;
            margin: 15px 0;
        }

        .total-row {
            display: flex;
            justify-content: space-between;
            margin-bottom: 8px;
            font-size: 13px;
        }

        .total-grand {
            font-weight: 700;
            font-size: 16px;
            color: var(--primary-700);
            border-top: 2px solid var(--primary-200);
            padding-top: 8px;
            margin-top: 8px;
        }

        .struk-poin {
            background: #fff3cd;
            color: #856404;
            padding: 10px;
            border-radius: 6px;
            text-align: center;
            margin: 10px 0;
            font-size: 12px;
            border: 1px solid #ffeaa7;
        }

        .struk-actions {
            display: flex;
            gap: 10px;
            margin-top: 20px;
        }

        .struk-btn {
            flex: 1;
            padding: 12px;
            border: none;
            border-radius: 8px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
            text-align: center;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 5px;
        }

        .btn-primary {
            background: var(--primary-600);
            color: white;
        }

        .btn-primary:hover {
            background: var(--primary-700);
        }

        .btn-secondary {
            background: var(--secondary);
            color: white;
        }

        .btn-secondary:hover {
            background: #374151;
        }

        .success-badge {
            background: var(--success);
            color: white;
            padding: 8px 15px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 5px;
            margin-bottom: 10px;
        }

        /* Shortcut Help Styles */
        .shortcut-help {
            background: white;
            border-radius: 10px;
            padding: 16px;
            box-shadow: var(--shadow-md);
            border: 2px solid var(--primary-300);
            grid-column: 1 / -1;
            margin-top: 16px;
        }

        .shortcut-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 12px;
            padding-bottom: 8px;
            border-bottom: 2px solid var(--primary-100);
        }

        .shortcut-title {
            font-weight: 700;
            color: var(--primary-800);
            font-size: 14px;
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .shortcut-title::before {
            content: '⌨️';
        }

        .toggle-shortcut {
            background: var(--primary-500);
            color: white;
            border: none;
            border-radius: 6px;
            padding: 6px 12px;
            cursor: pointer;
            font-size: 11px;
            transition: all 0.2s;
            font-weight: 600;
        }

        .toggle-shortcut:hover {
            background: var(--primary-600);
        }

        .shortcut-content {
            display: block;
        }

        .shortcut-content.collapsed {
            display: none;
        }

        .shortcut-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 10px;
        }

        .shortcut-column {
            display: flex;
            flex-direction: column;
            gap: 6px;
        }

        .shortcut-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 6px 0;
            border-bottom: 1px solid var(--primary-50);
        }

        .shortcut-key {
            background: var(--primary-100);
            color: var(--primary-700);
            padding: 4px 8px;
            border-radius: 4px;
            font-family: monospace;
            font-size: 12px;
            font-weight: 600;
            border: 1px solid var(--primary-200);
            min-width: 80px;
            text-align: center;
        }

        .shortcut-desc {
            color: var(--secondary);
            font-size: 12px;
            text-align: right;
            flex: 1;
            margin-left: 10px;
        }

        @media (max-width: 768px) {
            .shortcut-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <!-- Popup Struk -->
    <div class="struk-popup-overlay" id="strukPopup">
        <div class="struk-popup">
            <div class="struk-header">
                <h2>✅ Transaksi Berhasil</h2>
            </div>
            <div class="struk-content">
                <?php if ($struk_data): ?>
                <div class="success-badge">
                    <span>🎉 Transaksi Selesai</span>
                </div>
                
                <div class="struk-info">
                    <div class="struk-row">
                        <span class="struk-label">No. Struk:</span>
                        <span class="struk-value"><?= e($struk_data['no_struk']) ?></span>
                    </div>
                    <div class="struk-row">
                        <span class="struk-label">Tanggal:</span>
                        <span class="struk-value"><?= e($struk_data['tanggal_penjualan']) ?></span>
                    </div>
                </div>

                <div class="struk-items">
                    <?php foreach ($struk_data['items'] as $item): ?>
                    <div class="struk-item">
                        <span class="item-name"><?= e($item['nama_barang']) ?></span>
                        <span class="item-qty"><?= e($item['qty']) ?>x</span>
                        <span class="item-subtotal"><?= rp($item['subtotal']) ?></span>
                    </div>
                    <?php endforeach; ?>
                </div>

                <div class="struk-totals">
                    <div class="total-row">
                        <span>Total Barang:</span>
                        <span><?= e($struk_data['total_barang']) ?> item</span>
                    </div>
                    <div class="total-row">
                        <span>Total Harga:</span>
                        <span><?= rp($struk_data['total_harga']) ?></span>
                    </div>
                    <?php if ($struk_data['diskon_amount'] > 0): ?>
                    <div class="total-row">
                        <span>Diskon:</span>
                        <span>- <?= rp($struk_data['diskon_amount']) ?></span>
                    </div>
                    <?php endif; ?>
                    <div class="total-row total-grand">
                        <span>Grand Total:</span>
                        <span><?= rp($struk_data['grand_total']) ?></span>
                    </div>
                    <div class="total-row">
                        <span>Bayar:</span>
                        <span><?= rp($struk_data['jumlah_bayar']) ?></span>
                    </div>
                    <div class="total-row">
                        <span>Kembalian:</span>
                        <span><strong><?= rp($struk_data['kembalian']) ?></strong></span>
                    </div>
                </div>

                <?php if ($struk_data['poin_ditambahkan'] > 0): ?>
                <div class="struk-poin">
                    ⭐ Member mendapatkan <strong><?= e($struk_data['poin_ditambahkan']) ?> poin</strong>
                </div>
                <?php endif; ?>

                <div class="struk-actions">
                    <button type="button" class="struk-btn btn-secondary" onclick="closeStrukPopup()">
                        ✏️ Transaksi Baru
                    </button>
                    <a href="detail.php?id=<?= e($struk_data['id_penjualan']) ?>" class="struk-btn btn-primary">
                        📋 Detail Lengkap
                    </a>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="app-container">
        <div class="header">
            <div class="user-info">
                Halo, <?= e($_SESSION['nama_user'] ?? 'User') ?>
            </div>
            <h1>Point of Sale - Sistem Kasir</h1>
            <div class="store-info">
                <span class="badge">Kasir Aktif</span>
                <span>📅 <?= date('d/m/Y H:i') ?></span>
                <span>👤 Role: Kasir</span>
                <span>⌨️ Gunakan F1-F3 untuk navigasi cepat</span>
            </div>
        </div>

        <div class="main-content">
            <div class="card search-section">
                <div class="card-header">
                    <h3>Cari / Scan Barang</h3>
                    <small style="color: var(--gray); font-size: 11px;">(F1)</small>
                </div>
                
                <?php if (!empty($error_message)): ?>
                    <div class="error-message">
                        ❌ <?= e($error_message) ?>
                    </div>
                <?php endif; ?>

                <!-- Dropdown Kelompok Barang -->
                <div class="kelompok-barang-section">
                    <label class="kelompok-barang-label">🏷️ Kelompok Barang</label>
                    <select id="kelompok-barang-select" class="kelompok-barang-select" onchange="filterByKelompokBarang()">
                        <option value="">-- Semua Kelompok --</option>
                        <?php foreach ($kelompok_barang_list as $kelompok): ?>
                            <option value="<?= $kelompok['id_kelompok'] ?>">
                                <?= e($kelompok['nama_kelompok']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="search-box">
                    <input type="text" id="q" class="search-input" placeholder="🔍 Scan barcode / ketik nama barang..." autofocus>
                    <button class="search-btn" onclick="scan()">
                        Cari
                    </button>
                </div>
                <div class="search-help">
                    Enter: cari barcode/kode • Ketik 2+ huruf: live search
                </div>

                <div id="results" class="results-grid">
                    <div class="empty-state">
                        <i>🔍</i>
                        <div>Masukkan kata kunci pencarian</div>
                    </div>
                </div>
            </div>

            <div class="card cart-section">
                <div class="card-header">
                    <h3>Keranjang Belanja</h3>
                    <div class="cart-count" id="cart-count">0 items</div>
                </div>

                <div id="cart" class="cart-items">
                    <div class="empty-state">
                        <i>🛒</i>
                        <div>Keranjang belanja kosong</div>
                    </div>
                </div>
            </div>
        </div>

        <div class="sidebar">
            <div class="card member-section" id="member-section">
                <div class="card-header">
                    <h3>Data Pelanggan</h3>
                    <small style="color: var(--gray); font-size: 11px;">(F2)</small>
                </div>

                <div class="member-search">
                    <input type="text" id="search-member" class="member-input" placeholder="Cari nama/telepon/kode...">
                    <button class="member-btn" onclick="searchMember()">Cari</button>
                </div>

                <div id="member-details" style="display: none;">
                    <div class="member-details">
                        <div class="member-detail">
                            <div class="member-label">Nama</div>
                            <div class="member-value" id="member-nama">-</div>
                        </div>
                        <div class="member-detail">
                            <div class="member-label">Kode</div>
                            <div class="member-value" id="member-kode">-</div>
                        </div>
                        <div class="member-detail">
                            <div class="member-label">Telepon</div>
                            <div class="member-value" id="member-telepon">-</div>
                        </div>
                        <div class="member-detail">
                            <div class="member-label">Tipe</div>
                            <div class="member-value" id="member-tipe">-</div>
                        </div>
                        <div class="member-detail">
                            <div class="member-label">Diskon</div>
                            <div class="member-value diskon" id="member-diskon">-</div>
                        </div>
                        <div class="member-detail">
                            <div class="member-label">Poin</div>
                            <div class="member-value poin" id="member-poin">-</div>
                        </div>
                    </div>
                    <button type="button" class="clear-member" onclick="clearMember()">
                        🗑️ Hapus Pelanggan (Delete)
                    </button>
                </div>
            </div>

            <div class="card payment-section">
                <div class="card-header">
                    <h3>Pembayaran</h3>
                    <small style="color: var(--gray); font-size: 11px;">(F3)</small>
                </div>

                <?php if (empty($metode_bayar)): ?>
                    <div class="warning-box">
                        ⚠️ <strong>Metode bayar belum tersedia.</strong>
                    </div>
                <?php endif; ?>

                <form method="POST" id="form-transaksi">
                    <input type="hidden" name="proses_transaksi" value="1">
                    <input type="hidden" name="id_pelanggan" id="id_pelanggan" value="">

                    <div class="form-group">
                        <label class="form-label">💳 Metode Bayar</label>
                        <select name="id_metode_bayar" class="form-select" required <?= empty($metode_bayar) ? 'disabled' : '' ?>>
                            <?php if (!empty($metode_bayar)): ?>
                                <?php foreach ($metode_bayar as $m): ?>
                                    <option value="<?= (int)$m['id_metode_bayar'] ?>"><?= e($m['nama_metode']) ?></option>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <option value="">-- Tidak ada metode bayar --</option>
                            <?php endif; ?>
                        </select>
                    </div>

                    <div class="summary">
                        <div class="summary-row">
                            <span>Total Barang</span>
                            <span id="d_total_barang">0</span>
                        </div>
                        <div class="summary-row">
                            <span>Total Harga</span>
                            <span id="d_total_harga">Rp 0</span>
                        </div>
                        <div class="summary-row">
                            <span>Diskon Member</span>
                            <span id="d_diskon">0% (Rp 0)</span>
                        </div>
                        <div class="summary-row summary-total">
                            <span>Grand Total</span>
                            <span id="d_grand_total">Rp 0</span>
                        </div>
                        <div class="summary-row">
                            <span>Poin Didapat</span>
                            <span id="d_poin">+0</span>
                        </div>

                        <input type="hidden" name="total_barang" id="total_barang" value="0">
                        <input type="hidden" name="total_harga"  id="total_harga"  value="0">
                        <input type="hidden" name="diskon"       id="diskon"       value="0">
                        <input type="hidden" name="grand_total"  id="grand_total"  value="0">
                    </div>

                    <div class="form-group">
                        <label class="form-label">💵 Jumlah Bayar</label>
                        <input type="number" name="jumlah_bayar" id="jumlah_bayar" class="form-input" 
                               min="0" step="100" value="0" oninput="calcKembalian()" 
                               <?= empty($metode_bayar) ? 'disabled' : '' ?>>
                    </div>

                    <div id="kembalian-display" class="kembalian-section">
                        <div class="kembalian-label">KEMBALIAN</div>
                        <div class="kembalian-value" id="view_kembalian">Rp 0</div>
                    </div>

                    <button type="submit" class="submit-btn" id="submit-btn" <?= empty($metode_bayar) ? 'disabled' : '' ?>>
                        <?php if (empty($metode_bayar)): ?>
                            ❌ TIDAK DAPAT PROSES
                        <?php else: ?>
                            ✅ PROSES TRANSAKSI (Ctrl+Enter)
                        <?php endif; ?>
                    </button>
                </form>
            </div>
        </div>

        <!-- Shortcut Help Section -->
        <div class="shortcut-help">
            <div class="shortcut-header">
                <div class="shortcut-title">Keyboard Shortcuts</div>
                <button class="toggle-shortcut" onclick="toggleShortcutHelp()" id="toggleShortcutBtn">Sembunyikan</button>
            </div>
            <div class="shortcut-content" id="shortcutContent">
                <div class="shortcut-grid">
                    <div class="shortcut-column">
                        <div class="shortcut-item">
                            <span class="shortcut-key">F1</span>
                            <span class="shortcut-desc">Focus Search Barang</span>
                        </div>
                        <div class="shortcut-item">
                            <span class="shortcut-key">F2</span>
                            <span class="shortcut-desc">Focus Member Search</span>
                        </div>
                        <div class="shortcut-item">
                            <span class="shortcut-key">F3</span>
                            <span class="shortcut-desc">Focus Jumlah Bayar</span>
                        </div>
                        <div class="shortcut-item">
                            <span class="shortcut-key">Enter</span>
                            <span class="shortcut-desc">Scan/Cari Barang</span>
                        </div>
                    </div>
                    <div class="shortcut-column">
                        <div class="shortcut-item">
                            <span class="shortcut-key">Ctrl + Enter</span>
                            <span class="shortcut-desc">Proses Transaksi</span>
                        </div>
                        <div class="shortcut-item">
                            <span class="shortcut-key">Esc</span>
                            <span class="shortcut-desc">Clear Search/Cancel</span>
                        </div>
                        <div class="shortcut-item">
                            <span class="shortcut-key">Delete</span>
                            <span class="shortcut-desc">Hapus Pelanggan</span>
                        </div>
                        <div class="shortcut-item">
                            <span class="shortcut-key">F9</span>
                            <span class="shortcut-desc">Toggle Shortcut Help</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        // ===== Data dari PHP
        const BARANG = <?= json_encode($barang, JSON_UNESCAPED_UNICODE) ?>;
        const PELANGGAN = <?= json_encode($pelanggan_list, JSON_UNESCAPED_UNICODE) ?>;

        let cart = [];
        let selectedMember = null;
        let diskonPersen = 0;
        let filteredBarang = BARANG;

        // ---- Formatting
        const fmt = new Intl.NumberFormat('id-ID');
        const rp  = n => 'Rp ' + fmt.format(Math.round(n || 0));

        // ---- Shortcut Help Functions
        function toggleShortcutHelp() {
            const content = document.getElementById('shortcutContent');
            const btn = document.getElementById('toggleShortcutBtn');
            
            if (content.classList.contains('collapsed')) {
                content.classList.remove('collapsed');
                btn.textContent = 'Sembunyikan';
            } else {
                content.classList.add('collapsed');
                btn.textContent = 'Tampilkan';
            }
        }

        // ---- Keyboard Shortcuts
        function setupKeyboardShortcuts() {
            document.addEventListener('keydown', function(e) {
                // F1 - Focus search barang
                if (e.key === 'F1') {
                    e.preventDefault();
                    document.getElementById('q').focus();
                    return;
                }
                
                // F2 - Focus member search
                if (e.key === 'F2') {
                    e.preventDefault();
                    document.getElementById('search-member').focus();
                    return;
                }
                
                // F3 - Focus jumlah bayar
                if (e.key === 'F3') {
                    e.preventDefault();
                    document.getElementById('jumlah_bayar').focus();
                    return;
                }
                
                // F9 - Toggle shortcut help
                if (e.key === 'F9') {
                    e.preventDefault();
                    toggleShortcutHelp();
                    return;
                }
                
                // Ctrl + Enter - Process transaction
                if (e.ctrlKey && e.key === 'Enter') {
                    e.preventDefault();
                    const submitBtn = document.getElementById('submit-btn');
                    if (!submitBtn.disabled) {
                        submitBtn.click();
                    }
                    return;
                }
                
                // Escape - Clear search
                if (e.key === 'Escape') {
                    e.preventDefault();
                    const searchInput = document.getElementById('q');
                    if (document.activeElement === searchInput && searchInput.value) {
                        searchInput.value = '';
                        renderResults([]);
                    } else {
                        searchInput.focus();
                    }
                    return;
                }
                
                // Delete - Clear member
                if (e.key === 'Delete' && selectedMember) {
                    e.preventDefault();
                    if (confirm('Hapus pelanggan dari transaksi?')) {
                        clearMember();
                    }
                    return;
                }
            });
        }

        // ---- Popup Functions
        function showStrukPopup() {
            const popup = document.getElementById('strukPopup');
            if (popup) {
                popup.style.display = 'flex';
                console.log('Popup struk ditampilkan');
            }
        }

        function closeStrukPopup() {
            const popup = document.getElementById('strukPopup');
            if (popup) {
                popup.style.display = 'none';
                // Reset cart setelah menutup popup
                cart = [];
                renderCart();
                calcAll();
                // Clear form
                document.getElementById('jumlah_bayar').value = '0';
                document.getElementById('q').focus();
            }
        }

        // Tampilkan popup jika ada data struk
        <?php if ($struk_data): ?>
        document.addEventListener('DOMContentLoaded', function() {
            console.log('Data struk tersedia, menampilkan popup...');
            setTimeout(showStrukPopup, 100);
        });
        <?php endif; ?>

        // Close popup ketika klik di luar
        document.getElementById('strukPopup').addEventListener('click', function(e) {
            if (e.target === this) {
                closeStrukPopup();
            }
        });

        // ---- Filter by Kelompok Barang
        function filterByKelompokBarang() {
            const selectedKelompok = document.getElementById('kelompok-barang-select').value;
            
            if (!selectedKelompok) {
                filteredBarang = BARANG;
            } else {
                filteredBarang = BARANG.filter(b => 
                    b.id_kelompok == selectedKelompok
                );
            }
            
            // Update hasil pencarian
            const q = document.getElementById('q').value.trim().toLowerCase();
            if (q.length >= 2) {
                liveSearch();
            } else {
                renderResults([]);
            }
        }

        // ---- Search Member
        function searchMember() {
            const query = document.getElementById('search-member').value.trim().toLowerCase();
            if (!query) {
                alert('Masukkan nama, no HP, atau kode member untuk mencari');
                return;
            }

            const found = PELANGGAN.find(p => 
                (p.nama_pelanggan && p.nama_pelanggan.toLowerCase().includes(query)) ||
                (p.telepon && p.telepon.includes(query)) ||
                (p.kode_pelanggan && p.kode_pelanggan.toLowerCase().includes(query))
            );

            if (found) {
                selectMember(found);
            } else {
                alert('Member tidak ditemukan');
                document.getElementById('search-member').value = '';
                document.getElementById('search-member').focus();
            }
        }

        function selectMember(member) {
            selectedMember = member;
            
            // Update UI
            document.getElementById('member-nama').textContent = member.nama_pelanggan;
            document.getElementById('member-kode').textContent = member.kode_pelanggan || '-';
            document.getElementById('member-telepon').textContent = member.telepon || '-';
            document.getElementById('member-tipe').textContent = member.tipe_member;
            document.getElementById('member-diskon').textContent = member.diskon + '%';
            document.getElementById('member-poin').textContent = member.poin || '0';
            
            document.getElementById('id_pelanggan').value = member.id_pelanggan;
            
            // Show member details
            document.getElementById('member-details').style.display = 'block';
            document.getElementById('member-section').classList.add('active');
            
            // Update diskon dan recalc
            diskonPersen = parseFloat(member.diskon) || 0;
            calcAll();
            
            // Clear search input
            document.getElementById('search-member').value = '';
        }

        function clearMember() {
            selectedMember = null;
            document.getElementById('search-member').value = '';
            document.getElementById('id_pelanggan').value = '';
            document.getElementById('member-details').style.display = 'none';
            document.getElementById('member-section').classList.remove('active');
            diskonPersen = 0;
            calcAll();
        }

        // ---- Search Barang
        function renderResults(list){
            const el = document.getElementById('results');
            el.innerHTML = '';
            
            if (!list || list.length===0) {
                el.innerHTML = `
                    <div class="empty-state">
                        <i>🔍</i>
                        <div>Tidak ada hasil ditemukan</div>
                    </div>
                `;
                return;
            }
            
            list.forEach(b=>{
                const div = document.createElement('div');
                div.className = 'result-item slide-in';
                div.onclick = ()=>addToCart(b);
                div.innerHTML = `
                    <div class="item-info">
                        <h4>${b.nama_barang}</h4>
                        <div class="item-meta">
                            <span>Kode: ${b.kode_barang ?? '-'}</span>
                            <span>Stok: ${b.stok_akhir}</span>
                            ${b.nama_kelompok ? `<span>Kelompok: ${b.nama_kelompok}</span>` : ''}
                        </div>
                    </div>
                    <div class="item-price">${rp(b.harga_jual)}</div>
                `;
                el.appendChild(div);
            });
        }

        function liveSearch(){
            const q = (document.getElementById('q').value || '').trim().toLowerCase();
            if (q.length < 2) { 
                document.getElementById('results').innerHTML = `
                    <div class="empty-state">
                        <i>🔍</i>
                        <div>Masukkan kata kunci pencarian</div>
                    </div>
                `; 
                return; 
            }
            const res = filteredBarang.filter(b =>
                (b.barcode && b.barcode.toLowerCase().includes(q)) ||
                (b.kode_barang && b.kode_barang.toLowerCase().includes(q)) ||
                (b.nama_barang && b.nama_barang.toLowerCase().includes(q))
            );
            renderResults(res.slice(0,50));
        }

        function scan(){
            const q = (document.getElementById('q').value || '').trim().toLowerCase();
            if (!q) return;
            const hit = filteredBarang.find(b =>
                (b.barcode && b.barcode.toLowerCase()===q) ||
                (b.kode_barang && b.kode_barang.toLowerCase()===q)
            ) || filteredBarang.find(b => (b.nama_barang || '').toLowerCase()===q);
            if (hit) { 
                addToCart(hit); 
                document.getElementById('q').value = '';
                document.getElementById('q').focus();
            } else {
                alert('Barang tidak ditemukan!');
            }
        }

        // ---- Cart Management
        function addToCart(b){
            const ex = cart.find(x=>x.id_barang==b.id_barang);
            if (ex) {
                if (ex.qty >= b.stok_akhir) { 
                    alert('Stok tidak mencukupi!'); 
                    return; 
                }
                ex.qty += 1;
                ex.subtotal = ex.qty * ex.harga_jual;
            } else {
                if (b.stok_akhir < 1) { 
                    alert('Stok tidak mencukupi!'); 
                    return; 
                }
                cart.push({
                    id_barang: b.id_barang,
                    nama_barang: b.nama_barang,
                    harga_jual: parseFloat(b.harga_jual),
                    qty: 1,
                    subtotal: parseFloat(b.harga_jual),
                    stok: parseInt(b.stok_akhir||0,10)
                });
            }
            renderCart(); 
            calcAll();
        }

        function inc(i){ 
            if (cart[i].qty < cart[i].stok){ 
                cart[i].qty++; 
                cart[i].subtotal=cart[i].qty*cart[i].harga_jual; 
                renderCart(); 
                calcAll(); 
            } else {
                alert('Stok tidak mencukupi!');
            }
        }

        function dec(i){ 
            cart[i].qty--; 
            if (cart[i].qty<=0){ 
                cart.splice(i,1);
            } else { 
                cart[i].subtotal=cart[i].qty*cart[i].harga_jual;
            } 
            renderCart(); 
            calcAll(); 
        }

        function delI(i){ 
            if (confirm('Hapus barang dari keranjang?')) {
                cart.splice(i,1); 
                renderCart(); 
                calcAll(); 
            }
        }

        function renderCart(){
            const c = document.getElementById('cart');
            const count = document.getElementById('cart-count');
            
            count.textContent = cart.length + ' item' + (cart.length !== 1 ? 's' : '');
            
            c.innerHTML = '';
            if (cart.length===0) { 
                c.innerHTML = `
                    <div class="empty-state">
                        <i>🛒</i>
                        <div>Keranjang belanja kosong</div>
                    </div>
                `; 
                return; 
            }
            
            cart.forEach((it,i)=>{
                const div = document.createElement('div');
                div.className = 'cart-item slide-in';
                div.innerHTML = `
                    <div class="item-details">
                        <h4>${it.nama_barang}</h4>
                        <div class="item-price-qty">
                            <span class="price">${rp(it.harga_jual)}</span>
                            <span>× ${it.qty}</span>
                        </div>
                    </div>
                    <div class="item-actions">
                        <button type="button" class="qty-btn" onclick="dec(${i})">-</button>
                        <span class="qty-display">${it.qty}</span>
                        <button type="button" class="qty-btn" onclick="inc(${i})">+</button>
                        <button type="button" class="delete-btn" onclick="delI(${i})">🗑️</button>
                    </div>
                `;
                c.appendChild(div);
            });

            // Sinkronkan hidden inputs
            document.querySelectorAll('#form-transaksi input[name^="barang"]').forEach(e=>e.remove());
            const form = document.getElementById('form-transaksi');
            cart.forEach((it, idx)=>{
                form.insertAdjacentHTML('beforeend', `
                    <input type="hidden" name="barang[${idx}][id_barang]"  value="${it.id_barang}">
                    <input type="hidden" name="barang[${idx}][qty]"        value="${it.qty}">
                    <input type="hidden" name="barang[${idx}][harga_jual]" value="${it.harga_jual}">
                    <input type="hidden" name="barang[${idx}][subtotal]"   value="${it.subtotal}">
                `);
            });
        }

        // ---- Calculations
        function calcAll(){
            // Total
            let tb=0, th=0;
            cart.forEach(it=>{ tb+=it.qty; th+=it.subtotal; });

            const diskon = Math.round(th * (diskonPersen/100));
            const grand  = th - diskon;
            
            // Hitung poin (contoh: 1 poin per Rp 10.000)
            const poin = Math.floor(grand / 10000);

            // Set UI
            document.getElementById('d_total_barang').textContent = tb;
            document.getElementById('d_total_harga').textContent  = rp(th);
            document.getElementById('d_diskon').textContent       = `${diskonPersen}% (${rp(diskon)})`;
            document.getElementById('d_grand_total').textContent  = rp(grand);
            document.getElementById('d_poin').textContent         = `+${poin}`;

            // Hidden
            document.getElementById('total_barang').value = tb;
            document.getElementById('total_harga').value  = th;
            document.getElementById('diskon').value       = diskon;
            document.getElementById('grand_total').value  = grand;

            // Update tombol submit
            updateSubmitButton();

            // Kembalian
            calcKembalian();
        }

        function calcKembalian(){
            const bayar = parseFloat(document.getElementById('jumlah_bayar').value || 0);
            const grand = parseFloat(document.getElementById('grand_total').value || 0);
            const k     = Math.round(bayar - grand);

            const container = document.getElementById('kembalian-display');
            
            if (k >= 0) {
                container.className = 'kembalian-section';
                container.innerHTML = `
                    <div class="kembalian-label">KEMBALIAN</div>
                    <div class="kembalian-value">${rp(k)}</div>
                `;
            } else {
                container.className = 'kembalian-section negative';
                container.innerHTML = `
                    <div class="kembalian-label">KURANG BAYAR</div>
                    <div class="kembalian-value">${rp(Math.abs(k))}</div>
                `;
            }

            // Update tombol submit
            updateSubmitButton();
        }

        function updateSubmitButton() {
            const btn = document.getElementById('submit-btn');
            const bayar = parseFloat(document.getElementById('jumlah_bayar').value || 0);
            const grand = parseFloat(document.getElementById('grand_total').value || 0);
            const cartEmpty = cart.length === 0;

            if (cartEmpty) {
                btn.disabled = true;
                btn.innerHTML = '🛒 KERANJANG KOSONG';
            } else if (bayar < grand) {
                btn.disabled = true;
                btn.innerHTML = '❌ BAYAR KURANG';
            } else {
                btn.disabled = false;
                btn.innerHTML = '✅ PROSES TRANSAKSI (Ctrl+Enter)';
            }
        }

        // Event Listeners
        document.getElementById('q').addEventListener('input', liveSearch);
        document.getElementById('q').addEventListener('keypress', function(e) {
            if (e.key === 'Enter') scan();
        });
        document.getElementById('search-member').addEventListener('keypress', function(e) {
            if (e.key === 'Enter') searchMember();
        });
        document.getElementById('jumlah_bayar').addEventListener('input', calcKembalian);

        // Form submission
        document.getElementById('form-transaksi').addEventListener('submit', function(e) {
            const bayar = parseFloat(document.getElementById('jumlah_bayar').value || 0);
            const grand = parseFloat(document.getElementById('grand_total').value || 0);
            const cartEmpty = cart.length === 0;

            if (cartEmpty) {
                e.preventDefault();
                alert('Keranjang belanja masih kosong!');
                return;
            }

            if (bayar < grand) {
                e.preventDefault();
                alert('Jumlah bayar kurang dari total!');
                return;
            }

            if (!confirm('Proses transaksi ini?')) {
                e.preventDefault();
            }
            
            // Tampilkan loading state
            const btn = document.getElementById('submit-btn');
            btn.disabled = true;
            btn.innerHTML = '⏳ Memproses...';
        });

        // Initialize
        setupKeyboardShortcuts();
        renderResults([]);
        renderCart();
        calcAll();

        // Auto focus on search input
        document.getElementById('q').focus();
    </script>
</body>
</html>
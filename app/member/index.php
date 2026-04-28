<?php
// member/index.php
require_once '../config/database.php';

checkLogin();

$user_role = $_SESSION['role'];
$nama_user = $_SESSION['nama_lengkap'];

// Check role - hanya admin cabang (3) dan kasir (4) yang boleh akses
checkRole([3, 4]);

// Ambil id_toko dari session atau dari database jika tidak ada di session
if (!isset($_SESSION['id_toko']) || empty($_SESSION['id_toko'])) {
    $user_info = getUserInfo($pdo, $_SESSION['user_id']);
    $id_toko = $user_info['id_toko'];
} else {
    $id_toko = $_SESSION['id_toko'];
}

// Config level member
$level_config = [
    'bronze' => [
        'min_poin' => 0,
        'max_poin' => 999,
        'diskon' => 2,
        'bonus_poin' => 1.0,
        'promo' => 'Kadang dapat promo',
        'color' => '#92400e',
        'bg_color' => '#fef3c7'
    ],
    'silver' => [
        'min_poin' => 1000,
        'max_poin' => 4999,
        'diskon' => 4,
        'bonus_poin' => 1.2,
        'promo' => 'Sering dapat promo',
        'color' => '#374151',
        'bg_color' => '#e5e7eb'
    ],
    'gold' => [
        'min_poin' => 5000,
        'max_poin' => 9999,
        'diskon' => 7,
        'bonus_poin' => 1.5,
        'promo' => 'Dapat promo eksklusif',
        'color' => '#92400e',
        'bg_color' => '#fef3c7'
    ],
    'platinum' => [
        'min_poin' => 10000,
        'max_poin' => 999999,
        'diskon' => 10,
        'bonus_poin' => 2.0,
        'promo' => 'Dapat voucher bulanan',
        'color' => '#1e40af',
        'bg_color' => '#dbeafe'
    ]
];

// FUNGSI GENERATE KODE MEMBER OTOMATIS
function generateKodeMember($pdo, $id_toko) {
    // Cari angka maksimum dari kode yang ada
    $sql = "SELECT MAX(CAST(SUBSTRING(kode_member, 5) AS UNSIGNED)) as max_number 
            FROM members 
            WHERE id_toko = ? AND kode_member REGEXP '^MEM-[0-9]+$'";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$id_toko]);
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    
    $next_number = 1;
    if ($result && $result['max_number'] !== null) {
        $next_number = $result['max_number'] + 1;
    }
    
    // Generate kode
    return "MEM-" . str_pad($next_number, 3, '0', STR_PAD_LEFT);
}

// FUNGSI CEK KODE MEMBER SUDAH ADA
function isKodeMemberExists($pdo, $kode_member, $id_toko) {
    $sql = "SELECT COUNT(*) as count FROM members WHERE kode_member = ? AND id_toko = ?";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$kode_member, $id_toko]);
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    return $result['count'] > 0;
}

// FUNGSI UNTUK MENAMBAH MEMBER BARU - DIPERBAIKI
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['tambah_member'])) {
    try {
        // Validasi input
        $nama_member = trim($_POST['nama_lengkap']);
        $no_telepon = trim($_POST['telepon']);
        $email = trim($_POST['email'] ?? '');
        $alamat = trim($_POST['alamat'] ?? '');
        
        // Handle kode member - manual atau otomatis
        $kode_member_input = trim($_POST['kode_member'] ?? '');
        $use_auto_kode = isset($_POST['use_auto_kode']) && $_POST['use_auto_kode'] == '1';
        
        if ($use_auto_kode) {
            // Gunakan kode otomatis
            $kode_member = generateKodeMember($pdo, $id_toko);
        } else {
            // Gunakan kode manual
            if (empty($kode_member_input)) {
                throw new Exception("Kode member harus diisi!");
            }
            $kode_member = $kode_member_input;
            
            // Validasi format kode member
            if (!preg_match('/^[A-Za-z0-9\-_]+$/', $kode_member)) {
                throw new Exception("Format kode member tidak valid! Hanya boleh huruf, angka, dan dash.");
            }
            
            // Cek apakah kode manual sudah ada
            if (isKodeMemberExists($pdo, $kode_member, $id_toko)) {
                throw new Exception("Kode member '$kode_member' sudah digunakan. Silakan gunakan kode lain.");
            }
        }
        
        // Validasi wajib
        if (empty($nama_member) || empty($no_telepon)) {
            throw new Exception("Nama lengkap dan nomor telepon harus diisi!");
        }
        
        // Validasi format telepon
        $clean_telepon = preg_replace('/[^0-9]/', '', $no_telepon);
        if (strlen($clean_telepon) < 10 || strlen($clean_telepon) > 15) {
            throw new Exception("Format nomor telepon tidak valid! Harus 10-15 digit angka.");
        }
        
        // Debug log
        error_log("Menambahkan member: $nama_member, Kode: $kode_member, Telepon: $clean_telepon");
        
        // Insert ke database
        $sql = "INSERT INTO members (id_toko, kode_member, nama_member, no_telepon, email, alamat, level, total_poin, diskon_percent, bergabung_sejak, status, created_at) 
                VALUES (?, ?, ?, ?, ?, ?, 'bronze', 0, 2, CURDATE(), 'active', NOW())";
        
        $stmt = $pdo->prepare($sql);
        $result = $stmt->execute([$id_toko, $kode_member, $nama_member, $clean_telepon, $email, $alamat]);
        
        if ($result && $stmt->rowCount() > 0) {
            $kode_type = $use_auto_kode ? "otomatis" : "manual";
            $_SESSION['success_message'] = "✅ Member <strong>$nama_member</strong> berhasil ditambahkan dengan kode $kode_type: <strong>$kode_member</strong>!";
            
            // Redirect untuk menghindari resubmit form
            header("Location: index.php");
            exit;
        } else {
            throw new Exception("Gagal menambahkan member ke database. Tidak ada row yang terpengaruh.");
        }
        
    } catch (PDOException $e) {
        error_log("Database error saat tambah member: " . $e->getMessage());
        if ($e->getCode() == 23000) {
            $_SESSION['error_message'] = "❌ Kode member '$kode_member' sudah digunakan. Silakan gunakan kode lain.";
        } else {
            $_SESSION['error_message'] = "❌ Gagal menambahkan member: " . $e->getMessage();
        }
    } catch (Exception $e) {
        $_SESSION['error_message'] = "❌ " . $e->getMessage();
    }
}

// Fungsi untuk mendapatkan data member dari database
function getMembers($pdo, $id_toko) {
    $sql = "SELECT * FROM members WHERE id_toko = ? ORDER BY 
            CASE status 
                WHEN 'active' THEN 1 
                WHEN 'inactive' THEN 2 
            END,
            created_at DESC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$id_toko]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Fungsi untuk mengubah status member
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ubah_status'])) {
    try {
        $member_id = $_POST['member_id'];
        $status = $_POST['status'];
        
        $sql = "UPDATE members SET status = ? WHERE id = ? AND id_toko = ?";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$status, $member_id, $id_toko]);
        
        $status_text = $status === 'active' ? 'diaktifkan' : 'dinonaktifkan';
        $_SESSION['success_message'] = "✅ Member berhasil $status_text!";
        header("Location: index.php");
        exit;
    } catch (PDOException $e) {
        $_SESSION['error_message'] = "❌ Gagal mengubah status member: " . $e->getMessage();
    }
}

// FUNGSI BARU: Reset poin member
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reset_poin'])) {
    try {
        $member_id = $_POST['member_id'];
        
        // Dapatkan poin sebelum reset
        $sql = "SELECT total_poin FROM members WHERE id = ? AND id_toko = ?";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$member_id, $id_toko]);
        $member = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($member) {
            // Reset poin ke 0
            $sql = "UPDATE members SET total_poin = 0, level = 'bronze', diskon_percent = 2 WHERE id = ? AND id_toko = ?";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$member_id, $id_toko]);
            
            $_SESSION['success_message'] = "✅ Poin member berhasil direset!";
        }
        
        header("Location: index.php");
        exit;
    } catch (PDOException $e) {
        $_SESSION['error_message'] = "❌ Gagal reset poin: " . $e->getMessage();
    }
}

// Ambil data member dari database
$members = getMembers($pdo, $id_toko);

// Hitung statistik
$total_member = count($members);
$member_aktif = 0;
$member_gold_plus = 0;
$total_diskon = 0;
$total_poin_all = 0;

foreach ($members as $member) {
    if ($member['status'] === 'active') {
        $member_aktif++;
        $total_poin_all += $member['total_poin'];
    }
    if (in_array($member['level'], ['gold', 'platinum']) && $member['status'] === 'active') {
        $member_gold_plus++;
    }
    if ($member['status'] === 'active') {
        $total_diskon += $member['diskon_percent'];
    }
}

$rata_diskon = $member_aktif > 0 ? number_format($total_diskon / $member_aktif, 1) : 0;
$rata_poin = $member_aktif > 0 ? number_format($total_poin_all / $member_aktif, 0) : 0;

// Simpan variabel untuk digunakan di HTML
$display_user_role = $user_role;
$display_nama_user = $nama_user;
$display_total_member = $total_member;
$display_member_aktif = $member_aktif;
$display_member_gold_plus = $member_gold_plus;
$display_rata_diskon = $rata_diskon;
$display_rata_poin = $rata_poin;
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manajemen Member - KasirKu</title>
    <style>
        :root {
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
            --gray-50: #f8fafc;
            --gray-100: #f1f5f9;
            --gray-200: #e2e8f0;
            --gray-300: #cbd5e1;
            --gray-400: #94a3b8;
            --gray-500: #64748b;
            --gray-600: #475569;
            --gray-700: #334155;
            --gray-800: #1e293b;
            --gray-900: #0f172a;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', system-ui, sans-serif;
            background: var(--gray-50);
            min-height: 100vh;
            color: var(--gray-700);
            line-height: 1.5;
            font-size: 16px;
        }

        .app {
            display: flex;
            min-height: 100vh;
        }

        .main-content {
            flex: 1;
            margin-left: 280px;
            padding: 2rem;
            transition: margin-left 0.3s ease;
        }

        .page-header {
            background: white;
            padding: 2rem;
            border-radius: 16px;
            box-shadow: 0 4px 12px rgba(6, 95, 70, 0.12);
            margin-bottom: 2rem;
            border: 1px solid var(--primary-100);
        }

        .page-title {
            font-size: 2rem;
            font-weight: 800;
            color: var(--primary-800);
            margin-bottom: 0.5rem;
        }

        .page-subtitle {
            color: var(--gray-600);
            font-size: 1.2rem;
            margin-bottom: 1.5rem;
        }

        .user-info {
            display: flex;
            align-items: center;
            gap: 1rem;
            flex-wrap: wrap;
        }

        .user-greeting {
            color: var(--gray-600);
            font-size: 1.1rem;
        }

        .user-role {
            background: var(--primary-500);
            color: white;
            padding: 0.5rem 1.2rem;
            border-radius: 16px;
            font-size: 1rem;
            font-weight: 700;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }

        .stat-card {
            background: white;
            padding: 1.5rem;
            border-radius: 12px;
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.08);
            border: 1px solid var(--gray-200);
            text-align: center;
            transition: all 0.3s ease;
        }

        .stat-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 8px 20px rgba(6, 95, 70, 0.15);
        }

        .stat-icon {
            font-size: 2rem;
            margin-bottom: 1rem;
            opacity: 0.8;
        }

        .stat-number {
            font-size: 2.2rem;
            font-weight: 800;
            color: var(--primary-700);
            margin-bottom: 0.5rem;
        }

        .stat-label {
            color: var(--gray-600);
            font-size: 1rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }

        .card {
            background: white;
            border-radius: 16px;
            box-shadow: 0 4px 12px rgba(6, 95, 70, 0.12);
            border: 1px solid var(--gray-200);
            margin-bottom: 2rem;
        }

        .card-header {
            padding: 1.5rem 2rem;
            border-bottom: 1px solid var(--gray-200);
            display: flex;
            justify-content: space-between;
            align-items: center;
            background: var(--primary-50);
        }

        .card-title {
            font-size: 1.5rem;
            font-weight: 800;
            color: var(--primary-800);
        }

        .btn {
            padding: 0.8rem 1.5rem;
            border: none;
            border-radius: 10px;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            font-size: 1rem;
            font-family: inherit;
        }

        .btn-primary {
            background: var(--primary-500);
            color: white;
        }

        .btn-primary:hover {
            background: var(--primary-600);
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(16, 185, 129, 0.3);
        }

        .btn-secondary {
            background: var(--gray-400);
            color: white;
        }

        .btn-secondary:hover {
            background: var(--gray-500);
            transform: translateY(-2px);
        }

        .search-box {
            display: flex;
            gap: 1rem;
            margin: 1.5rem;
        }

        .search-input {
            flex: 1;
            padding: 1rem 1.2rem;
            border: 2px solid var(--gray-300);
            border-radius: 10px;
            font-size: 1.1rem;
            background: white;
        }

        .search-input:focus {
            outline: none;
            border-color: var(--primary-400);
            box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.2);
        }

        .table-container {
            overflow-x: auto;
            margin: 0 1.5rem 1.5rem;
        }

        .data-table {
            width: 100%;
            border-collapse: collapse;
            background: white;
            font-size: 0.95rem;
        }

        .data-table th,
        .data-table td {
            padding: 1rem 0.8rem;
            text-align: left;
            border-bottom: 2px solid var(--gray-200);
            vertical-align: middle;
        }

        .data-table th {
            background: var(--primary-50);
            font-weight: 800;
            color: var(--primary-700);
            font-size: 0.9rem;
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }

        .data-table tbody tr:hover {
            background: var(--primary-50);
            transform: scale(1.01);
            transition: all 0.2s ease;
        }

        .data-table tbody tr.inactive {
            background-color: #fef2f2;
            opacity: 0.7;
        }

        .level-badge {
            padding: 0.5rem 1rem;
            border-radius: 10px;
            font-size: 0.9rem;
            font-weight: 800;
            text-transform: uppercase;
        }

        .level-bronze { background: #fef3c7; color: #92400e; border: 2px solid #f59e0b; }
        .level-silver { background: #e5e7eb; color: #374151; border: 2px solid #9ca3af; }
        .level-gold { background: #fef3c7; color: #92400e; border: 2px solid #f59e0b; }
        .level-platinum { background: #dbeafe; color: #1e40af; border: 2px solid #3b82f6; }

        .status-badge {
            padding: 0.5rem 1rem;
            border-radius: 10px;
            font-size: 0.9rem;
            font-weight: 800;
            text-transform: uppercase;
        }

        .status-active {
            background: #d1fae5;
            color: #065f46;
            border: 2px solid #10b981;
        }

        .status-inactive {
            background: #fef3c7;
            color: #92400e;
            border: 2px solid #f59e0b;
        }

        .poin-badge {
            background: var(--primary-500);
            color: white;
            padding: 0.5rem 1rem;
            border-radius: 10px;
            font-size: 0.9rem;
            font-weight: 800;
        }

        .action-buttons {
            display: flex;
            gap: 0.4rem;
            flex-wrap: wrap;
            justify-content: flex-start;
        }

        .btn-status {
            padding: 0.5rem 0.8rem;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            transition: all 0.3s ease;
            font-size: 0.85rem;
            font-weight: 700;
            white-space: nowrap;
            min-width: max-content;
        }

        .btn-activate {
            background: #d1fae5;
            color: #065f46;
            border: 1px solid #10b981;
        }

        .btn-activate:hover {
            background: #10b981;
            color: white;
            transform: translateY(-1px);
        }

        .btn-deactivate {
            background: #fef3c7;
            color: #92400e;
            border: 1px solid #f59e0b;
        }

        .btn-deactivate:hover {
            background: #f59e0b;
            color: white;
            transform: translateY(-1px);
        }

        .btn-reset {
            background: #fef2f2;
            color: #dc2626;
            border: 1px solid #ef4444;
        }

        .btn-reset:hover {
            background: #ef4444;
            color: white;
            transform: translateY(-1px);
        }

        .btn-history {
            background: #f3e8ff;
            color: #7c3aed;
            border: 1px solid #a78bfa;
        }

        .btn-history:hover {
            background: #a78bfa;
            color: white;
            transform: translateY(-1px);
        }

        .filter-tabs {
            display: flex;
            gap: 0.8rem;
            margin: 0 1.5rem;
            flex-wrap: wrap;
        }

        .filter-tab {
            padding: 0.7rem 1.2rem;
            border: 2px solid var(--gray-300);
            background: white;
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.3s ease;
            font-weight: 700;
            font-size: 1rem;
        }

        .filter-tab.active {
            background: var(--primary-500);
            color: white;
            border-color: var(--primary-500);
        }

        .filter-tab:hover:not(.active) {
            background: var(--gray-100);
            transform: translateY(-2px);
        }

        /* MODAL STYLES */
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.6);
            z-index: 1000;
            align-items: center;
            justify-content: center;
        }

        .modal.show {
            display: flex;
        }

        .modal-content {
            background: white;
            border-radius: 16px;
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.3);
            width: 90%;
            max-width: 600px;
            max-height: 90vh;
            overflow-y: auto;
        }

        .modal-header {
            padding: 1.5rem 2rem;
            border-bottom: 2px solid var(--gray-200);
            display: flex;
            justify-content: space-between;
            align-items: center;
            background: var(--primary-50);
        }

        .modal-title {
            font-size: 1.5rem;
            font-weight: 800;
            color: var(--primary-800);
        }

        .modal-close {
            background: none;
            border: none;
            font-size: 2rem;
            cursor: pointer;
            color: var(--gray-500);
            padding: 0.5rem;
            border-radius: 8px;
        }

        .modal-close:hover {
            background: var(--gray-100);
        }

        .modal-body {
            padding: 2rem;
        }

        .form-group {
            margin-bottom: 1.5rem;
        }

        .form-label {
            display: block;
            margin-bottom: 0.7rem;
            font-weight: 700;
            color: var(--gray-700);
            font-size: 1.1rem;
        }

        .form-input {
            width: 100%;
            padding: 1rem;
            border: 2px solid var(--gray-300);
            border-radius: 8px;
            font-size: 1.1rem;
            background: white;
        }

        .form-input:focus {
            outline: none;
            border-color: var(--primary-400);
            box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.2);
        }

        .form-textarea {
            width: 100%;
            padding: 1rem;
            border: 2px solid var(--gray-300);
            border-radius: 8px;
            font-size: 1.1rem;
            resize: vertical;
            min-height: 100px;
            font-family: inherit;
        }

        .form-actions {
            display: flex;
            gap: 1rem;
            justify-content: flex-end;
            margin-top: 2rem;
            padding-top: 1.5rem;
            border-top: 2px solid var(--gray-200);
        }

        .btn-cancel {
            background: var(--gray-300);
            color: var(--gray-700);
        }

        .btn-cancel:hover {
            background: var(--gray-400);
            transform: translateY(-2px);
        }

        /* Notifikasi */
        .alert {
            padding: 1rem 1.5rem;
            border-radius: 10px;
            margin-bottom: 1.5rem;
            border-left: 6px solid;
            font-size: 1.1rem;
        }

        .alert-success {
            background: var(--primary-50);
            border-color: var(--primary-500);
            color: var(--primary-700);
        }

        .alert-error {
            background: #fef2f2;
            border-color: #ef4444;
            color: #dc2626;
        }

        .empty-state {
            text-align: center;
            padding: 4rem 2rem;
            color: var(--gray-500);
        }

        .empty-state-icon {
            font-size: 4rem;
            margin-bottom: 1.5rem;
            opacity: 0.5;
        }

        .empty-state h3 {
            font-size: 1.5rem;
            margin-bottom: 1rem;
            color: var(--gray-600);
        }

        .empty-state p {
            margin-bottom: 2rem;
            font-size: 1.1rem;
        }

        .info-box {
            background: var(--primary-50);
            border: 2px solid var(--primary-200);
            border-radius: 12px;
            padding: 1.5rem;
            margin: 1.5rem;
        }

        .info-title {
            font-size: 1.2rem;
            font-weight: 700;
            color: var(--primary-800);
            margin-bottom: 0.5rem;
        }

        .info-content {
            color: var(--gray-600);
            font-size: 1rem;
        }

        .history-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 1rem;
            font-size: 0.9rem;
        }

        .history-table th,
        .history-table td {
            padding: 0.8rem;
            border-bottom: 1px solid var(--gray-200);
            text-align: left;
        }

        .history-table th {
            background: var(--gray-100);
            font-weight: 700;
        }

        /* Kode Member Options */
        .kode-options {
            display: flex;
            gap: 1rem;
            margin-bottom: 1rem;
            flex-wrap: wrap;
        }

        .kode-option {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.8rem 1rem;
            border: 2px solid var(--gray-300);
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.3s ease;
            flex: 1;
            min-width: 150px;
        }

        .kode-option.active {
            border-color: var(--primary-500);
            background: var(--primary-50);
        }

        .kode-option input[type="radio"] {
            margin: 0;
        }

        .kode-preview {
            background: var(--primary-100);
            padding: 0.8rem 1rem;
            border-radius: 8px;
            margin-top: 0.5rem;
            font-weight: 600;
            color: var(--primary-800);
            display: none;
        }

        .kode-preview.show {
            display: block;
        }

        @media (max-width: 768px) {
            .main-content {
                margin-left: 0;
                padding: 1rem;
            }
            
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }
            
            .card-header {
                flex-direction: column;
                gap: 1rem;
                align-items: stretch;
            }
            
            .search-box {
                flex-direction: column;
            }
            
            .action-buttons {
                flex-direction: column;
                gap: 0.3rem;
            }
            
            .btn-status {
                width: 100%;
                text-align: center;
                padding: 0.6rem 0.5rem;
                font-size: 0.8rem;
            }
            
            .data-table td, .data-table th {
                padding: 0.8rem 0.5rem;
            }
            
            .kode-options {
                flex-direction: column;
            }
        }

        /* TAMBAHAN: Loading state untuk form */
        .loading {
            opacity: 0.6;
            pointer-events: none;
        }

        .btn-loading {
            position: relative;
            color: transparent;
        }

        .btn-loading::after {
            content: '';
            position: absolute;
            width: 20px;
            height: 20px;
            top: 50%;
            left: 50%;
            margin-left: -10px;
            margin-top: -10px;
            border: 2px solid #ffffff;
            border-radius: 50%;
            border-top-color: transparent;
            animation: spin 1s ease-in-out infinite;
        }

        @keyframes spin {
            to { transform: rotate(360deg); }
        }
    </style>
</head>
<body>
    <div class="app">
        <?php
            $BASE_PATH    = '../';
            $ACTIVE_MENU  = 'member';
            $role         = $display_user_role;
            $nama_lengkap = $display_nama_user;
            include dirname(__DIR__) . '/partials/sidebar.php';
        ?>

        <div class="main-content">
            <!-- Page Header -->
            <div class="page-header">
                <h1 class="page-title">Manajemen Member</h1>
                <p class="page-subtitle">Kelola data member untuk sistem loyalitas</p>
                <div class="user-info">
                    <span class="user-greeting">Halo, <strong><?php echo htmlspecialchars($display_nama_user ?? ''); ?></strong></span>
                    <span class="user-role">
                        <?php 
                            echo ($display_user_role ?? 0) === 3 ? 'Admin Cabang' : 
                                 (($display_user_role ?? 0) === 4 ? 'Kasir' : 'Pengguna');
                        ?>
                    </span>
                </div>
            </div>

            <!-- Notifikasi -->
            <?php if (isset($_SESSION['success_message'])): ?>
                <div class="alert alert-success">
                    <?php echo $_SESSION['success_message']; unset($_SESSION['success_message']); ?>
                </div>
            <?php endif; ?>

            <?php if (isset($_SESSION['error_message'])): ?>
                <div class="alert alert-error">
                    <?php echo $_SESSION['error_message']; unset($_SESSION['error_message']); ?>
                </div>
            <?php endif; ?>

            <!-- Statistics Grid -->
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-icon">👥</div>
                    <div class="stat-number"><?php echo $display_total_member ?? 0; ?></div>
                    <div class="stat-label">Total Member</div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon">✅</div>
                    <div class="stat-number"><?php echo $display_member_aktif ?? 0; ?></div>
                    <div class="stat-label">Aktif</div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon">⭐</div>
                    <div class="stat-number"><?php echo $display_member_gold_plus ?? 0; ?></div>
                    <div class="stat-label">Gold+</div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon">💰</div>
                    <div class="stat-number"><?php echo $display_rata_diskon ?? 0; ?>%</div>
                    <div class="stat-label">Rata Diskon</div>
                </div>
            </div>

            <!-- Info Box -->
            <div class="info-box">
                <div class="info-title">💡 Cara Kerja Sistem Poin:</div>
                <div class="info-content">
                    • Member aktif mendapatkan 1 poin per Rp 1.000 pembelian<br>
                    • Bonus poin: Bronze (1x), Silver (1.2x), Gold (1.5x), Platinum (2x)<br>
                    • Level otomatis naik berdasarkan jumlah poin<br>
                    • Poin bertambah otomatis saat transaksi dengan member
                </div>
            </div>

            <!-- Daftar Member -->
            <div class="card">
                <div class="card-header">
                    <h2 class="card-title">Daftar Member</h2>
                    <button class="btn btn-primary" onclick="openModal('tambah')">
                        <span>+</span> Tambah Member
                    </button>
                </div>

                <div class="filter-tabs">
                    <button class="filter-tab active" onclick="filterMembers('all')">Semua</button>
                    <button class="filter-tab" onclick="filterMembers('active')">Aktif</button>
                    <button class="filter-tab" onclick="filterMembers('inactive')">Nonaktif</button>
                </div>

                <div class="search-box">
                    <input type="text" class="search-input" placeholder="Cari member berdasarkan nama, kode, atau telepon...">
                    <button class="btn btn-secondary" onclick="searchMembers()">Cari</button>
                </div>

                <div class="table-container">
                    <?php if (empty($members)): ?>
                        <div class="empty-state">
                            <div class="empty-state-icon">👥</div>
                            <h3>Belum Ada Member</h3>
                            <p>Mulai dengan menambahkan member pertama Anda.</p>
                            <button class="btn btn-primary" onclick="openModal('tambah')">
                                <span>+</span> Tambah Member Pertama
                            </button>
                        </div>
                    <?php else: ?>
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Kode</th>
                                    <th>Nama</th>
                                    <th>Telepon</th>
                                    <th>Status</th>
                                    <th>Level</th>
                                    <th>Diskon</th>
                                    <th>Poin</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach($members as $member): ?>
                                <tr class="<?php echo $member['status'] === 'inactive' ? 'inactive' : ''; ?>">
                                    <td><strong><?php echo htmlspecialchars($member['kode_member']); ?></strong></td>
                                    <td><?php echo htmlspecialchars($member['nama_member']); ?></td>
                                    <td><?php echo htmlspecialchars($member['no_telepon']); ?></td>
                                    <td>
                                        <span class="status-badge status-<?php echo $member['status']; ?>">
                                            <?php echo $member['status'] === 'active' ? 'Aktif' : 'Nonaktif'; ?>
                                        </span>
                                    </td>
                                    <td>
                                        <span class="level-badge level-<?php echo $member['level']; ?>">
                                            <?php echo ucfirst($member['level']); ?>
                                        </span>
                                    </td>
                                    <td><strong><?php echo $member['diskon_percent']; ?>%</strong></td>
                                    <td><span class="poin-badge"><?php echo number_format($member['total_poin']); ?></span></td>
                                    <td>
                                        <div class="action-buttons">
                                            <?php if ($member['status'] === 'active'): ?>
                                                <button class="btn-status btn-history" onclick="openModal('riwayat', <?php echo $member['id']; ?>, '<?php echo htmlspecialchars($member['nama_member']); ?>')">Riwayat</button>
                                                <button class="btn-status btn-deactivate" onclick="toggleStatus(<?php echo $member['id']; ?>, 'inactive')">Nonaktif</button>
                                                <?php if ($member['total_poin'] > 0): ?>
                                                    <button class="btn-status btn-reset" onclick="resetPoints(<?php echo $member['id']; ?>)">Reset Poin</button>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <button class="btn-status btn-activate" onclick="toggleStatus(<?php echo $member['id']; ?>, 'active')">Aktif</button>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Tambah Member -->
    <div id="modalTambah" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3 class="modal-title">Tambah Member Baru</h3>
                <button class="modal-close" onclick="closeModal()">&times;</button>
            </div>
            <div class="modal-body">
                <form id="formTambahMember" method="POST" action="">
                    <input type="hidden" name="tambah_member" value="1">
                    
                    <div class="form-group">
                        <label class="form-label">Pilih Jenis Kode Member</label>
                        <div class="kode-options">
                            <label class="kode-option active" onclick="selectKodeOption('auto')">
                                <input type="radio" name="use_auto_kode" value="1" checked>
                                <span>Kode Otomatis</span>
                            </label>
                            <label class="kode-option" onclick="selectKodeOption('manual')">
                                <input type="radio" name="use_auto_kode" value="0">
                                <span>Kode Manual</span>
                            </label>
                        </div>
                        <div id="kodePreview" class="kode-preview show">
                            Kode otomatis akan dibuat: <span id="autoKodeValue"><?php echo generateKodeMember($pdo, $id_toko); ?></span>
                        </div>
                    </div>

                    <div class="form-group" id="manualKodeGroup" style="display: none;">
                        <label class="form-label" for="kode_member">Kode Member Manual *</label>
                        <input type="text" class="form-input" id="kode_member" name="kode_member" 
                               placeholder="Contoh: MEM-008, VIP-001, CUST-123">
                        <small style="color: #6b7280; margin-top: 0.5rem; display: block;">
                            Format: huruf, angka, dash. Contoh: MEM-008, VIP-001, CUST-123
                        </small>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label" for="nama_lengkap">Nama Lengkap *</label>
                        <input type="text" class="form-input" id="nama_lengkap" name="nama_lengkap" required 
                               placeholder="Masukkan nama lengkap member" value="<?php echo isset($_POST['nama_lengkap']) ? htmlspecialchars($_POST['nama_lengkap']) : ''; ?>">
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label" for="telepon">Nomor Telepon *</label>
                        <input type="tel" class="form-input" id="telepon" name="telepon" required 
                               placeholder="Contoh: 081234567890" value="<?php echo isset($_POST['telepon']) ? htmlspecialchars($_POST['telepon']) : ''; ?>">
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label" for="email">Email</label>
                        <input type="email" class="form-input" id="email" name="email" 
                               placeholder="email@contoh.com" value="<?php echo isset($_POST['email']) ? htmlspecialchars($_POST['email']) : ''; ?>">
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label" for="alamat">Alamat</label>
                        <textarea class="form-textarea" id="alamat" name="alamat" placeholder="Alamat lengkap member"><?php echo isset($_POST['alamat']) ? htmlspecialchars($_POST['alamat']) : ''; ?></textarea>
                    </div>
                    
                    <div class="form-actions">
                        <button type="button" class="btn btn-cancel" onclick="closeModal()">Batal</button>
                        <button type="submit" class="btn btn-primary" id="submitBtn">Simpan Member</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal Riwayat Transaksi -->
    <div id="modalRiwayat" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3 class="modal-title">Riwayat Transaksi Member</h3>
                <button class="modal-close" onclick="closeModal()">&times;</button>
            </div>
            <div class="modal-body">
                <div id="riwayatContent">
                    <!-- Content akan diisi oleh JavaScript -->
                </div>
                <div class="form-actions">
                    <button type="button" class="btn btn-cancel" onclick="closeModal()">Tutup</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Form untuk ubah status (hidden) -->
    <form id="formUbahStatus" method="POST" action="" style="display: none;">
        <input type="hidden" name="ubah_status" value="1">
        <input type="hidden" id="member_id" name="member_id">
        <input type="hidden" id="status" name="status">
    </form>

    <!-- Form untuk reset poin (hidden) -->
    <form id="formResetPoin" method="POST" action="" style="display: none;">
        <input type="hidden" name="reset_poin" value="1">
        <input type="hidden" id="reset_member_id" name="member_id">
    </form>

    <script>
        // Modal Functions
        function openModal(type, memberId = null, memberName = '') {
            if (type === 'tambah') {
                document.getElementById('modalTambah').classList.add('show');
                // Reset form state ketika modal dibuka
                selectKodeOption('auto');
            } else if (type === 'riwayat') {
                loadRiwayatTransaksi(memberId, memberName);
                document.getElementById('modalRiwayat').classList.add('show');
            }
        }

        function closeModal() {
            document.querySelectorAll('.modal').forEach(modal => {
                modal.classList.remove('show');
            });
        }

        // Fungsi untuk memilih jenis kode member
        function selectKodeOption(type) {
            const autoOption = document.querySelector('.kode-option:first-child');
            const manualOption = document.querySelector('.kode-option:last-child');
            const manualKodeGroup = document.getElementById('manualKodeGroup');
            const kodePreview = document.getElementById('kodePreview');
            const autoRadio = document.querySelector('input[name="use_auto_kode"][value="1"]');
            const manualRadio = document.querySelector('input[name="use_auto_kode"][value="0"]');
            
            if (type === 'auto') {
                autoOption.classList.add('active');
                manualOption.classList.remove('active');
                manualKodeGroup.style.display = 'none';
                kodePreview.style.display = 'block';
                autoRadio.checked = true;
                manualRadio.checked = false;
            } else {
                autoOption.classList.remove('active');
                manualOption.classList.add('active');
                manualKodeGroup.style.display = 'block';
                kodePreview.style.display = 'none';
                autoRadio.checked = false;
                manualRadio.checked = true;
            }
        }

        // Load riwayat transaksi via AJAX
        function loadRiwayatTransaksi(memberId, memberName) {
            const xhr = new XMLHttpRequest();
            xhr.open('POST', 'get_riwayat.php', true);
            xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
            
            xhr.onload = function() {
                if (xhr.status === 200) {
                    document.getElementById('riwayatContent').innerHTML = xhr.responseText;
                } else {
                    document.getElementById('riwayatContent').innerHTML = '<p>Error loading data</p>';
                }
            };
            
            xhr.send('member_id=' + memberId + '&action=get_riwayat');
        }

        // Close modal when clicking outside
        document.querySelectorAll('.modal').forEach(modal => {
            modal.addEventListener('click', function(e) {
                if (e.target === this) {
                    closeModal();
                }
            });
        });

        // Toggle status member
        function toggleStatus(memberId, status) {
            const statusText = status === 'active' ? 'mengaktifkan' : 'menonaktifkan';
            if (confirm(`Apakah Anda yakin ingin ${statusText} member ini?`)) {
                document.getElementById('member_id').value = memberId;
                document.getElementById('status').value = status;
                document.getElementById('formUbahStatus').submit();
            }
        }

        // Reset poin member
        function resetPoints(memberId) {
            if (confirm('⚠️ PERINGATAN: Apakah Anda yakin ingin mereset poin member ini ke 0?\n\nTindakan ini tidak dapat dibatalkan dan semua poin akan hilang.')) {
                document.getElementById('reset_member_id').value = memberId;
                document.getElementById('formResetPoin').submit();
            }
        }

        // Filter members
        function filterMembers(status) {
            const rows = document.querySelectorAll('.data-table tbody tr');
            const tabs = document.querySelectorAll('.filter-tab');
            
            // Update active tab
            tabs.forEach(tab => tab.classList.remove('active'));
            event.target.classList.add('active');
            
            rows.forEach(row => {
                if (status === 'all') {
                    row.style.display = '';
                } else {
                    const rowStatus = row.classList.contains('inactive') ? 'inactive' : 'active';
                    row.style.display = rowStatus === status ? '' : 'none';
                }
            });
        }

        // Search functionality
        function searchMembers() {
            const searchTerm = document.querySelector('.search-input').value.toLowerCase();
            const rows = document.querySelectorAll('.data-table tbody tr');
            
            rows.forEach(row => {
                const text = row.textContent.toLowerCase();
                row.style.display = text.includes(searchTerm) ? '' : 'none';
            });
        }

        // Enter key untuk search
        document.querySelector('.search-input').addEventListener('keypress', function(e) {
            if (e.key === 'Enter') {
                searchMembers();
            }
        });

        // Real-time search
        document.querySelector('.search-input').addEventListener('input', function() {
            searchMembers();
        });

        // Form validation and submission
        document.getElementById('formTambahMember').addEventListener('submit', function(e) {
            const nama = document.getElementById('nama_lengkap').value.trim();
            const telepon = document.getElementById('telepon').value.trim();
            const submitBtn = document.getElementById('submitBtn');
            const useAutoKode = document.querySelector('input[name="use_auto_kode"][value="1"]').checked;
            const kodeManual = document.getElementById('kode_member').value.trim();
            
            if (!nama || !telepon) {
                e.preventDefault();
                alert('Nama lengkap dan nomor telepon harus diisi!');
                return;
            }
            
            // Validasi kode manual jika dipilih
            if (!useAutoKode) {
                if (!kodeManual) {
                    e.preventDefault();
                    alert('Kode member manual harus diisi!');
                    return;
                }
                
                // Validasi format kode manual
                if (!/^[A-Za-z0-9\-_]+$/.test(kodeManual)) {
                    e.preventDefault();
                    alert('Format kode member tidak valid! Hanya boleh huruf, angka, dan dash.');
                    return;
                }
            }
            
            // Validasi format telepon
            const cleanTelepon = telepon.replace(/[^0-9]/g, '');
            if (cleanTelepon.length < 10 || cleanTelepon.length > 15) {
                e.preventDefault();
                alert('Format nomor telepon tidak valid! Harus 10-15 digit angka.');
                return;
            }
            
            // Show loading state
            submitBtn.classList.add('btn-loading');
            submitBtn.disabled = true;
        });

        // Auto-close modals on success
        <?php if (isset($_SESSION['success_message'])): ?>
            closeModal();
        <?php endif; ?>

        // Debug: Log untuk memastikan script berjalan
        console.log('Member management script loaded successfully');
    </script>
</body>
</html>
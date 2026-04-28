<?php
require_once '../config/database.php';
checkLogin();
checkRole([1, 2]); // Super admin & admin perusahaan

$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$perusahaan_id = $_SESSION['perusahaan_id'] ?? null;
$user_role     = (int)($_SESSION['role'] ?? 0);
$toko_id       = (int)($_SESSION['toko_id'] ?? 0);

function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

// ============================
// Get toko list based on role
// ============================
if ($user_role === 1) {
    // Super admin - bisa lihat semua toko dari semua perusahaan
    $stmtToko = $pdo->query("SELECT t.*, p.nama_perusahaan FROM toko t 
                            JOIN perusahaan p ON t.id_perusahaan = p.id_perusahaan 
                            ORDER BY p.nama_perusahaan, t.nama_toko");
    $toko_list = $stmtToko->fetchAll(PDO::FETCH_ASSOC);
} else {
    // Admin perusahaan - hanya lihat toko di perusahaannya
    $stmtToko = $pdo->prepare("SELECT * FROM toko WHERE id_perusahaan = ? ORDER BY nama_toko");
    $stmtToko->execute([$perusahaan_id]);
    $toko_list = $stmtToko->fetchAll(PDO::FETCH_ASSOC);
}

// ============================
// Handle UPDATE settings dengan filter toko
// ============================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_settings']) && isset($_POST['settings']) && is_array($_POST['settings'])) {
    $targetPid = ($user_role === 1) ? null : $perusahaan_id;
    $selected_toko = isset($_POST['selected_toko']) ? (int)$_POST['selected_toko'] : 0;

    // Validasi toko
    if ($user_role === 1 && $selected_toko > 0) {
        // Untuk super admin, pastikan toko valid
        $stmt = $pdo->prepare("SELECT id_perusahaan FROM toko WHERE id_toko = ?");
        $stmt->execute([$selected_toko]);
        $toko_data = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($toko_data) {
            $targetPid = $toko_data['id_perusahaan'];
        }
    } elseif ($user_role === 2 && $selected_toko > 0) {
        // Untuk admin perusahaan, pastikan toko milik perusahaannya
        $stmt = $pdo->prepare("SELECT id_perusahaan FROM toko WHERE id_toko = ? AND id_perusahaan = ?");
        $stmt->execute([$selected_toko, $perusahaan_id]);
        $toko_data = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$toko_data) {
            header('Location: sistem.php?error=invalid_toko');
            exit();
        }
    }

    if ($targetPid === null) {
        $existsStmt = $pdo->prepare("SELECT COUNT(*) FROM setting_sistem WHERE setting_key = :skey AND id_perusahaan IS NULL");
        $updateStmt = $pdo->prepare("UPDATE setting_sistem SET setting_value = :sval, updated_at = NOW() WHERE setting_key = :skey AND id_perusahaan IS NULL");
        $insertStmt = $pdo->prepare("INSERT INTO setting_sistem (id_perusahaan, setting_key, setting_value, deskripsi) VALUES (NULL, :skey, :sval, :sdesc)");
    } else {
        $existsStmt = $pdo->prepare("SELECT COUNT(*) FROM setting_sistem WHERE setting_key = :skey AND id_perusahaan = :pid");
        $updateStmt = $pdo->prepare("UPDATE setting_sistem SET setting_value = :sval, updated_at = NOW() WHERE setting_key = :skey AND id_perusahaan = :pid");
        $insertStmt = $pdo->prepare("INSERT INTO setting_sistem (id_perusahaan, setting_key, setting_value, deskripsi) VALUES (:pid, :skey, :sval, :sdesc)");
    }

    foreach ($_POST['settings'] as $key => $value) {
        $paramsExists = [':skey' => $key];
        if ($targetPid !== null) $paramsExists[':pid'] = $targetPid;

        $existsStmt->execute($paramsExists);
        $exists = (int)$existsStmt->fetchColumn();

        if ($exists > 0) {
            $paramsUpdate = [':sval' => $value, ':skey' => $key];
            if ($targetPid !== null) $paramsUpdate[':pid'] = $targetPid;
            $updateStmt->execute($paramsUpdate);
        } else {
            $paramsInsert = [':skey' => $key, ':sval' => $value, ':sdesc' => 'Setting dari sistem'];
            if ($targetPid !== null) $paramsInsert[':pid'] = $targetPid;
            $insertStmt->execute($paramsInsert);
        }
    }

    header('Location: sistem.php?success=1&toko=' . $selected_toko);
    exit();
}

// ============================
// Handle ADD payment method dengan filter toko dan upload QRIS
// ============================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_payment_method'])) {
    $nama_metode = trim($_POST['nama_metode'] ?? '');
    $jenis = trim($_POST['jenis'] ?? 'cash');
    $nama_rekening = trim($_POST['nama_rekening'] ?? '');
    $no_rekening = trim($_POST['no_rekening'] ?? '');
    $bank = trim($_POST['bank'] ?? '');
    $selected_toko = isset($_POST['selected_toko']) ? (int)$_POST['selected_toko'] : 0;
    
    // Handle QRIS image upload
    $qris_image = null;
    if ($jenis === 'qris' && isset($_FILES['qris_image']) && $_FILES['qris_image']['error'] === UPLOAD_ERR_OK) {
        $uploadDir = '../uploads/qris/';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }
        
        $fileExtension = pathinfo($_FILES['qris_image']['name'], PATHINFO_EXTENSION);
        $allowedExtensions = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
        
        if (in_array(strtolower($fileExtension), $allowedExtensions)) {
            $fileName = uniqid('qris_') . '.' . $fileExtension;
            $filePath = $uploadDir . $fileName;
            
            if (move_uploaded_file($_FILES['qris_image']['tmp_name'], $filePath)) {
                $qris_image = $filePath;
            }
        }
    }
    
    // Tentukan perusahaan_id berdasarkan toko yang dipilih
    $targetPid = $perusahaan_id;
    if ($user_role === 1 && $selected_toko > 0) {
        $stmt = $pdo->prepare("SELECT id_perusahaan FROM toko WHERE id_toko = ?");
        $stmt->execute([$selected_toko]);
        $toko_data = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($toko_data) {
            $targetPid = $toko_data['id_perusahaan'];
        }
    }
    
    if (!empty($nama_metode)) {
        if ($user_role === 1 && $selected_toko === 0) {
            // Super admin membuat metode bayar global
            $stmt = $pdo->prepare("INSERT INTO metode_bayar (id_perusahaan, nama_metode, jenis, nama_rekening, no_rekening, bank, qris_image, status) VALUES (NULL, ?, ?, ?, ?, ?, ?, 'active')");
            $stmt->execute([$nama_metode, $jenis, $nama_rekening, $no_rekening, $bank, $qris_image]);
        } else {
            // Admin perusahaan atau super admin dengan toko spesifik
            $stmt = $pdo->prepare("INSERT INTO metode_bayar (id_perusahaan, nama_metode, jenis, nama_rekening, no_rekening, bank, qris_image, status) VALUES (?, ?, ?, ?, ?, ?, ?, 'active')");
            $stmt->execute([$targetPid, $nama_metode, $jenis, $nama_rekening, $no_rekening, $bank, $qris_image]);
        }
        
        header('Location: sistem.php?success=2&toko=' . $selected_toko);
        exit();
    }
}

// ============================
// Handle UPDATE payment method dengan filter toko dan upload QRIS
// ============================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_payment_method'])) {
    $id_metode = (int)($_POST['id_metode'] ?? 0);
    $nama_metode = trim($_POST['nama_metode'] ?? '');
    $jenis = trim($_POST['jenis'] ?? 'cash');
    $nama_rekening = trim($_POST['nama_rekening'] ?? '');
    $no_rekening = trim($_POST['no_rekening'] ?? '');
    $bank = trim($_POST['bank'] ?? '');
    $selected_toko = isset($_POST['selected_toko']) ? (int)$_POST['selected_toko'] : 0;
    
    // Handle QRIS image upload
    $qris_image = null;
    $update_qris = false;
    
    if ($jenis === 'qris' && isset($_FILES['qris_image']) && $_FILES['qris_image']['error'] === UPLOAD_ERR_OK) {
        $uploadDir = '../uploads/qris/';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }
        
        $fileExtension = pathinfo($_FILES['qris_image']['name'], PATHINFO_EXTENSION);
        $allowedExtensions = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
        
        if (in_array(strtolower($fileExtension), $allowedExtensions)) {
            $fileName = uniqid('qris_') . '.' . $fileExtension;
            $filePath = $uploadDir . $fileName;
            
            if (move_uploaded_file($_FILES['qris_image']['tmp_name'], $filePath)) {
                $qris_image = $filePath;
                $update_qris = true;
                
                // Hapus file QRIS lama jika ada
                if ($user_role === 1) {
                    $stmtOld = $pdo->prepare("SELECT qris_image FROM metode_bayar WHERE id_metode_bayar = ? AND id_perusahaan IS NULL");
                    $stmtOld->execute([$id_metode]);
                } else {
                    $stmtOld = $pdo->prepare("SELECT qris_image FROM metode_bayar WHERE id_metode_bayar = ? AND id_perusahaan = ?");
                    $stmtOld->execute([$id_metode, $perusahaan_id]);
                }
                $oldData = $stmtOld->fetch(PDO::FETCH_ASSOC);
                if ($oldData && $oldData['qris_image'] && file_exists($oldData['qris_image'])) {
                    unlink($oldData['qris_image']);
                }
            }
        }
    }
    
    if ($id_metode > 0 && !empty($nama_metode)) {
        if ($update_qris) {
            if ($user_role === 1) {
                $stmt = $pdo->prepare("UPDATE metode_bayar SET nama_metode = ?, jenis = ?, nama_rekening = ?, no_rekening = ?, bank = ?, qris_image = ? WHERE id_metode_bayar = ? AND id_perusahaan IS NULL");
                $stmt->execute([$nama_metode, $jenis, $nama_rekening, $no_rekening, $bank, $qris_image, $id_metode]);
            } else {
                $stmt = $pdo->prepare("UPDATE metode_bayar SET nama_metode = ?, jenis = ?, nama_rekening = ?, no_rekening = ?, bank = ?, qris_image = ? WHERE id_metode_bayar = ? AND id_perusahaan = ?");
                $stmt->execute([$nama_metode, $jenis, $nama_rekening, $no_rekening, $bank, $qris_image, $id_metode, $perusahaan_id]);
            }
        } else {
            if ($user_role === 1) {
                $stmt = $pdo->prepare("UPDATE metode_bayar SET nama_metode = ?, jenis = ?, nama_rekening = ?, no_rekening = ?, bank = ? WHERE id_metode_bayar = ? AND id_perusahaan IS NULL");
                $stmt->execute([$nama_metode, $jenis, $nama_rekening, $no_rekening, $bank, $id_metode]);
            } else {
                $stmt = $pdo->prepare("UPDATE metode_bayar SET nama_metode = ?, jenis = ?, nama_rekening = ?, no_rekening = ?, bank = ? WHERE id_metode_bayar = ? AND id_perusahaan = ?");
                $stmt->execute([$nama_metode, $jenis, $nama_rekening, $no_rekening, $bank, $id_metode, $perusahaan_id]);
            }
        }
        
        header('Location: sistem.php?success=3&toko=' . $selected_toko);
        exit();
    }
}

// ============================
// Handle DELETE payment method dengan filter toko
// ============================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_payment_method'])) {
    $id_metode = (int)($_POST['id_metode'] ?? 0);
    $selected_toko = isset($_POST['selected_toko']) ? (int)$_POST['selected_toko'] : 0;
    
    if ($id_metode > 0) {
        // Hapus file QRIS jika ada
        if ($user_role === 1) {
            $stmt = $pdo->prepare("SELECT qris_image FROM metode_bayar WHERE id_metode_bayar = ? AND id_perusahaan IS NULL");
            $stmt->execute([$id_metode]);
        } else {
            $stmt = $pdo->prepare("SELECT qris_image FROM metode_bayar WHERE id_metode_bayar = ? AND id_perusahaan = ?");
            $stmt->execute([$id_metode, $perusahaan_id]);
        }
        $metode = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($metode && $metode['qris_image'] && file_exists($metode['qris_image'])) {
            unlink($metode['qris_image']);
        }
        
        if ($user_role === 1) {
            $stmt = $pdo->prepare("DELETE FROM metode_bayar WHERE id_metode_bayar = ? AND id_perusahaan IS NULL");
            $stmt->execute([$id_metode]);
        } else {
            $stmt = $pdo->prepare("DELETE FROM metode_bayar WHERE id_metode_bayar = ? AND id_perusahaan = ?");
            $stmt->execute([$id_metode, $perusahaan_id]);
        }
        
        header('Location: sistem.php?success=4&toko=' . $selected_toko);
        exit();
    }
}

// ============================
// Handle TOGGLE payment method status dengan filter toko
// ============================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_payment_method'])) {
    $id_metode = (int)($_POST['id_metode'] ?? 0);
    $selected_toko = isset($_POST['selected_toko']) ? (int)$_POST['selected_toko'] : 0;
    
    if ($id_metode > 0) {
        // Get current status
        if ($user_role === 1) {
            $stmt = $pdo->prepare("SELECT status FROM metode_bayar WHERE id_metode_bayar = ? AND id_perusahaan IS NULL");
            $stmt->execute([$id_metode]);
        } else {
            $stmt = $pdo->prepare("SELECT status FROM metode_bayar WHERE id_metode_bayar = ? AND id_perusahaan = ?");
            $stmt->execute([$id_metode, $perusahaan_id]);
        }
        
        $current = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($current) {
            $new_status = $current['status'] === 'active' ? 'inactive' : 'active';
            
            if ($user_role === 1) {
                $updateStmt = $pdo->prepare("UPDATE metode_bayar SET status = ? WHERE id_metode_bayar = ? AND id_perusahaan IS NULL");
                $updateStmt->execute([$new_status, $id_metode]);
            } else {
                $updateStmt = $pdo->prepare("UPDATE metode_bayar SET status = ? WHERE id_metode_bayar = ? AND id_perusahaan = ?");
                $updateStmt->execute([$new_status, $id_metode, $perusahaan_id]);
            }
        }
        
        header('Location: sistem.php?success=5&toko=' . $selected_toko);
        exit();
    }
}

// ============================
// Get current settings dengan filter toko
// ============================
$selected_toko = isset($_GET['toko']) ? (int)$_GET['toko'] : 0;

// Tentukan perusahaan_id berdasarkan toko yang dipilih
$currentPid = $perusahaan_id;
if ($user_role === 1 && $selected_toko > 0) {
    $stmt = $pdo->prepare("SELECT id_perusahaan FROM toko WHERE id_toko = ?");
    $stmt->execute([$selected_toko]);
    $toko_data = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($toko_data) {
        $currentPid = $toko_data['id_perusahaan'];
    }
}

if ($user_role === 1 && $selected_toko === 0) {
    $stmt = $pdo->query("SELECT * FROM setting_sistem WHERE id_perusahaan IS NULL ORDER BY setting_key");
    $settings = $stmt->fetchAll(PDO::FETCH_ASSOC);
} else {
    $stmt = $pdo->prepare("SELECT * FROM setting_sistem WHERE id_perusahaan = ? ORDER BY setting_key");
    $stmt->execute([$currentPid]);
    $settings = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

$setting_values = [];
foreach ($settings as $setting) {
    $setting_values[$setting['setting_key']] = $setting['setting_value'];
}

// ============================
// Ambil metode pembayaran berdasarkan toko yang dipilih
// ============================
if ($user_role === 1 && $selected_toko === 0) {
    $stmtBayar = $pdo->query("SELECT id_metode_bayar, nama_metode, jenis, nama_rekening, no_rekening, bank, qris_image, status FROM metode_bayar WHERE id_perusahaan IS NULL ORDER BY nama_metode");
    $metodeBayar = $stmtBayar->fetchAll(PDO::FETCH_ASSOC);
} else {
    $stmtBayar = $pdo->prepare("SELECT id_metode_bayar, nama_metode, jenis, nama_rekening, no_rekening, bank, qris_image, status FROM metode_bayar WHERE id_perusahaan = ? ORDER BY nama_metode");
    $stmtBayar->execute([$currentPid]);
    $metodeBayar = $stmtBayar->fetchAll(PDO::FETCH_ASSOC);
}

// ============================
// Default settings
// ============================
$default_settings = [
    'app_name'               => 'Kasir Multi-Tenant',
    'company_name'           => '',
    'company_address'        => '',
    'company_phone'          => '',
    'company_email'          => '',
    'currency'               => 'IDR',
    'receipt_footer'         => 'Terima kasih atas kunjungan Anda',
    'low_stock_threshold'    => '5',
    'default_payment_method' => '',
];

foreach ($default_settings as $key => $default_value) {
    if (!array_key_exists($key, $setting_values)) {
        $setting_values[$key] = $default_value;
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Setting Sistem</title>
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
            --gray-50: #f9fafb;
            --gray-100: #f3f4f6;
            --gray-200: #e5e7eb;
            --gray-300: #d1d5db;
            --gray-400: #9ca3af;
            --gray-500: #6b7280;
            --gray-600: #4b5563;
            --gray-700: #374151;
            --gray-800: #1f2937;
            --gray-900: #111827;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body { 
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; 
            background: linear-gradient(135deg, var(--primary-50) 0%, var(--primary-100) 100%);
            min-height: 100vh;
            padding: 20px;
            color: var(--gray-700);
        }

        .container { 
            max-width: 1200px; 
            margin: 0 auto; 
        }

        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 25px;
            flex-wrap: wrap;
            gap: 15px;
        }

        .page-title {
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .page-title h1 {
            color: var(--primary-700);
            font-size: 2rem;
            font-weight: 700;
            margin: 0;
        }

        .page-actions {
            display: flex;
            gap: 15px;
            align-items: center;
        }

        .header { 
            background: white; 
            padding: 25px 30px; 
            border-radius: 16px; 
            margin-bottom: 25px;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
            border-left: 4px solid var(--primary-500);
        }

        .header h1 {
            color: var(--primary-700);
            font-size: 1.8rem;
            font-weight: 700;
        }

        .card { 
            background: white; 
            padding: 0;
            border-radius: 16px; 
            margin-bottom: 25px;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
            overflow: hidden;
        }

        .card-header {
            background: linear-gradient(135deg, var(--primary-500) 0%, var(--primary-600) 100%);
            color: white;
            padding: 20px 30px;
            border-bottom: 1px solid var(--primary-200);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .card-header h2 {
            font-size: 1.4rem;
            font-weight: 600;
            margin: 0;
        }

        .card-header-actions {
            display: flex;
            gap: 10px;
        }

        .card-body {
            padding: 30px;
        }

        .btn { 
            padding: 12px 24px; 
            border: none; 
            border-radius: 10px; 
            cursor: pointer; 
            text-decoration: none; 
            display: inline-flex;
            align-items: center;
            gap: 8px;
            font-weight: 600;
            transition: all 0.3s ease;
            font-size: 0.95rem;
        }

        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(0, 0, 0, 0.15);
        }

        .btn-primary { 
            background: var(--primary-500); 
            color: white; 
        }
        .btn-primary:hover { 
            background: var(--primary-600);
            box-shadow: 0 6px 20px rgba(16, 185, 129, 0.3);
        }

        .btn-success { 
            background: var(--primary-500); 
            color: white; 
        }
        .btn-success:hover { 
            background: var(--primary-600);
            box-shadow: 0 6px 20px rgba(16, 185, 129, 0.3);
        }

        .btn-warning { 
            background: #f59e0b; 
            color: white; 
        }
        .btn-warning:hover { 
            background: #d97706;
            box-shadow: 0 6px 20px rgba(245, 158, 11, 0.3);
        }

        .btn-danger { 
            background: #ef4444; 
            color: white; 
        }
        .btn-danger:hover { 
            background: #dc2626;
            box-shadow: 0 6px 20px rgba(239, 68, 68, 0.3);
        }

        .btn-info { 
            background: var(--primary-400); 
            color: white; 
        }
        .btn-info:hover { 
            background: var(--primary-500);
            box-shadow: 0 6px 20px rgba(16, 185, 129, 0.3);
        }

        .btn-outline {
            background: transparent;
            border: 2px solid var(--primary-500);
            color: var(--primary-500);
        }
        .btn-outline:hover {
            background: var(--primary-500);
            color: white;
            box-shadow: 0 6px 20px rgba(16, 185, 129, 0.3);
        }

        .btn-back {
            background: var(--gray-100);
            color: var(--gray-700);
            border: 2px solid var(--gray-300);
        }
        .btn-back:hover {
            background: var(--gray-200);
            border-color: var(--gray-400);
            box-shadow: 0 6px 20px rgba(107, 114, 128, 0.2);
        }

        .btn-sm { 
            padding: 10px 16px; 
            font-size: 0.85rem; 
        }

        .form-group { 
            margin-bottom: 20px; 
        }

        label { 
            display: block; 
            margin-bottom: 8px; 
            font-weight: 600;
            color: var(--gray-700);
        }

        input, textarea, select { 
            width: 100%; 
            padding: 12px 16px; 
            border: 1px solid var(--gray-300); 
            border-radius: 8px; 
            font-size: 0.9rem;
            transition: all 0.2s ease;
            background: white;
        }

        input:focus, textarea:focus, select:focus {
            outline: none;
            border-color: var(--primary-400);
            box-shadow: 0 0 0 3px var(--primary-100);
        }

        .grid-2 { 
            display: grid; 
            grid-template-columns: 1fr 1fr; 
            gap: 20px; 
        }

        .setting-section { 
            border: 1px solid var(--gray-200); 
            padding: 25px; 
            border-radius: 12px; 
            margin-bottom: 25px; 
            background: white;
            transition: all 0.2s ease;
        }

        .setting-section:hover {
            border-color: var(--primary-300);
            box-shadow: 0 2px 8px rgba(6, 95, 70, 0.1);
        }

        .setting-section h4 { 
            margin-top: 0; 
            color: var(--primary-700); 
            border-bottom: 2px solid var(--primary-100); 
            padding-bottom: 12px; 
            margin-bottom: 20px;
            font-size: 1.1rem;
            font-weight: 600;
        }

        small { 
            color: var(--gray-500); 
            font-size: 0.8rem;
            display: block;
            margin-top: 5px;
        }

        .table { 
            width: 100%; 
            border-collapse: collapse; 
            margin-top: 20px;
            background: white;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
        }

        .table th, .table td { 
            padding: 16px 20px; 
            text-align: left; 
            border-bottom: 1px solid var(--gray-200); 
        }

        .table th { 
            background-color: var(--primary-50); 
            font-weight: 600;
            color: var(--primary-700);
            border-bottom: 2px solid var(--primary-200);
        }

        .table tr:hover {
            background-color: var(--primary-50);
        }

        .actions { 
            display: flex; 
            gap: 8px; 
        }

        .modal { 
            display: none; 
            position: fixed; 
            z-index: 1000; 
            left: 0; 
            top: 0; 
            width: 100%; 
            height: 100%; 
            overflow: auto; 
            background-color: rgba(0,0,0,0.5);
            backdrop-filter: blur(4px);
        }

        .modal-content { 
            background-color: white; 
            margin: 5% auto; 
            padding: 0;
            border-radius: 16px;
            width: 600px; 
            max-width: 90%; 
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25);
            animation: modalSlideIn 0.3s ease;
        }

        @keyframes modalSlideIn {
            from {
                opacity: 0;
                transform: translateY(-50px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .modal-header {
            background: linear-gradient(135deg, var(--primary-500) 0%, var(--primary-600) 100%);
            color: white;
            padding: 20px 30px;
            border-radius: 16px 16px 0 0;
        }

        .modal-header h3 {
            font-size: 1.3rem;
            font-weight: 600;
        }

        .modal-body {
            padding: 30px;
        }

        .close { 
            color: white; 
            float: right; 
            font-size: 28px; 
            font-weight: bold; 
            cursor: pointer; 
            opacity: 0.8;
            transition: opacity 0.2s ease;
        }

        .close:hover { 
            opacity: 1;
        }

        .text-right { 
            text-align: right; 
        }

        .alert { 
            padding: 16px 20px; 
            border-radius: 12px; 
            margin-bottom: 20px; 
            border: 1px solid transparent;
        }

        .alert-success { 
            background-color: var(--primary-50); 
            color: var(--primary-800); 
            border-color: var(--primary-200);
        }

        .alert-error { 
            background-color: #fef2f2; 
            color: #991b1b; 
            border-color: #fecaca;
        }

        .alert-info {
            background-color: var(--primary-50);
            color: var(--primary-800);
            border-color: var(--primary-200);
            border-left: 4px solid var(--primary-500);
        }

        .status-badge { 
            padding: 6px 12px; 
            border-radius: 20px; 
            font-size: 0.8rem; 
            font-weight: 500;
        }

        .status-active { 
            background: var(--primary-100); 
            color: var(--primary-700); 
        }

        .status-inactive { 
            background: #fef2f2; 
            color: #dc2626; 
        }

        .toko-selector { 
            background: white; 
            padding: 20px; 
            border-radius: 12px; 
            margin-bottom: 25px;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.05);
            border: 1px solid var(--gray-200);
        }

        .toko-selector label { 
            font-weight: 600; 
            margin-bottom: 10px; 
            color: var(--primary-700);
        }

        .qris-image { 
            max-width: 80px; 
            max-height: 80px; 
            object-fit: contain; 
            border: 1px solid var(--gray-300); 
            padding: 5px; 
            border-radius: 8px;
            transition: all 0.2s ease;
        }

        .qris-image:hover {
            border-color: var(--primary-400);
            transform: scale(1.05);
        }

        .qris-preview { 
            max-width: 200px; 
            max-height: 200px; 
            margin-top: 10px; 
            border: 1px solid var(--gray-300); 
            padding: 10px; 
            border-radius: 8px;
            background: var(--gray-50);
        }

        .field-group { 
            margin-bottom: 20px; 
            padding: 20px; 
            border: 1px solid var(--gray-200); 
            border-radius: 8px;
            background: var(--gray-50);
        }

        .field-group h4 {
            color: var(--primary-700);
            margin-bottom: 15px;
            font-size: 1rem;
        }

        .empty-state {
            text-align: center;
            padding: 60px 40px;
            color: var(--gray-500);
        }

        .empty-state p {
            font-size: 1.1rem;
            margin-bottom: 20px;
        }

        /* Responsive */
        @media (max-width: 768px) {
            .grid-2 {
                grid-template-columns: 1fr;
                gap: 15px;
            }
            
            .page-header {
                flex-direction: column;
                align-items: flex-start;
            }
            
            .page-actions {
                width: 100%;
                justify-content: space-between;
            }
            
            .card-header {
                flex-direction: column;
                gap: 15px;
                align-items: flex-start;
            }
            
            .card-header-actions {
                width: 100%;
                justify-content: flex-start;
            }
            
            .actions {
                flex-direction: column;
            }
            
            .table {
                font-size: 0.8rem;
            }
            
            .table th, .table td {
                padding: 12px 8px;
            }
        }
    </style>
</head>
<body>
<div class="container">
    <!-- Page Header dengan tombol kembali di posisi yang bagus -->
    <div class="page-header">
        <div class="page-title">
            <div style="background: var(--primary-500); color: white; padding: 15px; border-radius: 12px;">
                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"></path>
                    <circle cx="12" cy="12" r="3"></circle>
                </svg>
            </div>
            <h1>Setting Sistem</h1>
        </div>
        <div class="page-actions">
            <a href="../dashboard.php" class="btn btn-back">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M19 12H5M12 19l-7-7 7-7"/>
                </svg>
                Kembali ke Dashboard
            </a>
        </div>
    </div>

    <?php 
    if (isset($_GET['success'])) {
        $successCode = (int)$_GET['success'];
        $messages = [
            1 => 'Setting berhasil diperbarui!',
            2 => 'Metode pembayaran berhasil ditambahkan!',
            3 => 'Metode pembayaran berhasil diperbarui!',
            4 => 'Metode pembayaran berhasil dihapus!',
            5 => 'Status metode pembayaran berhasil diubah!'
        ];
        
        if (isset($messages[$successCode])) {
            echo '<div class="alert alert-success">' . $messages[$successCode] . '</div>';
        }
    }
    
    if (isset($_GET['error']) && $_GET['error'] === 'invalid_toko') {
        echo '<div class="alert alert-error">Toko tidak valid atau tidak memiliki akses.</div>';
    }
    ?>

    <!-- Toko Selector -->
    <div class="toko-selector">
        <form method="GET" id="tokoForm">
            <div class="form-group">
                <label>📍 Pilih Toko</label>
                <select name="toko" onchange="document.getElementById('tokoForm').submit()">
                    <?php if ($user_role === 1): ?>
                        <option value="0" <?= $selected_toko === 0 ? 'selected' : '' ?>>-- Setting Global (Semua Perusahaan) --</option>
                    <?php endif; ?>
                    <?php foreach ($toko_list as $toko): ?>
                        <option value="<?= e($toko['id_toko']) ?>" <?= $selected_toko == $toko['id_toko'] ? 'selected' : '' ?>>
                            🏪 <?= e($toko['nama_toko']) ?>
                            <?php if ($user_role === 1): ?>
                                (<?= e($toko['nama_perusahaan']) ?>)
                            <?php endif; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </form>
    </div>

    <!-- Info Toko yang Dipilih -->
    <?php if ($selected_toko > 0): ?>
        <?php 
        $stmtTokoInfo = $pdo->prepare("SELECT t.nama_toko, p.nama_perusahaan 
                                      FROM toko t 
                                      JOIN perusahaan p ON t.id_perusahaan = p.id_perusahaan 
                                      WHERE t.id_toko = ?");
        $stmtTokoInfo->execute([$selected_toko]);
        $toko_info = $stmtTokoInfo->fetch(PDO::FETCH_ASSOC);
        ?>
        <div class="alert alert-info">
            <strong>🎯 Mengatur setting untuk:</strong> 
            <?= e($toko_info['nama_toko']) ?> 
            <?php if ($user_role === 1): ?>
                - <?= e($toko_info['nama_perusahaan']) ?>
            <?php endif; ?>
        </div>
    <?php elseif ($user_role === 1): ?>
        <div class="alert alert-info">
            <strong>🌐 Mengatur setting global</strong> - Berlaku untuk semua perusahaan
        </div>
    <?php endif; ?>

    <!-- Grid Layout untuk Pengaturan Sistem dan Metode Pembayaran -->
    <div class="grid-2">
        <!-- Kolom 1: Pengaturan Sistem -->
        <div>
            <div class="card">
                <div class="card-header">
                    <h2>📋 Pengaturan Sistem</h2>
                </div>
                <div class="card-body">
                    <form method="POST">
                        <input type="hidden" name="update_settings" value="1">
                        <input type="hidden" name="selected_toko" value="<?= e($selected_toko) ?>">

                        <div class="setting-section">
                            <h4>📱 Informasi Aplikasi</h4>
                            <div class="form-group">
                                <label>Nama Aplikasi</label>
                                <input type="text" name="settings[app_name]" value="<?= e($setting_values['app_name']) ?>" required>
                                <small>Nama yang ditampilkan di title browser dan header sistem</small>
                            </div>
                        </div>

                        <div class="setting-section">
                            <h4>🏢 Informasi Perusahaan</h4>
                            <div class="form-group">
                                <label>Nama Perusahaan</label>
                                <input type="text" name="settings[company_name]" value="<?= e($setting_values['company_name']) ?>">
                                <small>Ditampilkan di struk dan laporan</small>
                            </div>
                            <div class="form-group">
                                <label>Alamat Perusahaan</label>
                                <textarea name="settings[company_address]" rows="3"><?= e($setting_values['company_address']) ?></textarea>
                            </div>
                            <div class="grid-2">
                                <div class="form-group">
                                    <label>Telepon</label>
                                    <input type="text" name="settings[company_phone]" value="<?= e($setting_values['company_phone']) ?>">
                                </div>
                                <div class="form-group">
                                    <label>Email</label>
                                    <input type="email" name="settings[company_email]" value="<?= e($setting_values['company_email']) ?>">
                                </div>
                            </div>
                        </div>

                        <div class="setting-section">
                            <h4>💰 Setting Umum</h4>
                            <div class="form-group">
                                <label>Mata Uang</label>
                                <select name="settings[currency]">
                                    <option value="IDR" <?= ($setting_values['currency'] === 'IDR') ? 'selected' : '' ?>>IDR - Rupiah Indonesia</option>
                                    <option value="USD" <?= ($setting_values['currency'] === 'USD') ? 'selected' : '' ?>>USD - US Dollar</option>
                                    <option value="SGD" <?= ($setting_values['currency'] === 'SGD') ? 'selected' : '' ?>>SGD - Singapore Dollar</option>
                                </select>
                            </div>
                        </div>

                        <div class="setting-section">
                            <h4>📦 Setting Stok & Inventori</h4>
                            <div class="form-group">
                                <label>Threshold Stok Rendah</label>
                                <input type="number" name="settings[low_stock_threshold]" value="<?= e($setting_values['low_stock_threshold']) ?>" min="0">
                                <small>Jumlah minimal stok sebelum sistem memberikan peringatan stok hampir habis</small>
                            </div>
                        </div>

                        <div class="setting-section">
                            <h4>🧾 Setting Struk</h4>
                            <div class="form-group">
                                <label>Footer Struk</label>
                                <textarea name="settings[receipt_footer]" rows="3"><?= e($setting_values['receipt_footer']) ?></textarea>
                                <small>Teks yang akan muncul di bagian bawah struk transaksi</small>
                            </div>
                        </div>

                        <div class="text-right">
                            <button type="submit" class="btn btn-success">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"></path>
                                    <polyline points="17 21 17 13 7 13 7 21"></polyline>
                                    <polyline points="7 3 7 8 15 8"></polyline>
                                </svg>
                                Simpan Setting
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- Kolom 2: Kelola Metode Pembayaran -->
        <div>
            <div class="card">
                <div class="card-header">
                    <h2>💳 Kelola Metode Pembayaran</h2>
                    <div class="card-header-actions">
                        <button type="button" class="btn btn-primary btn-sm" onclick="openAddModal()">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M12 5v14M5 12h14"/>
                            </svg>
                            Tambah Metode
                        </button>
                    </div>
                </div>
                <div class="card-body">
                    <?php if (empty($metodeBayar)): ?>
                        <div class="empty-state">
                            <div style="font-size: 3rem; margin-bottom: 15px;">💸</div>
                            <p>Belum ada metode pembayaran</p>
                            <p style="color: var(--gray-500); font-size: 0.9rem; margin-bottom: 20px;">
                                Tambahkan metode pembayaran untuk memudahkan transaksi
                            </p>
                            <button type="button" class="btn btn-primary" onclick="openAddModal()">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <path d="M12 5v14M5 12h14"/>
                                </svg>
                                Tambah Metode Pembayaran
                            </button>
                        </div>
                    <?php else: ?>
                        <div style="overflow-x: auto;">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>Nama Metode</th>
                                        <th>Jenis</th>
                                        <th>Status</th>
                                        <th>Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($metodeBayar as $m): ?>
                                        <tr>
                                            <td>
                                                <div style="font-weight: 600;"><?= e($m['nama_metode']) ?></div>
                                                <?php if ($m['jenis'] == 'transfer'): ?>
                                                    <small style="color: var(--gray-500);">
                                                        💳 <?= e($m['nama_rekening']) ?> - <?= e($m['bank']) ?> (<?= e($m['no_rekening']) ?>)
                                                    </small>
                                                <?php elseif ($m['jenis'] == 'qris' && $m['qris_image']): ?>
                                                    <small style="color: var(--gray-500);">
                                                        📱 QR Code tersedia
                                                    </small>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php 
                                                $jenis_icons = [
                                                    'cash' => '💵',
                                                    'transfer' => '🏦', 
                                                    'qris' => '📱',
                                                    'debit' => '💳',
                                                    'credit' => '💳',
                                                    'e-wallet' => '📲'
                                                ];
                                                echo ($jenis_icons[$m['jenis']] ?? '📄') . ' ' . e($m['jenis']);
                                                ?>
                                            </td>
                                            <td>
                                                <?php if ($m['status'] === 'active'): ?>
                                                    <span class="status-badge status-active">✅ Aktif</span>
                                                <?php else: ?>
                                                    <span class="status-badge status-inactive">❌ Nonaktif</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="actions">
                                                <button type="button" class="btn btn-warning btn-sm" onclick="openEditModal(
                                                    <?= e($m['id_metode_bayar']) ?>, 
                                                    '<?= e($m['nama_metode']) ?>', 
                                                    '<?= e($m['jenis']) ?>',
                                                    '<?= e($m['nama_rekening']) ?>',
                                                    '<?= e($m['no_rekening']) ?>',
                                                    '<?= e($m['bank']) ?>',
                                                    '<?= e($m['qris_image'] ?? '') ?>'
                                                )">
                                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                        <path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path>
                                                        <path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path>
                                                    </svg>
                                                    Edit
                                                </button>
                                                
                                                <form method="POST" style="display: inline;">
                                                    <input type="hidden" name="toggle_payment_method" value="1">
                                                    <input type="hidden" name="id_metode" value="<?= e($m['id_metode_bayar']) ?>">
                                                    <input type="hidden" name="selected_toko" value="<?= e($selected_toko) ?>">
                                                    <button type="submit" class="btn btn-info btn-sm">
                                                        <?= $m['status'] === 'active' ? '⏸️ Nonaktifkan' : '▶️ Aktifkan' ?>
                                                    </button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Metode Pembayaran Default -->
            <div class="card">
                <div class="card-header">
                    <h2>⚡ Metode Pembayaran Default</h2>
                </div>
                <div class="card-body">
                    <form method="POST">
                        <input type="hidden" name="update_settings" value="1">
                        <input type="hidden" name="selected_toko" value="<?= e($selected_toko) ?>">
                        <div class="form-group">
                            <label>Pilih Metode Pembayaran Default</label>
                            <select name="settings[default_payment_method]">
                                <option value="">-- Pilih Metode Pembayaran --</option>
                                <?php foreach ($metodeBayar as $m): ?>
                                    <?php if ($m['status'] === 'active'): ?>
                                        <option value="<?= e($m['id_metode_bayar']) ?>" <?= ($setting_values['default_payment_method'] == $m['id_metode_bayar']) ? 'selected' : '' ?>>
                                            <?= e($m['nama_metode']) ?>
                                        </option>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </select>
                            <small>Metode pembayaran ini akan digunakan secara default pada transaksi baru</small>
                        </div>
                        <div class="text-right">
                            <button type="submit" class="btn btn-success btn-sm">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"></path>
                                    <polyline points="17 21 17 13 7 13 7 21"></polyline>
                                    <polyline points="7 3 7 8 15 8"></polyline>
                                </svg>
                                Simpan Default
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Modal untuk tambah metode pembayaran -->
<div id="addModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3>➕ Tambah Metode Pembayaran</h3>
            <span class="close" onclick="closeAddModal()">&times;</span>
        </div>
        <div class="modal-body">
            <form method="POST" enctype="multipart/form-data">
                <input type="hidden" name="add_payment_method" value="1">
                <input type="hidden" name="selected_toko" value="<?= e($selected_toko) ?>">
                
                <div class="form-group">
                    <label>Nama Metode *</label>
                    <input type="text" name="nama_metode" required placeholder="Contoh: Transfer BCA, QRIS, Tunai">
                </div>
                
                <div class="form-group">
                    <label>Jenis Pembayaran</label>
                    <select name="jenis" id="add_jenis" onchange="toggleQRISFields('add')">
                        <option value="cash">💵 Tunai</option>
                        <option value="transfer">🏦 Transfer Bank</option>
                        <option value="qris">📱 QRIS</option>
                        <option value="debit">💳 Kartu Debit</option>
                        <option value="credit">💳 Kartu Kredit</option>
                        <option value="e-wallet">📲 E-Wallet</option>
                    </select>
                </div>
                
                <div id="add_transfer_fields" class="field-group" style="display:none;">
                    <h4>🏦 Informasi Transfer</h4>
                    <div class="form-group">
                        <label>Nama Rekening</label>
                        <input type="text" name="nama_rekening" placeholder="Contoh: PT LEZAT">
                    </div>
                    <div class="grid-2">
                        <div class="form-group">
                            <label>No. Rekening</label>
                            <input type="text" name="no_rekening" placeholder="Contoh: 111111111">
                        </div>
                        <div class="form-group">
                            <label>Bank</label>
                            <input type="text" name="bank" placeholder="Contoh: BCA, BNI, Mandiri">
                        </div>
                    </div>
                </div>

                <div id="add_qris_fields" class="field-group" style="display:none;">
                    <h4>📱 QRIS Settings</h4>
                    <div class="form-group">
                        <label>Upload QR Code Image</label>
                        <input type="file" name="qris_image" id="add_qris_image" accept="image/*" onchange="previewQRIS('add', this)">
                        <small>Format: JPG, PNG, GIF, WebP (Maksimal 2MB)</small>
                        <div id="add_qris_preview" class="qris-preview" style="display:none;">
                            <img id="add_qris_preview_img" src="" alt="QRIS Preview" class="qris-image">
                        </div>
                    </div>
                </div>
                
                <div class="text-right">
                    <button type="button" class="btn btn-outline" onclick="closeAddModal()">❌ Batal</button>
                    <button type="submit" class="btn btn-success">💾 Simpan</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal untuk edit metode pembayaran -->
<div id="editModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3>✏️ Edit Metode Pembayaran</h3>
            <span class="close" onclick="closeEditModal()">&times;</span>
        </div>
        <div class="modal-body">
            <form method="POST" enctype="multipart/form-data">
                <input type="hidden" name="update_payment_method" value="1">
                <input type="hidden" name="id_metode" id="edit_id_metode">
                <input type="hidden" name="selected_toko" value="<?= e($selected_toko) ?>">
                
                <div class="form-group">
                    <label>Nama Metode *</label>
                    <input type="text" name="nama_metode" id="edit_nama_metode" required>
                </div>
                
                <div class="form-group">
                    <label>Jenis Pembayaran</label>
                    <select name="jenis" id="edit_jenis" onchange="toggleQRISFields('edit')">
                        <option value="cash">💵 Tunai</option>
                        <option value="transfer">🏦 Transfer Bank</option>
                        <option value="qris">📱 QRIS</option>
                        <option value="debit">💳 Kartu Debit</option>
                        <option value="credit">💳 Kartu Kredit</option>
                        <option value="e-wallet">📲 E-Wallet</option>
                    </select>
                </div>
                
                <div id="edit_transfer_fields" class="field-group" style="display:none;">
                    <h4>🏦 Informasi Transfer</h4>
                    <div class="form-group">
                        <label>Nama Rekening</label>
                        <input type="text" name="nama_rekening" id="edit_nama_rekening">
                    </div>
                    <div class="grid-2">
                        <div class="form-group">
                            <label>No. Rekening</label>
                            <input type="text" name="no_rekening" id="edit_no_rekening">
                        </div>
                        <div class="form-group">
                            <label>Bank</label>
                            <input type="text" name="bank" id="edit_bank">
                        </div>
                    </div>
                </div>

                <div id="edit_qris_fields" class="field-group" style="display:none;">
                    <h4>📱 QRIS Settings</h4>
                    <div id="edit_current_qris" style="margin-bottom: 15px;"></div>
                    <div class="form-group">
                        <label>Upload QR Code Image Baru (Opsional)</label>
                        <input type="file" name="qris_image" id="edit_qris_image" accept="image/*" onchange="previewQRIS('edit', this)">
                        <small>Format: JPG, PNG, GIF, WebP (Maksimal 2MB)</small>
                        <div id="edit_qris_preview" class="qris-preview" style="display:none;">
                            <img id="edit_qris_preview_img" src="" alt="QRIS Preview" class="qris-image">
                        </div>
                    </div>
                </div>
                
                <div class="text-right">
                    <button type="button" class="btn btn-outline" onclick="closeEditModal()">❌ Batal</button>
                    <button type="submit" class="btn btn-success">💾 Update</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal untuk menampilkan QRIS -->
<div id="qrisModal" style="display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(0,0,0,0.8); z-index:1000; justify-content:center; align-items:center;">
    <div style="background:white; padding:30px; border-radius:16px; text-align:center; max-width:90%; max-height:90%; box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25);">
        <h3 id="modalTitle" style="color: var(--primary-700); margin-bottom: 20px; font-size: 1.3rem;">QRIS</h3>
        <img id="modalQRIS" src="" alt="QRIS" style="max-width:300px; max-height:300px; margin:15px 0; border-radius: 8px; border: 1px solid var(--gray-300);">
        <div style="margin-top: 20px;">
            <button onclick="closeQRISModal()" class="btn btn-primary">✖️ Tutup</button>
        </div>
    </div>
</div>

<script>
    // Fungsi untuk modal tambah
    function openAddModal() {
        document.getElementById('addModal').style.display = 'block';
        toggleQRISFields('add');
    }
    
    function closeAddModal() {
        document.getElementById('addModal').style.display = 'none';
        // Reset form
        document.getElementById('add_qris_preview').style.display = 'none';
        document.getElementById('add_qris_image').value = '';
    }
    
    // Fungsi untuk modal edit
    function openEditModal(id, nama, jenis, namaRekening, noRekening, bank, qrisImage) {
        document.getElementById('edit_id_metode').value = id;
        document.getElementById('edit_nama_metode').value = nama;
        document.getElementById('edit_jenis').value = jenis;
        document.getElementById('edit_nama_rekening').value = namaRekening || '';
        document.getElementById('edit_no_rekening').value = noRekening || '';
        document.getElementById('edit_bank').value = bank || '';
        
        // Handle QRIS image display
        const currentQRIS = document.getElementById('edit_current_qris');
        if (qrisImage && qrisImage !== '') {
            currentQRIS.innerHTML = `
                <div style="margin-bottom: 10px;">
                    <label>QRIS Saat Ini:</label><br>
                    <img src="${qrisImage}" alt="Current QRIS" class="qris-image" 
                         onclick="showQRISModal('${qrisImage}', '${nama}')"
                         style="cursor:pointer;" title="Klik untuk melihat QRIS">
                </div>
            `;
        } else {
            currentQRIS.innerHTML = '<p>Tidak ada QRIS yang diupload.</p>';
        }
        
        document.getElementById('editModal').style.display = 'block';
        toggleQRISFields('edit');
    }
    
    function closeEditModal() {
        document.getElementById('editModal').style.display = 'none';
        // Reset preview
        document.getElementById('edit_qris_preview').style.display = 'none';
        document.getElementById('edit_qris_image').value = '';
    }
    
    // Toggle fields berdasarkan jenis pembayaran
    function toggleQRISFields(type) {
        const jenis = document.getElementById(type + '_jenis').value;
        const transferFields = document.getElementById(type + '_transfer_fields');
        const qrisFields = document.getElementById(type + '_qris_fields');
        
        transferFields.style.display = (jenis === 'transfer') ? 'block' : 'none';
        qrisFields.style.display = (jenis === 'qris') ? 'block' : 'none';
    }
    
    // Preview QRIS image sebelum upload
    function previewQRIS(type, input) {
        const preview = document.getElementById(type + '_qris_preview');
        const previewImg = document.getElementById(type + '_qris_preview_img');
        
        if (input.files && input.files[0]) {
            const reader = new FileReader();
            reader.onload = function(e) {
                previewImg.src = e.target.result;
                preview.style.display = 'block';
            }
            reader.readAsDataURL(input.files[0]);
        } else {
            preview.style.display = 'none';
        }
    }
    
    // QRIS Modal functions
    function showQRISModal(imageSrc, title) {
        document.getElementById('modalQRIS').src = imageSrc;
        document.getElementById('modalTitle').textContent = 'QRIS - ' + title;
        document.getElementById('qrisModal').style.display = 'flex';
    }
    
    function closeQRISModal() {
        document.getElementById('qrisModal').style.display = 'none';
    }
    
    // Tutup modal jika klik di luar konten modal
    window.onclick = function(event) {
        const addModal = document.getElementById('addModal');
        const editModal = document.getElementById('editModal');
        const qrisModal = document.getElementById('qrisModal');
        
        if (event.target === addModal) {
            closeAddModal();
        }
        if (event.target === editModal) {
            closeEditModal();
        }
        if (event.target === qrisModal) {
            closeQRISModal();
        }
    }
</script>
</body>
</html>
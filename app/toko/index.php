<?php
require_once '../config/database.php';
checkLogin();
checkRole([1, 2]); // Hanya Super Admin (1) & Admin Perusahaan (2)

$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$session_perusahaan_id = $_SESSION['perusahaan_id'] ?? null;
$user_role  = (int)($_SESSION['role'] ?? 0);
$nama_user  = $_SESSION['nama_lengkap'] ?? 'User';

// Debug session
error_log("=== DEBUG SESSION ===");
error_log("Session perusahaan_id: " . ($_SESSION['perusahaan_id'] ?? 'NULL'));
error_log("Session role: " . ($_SESSION['role'] ?? 'NULL'));
error_log("Session nama_lengkap: " . ($_SESSION['nama_lengkap'] ?? 'NULL'));
error_log("Processed perusahaan_id: " . $session_perusahaan_id);
error_log("Processed user_role: " . $user_role);

// Helper aman HTML
$esc = static fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');

// Fungsi untuk generate kode toko otomatis
function generateKodeToko($pdo, $perusahaan_id = null) {
    $prefix = "KDTK-";
    
    if ($perusahaan_id) {
        // Cari kode terakhir berdasarkan perusahaan
        $stmt = $pdo->prepare("
            SELECT kode_toko FROM toko 
            WHERE id_perusahaan = ? 
            AND kode_toko LIKE ? 
            ORDER BY id_toko DESC 
            LIMIT 1
        ");
        $stmt->execute([$perusahaan_id, $prefix . '%']);
    } else {
        // Cari kode terakhir secara global
        $stmt = $pdo->query("
            SELECT kode_toko FROM toko 
            WHERE kode_toko LIKE '$prefix%' 
            ORDER BY id_toko DESC 
            LIMIT 1
        ");
    }
    
    $lastKode = $stmt->fetch(PDO::FETCH_COLUMN);
    
    if ($lastKode) {
        // Extract number and increment
        $number = (int) substr($lastKode, strlen($prefix));
        $newNumber = $number + 1;
    } else {
        $newNumber = 1;
    }
    
    return $prefix . str_pad($newNumber, 3, '0', STR_PAD_LEFT);
}

/* CREATE */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['tambah'])) {
    $target_perusahaan_id = ($user_role === 1)
        ? filter_input(INPUT_POST, 'id_perusahaan', FILTER_VALIDATE_INT)
        : (int)$session_perusahaan_id;

    if (!$target_perusahaan_id) {
        header('Location: index.php?error=perusahaan_invalid');
        exit();
    }

    // Sanitasi ringan / validasi wajib
    $kode   = trim($_POST['kode_toko'] ?? '');
    $nama   = trim($_POST['nama_toko'] ?? '');
    $alamat = trim($_POST['alamat'] ?? '');
    $telp   = trim($_POST['telepon'] ?? '');
    $email  = trim($_POST['email'] ?? '');

    // Auto-add @gmail.com jika tidak ada domain
    if ($email !== '' && !str_contains($email, '@')) {
        $email .= '@gmail.com';
    }

    if ($kode === '' || $nama === '') {
        header('Location: index.php?error=invalid_input');
        exit();
    }

    try {
        // Isi kolom status agar aman kalau NOT NULL di schema
        $stmt = $pdo->prepare("
            INSERT INTO toko (id_perusahaan, kode_toko, nama_toko, alamat, telepon, email, status) 
            VALUES (:pid, :kode, :nama, :alamat, :telp, :email, 'active')
        ");
        $stmt->execute([
            ':pid'    => $target_perusahaan_id,
            ':kode'   => $kode,
            ':nama'   => $nama,
            ':alamat' => ($alamat !== '' ? $alamat : null),
            ':telp'   => ($telp   !== '' ? $telp   : null),
            ':email'  => ($email  !== '' ? $email  : null),
        ]);

        $lastId = $pdo->lastInsertId();
        error_log("INSERT BERHASIL - ID: " . $lastId . ", Perusahaan: " . $target_perusahaan_id);

        header('Location: index.php?success=1');
        exit();
    } catch (PDOException $e) {
        error_log("INSERT GAGAL: " . $e->getMessage());
        header('Location: index.php?error=insert_failed');
        exit();
    }
}

/* UPDATE STATUS (Aktif/Nonaktif) */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_status'])) {
    $toko_id = (int)$_POST['toko_id'];
    $new_status = $_POST['new_status'] === 'active' ? 'active' : 'inactive';
    
    try {
        if ($user_role === 1) {
            // Super Admin bisa update semua toko
            $stmt = $pdo->prepare("UPDATE toko SET status = :status WHERE id_toko = :id");
            $stmt->execute([':status' => $new_status, ':id' => $toko_id]);
        } else {
            // Admin Perusahaan hanya bisa update toko milik perusahaan mereka
            $stmt = $pdo->prepare("UPDATE toko SET status = :status WHERE id_toko = :id AND id_perusahaan = :pid");
            $stmt->execute([':status' => $new_status, ':id' => $toko_id, ':pid' => $session_perusahaan_id]);
        }
        
        header('Location: index.php?success=1');
        exit();
    } catch (PDOException $e) {
        error_log("UPDATE STATUS GAGAL: " . $e->getMessage());
        header('Location: index.php?error=update_failed');
        exit();
    }
}

/* DATA LIST - DIPERBAIKI */
try {
    error_log("=== MENGAMBIL DATA TOKO ===");
    
    if ($user_role === 1) {
        // Super Admin - lihat semua toko
        $stmt = $pdo->query("
            SELECT t.*, p.nama_perusahaan
            FROM toko t
            LEFT JOIN perusahaan p ON t.id_perusahaan = p.id_perusahaan
            ORDER BY t.id_toko DESC
        ");
        error_log("Query Super Admin dijalankan");
    } else {
        // Admin Perusahaan - hanya toko milik perusahaan mereka
        $stmt = $pdo->prepare("
            SELECT t.*, p.nama_perusahaan
            FROM toko t
            LEFT JOIN perusahaan p ON t.id_perusahaan = p.id_perusahaan
            WHERE t.id_perusahaan = :pid
            ORDER BY t.id_toko DESC
        ");
        $stmt->execute([':pid' => $session_perusahaan_id]);
        error_log("Query Admin Perusahaan dijalankan dengan perusahaan_id: " . $session_perusahaan_id);
    }
    
    $toko = $stmt->fetchAll(PDO::FETCH_ASSOC);
    error_log("Jumlah toko yang ditemukan: " . count($toko));
    
    // Debug data yang ditemukan
    foreach($toko as $index => $item) {
        error_log("Toko " . ($index + 1) . ": " . $item['kode_toko'] . " - " . $item['nama_toko'] . " - Perusahaan: " . $item['id_perusahaan'] . " - Status: " . $item['status']);
    }
    
} catch (PDOException $e) {
    error_log("ERROR mengambil data toko: " . $e->getMessage());
    $toko = [];
}

/* Dropdown perusahaan untuk role 1 */
$perusahaan_list = [];
if ($user_role === 1) {
    $stmt = $pdo->query("SELECT id_perusahaan, nama_perusahaan FROM perusahaan ORDER BY nama_perusahaan");
    $perusahaan_list = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Generate kode toko default untuk modal
$default_kode_toko = generateKodeToko($pdo, $session_perusahaan_id);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>Manajemen Toko</title>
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
        .grid-2{display:grid; grid-template-columns:1fr 1fr; gap:14px}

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
        textarea{resize:vertical; min-height:90px}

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
        .btn-warning{background:var(--warning); color:#fff}
        .btn-warning:hover{background:#d97706; transform:translateY(-1px)}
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

        /* ===== Toolbar / Search ===== */
        .toolbar{
            display:flex; 
            gap:1rem; 
            align-items:center; 
            justify-content:space-between; 
            margin-bottom:10px; 
            flex-wrap:wrap
        }
        .search{
            display:flex; 
            align-items:center; 
            gap:.5rem; 
            background: rgba(255,255,255,0.7); 
            border:1px solid var(--gray-200);
            border-radius:14px; 
            padding:.6rem .9rem; 
            min-width:260px;
            transition: all 0.2s ease;
        }
        .search:focus-within{
            background: rgba(255,255,255,0.9); 
            border-color: var(--primary-300); 
            box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.1)
        }
        .search input{border:none; outline:none; width:100%; background:transparent; color:var(--gray-800)}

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
        .chip-warning{
            color:#92400e; 
            background:#fffbeb; 
            border-color:#fed7aa
        }

        /* ===== Alerts ===== */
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
            color:#075985
        }
        .alert-error{
            background:#fef2f2; 
            border-color:#fecaca; 
            color:#dc2626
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
            .grid-2{grid-template-columns:1fr}
            .toolbar{flex-direction:column; align-items:stretch}
            .search{min-width:auto}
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

        /* ===== Modal ===== */
        .modal{
            position: fixed; 
            inset:0; 
            display:none; 
            z-index:80; 
            align-items:center; 
            justify-content:center; 
            padding:20px;
        }
        .modal.show{ display:flex; }
        .modal .backdrop{
            position:absolute; 
            inset:0; 
            background:rgba(6, 31, 23, .55); 
            backdrop-filter: blur(4px);
        }
        .modal-dialog{
            position:relative; 
            width:100%; 
            max-width:760px; 
            z-index:1; 
            background: var(--card-bg); 
            border:1px solid var(--card-border); 
            border-radius:20px; 
            box-shadow: var(--card-shadow); 
            overflow:hidden; 
            animation: modalIn .2s ease-out;
        }
        @keyframes modalIn{
            from{transform:translateY(8px);opacity:0} 
            to{transform:translateY(0);opacity:1}
        }
        .modal-header, .modal-footer{
            padding:16px 20px; 
            background: rgba(255,255,255,.7); 
            display:flex; 
            align-items:center; 
            gap:12px;
        }
        .modal-header{ 
            border-bottom:1px solid var(--gray-200); 
            justify-content:space-between
        }
        .modal-title{ 
            font-weight:800; 
            color:var(--primary-800) 
        }
        .modal-body{ 
            padding:20px; 
            background: var(--card-bg) 
        }
        .modal-close{
            border:1px solid var(--gray-200); 
            background:#fff; 
            cursor:pointer; 
            border-radius:10px; 
            padding:6px;
        }
        .modal-close:hover{ 
            background: var(--primary-50); 
            border-color: var(--primary-300) 
        }
        .modal-footer{ 
            border-top:1px solid var(--gray-200); 
            justify-content:flex-end 
        }
        .modal-footer .btn + .btn{ 
            margin-left:8px 
        }

        /* Input dengan tombol generate */
        .input-with-button {
            position: relative;
            display: flex;
            align-items: center;
        }
        .input-with-button input {
            padding-right: 100px;
        }
        .generate-btn {
            position: absolute;
            right: 8px;
            background: var(--primary-100);
            border: 1px solid var(--primary-300);
            color: var(--primary-700);
            padding: 6px 12px;
            border-radius: 8px;
            font-size: 0.8rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s ease;
        }
        .generate-btn:hover {
            background: var(--primary-200);
            border-color: var(--primary-400);
        }

        /* Input email dengan suffix */
        .email-input-container {
            position: relative;
            display: flex;
            align-items: center;
        }
        .email-input-container input {
            padding-right: 100px;
        }
        .email-suffix {
            position: absolute;
            right: 8px;
            color: var(--gray-500);
            font-size: 0.9rem;
            pointer-events: none;
        }
    </style>
</head>
<body>
    <!-- Toggle untuk sidebar di mobile -->
    <input type="checkbox" id="nav-toggle" class="nav-toggle" />

    <div class="app">
        <?php
            // === Sidebar via PARTIAL (seragam) ===
            $BASE_PATH    = '../';
            $ACTIVE_MENU  = 'toko';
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
                            <div class="page-title">Manajemen Toko</div>
                            <div class="greet">Halo, <?= $esc($nama_user) ?></div>
                        </div>
                    </div>
                </div>
            </header>

            <section class="content">
                <?php if (isset($_GET['success'])): ?>
                    <div class="alert">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><path d="M22 4L12 14.01l-3-3"/></svg>
                        Aksi berhasil dilakukan.
                        <span class="close" onclick="this.closest('.alert').remove()">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M18 6L6 18M6 6l12 12"/></svg>
                        </span>
                    </div>
                <?php elseif (isset($_GET['error'])): ?>
                    <div class="alert alert-error">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><path d="M12 9v4"/><path d="M12 17h.01"/></svg>
                        Terjadi kesalahan: <?= $esc($_GET['error']) ?>
                        <span class="close" onclick="this.closest('.alert').remove()">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M18 6L6 18M6 6l12 12"/></svg>
                        </span>
                    </div>
                <?php endif; ?>

                <!-- Debug Info (akan muncul di source code) -->
                <!-- DEBUG: <?= count($toko) ?> records found -->
                <?php foreach($toko as $t): ?>
                    <!-- DEBUG: <?= $t['kode_toko'] ?> - <?= $t['nama_toko'] ?> - Perusahaan: <?= $t['id_perusahaan'] ?> - Status: <?= $t['status'] ?> -->
                <?php endforeach; ?>

                <!-- Daftar Toko -->
                <div class="card">
                    <div class="toolbar">
                        <h3 class="section-title" style="margin:0">Daftar Toko</h3>
                        <button type="button" id="btnOpenTambah" class="btn btn-success" style="white-space:nowrap;">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M12 5v14M5 12h14"/></svg>
                            Tambah Toko
                        </button>
                    </div>

                    <div class="table-wrap">
                        <table id="tbl">
                            <thead>
                                <tr>
                                    <?php if ($user_role === 1): ?>
                                        <th>Perusahaan</th>
                                    <?php endif; ?>
                                    <th>Kode Toko</th>
                                    <th>Nama Toko</th>
                                    <th>Telepon</th>
                                    <th>Status</th>
                                    <th style="min-width:200px">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($toko as $t): ?>
                                    <?php
                                        $status_raw = strtolower((string)($t['status'] ?? ''));
                                        $isActive   = $status_raw === 'active' || $status_raw === 'aktif' || $status_raw === '1';
                                        $label      = $isActive ? 'AKTIF' : 'NONAKTIF';
                                        $chip_class = $isActive ? 'chip-success' : 'chip-danger';
                                    ?>
                                    <tr>
                                        <?php if ($user_role === 1): ?>
                                            <td><?= $esc($t['nama_perusahaan'] ?? 'N/A') ?></td>
                                        <?php endif; ?>
                                        <td><?= $esc($t['kode_toko']) ?></td>
                                        <td><?= $esc($t['nama_toko']) ?></td>
                                        <td><?= $esc($t['telepon'] ?? '-') ?></td>
                                        <td>
                                            <span class="chip <?= $chip_class ?>">
                                                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                                    <?php if ($isActive): ?>
                                                        <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><path d="M22 4L12 14.01l-3-3"/>
                                                    <?php else: ?>
                                                        <circle cx="12" cy="12" r="10"/><path d="M15 9l-6 6M9 9l6 6"/>
                                                    <?php endif; ?>
                                                </svg>
                                                <?= $esc($label) ?>
                                            </span>
                                        </td>
                                        <td>
                                            <div class="actions">
                                                <a class="btn btn-primary" href="edit.php?id=<?= (int)$t['id_toko'] ?>">
                                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                                        <path d="M12 20h9"/>
                                                        <path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4 12.5-12.5z"/>
                                                    </svg>
                                                    Edit
                                                </a>
                                                <form method="POST" onsubmit="return confirm('<?= $isActive ? 'Nonaktifkan' : 'Aktifkan' ?> toko ini?')" style="display:inline">
                                                    <input type="hidden" name="toggle_status" value="1">
                                                    <input type="hidden" name="toko_id" value="<?= (int)$t['id_toko'] ?>">
                                                    <input type="hidden" name="new_status" value="<?= $isActive ? 'inactive' : 'active' ?>">
                                                    <button type="submit" class="btn <?= $isActive ? 'btn-warning' : 'btn-success' ?>">
                                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                                            <?php if ($isActive): ?>
                                                                <path d="M18.36 6.64a9 9 0 1 1-12.73 0"/>
                                                                <line x1="12" y1="2" x2="12" y2="12"/>
                                                            <?php else: ?>
                                                                <path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/>
                                                            <?php endif; ?>
                                                        </svg>
                                                        <?= $isActive ? 'Nonaktifkan' : 'Aktifkan' ?>
                                                    </button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                <?php if (empty($toko)): ?>
                                    <tr>
                                        <td colspan="<?= ($user_role === 1) ? 6 : 5 ?>" style="color:var(--gray-500); text-align:center; padding:14px">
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

    <!-- MODAL: Tambah Toko -->
    <div class="modal" id="modalTambah" aria-hidden="true" role="dialog" aria-modal="true">
      <div class="backdrop" data-close></div>

      <div class="modal-dialog" role="document">
        <div class="modal-header">
          <div class="modal-title">Tambah Toko Baru</div>
          <button class="modal-close" type="button" title="Tutup" data-close>
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor">
              <path d="M18 6L6 18M6 6l12 12"/>
            </svg>
          </button>
        </div>

        <form id="formTambah" method="POST" autocomplete="off">
          <!-- pastikan selalu memicu blok CREATE meski submit via Enter -->
          <input type="hidden" name="tambah" value="1">

          <div class="modal-body">
            <?php if ($user_role === 1): ?>
              <div class="form-group" style="margin-bottom:10px">
                <label for="id_perusahaan_m">Perusahaan</label>
                <select id="id_perusahaan_m" name="id_perusahaan" required>
                    <option value="">-- pilih perusahaan --</option>
                    <?php foreach ($perusahaan_list as $pl): ?>
                        <option value="<?= (int)$pl['id_perusahaan'] ?>"><?= $esc($pl['nama_perusahaan']) ?></option>
                    <?php endforeach; ?>
                </select>
              </div>
            <?php else: ?>
              <input type="hidden" name="id_perusahaan" value="<?= (int)$session_perusahaan_id ?>">
            <?php endif; ?>

            <div class="grid-2">
              <div class="form-group">
                <label for="kode_toko_m">Kode Toko</label>
                <div class="input-with-button">
                  <input type="text" id="kode_toko_m" name="kode_toko" required value="<?= $esc($default_kode_toko) ?>">
                  <button type="button" class="generate-btn" id="btnGenerateKode">Generate</button>
                </div>
              </div>
              <div class="form-group">
                <label for="nama_toko_m">Nama Toko</label>
                <input type="text" id="nama_toko_m" name="nama_toko" required placeholder="Toko Cabang A">
              </div>
            </div>

            <div class="form-group" style="margin-top:10px;">
              <label for="alamat_m">Alamat</label>
              <textarea id="alamat_m" name="alamat" rows="3" placeholder="Jl. Contoh No. 123, Kota"></textarea>
            </div>

            <div class="grid-2" style="margin-top:10px;">
              <div class="form-group">
                <label for="telepon_m">Telepon</label>
                <input type="text" id="telepon_m" name="telepon" placeholder="08xxxxxxxxxx" pattern="^0[0-9]{9,14}$" title="Awali dengan 0, 10–15 digit">
              </div>
              <div class="form-group">
                <label for="email_m">Email</label>
                <div class="email-input-container">
                  <input type="text" id="email_m" name="email" placeholder="namatoko">
                  <span class="email-suffix">@gmail.com</span>
                </div>
              </div>
            </div>
          </div>

          <div class="modal-footer">
            <button type="button" class="btn btn-ghost" data-close>Batalkan</button>
            <button type="submit" class="btn btn-success" id="btnSimpanTambah">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M12 5v14M5 12h14"/></svg>
              Simpan
            </button>
          </div>
        </form>
      </div>
    </div>

    <script>
        // (Opsional) Pencarian client-side kalau nanti mau ditambah input #q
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

        // Modal Tambah (open/close + UX submit)
        (function(){
          const modal    = document.getElementById('modalTambah');
          const openBtn  = document.getElementById('btnOpenTambah');
          const form     = document.getElementById('formTambah');
          const firstInp = document.getElementById('kode_toko_m');
          const generateBtn = document.getElementById('btnGenerateKode');
          const perusahaanSelect = document.getElementById('id_perusahaan_m');

          function openModal(){
            if(!modal) return;
            modal.classList.add('show');
            modal.setAttribute('aria-hidden', 'false');
            document.body.style.overflow = 'hidden';
            setTimeout(() => firstInp && firstInp.focus(), 50);
          }
          function closeModal(){
            if(!modal) return;
            modal.classList.remove('show');
            modal.setAttribute('aria-hidden', 'true');
            document.body.style.overflow = '';
          }

          // Fungsi untuk generate kode toko
          function generateKodeToko() {
            const prefix = "KDTK-";
            const currentKode = document.getElementById('kode_toko_m').value;
            
            if (currentKode.startsWith(prefix)) {
                const currentNumber = parseInt(currentKode.substring(prefix.length));
                const newNumber = currentNumber + 1;
                const newKode = prefix + newNumber.toString().padStart(3, '0');
                document.getElementById('kode_toko_m').value = newKode;
            } else {
                document.getElementById('kode_toko_m').value = prefix + '001';
            }
          }

          // Fungsi untuk auto-generate email dari nama toko
          function generateEmailFromNama() {
            const namaToko = document.getElementById('nama_toko_m').value;
            if (namaToko.trim() !== '') {
                // Buang karakter khusus, ganti spasi dengan titik, lowercase
                const emailUsername = namaToko
                    .toLowerCase()
                    .replace(/[^\w\s]/g, '') // Hapus karakter khusus
                    .replace(/\s+/g, '.')    // Ganti spasi dengan titik
                    .replace(/\.+/g, '.')    // Hapus titik berulang
                    .trim();
                
                if (emailUsername !== '') {
                    document.getElementById('email_m').value = emailUsername;
                }
            }
          }

          openBtn && openBtn.addEventListener('click', openModal);
          modal && modal.querySelectorAll('[data-close]').forEach(el => el.addEventListener('click', closeModal));
          document.addEventListener('keydown', (e) => {
            if(e.key === 'Escape' && modal && modal.classList.contains('show')) closeModal();
          });

          // Event listener untuk tombol generate kode
          generateBtn && generateBtn.addEventListener('click', generateKodeToko);

          // Event listener untuk auto-generate email saat nama toko diisi
          document.getElementById('nama_toko_m').addEventListener('blur', generateEmailFromNama);

          // UX: cegah double submit
          form && form.addEventListener('submit', function(){
            const btn = document.getElementById('btnSimpanTambah');
            if(btn){ btn.disabled = true; btn.style.opacity = .8; }
          });
        })();
    </script>
</body>
</html>
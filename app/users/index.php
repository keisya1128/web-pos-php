<?php
require_once '../config/database.php';
checkLogin();
checkRole([1, 2, 3]); // Super admin (1), Admin Perusahaan (2), Admin Cabang (3)

$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// ===== Session
$perusahaan_id = $_SESSION['perusahaan_id'] ?? null;
$toko_id       = $_SESSION['toko_id'] ?? null;
$user_role     = (int)($_SESSION['role'] ?? 0);
$user_id       = (int)($_SESSION['user_id'] ?? 0);
$nama_user     = $_SESSION['nama_lengkap'] ?? 'User';

// ===== Role constants
const ROLE_SUPER   = 1;
const ROLE_ADMIN_P = 2;
const ROLE_ADMIN_C = 3;
const ROLE_KASIR   = 4;

// ===== Helper esc
$esc = static fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');

// ==========================
// DROPDOWNS (perusahaan, toko & level)
// ==========================
if ($user_role === ROLE_SUPER) {
    $perusahaan_list = $pdo->query("
        SELECT id_perusahaan, nama_perusahaan 
        FROM perusahaan 
        ORDER BY nama_perusahaan
    ")->fetchAll(PDO::FETCH_ASSOC);

    $toko_list = $pdo->query("
        SELECT t.*, p.nama_perusahaan 
        FROM toko t 
        JOIN perusahaan p ON p.id_perusahaan=t.id_perusahaan 
        ORDER BY p.nama_perusahaan, t.nama_toko
    ")->fetchAll(PDO::FETCH_ASSOC);

    $level_list = $pdo->query("SELECT * FROM level ORDER BY id_level")->fetchAll(PDO::FETCH_ASSOC);
} elseif ($user_role === ROLE_ADMIN_P) {
    $stmt = $pdo->prepare("SELECT id_toko, nama_toko FROM toko WHERE id_perusahaan = ? ORDER BY nama_toko");
    $stmt->execute([$perusahaan_id]);
    $toko_list = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $perusahaan_list = [];
    $stmt = $pdo->prepare("SELECT * FROM level WHERE id_level IN (2,3,4) ORDER BY id_level");
    $stmt->execute();
    $level_list = $stmt->fetchAll(PDO::FETCH_ASSOC);
} else {
    $stmt = $pdo->prepare("SELECT id_toko, nama_toko FROM toko WHERE id_toko = ? ORDER BY nama_toko");
    $stmt->execute([$toko_id]);
    $toko_list = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $perusahaan_list = [];
    $level_list = [
        ['id_level' => ROLE_KASIR, 'nama_level' => 'Kasir'],
    ];
}

// =======================================
// ACTION: Toggle status (active/inactive)
// =======================================
if (isset($_GET['toggle'])) {
    $target_id = (int)$_GET['toggle'];
    if ($target_id > 0) {
        if ($target_id === $user_id) {
            header('Location: index.php?error=forbidden_self');
            exit();
        }

        $stmt = $pdo->prepare("SELECT u.*, l.nama_level FROM users u JOIN level l ON u.id_level = l.id_level WHERE u.id_user = ?");
        $stmt->execute([$target_id]);
        $target = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$target) {
            header('Location: index.php?error=not_found');
            exit();
        }

        if ($target['id_level'] === ROLE_SUPER && $user_role !== ROLE_SUPER) {
            header('Location: index.php?error=forbidden_super_admin');
            exit();
        }

        if ($user_role === ROLE_SUPER) {
            // ok
        } elseif ($user_role === ROLE_ADMIN_P) {
            if ($target['id_perusahaan'] != $perusahaan_id) {
                header('Location: index.php?error=forbidden_access');
                exit();
            }
        } else { // ROLE_ADMIN_C
            if ($target['id_perusahaan'] != $perusahaan_id || $target['id_toko'] != $toko_id || $target['id_level'] != ROLE_KASIR) {
                header('Location: index.php?error=forbidden_access');
                exit();
            }
        }

        $newStatus = (strtolower((string)$target['status']) === 'active') ? 'inactive' : 'active';
        $stmt = $pdo->prepare("UPDATE users SET status=? WHERE id_user=?");
        $stmt->execute([$newStatus, $target_id]);

        header('Location: index.php?success=1');
        exit();
    }
}

// ==========================
// ACTION: Delete user
// ==========================
$delete_id = filter_input(INPUT_GET, 'delete', FILTER_VALIDATE_INT);
if ($delete_id) {
    if ($delete_id === $user_id) {
        header('Location: index.php?error=forbidden_self');
        exit();
    }

    $stmt = $pdo->prepare("SELECT u.*, l.nama_level FROM users u JOIN level l ON u.id_level = l.id_level WHERE u.id_user = ?");
    $stmt->execute([$delete_id]);
    $target = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$target) {
        header('Location: index.php?error=not_found');
        exit();
    }

    if ($target['id_level'] === ROLE_SUPER && $user_role !== ROLE_SUPER) {
        header('Location: index.php?error=forbidden_super_admin');
        exit();
    }

    if ($user_role === ROLE_SUPER) {
        $stmt = $pdo->prepare("DELETE FROM users WHERE id_user=?");
        $stmt->execute([$delete_id]);
    } elseif ($user_role === ROLE_ADMIN_P) {
        if ($target['id_perusahaan'] != $perusahaan_id) {
            header('Location: index.php?error=forbidden_access');
            exit();
        }
        $stmt = $pdo->prepare("DELETE FROM users WHERE id_user=? AND id_perusahaan=?");
        $stmt->execute([$delete_id, $perusahaan_id]);
    } else { // ROLE_ADMIN_C
        if ($target['id_perusahaan'] != $perusahaan_id || $target['id_toko'] != $toko_id || $target['id_level'] != ROLE_KASIR) {
            header('Location: index.php?error=forbidden_access');
            exit();
        }
        $stmt = $pdo->prepare("DELETE FROM users WHERE id_user=? AND id_perusahaan=? AND id_toko=? AND id_level=?");
        $stmt->execute([$delete_id, $perusahaan_id, $toko_id, ROLE_KASIR]);
    }

    header('Location: index.php?success=1');
    exit();
}

// ==================================
// ACTION: Create (Tambah User Baru) - DIPERBAIKI
// ==================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['tambah'])) {
    $username      = trim($_POST['username'] ?? '');
    $password      = $_POST['password'] ?? '';
    $nama_lengkap  = trim($_POST['nama_lengkap'] ?? '');
    $email         = trim($_POST['email'] ?? '');
    $telepon       = trim($_POST['telepon'] ?? '');
    $posted_level  = (int)($_POST['id_level'] ?? 0);
    $posted_perusahaan = isset($_POST['id_perusahaan']) ? (int)$_POST['id_perusahaan'] : 0;
    $posted_toko   = isset($_POST['id_toko']) ? (int)$_POST['id_toko'] : 0;
    $posted_status = ($_POST['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active';

    // ========== Validasi dasar ==========
    if ($username === '' || $password === '' || $nama_lengkap === '') {
        header('Location: index.php?error=invalid_input');
        exit();
    }

    // ==========================================
    // VALIDASI BERDASARKAN ROLE USER LOGIN
    // ==========================================
    if ($user_role === ROLE_ADMIN_C) {
        // Admin Cabang hanya bisa tambah user level Kasir di tokonya sendiri
        $id_level_target = ROLE_KASIR;
        $id_toko_target  = (int)$toko_id;

        $stmt = $pdo->prepare("SELECT id_toko, id_perusahaan, status FROM toko WHERE id_toko = ? LIMIT 1");
        $stmt->execute([$id_toko_target]);
        $toko_row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$toko_row) {
            header('Location: index.php?error=toko_not_found');
            exit();
        }
        if (strtolower($toko_row['status']) !== 'active') {
            header('Location: index.php?error=toko_inactive');
            exit();
        }

        $insert_perusahaan_id = (int)$toko_row['id_perusahaan'];

        // Cegah mismatch perusahaan
        if ($perusahaan_id !== null && (int)$perusahaan_id !== $insert_perusahaan_id) {
            header('Location: index.php?error=toko_mismatch');
            exit();
        }

    } elseif ($user_role === ROLE_ADMIN_P) {
        // Admin Perusahaan bisa tambah Admin Cabang & Kasir
        if (!in_array($posted_level, [ROLE_ADMIN_P, ROLE_ADMIN_C, ROLE_KASIR], true)) {
            header('Location: index.php?error=forbidden_level');
            exit();
        }

        $id_level_target = $posted_level;
        $insert_perusahaan_id = (int)$perusahaan_id;

        if (in_array($id_level_target, [ROLE_ADMIN_C, ROLE_KASIR], true)) {
            if ($posted_toko <= 0) {
                header('Location: index.php?error=toko_required');
                exit();
            }

            $stmt = $pdo->prepare("SELECT 1 FROM toko WHERE id_toko=? AND id_perusahaan=? AND status='active'");
            $stmt->execute([$posted_toko, $perusahaan_id]);
            if (!$stmt->fetch()) {
                header('Location: index.php?error=toko_mismatch');
                exit();
            }
            $id_toko_target = (int)$posted_toko;
        } else {
            $id_toko_target = null;
        }

    } else { 
        // ===============================
        // ROLE_SUPER bisa tambah semua - DIPERBAIKI
        // ===============================
        $id_level_target = $posted_level ?: ROLE_ADMIN_P;
        
        // Tentukan perusahaan berdasarkan level
        if ($id_level_target === ROLE_SUPER) {
            // Super Admin tidak punya perusahaan
            $insert_perusahaan_id = null;
            $id_toko_target = null;
        } elseif ($id_level_target === ROLE_ADMIN_P) {
            // Admin Perusahaan harus punya perusahaan
            if ($posted_perusahaan <= 0) {
                header('Location: index.php?error=perusahaan_required');
                exit();
            }
            
            $stmt = $pdo->prepare("SELECT 1 FROM perusahaan WHERE id_perusahaan=?");
            $stmt->execute([$posted_perusahaan]);
            if (!$stmt->fetch()) {
                header('Location: index.php?error=perusahaan_not_found');
                exit();
            }
            
            $insert_perusahaan_id = (int)$posted_perusahaan;
            $id_toko_target = null;
        } else { 
            // ROLE_ADMIN_C atau ROLE_KASIR harus punya toko
            if ($posted_toko <= 0) {
                header('Location: index.php?error=toko_required');
                exit();
            }

            $stmt = $pdo->prepare("SELECT id_perusahaan FROM toko WHERE id_toko=? AND status='active'");
            $stmt->execute([$posted_toko]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$row) {
                header('Location: index.php?error=toko_not_found');
                exit();
            }

            $id_toko_target = (int)$posted_toko;
            $insert_perusahaan_id = (int)$row['id_perusahaan'];
        }
    }

    // Debug opsional
    error_log("CREATE USER => level:$id_level_target | toko:" . ($id_toko_target ?? 'null') . " | perusahaan:" . ($insert_perusahaan_id ?? 'null'));

    // ===================================
    // CEK USERNAME UNIK
    // ===================================
    if ($insert_perusahaan_id === null) {
        // Untuk Super Admin (tanpa perusahaan)
        $stmt = $pdo->prepare("SELECT 1 FROM users WHERE username=? AND id_perusahaan IS NULL LIMIT 1");
        $stmt->execute([$username]);
    } else {
        $stmt = $pdo->prepare("SELECT 1 FROM users WHERE username=? AND id_perusahaan = ? LIMIT 1");
        $stmt->execute([$username, $insert_perusahaan_id]);
    }

    if ($stmt->fetch()) {
        header('Location: index.php?error=username_exists');
        exit();
    }

    // ===================================
    // INSERT USER BARU
    // ===================================
    $password_hash = password_hash($password, PASSWORD_DEFAULT);

    try {
        $stmt = $pdo->prepare("
            INSERT INTO users (id_perusahaan, id_toko, id_level, username, password, nama_lengkap, email, telepon, status)
            VALUES (:pid, :tid, :lvl, :user, :pass, :nama, :email, :telp, :status)
        ");
        
        $params = [
            ':pid'    => $insert_perusahaan_id,
            ':tid'    => $id_toko_target,
            ':lvl'    => $id_level_target,
            ':user'   => $username,
            ':pass'   => $password_hash,
            ':nama'   => $nama_lengkap,
            ':email'  => $email !== '' ? $email : null,
            ':telp'   => $telepon !== '' ? $telepon : null,
            ':status' => $posted_status,
        ];
        
        // Debug parameters
        error_log("INSERT PARAMS: " . print_r($params, true));
        
        $stmt->execute($params);

        header('Location: index.php?success=1');
        exit();
    } catch (PDOException $e) {
        error_log("Error creating user: " . $e->getMessage());
        error_log("SQL Error Info: " . print_r($stmt->errorInfo(), true));
        header('Location: index.php?error=create_failed&msg=' . urlencode($e->getMessage()));
        exit();
    }
}

// ==========================
// FILTERS & LISTING
// ==========================
$f_perusahaan = isset($_GET['f_perusahaan']) ? (int)$_GET['f_perusahaan'] : 0;
$f_role   = isset($_GET['f_role']) ? (int)$_GET['f_role'] : 0;
$f_toko   = isset($_GET['f_toko']) ? (int)$_GET['f_toko'] : 0;
$f_status = $_GET['f_status'] ?? 'all';
$q        = trim($_GET['q'] ?? '');

$conds = [];
$params = [];

// =============== ROLE FILTER HANDLING ===============
if ($user_role === ROLE_SUPER) {
    // Super bisa melihat semua user, tapi bisa difilter per perusahaan
    if ($f_perusahaan > 0) {
        $conds[] = "u.id_perusahaan = :pid";
        $params[':pid'] = $f_perusahaan;
    }
} elseif ($user_role === ROLE_ADMIN_P) {
    $conds[] = "u.id_perusahaan = :pid";
    $params[':pid'] = $perusahaan_id;
} else {
    // Admin Cabang hanya bisa lihat kasir di tokonya
    $conds[] = "u.id_perusahaan = :pid";
    $conds[] = "u.id_toko = :tid";
    $conds[] = "u.id_level = :kasir_level";
    $params[':pid'] = $perusahaan_id;
    $params[':tid'] = $toko_id;
    $params[':kasir_level'] = ROLE_KASIR;
}

// =============== FILTER TAMBAHAN ===============
if ($f_role > 0) {
    $conds[] = "u.id_level = :lvl";
    $params[':lvl'] = $f_role;
}
if ($f_toko > 0) {
    $conds[] = "u.id_toko = :ftid";
    $params[':ftid'] = $f_toko;
}
if (in_array($f_status, ['active', 'inactive'], true)) {
    $conds[] = "u.status = :st";
    $params[':st'] = $f_status;
}
if ($q !== '') {
    $conds[] = "(u.username LIKE :q OR u.nama_lengkap LIKE :q OR u.email LIKE :q)";
    $params[':q'] = '%'.$q.'%';
}

// =============== QUERY LISTING ===============
$sql = "
    SELECT 
        u.*, 
        l.nama_level, 
        t.nama_toko, 
        p.nama_perusahaan
    FROM users u
    LEFT JOIN level l ON l.id_level = u.id_level
    LEFT JOIN toko  t ON t.id_toko  = u.id_toko
    LEFT JOIN perusahaan p ON p.id_perusahaan = u.id_perusahaan
";

if ($conds) {
    $sql .= " WHERE " . implode(' AND ', $conds);
}

$sql .= " ORDER BY u.id_user DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$users = $stmt->fetchAll(PDO::FETCH_ASSOC);

// ==========================
// DAFTAR PERUSAHAAN UNTUK SUPER ADMIN
// ==========================
$daftar_perusahaan = [];
if ($user_role === ROLE_SUPER) {
    $pstmt = $pdo->query("SELECT id_perusahaan, nama_perusahaan FROM perusahaan ORDER BY nama_perusahaan ASC");
    $daftar_perusahaan = $pstmt->fetchAll(PDO::FETCH_ASSOC);
}
?>


<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>Manajemen User</title>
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

        /* ===== Buttons ===== */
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

        /* ===== Toolbar & Search ===== */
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

        /* ===== Chips ===== */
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
            color:#d97706; 
            background:#fef3c7; 
            border-color:#fcd34d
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
            table{display:block; overflow-x:auto}
        }
        @media (min-width:769px) and (max-width:1024px){
            .sidebar{width:260px} 
            .main{margin-left:260px}
        }

        /* ===== Animasi ===== */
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
            max-width:780px; 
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
    </style>
</head>
<body>
    <!-- Toggle untuk sidebar di mobile -->
    <input type="checkbox" id="nav-toggle" class="nav-toggle" />

    <div class="app">
        <!-- Sidebar via PARTIAL -->
        <?php
            $BASE_PATH     = '../';
            $ACTIVE_MENU   = 'users';
            $role          = $user_role;
            $nama_lengkap  = $nama_user;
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
                            <div class="page-title">Manajemen User</div>
                            <div class="greet">Halo, <?= $esc($nama_user) ?></div>
                        </div>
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
                        Aksi berhasil dilakukan.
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
                        Terjadi kesalahan: <?= $esc($_GET['error']) ?>
                        <span class="close" onclick="this.closest('.alert').remove()">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                <path d="M18 6L6 18M6 6l12 12"/>
                            </svg>
                        </span>
                    </div>
                <?php endif; ?>

                <!-- DAFTAR USER + Toolbar -->
                <div class="card">
                    <div class="toolbar">
                        <h3 class="section-title" style="margin:0">Daftar User</h3>

                        <div style="display:flex; align-items:center; gap:.75rem; margin-left:auto;">
                            <!-- Search client-side -->
                            <div class="search">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                    <circle cx="11" cy="11" r="8"/><path d="M21 21l-4.3-4.3"/>
                                </svg>
                                <input type="text" id="q" placeholder="Cari username/nama/email...">
                            </div>

                            <!-- Tombol buka modal di sisi kanan -->
                            <button type="button" id="btnOpenTambah" class="btn btn-success" style="white-space:nowrap;">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                    <path d="M12 5v14M5 12h14"/>
                                </svg>
                                Tambah User
                            </button>
                        </div>
                    </div>

                    <div class="table-wrap">
                        <table id="tbl">
                            <thead>
                                <tr>
                                    <?php if ($user_role === ROLE_SUPER): ?>
                                        <th>Perusahaan</th>
                                    <?php endif; ?>
                                    <th>Username</th>
                                    <th>Nama Lengkap</th>
                                    <th>Role</th>
                                    <th>Toko</th>
                                    <th>Status</th>
                                    <th style="min-width:200px">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($users as $u): ?>
                                    <tr>
                                        <?php if ($user_role === ROLE_SUPER): ?>
                                            <td><?= $esc($u['nama_perusahaan'] ?? '-') ?></td>
                                        <?php endif; ?>
                                        <td><strong><?= $esc($u['username']) ?></strong></td>
                                        <td><?= $esc($u['nama_lengkap']) ?></td>
                                        <td>
                                            <?php
                                                $role_text = strtolower($u['nama_level'] ?? '');
                                                $isSuper = strpos($role_text, 'super') !== false;
                                                $isAdmin = strpos($role_text, 'admin') !== false && !$isSuper;
                                                $isKasir = strpos($role_text, 'kasir') !== false;
                                                $chipCls = $isSuper ? 'chip-danger' : ($isAdmin ? 'chip-success' : ($isKasir ? 'chip-warning' : 'chip-success'));
                                            ?>
                                            <span class="chip <?= $chipCls ?>"><?= $esc($u['nama_level'] ?? '-') ?></span>
                                        </td>
                                        <td><?= $esc($u['nama_toko'] ?? '-') ?></td>
                                        <td>
                                            <?php
                                                $status_raw = strtolower((string)($u['status'] ?? ''));
                                                $isActive   = in_array($status_raw, ['active','aktif','1'], true);
                                            ?>
                                            <span class="chip <?= $isActive ? 'chip-success' : 'chip-danger' ?>">
                                                <?= $isActive ? 'ACTIVE' : 'INACTIVE' ?>
                                            </span>
                                        </td>
                                        <td>
                                            <div class="actions" style="display:flex;gap:.5rem;flex-wrap:wrap">
                                                <?php if (($user_role === ROLE_SUPER) ||
                                                        ($user_role === ROLE_ADMIN_P && $u['id_perusahaan'] == $perusahaan_id && $u['id_level'] !== ROLE_SUPER) ||
                                                        ($user_role === ROLE_ADMIN_C && $u['id_perusahaan'] == $perusahaan_id && $u['id_toko'] == $toko_id && $u['id_level'] == ROLE_KASIR)): ?>
                                                    <a class="btn btn-primary" href="edit.php?id=<?= (int)$u['id_user'] ?>">
                                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                                            <path d="M12 20h9"/>
                                                            <path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4 12.5-12.5z"/>
                                                        </svg>
                                                        Edit
                                                    </a>
                                                <?php endif; ?>
                                                
                                                <?php if ((int)$u['id_user'] !== $user_id): ?>
                                                    <!-- Toggle Status button -->
                                                    <?php if (($user_role === ROLE_SUPER) ||
                                                            ($user_role === ROLE_ADMIN_P && $u['id_perusahaan'] == $perusahaan_id && $u['id_level'] !== ROLE_SUPER) ||
                                                            ($user_role === ROLE_ADMIN_C && $u['id_perusahaan'] == $perusahaan_id && $u['id_toko'] == $toko_id && $u['id_level'] == ROLE_KASIR)): ?>
                                                        <a class="btn btn-ghost" href="index.php?toggle=<?= (int)$u['id_user'] ?>"
                                                        onclick="return confirm('Ubah status user ini?')">
                                                            <?= (strtolower((string)$u['status'])==='active')?'Nonaktifkan':'Aktifkan' ?>
                                                        </a>
                                                    <?php endif; ?>
                                                    
                                                    <!-- Delete button -->
                                                    <?php if (($user_role === ROLE_SUPER) ||
                                                            ($user_role === ROLE_ADMIN_P && $u['id_perusahaan'] == $perusahaan_id && $u['id_level'] !== ROLE_SUPER) ||
                                                            ($user_role === ROLE_ADMIN_C && $u['id_perusahaan'] == $perusahaan_id && $u['id_toko'] == $toko_id && $u['id_level'] == ROLE_KASIR)): ?>
                                                        <a class="btn btn-danger" href="index.php?delete=<?= (int)$u['id_user'] ?>"
                                                        onclick="return confirm('Hapus user ini? Tindakan tidak bisa dibatalkan.')">
                                                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                                                <polyline points="3 6 5 6 21 6"/>
                                                                <path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/>
                                                            </svg>
                                                            Hapus
                                                        </a>
                                                    <?php endif; ?>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>

                                <?php if (empty($users)): ?>
                                    <tr>
                                        <td colspan="<?= ($user_role === ROLE_SUPER) ? 7 : 6 ?>" style="color:#64748b; text-align:center; padding:16px">
                                            Belum ada data user.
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

    <!-- MODAL: Tambah User -->
    <div class="modal" id="modalTambah" aria-hidden="true" role="dialog" aria-modal="true">
      <div class="backdrop" data-close></div>

      <div class="modal-dialog" role="document">
        <div class="modal-header">
          <div class="modal-title">Tambah User Baru</div>
          <button class="modal-close" type="button" title="Tutup" data-close>
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor">
              <path d="M18 6L6 18M6 6l12 12"/>
            </svg>
          </button>
        </div>

        <form id="formTambah" method="POST" autocomplete="off">
            <input type="hidden" name="tambah" value="1">
            <div class="modal-body">
                <div class="grid-2">
                <div class="form-group">
                    <label for="username_m">Username</label>
                    <input id="username_m" type="text" name="username" required placeholder="user123">
                </div>
                <div class="form-group">
                    <label for="password_m">Password</label>
                    <input id="password_m" type="password" name="password" required placeholder="••••••••">
                </div>
                </div>

                <div class="form-group">
                <label for="nama_lengkap_m">Nama Lengkap</label>
                <input id="nama_lengkap_m" type="text" name="nama_lengkap" required placeholder="Nama Lengkap">
                </div>

                <div class="grid-2">
                <div class="form-group">
                    <label for="email_m">Email</label>
                    <input id="email_m" type="email" name="email" placeholder="nama@domain.com">
                </div>
                <div class="form-group">
                    <label for="telepon_m">Telepon</label>
                    <input id="telepon_m" type="text" name="telepon" placeholder="08xxxxxxxxxx" pattern="^0[0-9]{9,14}$" title="Awali dengan 0, 10–15 digit">
                </div>
                </div>

                <!-- ==================== DROPDOWN PERUSAHAAN UNTUK SUPER ADMIN ==================== -->
                <?php if ($user_role === ROLE_SUPER): ?>
                <div class="form-group">
                    <label for="id_perusahaan_m">Perusahaan</label>
                    <select id="id_perusahaan_m" name="id_perusahaan">
                    <option value="0">- Pilih Perusahaan (Opsional) -</option>
                    <?php foreach ($perusahaan_list as $p): ?>
                        <option value="<?= (int)$p['id_perusahaan'] ?>"><?= htmlspecialchars($p['nama_perusahaan']) ?></option>
                    <?php endforeach; ?>
                    </select>
                    <small style="color:#64748b">Wajib untuk Admin Perusahaan, opsional untuk lainnya</small>
                </div>
                <?php else: ?>
                <input type="hidden" name="id_perusahaan" value="<?= (int)$perusahaan_id ?>">
                <?php endif; ?>

                <div class="grid-2">
                <div class="form-group">
                    <label for="id_level_m">Role/Level</label>
                    <select id="id_level_m" name="id_level" <?= $user_role === ROLE_ADMIN_C ? 'disabled' : '' ?> required>
                        <option value="">- Pilih Role -</option>
                        <?php foreach ($level_list as $ll): ?>
                            <option value="<?= (int)$ll['id_level'] ?>"
                                <?= ($user_role === ROLE_ADMIN_C && (int)$ll['id_level'] === ROLE_KASIR) ? 'selected' : '' ?>>
                                <?= $esc($ll['nama_level']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php if ($user_role === ROLE_ADMIN_C): ?>
                        <input type="hidden" name="id_level" value="<?= ROLE_KASIR ?>">
                    <?php endif; ?>
                </div>

                <div class="form-group">
                    <label for="id_toko_m">Toko</label>
                    <select id="id_toko_m" name="id_toko" <?= $user_role === ROLE_ADMIN_C ? 'disabled' : '' ?>>
                        <option value="0">- Pilih Toko (Opsional) -</option>
                        <?php foreach ($toko_list as $tl): ?>
                            <?php
                                $label = isset($tl['nama_perusahaan']) ? ($tl['nama_perusahaan'].' - '.$tl['nama_toko']) : $tl['nama_toko'];
                                $sel = ($user_role === ROLE_ADMIN_C && (int)$tl['id_toko'] === (int)$toko_id) ? 'selected' : '';
                            ?>
                            <option value="<?= (int)$tl['id_toko'] ?>" <?= $sel ?>><?= $esc($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?php if ($user_role === ROLE_ADMIN_C): ?>
                        <input type="hidden" name="id_toko" value="<?= (int)$toko_id ?>">
                    <?php endif; ?>
                    <small style="color:#64748b">Wajib untuk Admin Cabang & Kasir</small>
                </div>
                </div>

                <div class="form-group">
                <label for="status_m">Status</label>
                <select id="status_m" name="status">
                    <option value="active">Active</option>
                    <option value="inactive">Inactive</option>
                </select>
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

    <script>
        // Pencarian client-side untuk tabel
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
          const firstInp = document.getElementById('username_m');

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

          openBtn && openBtn.addEventListener('click', openModal);
          modal && modal.querySelectorAll('[data-close]').forEach(el => el.addEventListener('click', closeModal));
          document.addEventListener('keydown', (e) => {
            if(e.key === 'Escape' && modal && modal.classList.contains('show')) closeModal();
          });

          // UX: cegah double submit
          form && form.addEventListener('submit', function(){
            const btn = document.getElementById('btnSimpanTambah');
            if(btn){ btn.disabled = true; btn.style.opacity = .8; }
          });
        })();
    </script>
</body>
</html>
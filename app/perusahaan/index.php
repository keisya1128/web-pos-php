<?php
require_once '../config/database.php';
checkLogin();
checkRole([1]); // Hanya super admin

$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$nama_lengkap = $_SESSION['nama_lengkap'] ?? 'User';
$role         = (int)($_SESSION['role'] ?? 1);

// Helper escape
function e($v){ return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

// Generate kode perusahaan otomatis
function generateKodePerusahaan(PDO $pdo) {
    $stmt = $pdo->query("SELECT kode_perusahaan FROM perusahaan ORDER BY id_perusahaan DESC LIMIT 1");
    $lastCode = $stmt->fetchColumn();
    
    if ($lastCode) {
        // Extract number from last code (format: PRSH-001)
        preg_match('/PRSH-(\d+)/', $lastCode, $matches);
        $lastNumber = isset($matches[1]) ? (int)$matches[1] : 0;
        $newNumber = $lastNumber + 1;
    } else {
        $newNumber = 1;
    }
    
    return 'PRSH-' . str_pad($newNumber, 3, '0', STR_PAD_LEFT);
}

// Handle actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Tambah perusahaan
    if (isset($_POST['tambah'])) {
        try {
            $pdo->beginTransaction();
            
            // Generate kode otomatis
            $kode_perusahaan = generateKodePerusahaan($pdo);
            
            // Validasi input
            $nama_perusahaan = trim($_POST['nama_perusahaan'] ?? '');
            $alamat = trim($_POST['alamat'] ?? '');
            $telepon = trim($_POST['telepon'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $status = in_array($_POST['status'] ?? 'active', ['active','inactive'], true) ? $_POST['status'] : 'active';
            
            if (empty($nama_perusahaan)) {
                throw new Exception("Nama perusahaan wajib diisi");
            }
            
            $stmt = $pdo->prepare("
                INSERT INTO perusahaan (kode_perusahaan, nama_perusahaan, alamat, telepon, email, status_enum)
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            
            $stmt->execute([
                $kode_perusahaan,
                $nama_perusahaan,
                $alamat ?: null,
                $telepon ?: null,
                $email ?: null,
                $status
            ]);
            
            $pdo->commit();
            header('Location: index.php?success=1');
            exit();
            
        } catch (Exception $e) {
            $pdo->rollBack();
            $error = "Gagal menyimpan perusahaan: " . $e->getMessage();
        }
    }

    // Hapus perusahaan
    if (isset($_POST['delete_id'])) {
        try {
            $stmt = $pdo->prepare("DELETE FROM perusahaan WHERE id_perusahaan = ?");
            $stmt->execute([$_POST['delete_id']]);
            header('Location: index.php?success=1');
            exit();
        } catch (Exception $e) {
            $error = "Gagal menghapus perusahaan: " . $e->getMessage();
        }
    }

    // Set status (aktif/nonaktif)
    if (isset($_POST['set_status_id'], $_POST['set_status_value'])) {
        try {
            $id   = (int)$_POST['set_status_id'];
            $baru = ($_POST['set_status_value'] === 'active') ? 'active' : 'inactive';

            $upd = $pdo->prepare("UPDATE perusahaan SET status_enum = ? WHERE id_perusahaan = ?");
            $upd->execute([$baru, $id]);

            header('Location: index.php?success=1');
            exit();
        } catch (Exception $e) {
            $error = "Gagal mengubah status: " . $e->getMessage();
        }
    }
}

// DELETE via GET (untuk kompatibilitas)
if (isset($_GET['delete'])) {
    try {
        $stmt = $pdo->prepare("DELETE FROM perusahaan WHERE id_perusahaan = ?");
        $stmt->execute([$_GET['delete']]);
        header('Location: index.php?success=1');
        exit();
    } catch (Exception $e) {
        $error = "Gagal menghapus perusahaan: " . $e->getMessage();
    }
}

// List data perusahaan
try {
    $perusahaan = $pdo->query("
        SELECT * FROM perusahaan
        ORDER BY id_perusahaan DESC
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $error = "Gagal memuat data perusahaan: " . $e->getMessage();
    $perusahaan = [];
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Manajemen Perusahaan</title>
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
        .app{display:flex;min-height:100vh;position:relative}
        
        /* ====== SIDEBAR MODERN (GLASSMORPHISM SOFT) ====== */
        .sidebar{
            width: 280px;
            position: fixed;
            inset: 0 auto 0 0;
            background: var(--sb-bg);
            backdrop-filter: blur(20px);
            -webkit-backdrop-filter: blur(20px);
            color: var(--gray-800);
            border-right: 1px solid var(--sb-border);
            box-shadow: var(--sb-shadow);
            overflow-y: auto;
            z-index: 60;
        }
        .brand{
            padding: 20px 16px;
            border-bottom: 1px solid rgba(16, 185, 129, 0.1);
            display:flex; align-items:center; gap:12px;
        }
        .brand-logo{
            width:42px;height:42px;border-radius:12px;
            display:grid;place-items:center;
            background: linear-gradient(135deg, var(--primary-500), var(--primary-600));
            box-shadow: 0 4px 12px rgba(16, 185, 129, 0.25);
        }
        .brand-logo::before{
            content:"K"; font-weight:800; color:#fff; font-size:20px; letter-spacing:.3px
        }
        .brand h2{
            color: var(--primary-700); 
            font-size:1.15rem; 
            font-weight:800; 
            letter-spacing:.2px;
            background: linear-gradient(135deg, var(--primary-600), var(--primary-800));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }

        .userbox{
            padding:16px 16px;
            border-bottom: 1px dashed rgba(16, 185, 129, 0.15);
            color: var(--gray-600);
            font-size:.92rem;
        }
        .userbox .name{
            color: var(--primary-700);
            font-weight:700;
            margin-bottom:2px;
        }

        .nav-title{
            padding:16px 16px 6px;
            color: var(--primary-600);
            text-transform:uppercase;
            font-size:.72rem; 
            letter-spacing:.12em;
            font-weight: 600;
        }
        .nav{padding:6px 8px 16px}
        .nav a{
            display:flex; align-items:center; gap:12px;
            text-decoration:none;
            color: var(--gray-700);
            padding:12px 14px;
            margin:4px 6px;
            border-radius:12px;
            transition: all 0.25s cubic-bezier(0.4, 0, 0.2, 1);
            font-weight: 500;
        }
        .nav a:hover{
            background: rgba(16, 185, 129, 0.08);
            transform: translateX(4px);
            color: var(--primary-700);
        }
        .nav a.active{
            background: rgba(16, 185, 129, 0.15);
            color: var(--primary-700);
            box-shadow: 0 4px 12px rgba(16, 185, 129, 0.15);
        }
        .nav a.logout{
            color: var(--danger);
            border-top: 1px dashed rgba(239, 68, 68, 0.2);
            margin-top: 12px;
        }
        .nav a.logout:hover{
            background: rgba(239, 68, 68, 0.08);
            color: #dc2626;
        }
        .icon{width:20px;height:20px;display:grid;place-items:center}
        .icon svg{width:18px;height:18px;stroke:currentColor; transition: all 0.2s ease}

        /* ====== MAIN ====== */
        .main{
            flex:1; min-height:100vh;
            margin-left:280px;
            display:flex; flex-direction:column;
        }

        /* ====== HEADER MODERN ====== */
        .topbar{
            position: sticky; top:0; z-index:50;
            background: transparent;
        }
        .topbar-inner{
            background: var(--hd-bar);
            backdrop-filter: blur(16px);
            -webkit-backdrop-filter: blur(16px);
            border: 1px solid var(--hd-border);
            box-shadow: var(--hd-shadow);
            margin: 16px 20px;
            border-radius: 16px;
            padding: 16px 20px;
            display:flex; align-items:center; justify-content:space-between;
        }
        .left{display:flex; align-items:center; gap:16px}
        .hamburger{
            display:none; cursor:pointer;
            padding:10px; border-radius:12px;
            border:1px solid var(--gray-200); 
            color:var(--gray-700); 
            background:rgba(255,255,255,0.7);
            transition: all 0.2s ease;
        }
        .hamburger:hover{
            background:var(--primary-50);
            border-color: var(--primary-200);
            color: var(--primary-600);
        }

        .page-title{
            font-size: 1.5rem; 
            font-weight:800; 
            color: var(--primary-800);
            letter-spacing:.2px;
        }
        .greet{
            color: var(--gray-600); 
            font-size:.9rem;
            font-weight: 500;
        }

        .content{flex:1;padding:20px 20px 32px}
        
        /* ====== CARDS MODERN ====== */
        .card{
            background: var(--card-bg);
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
            border: 1px solid var(--card-border);
            border-radius: 20px;
            padding: 24px;
            box-shadow: var(--card-shadow);
            position: relative; 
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
            color: var(--primary-700);
            margin-bottom:14px;
        }
        .grid-2{display:grid;grid-template-columns:1fr 1fr;gap:14px}
        .form-group{display:flex;flex-direction:column;gap:6px}
        label{font-size:.85rem;color:var(--gray-600);font-weight:600}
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
            border-color:var(--primary-300);
            box-shadow:0 0 0 3px rgba(16, 185, 129, 0.12);
            background:rgba(255,255,255,.95)
        }
        textarea{resize:vertical;min-height:90px}
        
        .badge{
            display:inline-flex;
            align-items:center;
            gap:.4rem;
            font-weight:700;
            font-size:.75rem;
            padding:.35rem .6rem;
            border-radius:999px;
            border:1px solid transparent
        }
        .badge-success{background:#ecfdf5;color:#065f46;border-color:#a7f3d0}
        .badge-danger{background:#fef2f2;color:#991b1b;border-color:#fecaca}
        
        .actions{display:flex;gap:10px;flex-wrap:wrap;align-items:center}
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
        .btn-primary{background:var(--primary-600);color:#fff}
        .btn-primary:hover{background:var(--primary-700);transform:translateY(-1px)}
        .btn-success{background:var(--primary-500);color:#fff}
        .btn-success:hover{background:var(--primary-600);transform:translateY(-1px)}
        .btn-danger{background:var(--danger);color:#fff}
        .btn-danger:hover{background:#dc2626;transform:translateY(-1px)}
        .btn-ghost{
            background:rgba(255,255,255,.8);
            border:1px solid var(--gray-200);
            color:var(--gray-800);
            border-radius:999px
        }
        .btn-ghost:hover{
            box-shadow:0 2px 8px rgba(5, 150, 105, 0.12);
            border-color:var(--primary-300);
            transform:translateY(-1px)
        }
        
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
            background:rgba(255,255,255,.7);
            border:1px solid var(--gray-200);
            border-radius:14px;
            padding:.6rem .9rem;
            min-width:260px;
            transition: all 0.2s ease;
        }
        .search:focus-within{
            background:rgba(255,255,255,.9);
            border-color:var(--primary-300);
            box-shadow:0 0 0 3px rgba(16, 185, 129, 0.1);
        }
        .search input{border:none;outline:none;width:100%;background:transparent;color:var(--gray-800)}
        
        .table-wrap{
            border:1px solid var(--card-border);
            border-radius:20px;
            overflow:hidden;
            background:var(--card-bg);
            backdrop-filter:blur(10px);
            -webkit-backdrop-filter:blur(10px);
            box-shadow:var(--card-shadow)
        }
        table{width:100%;border-collapse:collapse}
        thead th{
            background:linear-gradient(135deg,rgba(16, 185, 129, 0.06),rgba(5, 150, 105, 0.08));
            text-align:left;
            font-size:.85rem;
            color:var(--gray-600);
            padding:1rem;
            border-bottom:1px solid var(--gray-200);
            font-weight:800;
            letter-spacing:.3px
        }
        tbody td{padding:1rem;border-bottom:1px solid var(--gray-200);vertical-align:top;color:var(--gray-800)}
        tbody tr:hover{background:rgba(16, 185, 129, 0.06)}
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
            border-radius:6px
        }
        .close:hover{opacity:1;background:rgba(2,132,199,.08)}
        
        .overlay{
            display:none;
            position:fixed;
            inset:0;
            background: rgba(6, 31, 23, 0.4);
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
            .toolbar{flex-direction:column;align-items:stretch}
            .search{min-width:auto}
            table{display:block;overflow-x:auto}
        }
        
        @media (min-width:769px) and (max-width:1024px){
            .sidebar{width:260px}
            .main{margin-left:260px}
        }
        
        @keyframes fadeIn{
            from{opacity:0;transform:translateY(10px)}
            to{opacity:1;transform:translateY(0)}
        }
        .content > *{animation:fadeIn .5s ease-out}
        *{transition:color .2s ease,background-color .2s ease,border-color .2s ease}
        
        /* === Samakan warna scrollbar sidebar seperti dashboard admin (emerald green) === */
        .sidebar::-webkit-scrollbar {
          width: 6px;
        }
        .sidebar::-webkit-scrollbar-track {
          background: transparent;
        }
        .sidebar::-webkit-scrollbar-thumb {
          background: rgba(16,185,129,.3);   /* emerald green */
          border-radius: 6px;
        }
        .sidebar::-webkit-scrollbar-thumb:hover {
          background: rgba(16,185,129,.5);   /* emerald green saat hover */
        }

        /* Firefox */
        .sidebar {
          scrollbar-width: thin;
          scrollbar-color: rgba(16,185,129,.5) transparent;
        }
        
        .modal{
            position:fixed;
            inset:0;
            display:none;
            z-index:80;
            align-items:center;
            justify-content:center;
            padding:20px
        }
        .modal.show{display:flex}
        .modal .backdrop{
            position:absolute;
            inset:0;
            background:rgba(6, 31, 23, 0.55);
            backdrop-filter:blur(4px)
        }
        .modal-dialog{
            position:relative;
            width:100%;
            max-width:720px;
            z-index:1;
            background:var(--card-bg);
            border:1px solid var(--card-border);
            border-radius:20px;
            box-shadow:var(--card-shadow);
            overflow:hidden;
            animation:modalIn .2s ease-out
        }
        @keyframes modalIn{
            from{transform:translateY(8px);opacity:0}
            to{transform:translateY(0);opacity:1}
        }
        .modal-header,.modal-footer{
            padding:16px 20px;
            background:rgba(255,255,255,.7);
            display:flex;
            align-items:center;
            gap:12px
        }
        .modal-header{
            border-bottom:1px solid var(--gray-200);
            justify-content:space-between
        }
        .modal-title{font-weight:800;color:var(--primary-800)}
        .modal-body{padding:20px;background:var(--card-bg)}
        .modal-close{
            border:1px solid var(--gray-200);
            background:#fff;
            cursor:pointer;
            border-radius:10px;
            padding:6px
        }
        .modal-close:hover{
            background:var(--primary-50);
            border-color:var(--primary-300)
        }
        .modal-footer{
            border-top:1px solid var(--gray-200);
            justify-content:flex-end
        }
        .modal-footer .btn + .btn{margin-left:8px}
        
        .kode-info {
            background: var(--primary-50);
            border: 1px solid var(--primary-200);
            border-radius: 8px;
            padding: 8px 12px;
            font-size: 0.85rem;
            color: var(--primary-700);
            margin-bottom: 10px;
        }
    </style>
</head>
<body>
    <input type="checkbox" id="nav-toggle" class="nav-toggle" />
    <div class="app">
        <?php
            $BASE_PATH    = '../';
            $ACTIVE_MENU  = 'perusahaan';
            $nama_user    = $nama_lengkap;
            include dirname(__DIR__) . '/partials/sidebar.php';
        ?>
        <label class="overlay" for="nav-toggle" aria-hidden="true"></label>

        <main class="main">
            <header class="topbar" role="banner">
                <div class="topbar-inner">
                    <div class="left">
                        <label class="hamburger" for="nav-toggle" aria-label="Buka menu">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M3 6h18M3 12h18M3 18h18"/></svg>
                        </label>
                        <div>
                            <div class="page-title">Manajemen Perusahaan</div>
                            <div class="greet">Halo, <?= e($nama_lengkap) ?></div>
                        </div>
                    </div>
                </div>
            </header>

            <section class="content">
                <?php if (isset($_GET['success'])): ?>
                    <div class="alert">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><path d="M22 4L12 14.01l-3-3"/></svg>
                        Aksi berhasil diproses!
                        <span class="close" onclick="this.closest('.alert').remove()">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M18 6L6 18M6 6l12 12"/></svg>
                        </span>
                    </div>
                <?php endif; ?>

                <?php if (isset($error)): ?>
                    <div class="alert alert-error">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><path d="M12 9v4"/><path d="M12 17h.01"/></svg>
                        <?= e($error) ?>
                        <span class="close" onclick="this.closest('.alert').remove()">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M18 6L6 18M6 6l12 12"/></svg>
                        </span>
                    </div>
                <?php endif; ?>

                <?php if (isset($_GET['error']) && $_GET['error']==='notfound'): ?>
                    <div class="alert" style="background:#fef2f2;border-color:#fecaca;color:#991b1b">
                        Data tidak ditemukan.
                        <span class="close" onclick="this.closest('.alert').remove()">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M18 6L6 18M6 6l12 12"/></svg>
                        </span>
                    </div>
                <?php endif; ?>

                <div class="card">
                    <div class="toolbar">
                        <h3 class="section-title" style="margin:0">Daftar Perusahaan</h3>

                        <div class="search" role="search">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true"><circle cx="11" cy="11" r="8"></circle><path d="M21 21l-4.3-4.3"></path></svg>
                            <input id="q" type="text" placeholder="Cari perusahaan..." aria-label="Cari perusahaan">
                        </div>

                        <button type="button" id="btnOpenTambah" class="btn btn-success" style="white-space:nowrap;">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M12 5v14M5 12h14"/></svg>
                            Tambah Perusahaan
                        </button>
                    </div>

                    <div class="table-wrap">
                        <table id="tbl">
                            <thead>
                                <tr>
                                    <th style="min-width:120px">Kode</th>
                                    <th style="min-width:220px">Nama Perusahaan</th>
                                    <th style="min-width:140px">Telepon</th>
                                    <th style="min-width:220px">Email</th>
                                    <th style="min-width:120px">Status</th>
                                    <th style="min-width:260px">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($perusahaan as $p): ?>
                                    <tr>
                                        <td><?= e($p['kode_perusahaan']) ?></td>
                                        <td><?= e($p['nama_perusahaan']) ?></td>
                                        <td><?= e($p['telepon']) ?></td>
                                        <td><?= e($p['email']) ?></td>
                                        <td>
                                            <?php if (($p['status_enum'] ?? 'active') === 'active'): ?>
                                                <span class="badge badge-success">Active</span>
                                            <?php else: ?>
                                                <span class="badge badge-danger">Inactive</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <div class="actions">
                                                <a class="btn btn-primary" href="edit.php?id=<?= e($p['id_perusahaan']) ?>">
                                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M12 20h9"/><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4 12.5-12.5z"/></svg>
                                                    Edit
                                                </a>

                                                <?php if (($p['status_enum'] ?? 'active') === 'active'): ?>
                                                    <!-- Nonaktifkan -->
                                                    <form method="POST" style="display:inline">
                                                        <input type="hidden" name="set_status_id" value="<?= e($p['id_perusahaan']) ?>">
                                                        <input type="hidden" name="set_status_value" value="inactive">
                                                        <button type="submit" class="btn btn-ghost" title="Nonaktifkan">
                                                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M21 12a9 9 0 1 1-6.219-8.56"/><path d="M12 7v5l3 3"/></svg>
                                                            Nonaktifkan
                                                        </button>
                                                    </form>
                                                <?php else: ?>
                                                    <!-- Aktifkan -->
                                                    <form method="POST" style="display:inline">
                                                        <input type="hidden" name="set_status_id" value="<?= e($p['id_perusahaan']) ?>">
                                                        <input type="hidden" name="set_status_value" value="active">
                                                        <button type="submit" class="btn btn-success" title="Aktifkan">
                                                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M5 13l4 4L19 7"/></svg>
                                                            Aktifkan
                                                        </button>
                                                    </form>
                                                <?php endif; ?>

                                                <form method="POST" onsubmit="return confirm('Hapus perusahaan ini?')" style="display:inline">
                                                    <input type="hidden" name="delete_id" value="<?= e($p['id_perusahaan']) ?>">
                                                    <button type="submit" class="btn btn-danger">
                                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>
                                                        Hapus
                                                    </button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                <?php if (empty($perusahaan)): ?>
                                    <tr>
                                        <td colspan="6" style="color:var(--gray-500); text-align:center; padding:2rem;">Belum ada data perusahaan.</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>
        </main>
    </div>

    <!-- MODAL: Tambah Perusahaan -->
    <div class="modal" id="modalTambah" aria-hidden="true" role="dialog" aria-modal="true">
    <div class="backdrop" data-close></div>

    <div class="modal-dialog" role="document">
        <div class="modal-header">
        <div class="modal-title">Tambah Perusahaan</div>
        <button class="modal-close" type="button" title="Tutup" data-close>
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor">
            <path d="M18 6L6 18M6 6l12 12" />
            </svg>
        </button>
        </div>

        <form id="formTambah" method="POST" autocomplete="off">
        <div class="modal-body">
            <div class="kode-info">
            Kode perusahaan akan dibuat otomatis (mis. PRSH-001)
            </div>

            <div class="form-group">
            <label>Nama Perusahaan <span style="color:red">*</span></label>
            <input type="text" name="nama_perusahaan" required placeholder="Masukkan nama perusahaan">
            </div>

            <div class="form-group">
            <label>Alamat</label>
            <textarea name="alamat" placeholder="Alamat lengkap perusahaan (opsional)"></textarea>
            </div>

            <div class="grid-2">
            <div class="form-group">
                <label>Telepon</label>
                <input type="text" name="telepon" placeholder="Nomor telepon perusahaan (opsional)">
            </div>
            <div class="form-group">
                <label>Email</label>
                <input type="email" name="email" placeholder="Email perusahaan (opsional)">
            </div>
            </div>

            <div class="form-group">
            <label>Status</label>
            <select name="status">
                <option value="active" selected>active</option>
                <option value="inactive">Inactive</option>
            </select>
            </div>
        </div>

        <div class="modal-footer">
            <button type="button" class="btn btn-ghost" data-close>Batal</button>
            <button type="submit" class="btn btn-success" name="tambah">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                <path d="M12 5v14M5 12h14" />
            </svg>
            Simpan
            </button>
        </div>
        </form>
    </div>
    </div>

    <script>
    const modalTambah = document.getElementById('modalTambah');
    const btnOpen = document.getElementById('btnOpenTambah');
    const closes = modalTambah.querySelectorAll('[data-close]');

    btnOpen.addEventListener('click', () => {
        modalTambah.classList.add('show');
        document.body.style.overflow = 'hidden';
    });

    closes.forEach(el => el.addEventListener('click', () => {
        modalTambah.classList.remove('show');
        document.body.style.overflow = '';
    }));

    // Tutup modal dengan klik luar area dialog
    modalTambah.addEventListener('click', e => {
        if (e.target.hasAttribute('data-close')) {
        modalTambah.classList.remove('show');
        document.body.style.overflow = '';
        }
    });

    // Fitur pencarian di tabel
    const q = document.getElementById('q');
    q.addEventListener('input', () => {
        const val = q.value.toLowerCase();
        document.querySelectorAll('#tbl tbody tr').forEach(tr => {
        const visible = tr.innerText.toLowerCase().includes(val);
        tr.style.display = visible ? '' : 'none';
        });
    });
    </script>
    </body>
    </html>

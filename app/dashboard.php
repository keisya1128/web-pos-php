<?php
require_once 'config/database.php';
checkLogin();

// Ambil data sesi
$user_id        = $_SESSION['user_id'];
$role           = (int)$_SESSION['role'];
$perusahaan_id  = $_SESSION['perusahaan_id'];
$toko_id        = $_SESSION['toko_id'] ?? null;
$nama_lengkap   = $_SESSION['nama_lengkap'] ?? 'User';

// ============================
// Ringkasan berdasarkan role
// ============================
if ($role === 1) { // Super Admin
    $total_perusahaan = (int)$pdo->query("SELECT COUNT(*) FROM perusahaan")->fetchColumn();
    $total_toko       = (int)$pdo->query("SELECT COUNT(*) FROM toko")->fetchColumn();
    $total_users      = (int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
} else {
    // total_toko - berbeda berdasarkan role
    if ($role === 3) { // Admin Cabang: hanya tokonya sendiri
        $total_toko = 1;
    } else {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM toko WHERE id_perusahaan = ?");
        $stmt->execute([$perusahaan_id]);
        $total_toko = (int)$stmt->fetchColumn();
    }

    // total_users - PERBAIKAN: berbeda berdasarkan role
    if ($role === 3) { // Admin Cabang: hanya user yang terkait dengan tokonya
        $stmt = $pdo->prepare("
            SELECT COUNT(*) 
            FROM users 
            WHERE id_perusahaan = ? 
            AND id_toko = ?
        ");
        $stmt->execute([$perusahaan_id, $toko_id]);
        $total_users = (int)$stmt->fetchColumn();
    } else {
        // Admin Perusahaan: semua user dalam perusahaan
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE id_perusahaan = ?");
        $stmt->execute([$perusahaan_id]);
        $total_users = (int)$stmt->fetchColumn();
    }
}

// ============================
// Total penjualan hari ini - Hanya untuk role selain Super Admin
// ============================
$penjualan_hari_ini = ['total_transaksi' => 0, 'total_penjualan' => 0];

if ($role !== 1) { // Bukan Super Admin
    $sqlPenjualan = "
        SELECT 
            COUNT(*) AS total_transaksi,
            COALESCE(SUM(grand_total), 0) AS total_penjualan
        FROM penjualan
        WHERE id_perusahaan = ?
          AND DATE(tanggal_penjualan) = CURDATE()
          AND status = 'completed'
    ";
    $params = [$perusahaan_id];

    // Batasi ke toko sendiri untuk Admin Cabang (3) & Kasir (4)
    if (in_array($role, [3, 4], true) && !empty($toko_id)) {
        $sqlPenjualan .= " AND id_toko = ?";
        $params[] = $toko_id;
    }

    $stmt = $pdo->prepare($sqlPenjualan);
    $stmt->execute($params);
    $result = $stmt->fetch(PDO::FETCH_ASSOC);

    // Pastikan nilai default jika tidak ada data
    $penjualan_hari_ini = [
        'total_transaksi' => $result ? (int)$result['total_transaksi'] : 0,
        'total_penjualan' => $result ? (float)$result['total_penjualan'] : 0
    ];
}

// Helper format Rupiah Indonesia
function rupiah($angka) {
    return 'Rp ' . number_format((float)$angka, 0, ',', '.');
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>Dashboard</title>
    <style>
        /* ==========================
           TEMA EMERALD GREEN YANG SOFT
           - Warna sesuai login page (emerald green)
           - Lebih soft dan natural
           - Glassmorphism effect
           ========================== */

        :root{
            /* Palet warna Emerald Green (sesuai login) - lebih soft */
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
            --bg-content: rgba(255, 255, 255, 0.7);

            /* Sidebar glassmorphism yang soft */
            --sb-bg: rgba(255, 255, 255, 0.9);
            --sb-border: rgba(255, 255, 255, 0.4);
            --sb-shadow: 0 8px 32px rgba(5, 150, 105, 0.08);
            --sb-text: var(--gray-800);
            --sb-muted: var(--gray-600);
            --sb-hover: rgba(16, 185, 129, 0.08);
            --sb-active: rgba(16, 185, 129, 0.12);

            /* Header */
            --hd-bar: rgba(255, 255, 255, 0.85);
            --hd-border: rgba(255, 255, 255, 0.6);
            --hd-shadow: 0 4px 20px rgba(5, 150, 105, 0.06);

            /* Cards */
            --card-bg: rgba(255, 255, 255, 0.85);
            --card-border: rgba(255, 255, 255, 0.7);
            --card-shadow: 0 8px 30px rgba(5, 150, 105, 0.1);
            --card-shadow-hover: 0 15px 40px rgba(5, 150, 105, 0.15);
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

        /* Toggle untuk mobile */
        .nav-toggle{display:none}

        /* ====== LAYOUT ====== */
        .app{
            display:flex;
            min-height:100vh;
            position:relative;
        }

        /* ====== SIDEBAR MODERN (GLASSMORPHISM SOFT) ====== */
        .sidebar{
            width: 280px;
            position: fixed;
            inset: 0 auto 0 0;
            background: var(--sb-bg);
            backdrop-filter: blur(20px);
            -webkit-backdrop-filter: blur(20px);
            color: var(--sb-text);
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
            color: var(--sb-muted);
            font-size:.92rem;
        }
        .userbox .name{
            color: var(--primary-700);
            font-weight:700;
            margin-bottom:2px;
            font-size: 1rem;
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
            position:relative;
            transition: all 0.25s cubic-bezier(0.4, 0, 0.2, 1);
            font-weight: 500;
        }
        .nav a:hover{
            background: var(--sb-hover);
            transform: translateX(4px);
            color: var(--primary-700);
        }
        .nav a.active{
            background: var(--sb-active);
            color: var(--primary-700);
            box-shadow: 0 4px 12px rgba(16, 185, 129, 0.15);
        }
        .nav a.logout{
            color: #ef4444;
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

        /* === Samakan warna scrollbar sidebar (emerald green) === */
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

        .searchbox{
            flex:1; max-width:520px; margin:0 16px;
            display:flex; align-items:center; gap:10px;
            background: rgba(255, 255, 255, 0.7);
            border: 1px solid var(--gray-200);
            border-radius:14px; 
            padding:12px 16px;
            transition: all 0.2s ease;
        }
        .searchbox:focus-within{
            background: rgba(255, 255, 255, 0.9);
            border-color: var(--primary-300);
            box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.1);
        }
        .searchbox input{
            border:none; outline:none; flex:1; 
            background:transparent; 
            font-size:.95rem; 
            color:var(--gray-800);
        }
        .searchbox input::placeholder{
            color: var(--gray-500);
        }
        .pill{
            border:1px solid var(--primary-200); 
            background:var(--primary-50); 
            padding:8px 14px; 
            border-radius:999px;
            font-size:.85rem; 
            color:var(--primary-700);
            font-weight: 500;
            transition: all 0.2s ease;
        }
        .pill:hover{
            background: var(--primary-100);
            border-color: var(--primary-300);
        }

        /* ====== CONTENT ====== */
        .content{
            flex:1;
            padding: 20px 20px 32px;
        }

        /* ====== STATS GRID MODERN ====== */
        .stats{
            display:grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 24px;
            margin-bottom: 24px;
        }
        .stat-card{
            background: var(--card-bg);
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
            border: 1px solid var(--card-border);
            border-radius: 20px;
            padding: 28px;
            box-shadow: var(--card-shadow);
            position: relative; 
            overflow:hidden;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }
        .stat-card:hover{
            transform: translateY(-5px);
            box-shadow: var(--card-shadow-hover);
            border-color: rgba(16, 185, 129, 0.3);
        }
        .stat-card::before{
            content:"";
            position:absolute; 
            inset:auto -20% -30% auto; 
            width:180px; 
            height:180px; 
            border-radius:50%;
            background: radial-gradient(closest-side, rgba(16, 185, 129, 0.08), transparent 70%);
            transform: rotate(15deg);
            transition: all 0.4s ease;
        }
        .stat-card:hover::before{
            transform: rotate(25deg) scale(1.1);
        }
        .stat-label{
            font-size:.9rem;
            color: var(--gray-600);
            margin-bottom:12px;
            font-weight:600;
            letter-spacing: 0.5px;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .stat-label::before {
            content: '';
            width: 6px;
            height: 6px;
            border-radius: 50%;
            background: var(--primary-400);
        }
        .stat-number{
            font-size:2.4rem;
            font-weight:900;
            color: var(--primary-800);
            letter-spacing:.3px;
            margin-bottom:8px;
            background: linear-gradient(135deg, var(--primary-700), var(--primary-900));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            line-height: 1;
        }
        .stat-extra{
            font-size:.8rem;
            color: var(--gray-500);
            font-weight: 500;
        }

        /* Kartu penjualan dengan highlight khusus */
        .stat-card.highlight {
            background: linear-gradient(135deg, rgba(16, 185, 129, 0.05), rgba(5, 150, 105, 0.08));
            border: 1px solid rgba(16, 185, 129, 0.2);
            position: relative;
        }
        .stat-card.highlight::after {
            content: '';
            position: absolute;
            top: 0;
            right: 0;
            width: 60px;
            height: 60px;
            background: linear-gradient(135deg, var(--primary-400), var(--primary-600));
            border-radius: 0 20px 0 60px;
            opacity: 0.1;
        }
        .stat-card.highlight .stat-number {
            font-size: 2.6rem;
        }

        /* ====== WELCOME BANNER ====== */
        .welcome-banner {
            background: linear-gradient(135deg, var(--primary-500), var(--primary-600));
            border-radius: 20px;
            padding: 30px;
            margin-bottom: 24px;
            color: white;
            position: relative;
            overflow: hidden;
        }
        .welcome-banner::before {
            content: '';
            position: absolute;
            top: -50%;
            right: -10%;
            width: 200px;
            height: 200px;
            background: rgba(255, 255, 255, 0.1);
            border-radius: 50%;
        }
        .welcome-banner::after {
            content: '';
            position: absolute;
            bottom: -30%;
            right: 10%;
            width: 150px;
            height: 150px;
            background: rgba(255, 255, 255, 0.05);
            border-radius: 50%;
        }
        .welcome-content {
            position: relative;
            z-index: 2;
        }
        .welcome-title {
            font-size: 1.8rem;
            font-weight: 800;
            margin-bottom: 8px;
        }
        .welcome-subtitle {
            font-size: 1rem;
            opacity: 0.9;
            font-weight: 500;
        }

        /* ====== OVERLAY MOBILE ====== */
        .overlay{
            display:none; 
            position:fixed; 
            inset:0; 
            background: rgba(6, 31, 23, 0.4); 
            backdrop-filter: blur(4px);
            z-index:40;
        }

        /* ====== RESPONSIVE ====== */
        @media (max-width: 1024px){
            .sidebar{width:260px}
            .main{margin-left:260px}
        }
        @media (max-width: 768px){
            .sidebar{
                transform: translateX(-100%); 
                transition: transform 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            }
            .nav-toggle:checked ~ .app .sidebar{
                transform: translateX(0);
            }
            .nav-toggle:checked ~ .overlay{
                display:block;
            }

            .main{margin-left:0}
            .hamburger{display:block}

            .topbar-inner{
                margin:12px 12px; 
                border-radius:14px;
                padding: 14px 16px;
            }
            .searchbox{display:none}
            .stats{
                grid-template-columns:1fr;
                gap: 16px;
            }
            .stat-card:last-child {
                grid-column: 1;
            }
            .stat-number{
                font-size: 2rem;
            }
            .stat-card.highlight .stat-number {
                font-size: 2.2rem;
            }
            .welcome-banner {
                padding: 24px;
            }
            .welcome-title {
                font-size: 1.5rem;
            }
        }

        /* Animasi halus untuk semua elemen */
        * {
            transition: color 0.2s ease, background-color 0.2s ease, border-color 0.2s ease;
        }

        /* ====== Scrollbar modern ====== */
        .sidebar::-webkit-scrollbar{width:6px}
        .sidebar::-webkit-scrollbar-track{background:transparent}
        .sidebar::-webkit-scrollbar-thumb{
            background: rgba(16, 185, 129, 0.3); 
            border-radius:6px;
        }
        .sidebar::-webkit-scrollbar-thumb:hover{
            background: rgba(16, 185, 129, 0.5);
        }

        /* Efek loading halus untuk konten */
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .content > * {
            animation: fadeIn 0.5s ease-out;
        }

        /* Icon styling untuk stat cards */
        .stat-icon {
            width: 48px;
            height: 48px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: rgba(16, 185, 129, 0.1);
            margin-bottom: 16px;
        }
        .stat-icon svg {
            width: 24px;
            height: 24px;
            color: var(--primary-600);
        }
    </style>
</head>
<body>

    <!-- Toggle sidebar (mobile) -->
    <input type="checkbox" id="nav-toggle" class="nav-toggle" />

    <div class="app">
        <!-- Sidebar (mengikuti partials, tampilannya berubah via CSS baru) -->
        <?php
            $BASE_PATH   = '';         // file ini berada di root
            $ACTIVE_MENU = 'dashboard';
            include __DIR__ . '/partials/sidebar.php';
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
                            <div class="page-title">Dashboard</div>
                            <div class="greet">Selamat datang, <?= htmlspecialchars($nama_lengkap, ENT_QUOTES, 'UTF-8') ?></div>
                        </div>
                    </div>

                </div>
            </header>

            <section class="content">
                <!-- WELCOME BANNER -->
                <div class="welcome-banner">
                    <div class="welcome-content">
                        <div class="welcome-title">Halo, <?= htmlspecialchars($nama_lengkap, ENT_QUOTES, 'UTF-8') ?>! 👋</div>
                        <div class="welcome-subtitle">
                            <?php if ($role === 1): ?>
                                Selamat datang di sistem Kasir Multi Tenant. Anda login sebagai Super Admin.
                            <?php else: ?>
                                Selamat datang di sistem Kasir Multi Tenant. Berikut ringkasan aktivitas hari ini.
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- KARTU STATISTIK -->
                <div class="stats">
                    <?php if ($role === 1): ?>
                    <!-- TAMPILAN SUPER ADMIN -->
                    <div class="stat-card">
                        <div class="stat-icon">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                <path d="M19 21V5a2 2 0 0 0-2-2H7a2 2 0 0 0-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 0 1 1-1h2a1 1 0 0 1 1 1v5m-4 0h4"/>
                            </svg>
                        </div>
                        <div class="stat-label">Total Perusahaan</div>
                        <div class="stat-number"><?= (int)$total_perusahaan ?></div>
                        <div class="stat-extra">Semua perusahaan terdaftar</div>
                    </div>

                    <div class="stat-card">
                        <div class="stat-icon">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                <path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/>
                                <polyline points="9 22 9 12 15 12 15 22"/>
                            </svg>
                        </div>
                        <div class="stat-label">Total Toko</div>
                        <div class="stat-number"><?= (int)$total_toko ?></div>
                        <div class="stat-extra">Seluruh toko dalam sistem</div>
                    </div>

                    <div class="stat-card">
                        <div class="stat-icon">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/>
                                <circle cx="9" cy="7" r="4"/>
                                <path d="M23 21v-2a4 4 0 0 0-3-3.87m-4-12a4 4 0 0 1 0 7.75"/>
                            </svg>
                        </div>
                        <div class="stat-label">Total Users</div>
                        <div class="stat-number"><?= (int)$total_users ?></div>
                        <div class="stat-extra">Semua pengguna terdaftar</div>
                    </div>

                    <div class="stat-card highlight">
                        <div class="stat-icon">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                <path d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                            </svg>
                        </div>
                        <div class="stat-label">Status Sistem</div>
                        <div class="stat-number">Aktif</div>
                        <div class="stat-extra">Semua sistem berjalan normal</div>
                    </div>

                    <?php else: ?>
                    <!-- TAMPILAN UNTUK ROLE LAINNYA -->
                    <div class="stat-card">
                        <div class="stat-icon">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                <path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/>
                                <polyline points="9 22 9 12 15 12 15 22"/>
                            </svg>
                        </div>
                        <div class="stat-label">Total Toko</div>
                        <div class="stat-number"><?= (int)$total_toko ?></div>
                        <div class="stat-extra"><?= $role===3 ? 'Toko aktif Anda' : 'Seluruh toko dalam perusahaan' ?></div>
                    </div>

                    <div class="stat-card">
                        <div class="stat-icon">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/>
                                <circle cx="9" cy="7" r="4"/>
                                <path d="M23 21v-2a4 4 0 0 0-3-3.87m-4-12a4 4 0 0 1 0 7.75"/>
                            </svg>
                        </div>
                        <div class="stat-label">Total Users</div>
                        <div class="stat-number"><?= (int)$total_users ?></div>
                        <div class="stat-extra"><?= $role===3 ? 'User di toko Anda' : 'Pengguna terdaftar' ?></div>
                    </div>

                    <div class="stat-card">
                        <div class="stat-icon">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                <path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2M9 5a2 2 0 0 0 2 2h2a2 2 0 0 0 2-2M9 5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2"/>
                            </svg>
                        </div>
                        <div class="stat-label">Transaksi Hari Ini</div>
                        <div class="stat-number"><?= (int)$penjualan_hari_ini['total_transaksi'] ?></div>
                        <div class="stat-extra">Selesai & tervalidasi</div>
                    </div>

                    <div class="stat-card highlight">
                        <div class="stat-icon">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                <path d="M12 1v22M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/>
                            </svg>
                        </div>
                        <div class="stat-label">Penjualan Hari Ini</div>
                        <div class="stat-number"><?= rupiah($penjualan_hari_ini['total_penjualan']) ?></div>
                        <div class="stat-extra">Akumulasi grand total</div>
                    </div>
                    <?php endif; ?>
                </div>
            </section>
        </main>
    </div>
</body>
</html>
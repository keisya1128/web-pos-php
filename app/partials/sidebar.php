<?php
// partials/sidebar.php
// Sidebar / Navigation seragam — mengikuti role & tampilan dashboard

if (session_status() === PHP_SESSION_NONE) session_start();

$role        = (int)($_SESSION['role'] ?? 0);
$namaLengkap = $_SESSION['nama_lengkap'] ?? 'User';

/**
 * Variabel berikut diharapkan di-set dari halaman pemanggil:
 * $BASE_PATH   : prefix relatif ke root (mis. '' di root, '../' di subfolder)
 * $ACTIVE_MENU : string kunci menu aktif
 */
$BASE_PATH   = $BASE_PATH   ?? '';
$ACTIVE_MENU = $ACTIVE_MENU ?? 'kks';

function is_active(string $key, string $active): string {
    return $key === $active ? 'active' : '';
}
?>
<!DOCTYPE html>
<html>
<head>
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
    }

    .sidebar {
        width: 280px;
        background: linear-gradient(180deg, var(--primary-800) 0%, var(--primary-900) 100%);
        color: white;
        height: 100vh;
        position: fixed;
        left: 0;
        top: 0;
        overflow-y: auto;
        box-shadow: 8px 0 25px rgba(6, 95, 70, 0.4);
        border-right: none;
        z-index: 1000;
        font-family: 'Segoe UI', system-ui, sans-serif;
    }

    .sidebar::-webkit-scrollbar {
        width: 5px;
    }

    .sidebar::-webkit-scrollbar-track {
        background: rgba(255, 255, 255, 0.05);
    }

    .sidebar::-webkit-scrollbar-thumb {
        background: var(--primary-500);
        border-radius: 10px;
    }

    .brand {
        padding: 1.5rem 1.5rem 1rem;
        border-bottom: 1px solid rgba(255, 255, 255, 0.15);
        background: rgba(255, 255, 255, 0.08);
        position: relative;
        overflow: hidden;
    }

    .brand::before {
        content: '';
        position: absolute;
        top: 0;
        left: 0;
        right: 0;
        height: 3px;
        background: linear-gradient(90deg, var(--primary-400), var(--primary-500), var(--primary-600));
    }

    .brand-content {
        display: flex;
        align-items: center;
        gap: 0.75rem;
    }

    .brand-logo {
        width: 44px;
        height: 44px;
        background: linear-gradient(135deg, var(--primary-500), var(--primary-600));
        border-radius: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
        box-shadow: 0 6px 20px rgba(16, 185, 129, 0.4);
        border: 2px solid rgba(255, 255, 255, 0.15);
    }

    .brand-logo::before {
        content: "₿";
        color: white;
        font-weight: bold;
        font-size: 1.5rem;
        font-family: system-ui;
        text-shadow: 0 2px 4px rgba(0,0,0,0.2);
    }

    .brand-text h2 {
        margin: 0;
        font-size: 1.5rem;
        font-weight: 700;
        background: linear-gradient(45deg, var(--primary-100), var(--primary-200));
        -webkit-background-clip: text;
        -webkit-text-fill-color: transparent;
        background-clip: text;
        letter-spacing: -0.5px;
    }

    .brand-text .subtitle {
        font-size: 0.75rem;
        color: var(--primary-300);
        margin-top: -2px;
        font-weight: 500;
        letter-spacing: 0.5px;
    }

    .userbox {
        padding: 1.25rem;
        margin: 1rem;
        background: rgba(255, 255, 255, 0.1);
        border-radius: 14px;
        backdrop-filter: blur(15px);
        border: 1px solid rgba(255, 255, 255, 0.2);
        box-shadow: 0 8px 25px rgba(0, 0, 0, 0.2);
        position: relative;
        overflow: hidden;
    }

    .userbox::before {
        content: '';
        position: absolute;
        top: 0;
        left: 0;
        right: 0;
        height: 1px;
        background: linear-gradient(90deg, transparent, var(--primary-300), transparent);
    }

    .userbox .name {
        font-weight: 600;
        font-size: 1.05rem;
        margin-bottom: 0.4rem;
        color: white;
        display: flex;
        align-items: center;
        gap: 0.5rem;
    }

    .userbox .name::before {
        content: '👤';
        font-size: 0.9rem;
        opacity: 0.8;
    }

    .userbox .role {
        font-size: 0.8rem;
        color: var(--primary-100);
        background: linear-gradient(135deg, var(--primary-600), var(--primary-700));
        padding: 0.4rem 1rem;
        border-radius: 12px;
        display: inline-block;
        border: 1px solid rgba(255, 255, 255, 0.2);
        font-weight: 600;
        box-shadow: 0 2px 8px rgba(0,0,0,0.2);
    }

    .nav-title {
        padding: 1.25rem 1.5rem 0.75rem;
        font-size: 0.8rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.15em;
        color: var(--primary-300);
        border-bottom: 1px solid rgba(255, 255, 255, 0.1);
        margin: 0 1rem;
    }

    .nav {
        padding: 0.75rem 0.5rem;
    }

    .nav a {
        display: flex;
        align-items: center;
        padding: 0.9rem 1rem;
        margin: 0.3rem 0.5rem;
        color: rgba(255, 255, 255, 0.9);
        text-decoration: none;
        border-radius: 12px;
        transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        position: relative;
        overflow: hidden;
        border: 1px solid transparent;
        background: rgba(255, 255, 255, 0.03);
    }

    .nav a::before {
        content: '';
        position: absolute;
        left: 0;
        top: 0;
        height: 100%;
        width: 0;
        background: linear-gradient(90deg, var(--primary-600), transparent);
        transition: width 0.4s ease;
    }

    .nav a:hover {
        color: white;
        background: rgba(255, 255, 255, 0.08);
        border-color: rgba(255, 255, 255, 0.15);
        transform: translateX(8px);
        box-shadow: 0 6px 20px rgba(0, 0, 0, 0.15);
    }

    .nav a:hover::before {
        width: 100%;
    }

    .nav a.active {
        background: linear-gradient(135deg, var(--primary-600), var(--primary-700));
        color: white;
        box-shadow: 0 8px 25px rgba(16, 185, 129, 0.4);
        border: 1px solid rgba(255, 255, 255, 0.2);
        transform: translateX(8px);
    }

    .nav a.active::before {
        width: 100%;
        background: linear-gradient(90deg, rgba(255,255,255,0.3), transparent);
    }

    .nav a.logout {
        margin-top: 1.5rem;
        background: linear-gradient(135deg, rgba(239, 68, 68, 0.15), rgba(220, 38, 38, 0.15));
        color: rgba(255, 255, 255, 0.9);
        border: 1px solid rgba(239, 68, 68, 0.3);
        position: relative;
    }

    .nav a.logout:hover {
        background: linear-gradient(135deg, rgba(239, 68, 68, 0.25), rgba(220, 38, 38, 0.25));
        color: white;
        transform: translateX(8px);
        border-color: rgba(239, 68, 68, 0.4);
    }

    .nav .icon {
        width: 20px;
        height: 20px;
        margin-right: 0.9rem;
        display: flex;
        align-items: center;
        justify-content: center;
        transition: all 0.3s ease;
        flex-shrink: 0;
        z-index: 1;
    }

    .nav a:hover .icon {
        transform: scale(1.2) rotate(5deg);
        filter: drop-shadow(0 2px 4px rgba(0,0,0,0.2));
    }

    .nav a.active .icon {
        transform: scale(1.2);
        filter: drop-shadow(0 2px 6px rgba(0,0,0,0.3));
    }

    .nav a.logout .icon {
        transform: none;
    }

    .nav a.logout:hover .icon {
        transform: scale(1.1);
    }

    .nav span:not(.icon) {
        font-weight: 500;
        font-size: 0.94rem;
        position: relative;
        z-index: 1;
    }

    /* Badge untuk menu aktif */
    .nav a.active::after {
        content: '';
        position: absolute;
        right: 12px;
        top: 50%;
        transform: translateY(-50%);
        width: 8px;
        height: 8px;
        background: var(--primary-200);
        border-radius: 50%;
        box-shadow: 0 0 12px var(--primary-300);
        animation: pulse 2s infinite;
    }

    @keyframes pulse {
        0%, 100% { opacity: 1; }
        50% { opacity: 0.7; }
    }

    /* Animasi untuk elemen yang baru dimuat */
    @keyframes slideInLeft {
        from {
            opacity: 0;
            transform: translateX(-35px);
        }
        to {
            opacity: 1;
            transform: translateX(0);
        }
    }

    .nav a {
        animation: slideInLeft 0.5s ease-out both;
    }

    /* Stagger animation delays */
    .nav a:nth-child(1) { animation-delay: 0.05s; }
    .nav a:nth-child(2) { animation-delay: 0.1s; }
    .nav a:nth-child(3) { animation-delay: 0.15s; }
    .nav a:nth-child(4) { animation-delay: 0.2s; }
    .nav a:nth-child(5) { animation-delay: 0.25s; }
    .nav a:nth-child(6) { animation-delay: 0.3s; }
    .nav a:nth-child(7) { animation-delay: 0.35s; }
    .nav a:nth-child(8) { animation-delay: 0.4s; }
    .nav a:nth-child(9) { animation-delay: 0.45s; }
    .nav a:nth-child(10) { animation-delay: 0.5s; }
    .nav a:nth-child(11) { animation-delay: 0.55s; }
    .nav a:nth-child(12) { animation-delay: 0.6s; }
    .nav a:nth-child(13) { animation-delay: 0.65s; }
    .nav a:nth-child(14) { animation-delay: 0.7s; }
    .nav a:nth-child(15) { animation-delay: 0.75s; }
    .nav a:nth-child(16) { animation-delay: 0.8s; }

    /* Responsive design */
    @media (max-width: 1024px) {
        .sidebar {
            width: 260px;
        }
    }

    @media (max-width: 768px) {
        .sidebar {
            width: 100%;
            height: auto;
            position: relative;
        }
        
        .nav {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 0.5rem;
            padding: 1rem;
        }
        
        .nav a {
            margin: 0;
            justify-content: flex-start;
        }
    }

    /* Efek glow subtle di pinggir */
    .sidebar::after {
        content: '';
        position: absolute;
        top: 0;
        right: 0;
        width: 1px;
        height: 100%;
        background: linear-gradient(180deg, 
            transparent, 
            var(--primary-400), 
            transparent);
        pointer-events: none;
    }

    /* Efek leaves decorative */
    .sidebar::before {
        content: '';
        position: absolute;
        bottom: -50px;
        right: -50px;
        width: 200px;
        height: 200px;
        background: radial-gradient(circle, var(--primary-700) 0%, transparent 70%);
        opacity: 0.1;
        pointer-events: none;
    }
    </style>
</head>
<body>
    <aside class="sidebar" aria-label="Sidebar Navigasi">
        <div class="brand">
            <div class="brand-content">
                <div class="brand-logo" aria-hidden="true"></div>
                <div class="brand-text">
                    <h2>KasirKu</h2>
                    <div class="subtitle"></div>
                </div>
            </div>
        </div>

        <div class="userbox" aria-live="polite">
            <div class="name"><?= htmlspecialchars($namaLengkap, ENT_QUOTES, 'UTF-8') ?></div>
            <div class="role"><?= 
                $role === 1 ? 'Super Administrator' : 
                ($role === 2 ? 'Admin Perusahaan' : 
                ($role === 3 ? 'Admin Cabang' : 
                ($role === 4 ? 'Kasir' : 'Pengguna'))) 
            ?></div>
        </div>

        <div class="nav-title">Navigasi Utama</div>
        <nav class="nav">
            <!-- Dashboard (semua role) -->
            <a href="<?= $BASE_PATH ?>dashboard.php" class="<?= is_active('dashboard', $ACTIVE_MENU) ?>" title="Dashboard">
                <span class="icon">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/>
                        <path d="M9 22V12h6v10"/>
                    </svg>
                </span>
                <span>Dashboard</span>
            </a>

            <!-- Super Admin (1) -->
            <?php if ($role === 1): ?>
                <a href="<?= $BASE_PATH ?>perusahaan/index.php" class="<?= is_active('perusahaan', $ACTIVE_MENU) ?>" title="Manajemen Perusahaan">
                    <span class="icon">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M19 21V5a2 2 0 0 0-2-2H7a2 2 0 0 0-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 8v-4m0 4h4"/>
                        </svg>
                    </span>
                    <span>Manajemen Perusahaan</span>
                </a>
            <?php endif; ?>

            <!-- Super Admin (1) & Admin Perusahaan (2) -->
            <?php if (in_array($role, [1,2], true)): ?>
                <a href="<?= $BASE_PATH ?>toko/index.php" class="<?= is_active('toko', $ACTIVE_MENU) ?>" title="Manajemen Toko">
                    <span class="icon">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M3 21h18M3 7v10h18V7zM3 7l9-4 9 4M7 21V7m10 14V7"/>
                        </svg>
                    </span>
                    <span>Manajemen Toko</span>
                </a>
            <?php endif; ?>

            <!-- Super Admin (1), Admin Perusahaan (2), Admin Cabang (3) -->
            <?php if (in_array($role, [1,2,3], true)): ?>
                <a href="<?= $BASE_PATH ?>users/index.php" class="<?= is_active('users', $ACTIVE_MENU) ?>" title="Manajemen User & Role">
                    <span class="icon">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/>
                            <circle cx="9" cy="7" r="4"/>
                            <path d="M23 21v-2a4 4 0 0 0-3-3.87"/>
                            <path d="M16 3.13a4 4 0 0 1 0 7.75"/>
                        </svg>
                    </span>
                    <span>Manajemen User</span>
                </a>
            <?php endif; ?>

            <!-- Admin Perusahaan (2) & Admin Cabang (3) -->
            <?php if (in_array($role, [2,3], true)): ?>
                <a href="<?= $BASE_PATH ?>barang/index.php" class="<?= is_active('barang', $ACTIVE_MENU) ?>" title="Manajemen Barang">
                    <span class="icon">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/>
                        </svg>
                    </span>
                    <span>Manajemen Barang</span>
                </a>

                <a href="<?= $BASE_PATH ?>supplier/index.php" class="<?= is_active('supplier', $ACTIVE_MENU) ?>" title="Supplier">
                    <span class="icon">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/>
                            <circle cx="9" cy="7" r="4"/>
                            <path d="M23 21v-2a4 4 0 0 0-3-3.87"/>
                            <path d="M16 3.13a4 4 0 0 1 0 7.75"/>
                        </svg>
                    </span>
                    <span>Manajemen Supplier</span>
                </a>

                <!-- PEMBELIAN: tampil untuk role 2 & 3 -->
                <a href="<?= $BASE_PATH ?>pembelian/index.php" class="<?= is_active('pembelian', $ACTIVE_MENU) ?>" title="Pembelian">
                    <span class="icon">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M16 11V7a4 4 0 0 0-8 0v4M5 9h14l-1 7H6z"/>
                            <path d="M9 11v5M15 11v5"/>
                        </svg>
                    </span>
                    <span>Pembelian</span>
                </a>
            <?php endif; ?>

            <!-- Master data pendukung -->
            <!-- NEW: Manajemen KKS (Kategori • Kelompok • Satuan) - HANYA untuk Admin Cabang (3) -->
            <?php if ($role === 3): ?>
                <a href="<?= $BASE_PATH ?>kks/index.php" class="<?= is_active('kks', $ACTIVE_MENU) ?>" title="Manajemen KKS">
                    <span class="icon">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <rect x="3" y="3" width="7" height="7" rx="1"/>
                            <rect x="14" y="3" width="7" height="7" rx="1"/>
                            <rect x="3" y="14" width="7" height="7" rx="1"/>
                            <rect x="14" y="14" width="7" height="7" rx="1"/>
                        </svg>
                    </span>
                    <span>Manajemen KKS</span>
                </a>
            <?php endif; ?>

            <!-- MANAJEMEN MEMBER/PELANGGAN: Admin Cabang (3) & Kasir (4) -->
            <?php if (in_array($role, [3,4], true)): ?>
                <a href="<?= $BASE_PATH ?>member/index.php" class="<?= is_active('member', $ACTIVE_MENU) ?>" title="Manajemen Member/Pelanggan">
                    <span class="icon">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/>
                            <circle cx="12" cy="7" r="4"/>
                            <path d="M16 3a4 4 0 0 1 0 8"/>
                        </svg>
                    </span>
                    <span>Manajemen Member</span>
                </a>
            <?php endif; ?>

            <!-- PENJUALAN: Hanya untuk Kasir (role 4) -->
            <?php if ($role === 4): ?>
                <a href="<?= $BASE_PATH ?>penjualan/pos.php" class="<?= is_active('pos', $ACTIVE_MENU) ?>" title="POS">
                    <span class="icon">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <rect x="2" y="4" width="20" height="16" rx="2"/>
                            <path d="M2 8h20M6 12h4M6 16h4"/>
                        </svg>
                    </span>
                    <span>POS</span>
                </a>
                
                <!-- Kasir (role 4): Lihat Stok Barang -->
                <a href="<?= $BASE_PATH ?>barang/index.php" class="<?= is_active('barang', $ACTIVE_MENU) ?>" title="Lihat Stok Barang">
                    <span class="icon">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/>
                        </svg>
                    </span>
                    <span>Lihat Stok Barang</span>
                </a>
            <?php endif; ?>

            <!-- Laporan (Admin Perusahaan 2 & Admin Cabang 3) -->
            <?php if (in_array($role, [2,3], true)): ?>
                <a href="<?= $BASE_PATH ?>laporan/pembelian.php" class="<?= is_active('laporan-pembelian', $ACTIVE_MENU) ?>" title="Laporan Pembelian">
                    <span class="icon">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                            <path d="M14 2v6h6M16 13H8M16 17H8M10 9H8"/>
                        </svg>
                    </span>
                    <span>Laporan Pembelian</span>
                </a>
                <a href="<?= $BASE_PATH ?>laporan/penjualan.php" class="<?= is_active('laporan- penjualan', $ACTIVE_MENU) ?>" title="Laporan Penjualan">
                    <span class="icon">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                            <path d="M14 2v6h6M8 13h8M8 17h6M10 9H8"/>
                        </svg>
                    </span>
                    <span>Laporan Penjualan</span>
                </a>
                <a href="<?= $BASE_PATH ?>laporan/stok.php" class="<?= is_active('laporan-stok', $ACTIVE_MENU) ?>" title="Laporan Stok">
                    <span class="icon">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/>
                            <path d="M9 22V12h6v10"/>
                        </svg>
                    </span>
                    <span>Laporan Stok</span>
                </a>
            <?php endif; ?>

            <!-- Setting (Super Admin 1 & Admin Perusahaan 2) -->
            <?php if (in_array($role, [1,2], true)): ?>
                <a href="<?= $BASE_PATH ?>setting/sistem.php" class="<?= is_active('setting', $ACTIVE_MENU) ?>" title="Setting">
                    <span class="icon">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <circle cx="12" cy="12" r="3"/>
                            <path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V22a2 2 0 1 1-4 0v-.09a1.65 1.65 0 0 0-1-1.51 1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H2a2 2 0 1 1 0-4h.09a1.65 1.65 0 0 0 1.51-1 1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33h.09a1.65 1.65 0 0 0 1-1.51V2a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82v.09a1.65 1.65 0 0 0 1.51 1H22a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/>
                        </svg>
                    </span>
                    <span>Setting</span>
                </a>
            <?php endif; ?>

            <!-- Logout (semua role) -->
            <a class="logout" href="<?= $BASE_PATH ?>logout.php" title="Logout">
                <span class="icon">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/>
                        <path d="M16 17l5-5-5-5"/>
                        <path d="M21 12H9"/>
                    </svg>
                </span>
                <span>Logout</span>
            </a>
        </nav>
    </aside>
</body>
</html>
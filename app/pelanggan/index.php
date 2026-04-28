<?php
require_once '../config/database.php';
checkLogin();
checkRole([2, 3]); // Admin perusahaan & admin cabang

// Tampilkan error DB jelas saat dev
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// ===== Session
$perusahaan_id = $_SESSION['perusahaan_id'] ?? null;
$user_role     = (int)($_SESSION['role'] ?? 0);
$nama_user     = $_SESSION['nama_lengkap'] ?? 'User';

// Helper escape
if (!function_exists('e')) {
    function e($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
}

// =======================
// Handle: CREATE (tambah)
// =======================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['tambah'])) {
    $id_kel_pelanggan = ($_POST['id_kel_pelanggan'] ?? '') !== '' ? (int)$_POST['id_kel_pelanggan'] : null;
    $kode_pelanggan   = trim($_POST['kode_pelanggan'] ?? '');
    $nama_pelanggan   = trim($_POST['nama_pelanggan'] ?? '');
    $alamat           = trim($_POST['alamat'] ?? '');
    $telepon          = trim($_POST['telepon'] ?? '');
    $email            = trim($_POST['email'] ?? '');

    if (!$perusahaan_id || $nama_pelanggan === '') {
        header('Location: index.php?error=' . urlencode('Input tidak valid'));
        exit();
    }

    // Null-kan field opsional saat kosong
    $kode_pelanggan = ($kode_pelanggan === '') ? null : $kode_pelanggan;
    $alamat         = ($alamat === '') ? null : $alamat;
    $telepon        = ($telepon === '') ? null : $telepon;
    $email          = ($email === '') ? null : $email;

    try {
        $stmt = $pdo->prepare("
            INSERT INTO pelanggan (
                id_perusahaan, id_kel_pelanggan, kode_pelanggan, nama_pelanggan, alamat, telepon, email, status
            ) VALUES (
                :pid, :idkel, :kode, :nama, :alamat, :telp, :email, 'active'
            )
        ");
        $stmt->execute([
            ':pid'   => $perusahaan_id,
            ':idkel' => $id_kel_pelanggan,
            ':kode'  => $kode_pelanggan,
            ':nama'  => $nama_pelanggan,
            ':alamat'=> $alamat,
            ':telp'  => $telepon,
            ':email' => $email,
        ]);

        header('Location: index.php?success=1');
        exit();
    } catch (PDOException $e) {
        header('Location: index.php?error=' . urlencode('db_error'));
        exit();
    }
}

// =============
// Handle: DELETE
// =============
$delete_id = filter_input(INPUT_GET, 'delete', FILTER_VALIDATE_INT);
if ($delete_id) {
    $stmt = $pdo->prepare("DELETE FROM pelanggan WHERE id_pelanggan = ? AND id_perusahaan = ?");
    $stmt->execute([$delete_id, $perusahaan_id]);
    header('Location: index.php?success=1');
    exit();
}

// ======================
// Handle: TOGGLE STATUS
// ======================
$toggle_id = filter_input(INPUT_GET, 'toggle_status', FILTER_VALIDATE_INT);
if ($toggle_id) {
    $stmt = $pdo->prepare("
        UPDATE pelanggan 
        SET status = IF(status='active','inactive','active')
        WHERE id_pelanggan = ? AND id_perusahaan = ?
    ");
    $stmt->execute([$toggle_id, $perusahaan_id]);
    header('Location: index.php?success=1');
    exit();
}

// =======================
// Get daftar pelanggan
// =======================
$stmt = $pdo->prepare("
    SELECT p.*, kp.nama_kelompok, kp.diskon AS diskon_kelompok
    FROM pelanggan p
    LEFT JOIN kel_pelanggan kp ON p.id_kel_pelanggan = kp.id_kel_pelanggan
    WHERE p.id_perusahaan = ?
    ORDER BY p.nama_pelanggan
");
$stmt->execute([$perusahaan_id]);
$pelanggan = $stmt->fetchAll(PDO::FETCH_ASSOC);

// =======================
// Get dropdown kelompok
// =======================
$stmt = $pdo->prepare("SELECT * FROM kel_pelanggan WHERE id_perusahaan = ? ORDER BY nama_kelompok");
$stmt->execute([$perusahaan_id]);
$kel_pelanggan = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>Manajemen Pelanggan</title>
    <style>
        /* VARIABEL WARNA - HIJAU SEBAGAI AKSEN, BACKGROUND PUTIH */
        :root {
            --primary-color: #0b9b3fff;
            --primary-dark: #15803d;
            --primary-light: #0fa345ff;
            --primary-50: #f0fdf4;
            --primary-100: #dcfce7;
            --primary-200: #bbf7d0;
            --primary-300: #86efac;
            --primary-400: #4ade80;
            --primary-500: #22c55e;
            --primary-600: #16a34a;
            --primary-700: #15803d;
            --primary-800: #166534;
            --primary-900: #14532d;

            --sidebar-bg: #ffffff;
            --sidebar-text: #1e293b;
            --sidebar-hover: #f1f5f9;
            --header-bg: #ffffff;
            --content-bg: #ffffff;
            --card-bg: #ffffff;
            --text-dark: #1e293b;
            --text-light: #64748b;
            --border-color: #e2e8f0;
            --shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
            --danger: #ef4444;
            --success: #16a34a;
            --warning: #f59e0b;
        }

        *{margin:0;padding:0;box-sizing:border-box}
        body{font-family:'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;background:var(--content-bg);color:var(--text-dark);line-height:1.6}
        .nav-toggle{display:none}
        .app{display:flex;min-height:100vh;background:var(--content-bg)}

        .main{flex:1;margin-left:280px;min-height:100vh;display:flex;flex-direction:column;background:var(--content-bg)}
        .topbar{background:var(--header-bg);border-bottom:1px solid var(--border-color);box-shadow:var(--shadow);position:sticky;top:0;z-index:100}
        .topbar-inner{padding:1rem 1.5rem;display:flex;align-items:center;justify-content:space-between}
        .left{display:flex;align-items:center;gap:1rem}
        .hamburger{display:none;cursor:pointer;padding:.5rem;border-radius:.375rem;transition:background-color .2s;color:var(--primary-color)}
        .hamburger:hover{background:var(--primary-50)}
        .page-title{font-size:1.5rem;font-weight:700;color:var(--primary-700);margin-bottom:.25rem}
        .greet{color:var(--text-light);font-size:.875rem}

        .content{flex:1;padding:1.5rem;background:var(--content-bg)}

        .card{background:var(--card-bg);border-radius:12px;padding:1.5rem;box-shadow:var(--shadow);border:1px solid var(--border-color);margin-bottom:1.5rem;position:relative;overflow:hidden}
        .card::before{content:'';position:absolute;top:0;left:0;width:4px;height:100%;background:linear-gradient(to bottom,var(--primary-400),var(--primary-600))}
        .section-title{font-weight:700;margin:0 0 1rem;font-size:1.125rem;color:var(--primary-700)}

        .grid-2{display:grid;grid-template-columns:1fr 1fr;gap:1rem}

        .form-group{display:flex;flex-direction:column;gap:.5rem}
        label{font-size:.875rem;color:var(--text-light);font-weight:500}
        input,textarea,select{width:100%;padding:.75rem 1rem;border:1px solid var(--border-color);border-radius:8px;background:#fff;outline:none;transition:.2s}
        input:focus,textarea:focus,select:focus{border-color:var(--primary-color);box-shadow:0 0 0 3px rgba(22,163,74,.1)}
        textarea{resize:vertical;min-height:80px}
        small{font-size:.75rem;color:var(--text-light)}

        .btn{display:inline-flex;align-items:center;gap:.5rem;padding:.75rem 1rem;border-radius:8px;border:1px solid transparent;cursor:pointer;text-decoration:none;font-weight:600;font-size:.875rem;transition:.2s}
        .btn-primary{background:var(--primary-color);color:#fff}
        .btn-primary:hover{background:var(--primary-dark);transform:translateY(-1px)}
        .btn-success{background:var(--success);color:#fff}
        .btn-success:hover{background:#15803d;transform:translateY(-1px)}
        .btn-danger{background:var(--danger);color:#fff}
        .btn-danger:hover{background:#dc2626;transform:translateY(-1px)}
        .btn-warning{background:var(--warning);color:#1e293b}
        .btn-warning:hover{background:#d97706;transform:translateY(-1px)}
        .btn-ghost{background:#fff;border:1px solid var(--border-color);color:var(--text-dark)}
        .btn-ghost:hover{box-shadow:0 2px 8px rgba(0,0,0,.1);border-color:var(--primary-color);transform:translateY(-1px)}

        .table-wrap{border:1px solid var(--border-color);border-radius:12px;overflow:hidden;background:#fff;box-shadow:var(--shadow)}
        table{width:100%;border-collapse:collapse}
        thead th{background:#f8fafc;text-align:left;font-size:.875rem;color:var(--text-light);padding:1rem;border-bottom:1px solid var(--border-color);font-weight:600}
        tbody td{padding:1rem;border-bottom:1px solid var(--border-color);vertical-align:top}
        tbody tr:hover{background:#f9fbff}
        tbody tr:last-child td{border-bottom:none}
        .actions{display:flex;gap:.5rem;flex-wrap:wrap}

        .chip{display:inline-flex;align-items:center;gap:.5rem;font-size:.75rem;padding:.35rem .65rem;border-radius:999px;border:1px solid;font-weight:500}
        .chip-success{color:var(--primary-600);background:var(--primary-50);border-color:var(--primary-200)}
        .chip-danger{color:#dc2626;background:#fef2f2;border-color:#fecaca}

        .alert{border:1px solid;padding:1rem;border-radius:8px;margin-bottom:1rem;display:flex;align-items:center;gap:.75rem}
        .alert-success{background:#ecfdf5;border-color:#bbf7d0;color:#065f46}
        .alert-error{background:#fef2f2;border-color:#fecaca;color:#dc2626}
        .close{margin-left:auto;cursor:pointer;opacity:.6;padding:.25rem;border-radius:4px}
        .close:hover{opacity:1;background:rgba(0,0,0,.1)}

        .toolbar{display:flex;gap:1rem;align-items:center;justify-content:space-between;margin-bottom:1rem;flex-wrap:wrap}
        .search{display:flex;align-items:center;gap:.5rem;background:#fff;border:1px solid var(--border-color);border-radius:8px;padding:.5rem .75rem;min-width:260px}
        .search input{border:none;padding:0;outline:none;width:100%;background:transparent}

        .overlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:999}

        @media (max-width:768px){
            .sidebar{transform:translateX(-100%)}
            .nav-toggle:checked ~ .app .sidebar{transform:translateX(0)}
            .nav-toggle:checked ~ .app .overlay{display:block}
            .main{margin-left:0}
            .hamburger{display:block}
            .grid-2{grid-template-columns:1fr}
            .toolbar{flex-direction:column;align-items:stretch}
            .search{min-width:auto}
            table{display:block;overflow-x:auto}
        }
        @media (min-width:769px) and (max-width:1024px){
            .main{margin-left:240px}
        }
        
       /* SIDEBAR - BACKGROUND PUTIH */
        .sidebar {
            width: 280px;
            background: var(--sidebar-bg);
            color: var(--sidebar-text);
            transition: all 0.3s ease;
            position: fixed;
            height: 100vh;
            overflow-y: auto;
            z-index: 1000;
            border-right: 1px solid var(--border-color);
            box-shadow: var(--shadow);
        }

        .brand {
            padding: 1.5rem 1rem;
            border-bottom: 1px solid var(--border-color);
            display: flex;
            align-items: center;
            gap: 0.75rem;
            background: linear-gradient(135deg, var(--primary-500), var(--primary-600));
        }

        .brand-logo {
            width: 32px;
            height: 32px;
            background: rgba(255, 255, 255, 0.9);
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .brand-logo::before {
            content: "K";
            font-size: 18px;
            font-weight: bold;
            color: var(--primary-600);
        }

        .brand h2 {
            font-size: 1.25rem;
            font-weight: 600;
            color: white;
        }

        .userbox {
            padding: 1rem;
            border-bottom: 1px solid var(--border-color);
            background: var(--sidebar-bg);
        }

        .userbox .name {
            font-weight: 600;
            margin-bottom: 0.25rem;
            color: var(--text-dark);
        }

        .nav-title {
            padding: 1rem 1rem 0.5rem;
            font-size: 0.75rem;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: var(--text-light);
        }

        .nav {
            padding: 0.5rem 0;
        }

        .nav a {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            padding: 0.75rem 1rem;
            color: var(--sidebar-text);
            text-decoration: none;
            transition: all 0.2s ease;
            border-left: 3px solid transparent;
            margin: 0 0.5rem;
            border-radius: 6px;
        }

        .nav a:hover {
            background: var(--sidebar-hover);
            border-left-color: var(--primary-color);
            transform: translateX(2px);
        }

        .nav a.active {
            background: var(--primary-50);
            border-left-color: var(--primary-color);
            color: var(--primary-700);
            font-weight: 500;
        }

        .nav a.logout {
            margin: 1rem 0.5rem 0;
            border-top: 1px solid var(--border-color);
            color: #dc2626;
            background: transparent;
        }

        .nav a.logout:hover {
            background: #fef2f2;
            color: #dc2626;
            border-left-color: #dc2626;
        }

        .icon {
            width: 20px;
            height: 20px;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .icon svg {
            width: 18px;
            height: 18px;
            stroke: currentColor;
        }

    </style>
</head>
<body>
    <!-- Toggle untuk sidebar di mobile -->
    <input type="checkbox" id="nav-toggle" class="nav-toggle" />

    <div class="app">
        <?php
            // Sidebar konsisten via partial (seperti dashboard)
            $BASE_PATH   = '../';
            $ACTIVE_MENU = 'pelanggan';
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
                            <div class="page-title">Manajemen Pelanggan</div>
                            <div class="greet">Halo, <?= e($nama_user) ?></div>
                        </div>
                    </div>
                    <div>
                        <a class="btn btn-ghost" href="../dashboard.php">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                <path d="M15 18l-6-6 6-6"/>
                            </svg>
                            Kembali ke Dashboard
                        </a>
                    </div>
                </div>
            </header>

            <section class="content">
                <?php if (isset($_GET['success'])): ?>
                    <div class="alert alert-success">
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
                            <path d="M12 9v4"/><path d="M12 17h.01"/>
                        </svg>
                        Terjadi kesalahan.
                        <span class="close" onclick="this.closest('.alert').remove()">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                <path d="M18 6L6 18M6 6l12 12"/>
                            </svg>
                        </span>
                    </div>
                <?php endif; ?>

                <!-- Form Tambah Pelanggan -->
                <div class="card">
                    <h3 class="section-title">Tambah Pelanggan Baru</h3>
                    <form method="POST" autocomplete="off">
                        <div class="grid-2">
                            <div class="form-group">
                                <label for="kode_pelanggan">Kode Pelanggan</label>
                                <input type="text" id="kode_pelanggan" name="kode_pelanggan" placeholder="PLG-001 (opsional)">
                            </div>
                            <div class="form-group">
                                <label for="id_kel_pelanggan">Kelompok Pelanggan</label>
                                <select id="id_kel_pelanggan" name="id_kel_pelanggan">
                                    <option value="">- Umum -</option>
                                    <?php foreach ($kel_pelanggan as $kp): ?>
                                        <option value="<?= (int)$kp['id_kel_pelanggan'] ?>">
                                            <?= e($kp['nama_kelompok']) ?> (Diskon: <?= (float)$kp['diskon'] ?>%)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>

                        <div class="form-group">
                            <label for="nama_pelanggan">Nama Pelanggan</label>
                            <input type="text" id="nama_pelanggan" name="nama_pelanggan" required placeholder="Nama Lengkap">
                        </div>

                        <div class="form-group">
                            <label for="alamat">Alamat</label>
                            <textarea id="alamat" name="alamat" rows="3" placeholder="Opsional"></textarea>
                        </div>

                        <div class="grid-2">
                            <div class="form-group">
                                <label for="telepon">Telepon</label>
                                <input type="text" id="telepon" name="telepon" placeholder="08xxxxxxxxxx">
                            </div>
                            <div class="form-group">
                                <label for="email">Email</label>
                                <input type="email" id="email" name="email" placeholder="nama@domain.com">
                            </div>
                        </div>

                        <button type="submit" name="tambah" class="btn btn-success">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                <path d="M12 5v14M5 12h14"/>
                            </svg>
                            Tambah Pelanggan
                        </button>
                    </form>
                </div>

                <!-- Daftar Pelanggan -->
                <div class="card">
                    <div class="toolbar">
                        <h3 class="section-title" style="margin:0">Daftar Pelanggan</h3>
                        <div class="search">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                <circle cx="11" cy="11" r="8"/><path d="M21 21l-4.3-4.3"/>
                            </svg>
                            <input type="text" id="q" placeholder="Cari kode/nama/telepon/email...">
                        </div>
                    </div>

                    <div class="table-wrap">
                        <table id="tbl">
                            <thead>
                                <tr>
                                    <th style="min-width:120px">Kode</th>
                                    <th style="min-width:220px">Nama Pelanggan</th>
                                    <th>Kelompok</th>
                                    <th>Diskon</th>
                                    <th>Telepon</th>
                                    <th>Email</th>
                                    <th>Status</th>
                                    <th style="min-width:200px">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($pelanggan as $p): ?>
                                <tr>
                                    <td><?= e($p['kode_pelanggan'] ?: '-') ?></td>
                                    <td><?= e($p['nama_pelanggan']) ?></td>
                                    <td><?= e($p['nama_kelompok'] ?: 'Umum') ?></td>
                                    <td><?= isset($p['diskon_kelompok']) ? (float)$p['diskon_kelompok'].'%' : '0%' ?></td>
                                    <td>
                                        <?php if (!empty($p['telepon'])): ?>
                                            <a href="tel:<?= e($p['telepon']) ?>"><?= e($p['telepon']) ?></a>
                                        <?php else: ?>-<?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if (!empty($p['email'])): ?>
                                            <a href="mailto:<?= e($p['email']) ?>"><?= e($p['email']) ?></a>
                                        <?php else: ?>-<?php endif; ?>
                                    </td>
                                    <td>
                                        <?php $isActive = strtolower((string)$p['status']) === 'active'; ?>
                                        <span class="chip <?= $isActive ? 'chip-success' : 'chip-danger' ?>">
                                            <?= $isActive ? 'ACTIVE' : 'INACTIVE' ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div class="actions">
                                            <a href="edit.php?id=<?= (int)$p['id_pelanggan'] ?>" class="btn btn-primary">
                                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                                    <path d="M12 20h9"/>
                                                    <path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4 12.5-12.5z"/>
                                                </svg>
                                                Edit
                                            </a>
                                            <a href="index.php?toggle_status=<?= (int)$p['id_pelanggan'] ?>" class="btn btn-warning"
                                               onclick="return confirm('Ubah status pelanggan ini?')">
                                                <?= $isActive ? 'Nonaktifkan' : 'Aktifkan' ?>
                                            </a>
                                            <a href="index.php?delete=<?= (int)$p['id_pelanggan'] ?>" class="btn btn-danger"
                                               onclick="return confirm('Hapus pelanggan ini? Tindakan tidak bisa dibatalkan.')">
                                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                                    <polyline points="3 6 5 6 21 6"/>
                                                    <path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/>
                                                </svg>
                                                Hapus
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                                <?php if (empty($pelanggan)): ?>
                                <tr>
                                    <td colspan="8" style="text-align:center;color:var(--text-light);padding:2rem">
                                        Belum ada data pelanggan.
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
        // Pencarian baris tabel (client-side)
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
    </script>
</body>
</html>

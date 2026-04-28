<?php
require_once '../config/database.php';
checkLogin();
checkRole([2, 3]); // Admin perusahaan & admin cabang

$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// ===== Session
$perusahaan_id = $_SESSION['perusahaan_id'] ?? null;
$user_role     = (int)($_SESSION['role'] ?? 0);
$nama_user     = $_SESSION['nama_lengkap'] ?? 'User';

// Helper escape
if (!function_exists('e')) {
    function e($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
}

/* =======================
   Handle: CREATE (tambah)
   ======================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['tambah'])) {
    $nama_kategori = trim($_POST['nama_kategori'] ?? '');
    $deskripsi     = trim($_POST['deskripsi'] ?? '');

    if (!$perusahaan_id || $nama_kategori === '') {
        header('Location: index.php?error=' . urlencode('Input tidak valid'));
        exit();
    }

    $deskripsi = ($deskripsi === '') ? null : $deskripsi;

    try {
        $stmt = $pdo->prepare("
            INSERT INTO kategori (id_perusahaan, nama_kategori, deskripsi)
            VALUES (:pid, :nama, :desk)
        ");
        $stmt->execute([
            ':pid'  => $perusahaan_id,
            ':nama' => $nama_kategori,
            ':desk' => $deskripsi,
        ]);

        header('Location: index.php?success=1');
        exit();
    } catch (PDOException $e) {
        header('Location: index.php?error=' . urlencode('db_error'));
        exit();
    }
}

/* =============
   Handle: DELETE
   ============= */
$delete_id = filter_input(INPUT_GET, 'delete', FILTER_VALIDATE_INT);
if ($delete_id) {
    try {
        // Cek relasi di barang
        $check = $pdo->prepare("SELECT COUNT(*) FROM barang WHERE id_kategori = ?");
        $check->execute([$delete_id]);
        $usedCount = (int)$check->fetchColumn();

        if ($usedCount > 0) {
            header('Location: index.php?error=' . urlencode('Kategori tidak dapat dihapus karena masih digunakan oleh barang'));
            exit();
        }

        $stmt = $pdo->prepare("DELETE FROM kategori WHERE id_kategori = ? AND id_perusahaan = ?");
        $stmt->execute([$delete_id, $perusahaan_id]);

        header('Location: index.php?success=1');
        exit();
    } catch (PDOException $e) {
        header('Location: index.php?error=' . urlencode('cannot_delete'));
        exit();
    }
}

/* =======================
   Ambil daftar kategori
   ======================= */
$stmt = $pdo->prepare("
    SELECT k.*,
           (SELECT COUNT(*) FROM barang b WHERE b.id_kategori = k.id_kategori) AS total_barang
    FROM kategori k
    WHERE k.id_perusahaan = ?
    ORDER BY k.nama_kategori
");
$stmt->execute([$perusahaan_id]);
$kategori = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>Manajemen Kategori</title>
<style>
/* ====== THEME GLASS BLUE (selaras halaman lain) ====== */
:root{
  --primary-50:#f0f9ff; --primary-100:#e0f2fe; --primary-200:#bae6fd; --primary-300:#7dd3fc;
  --primary-400:#38bdf8; --primary-500:#0ea5e9; --primary-600:#0284c7; --primary-700:#0369a1;
  --primary-800:#075985; --primary-900:#0c4a6e;
  --gray-50:#f8fafc; --gray-100:#f1f5f9; --gray-200:#e2e8f0; --gray-300:#cbd5e1;
  --gray-400:#94a3b8; --gray-500:#64748b; --gray-600:#475569; --gray-700:#334155;
  --gray-800:#1e293b; --gray-900:#0f172a;
  --bg-page: linear-gradient(135deg, #f0f9ff 0%, #e0f2fe 50%, #f8fafc 100%);
  --sb-bg: rgba(255,255,255,0.85);
  --sb-border: rgba(255,255,255,0.3);
  --sb-shadow: 0 8px 32px rgba(2,132,199,0.1);
  --hd-bar: rgba(255,255,255,0.9);
  --hd-border: rgba(255,255,255,0.5);
  --hd-shadow: 0 4px 20px rgba(2,132,199,0.08);
  --card-bg: rgba(255,255,255,0.9);
  --card-border: rgba(255,255,255,0.6);
  --card-shadow: 0 8px 30px rgba(2,132,199,0.12);
  --danger:#ef4444; --warning:#f59e0b;
}

*{margin:0;padding:0;box-sizing:border-box}
body{font-family:'Inter', ui-sans-serif, system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif;background:var(--bg-page);color:var(--gray-800)}
.nav-toggle{display:none}
.app{display:flex;min-height:100vh;position:relative}
/* === Samakan warna scrollbar sidebar seperti users/index.php (biru) === */
.sidebar::-webkit-scrollbar {
  width: 6px;
}
.sidebar::-webkit-scrollbar-track {
  background: transparent;
}
.sidebar::-webkit-scrollbar-thumb {
  background: rgba(14,165,233,.3);   /* biru */
  border-radius: 6px;
}
.sidebar::-webkit-scrollbar-thumb:hover {
  background: rgba(14,165,233,.5);   /* biru saat hover */
}

/* Firefox */
.sidebar {
  scrollbar-width: thin;
  scrollbar-color: rgba(14,165,233,.5) transparent;
}

        /* Sidebar */
        .sidebar{width:280px; position:fixed; inset:0 auto 0 0; background:var(--sb-bg); backdrop-filter:blur(16px); -webkit-backdrop-filter:blur(16px); color:var(--gray-800); border-right:1px solid var(--sb-border); box-shadow:var(--sb-shadow); overflow-y:auto; z-index:60}
        .brand{padding:20px 16px; border-bottom:1px solid rgba(14,165,233,0.1); display:flex; align-items:center; gap:12px}
        .brand-logo{width:42px;height:42px;border-radius:12px;display:grid;place-items:center;background:linear-gradient(135deg,var(--primary-500),var(--primary-600));box-shadow:0 4px 12px rgba(14,165,233,0.3)}
        .brand-logo::before{content:"K";font-weight:800;color:#fff;font-size:20px}
        .brand h2{font-size:1.15rem;font-weight:800;background:linear-gradient(135deg,var(--primary-600),var(--primary-800));-webkit-background-clip:text;-webkit-text-fill-color:transparent}
        .userbox{padding:16px;border-bottom:1px dashed rgba(14,165,233,0.15);color:var(--gray-600);font-size:.92rem}
        .userbox .name{color:var(--primary-700);font-weight:700}
        .nav-title{padding:16px 16px 6px;color:var(--primary-600);text-transform:uppercase;font-size:.72rem;letter-spacing:.12em;font-weight:600}
        .nav{padding:6px 8px 16px}
        .nav a{display:flex;align-items:center;gap:12px;text-decoration:none;color:var(--gray-700);padding:12px 14px;margin:4px 6px;border-radius:12px;transition:.25s; font-weight:500}
        .nav a:hover{background:rgba(14,165,233,.08); transform:translateX(4px); color:var(--primary-700)}
        .nav a.active{background:rgba(14,165,233,.15); color:var(--primary-700); box-shadow:0 4px 12px rgba(14,165,233,.15)}
        .nav a.logout{color:var(--danger); border-top:1px dashed rgba(239,68,68,.2); margin-top:12px;}
        .nav a.logout:hover{background:rgba(239,68,68,.08); color:#dc2626;}
        .icon{width:20px;height:20px;display:grid;place-items:center}
        .icon svg{width:18px;height:18px;stroke:currentColor}

        /* Main & Topbar */
        .main{flex:1; min-height:100vh; margin-left:280px; display:flex; flex-direction:column}
        .topbar{position:sticky; top:0; z-index:50; background:transparent}
        .topbar-inner{background:var(--hd-bar); backdrop-filter:blur(12px); -webkit-backdrop-filter:blur(12px); border:1px solid var(--hd-border); box-shadow:var(--hd-shadow); margin:16px 20px; border-radius:16px; padding:16px 20px; display:flex; align-items:center; justify-content:space-between}
        .left{display:flex; align-items:center; gap:16px}
        .hamburger{display:none; cursor:pointer; padding:10px; border-radius:12px; border:1px solid var(--gray-200); color:var(--gray-700); background:rgba(255,255,255,.7)}
        .hamburger:hover{background:var(--primary-50); border-color:var(--primary-200); color:var(--primary-600)}
        .page-title{font-size:1.5rem;font-weight:800;color:var(--primary-800)}
        .greet{color:var(--gray-600);font-size:.9rem;font-weight:500}
        .content{flex:1; padding:20px 20px 32px}

        /* Card */
        .card{background:var(--card-bg); backdrop-filter:blur(10px); -webkit-backdrop-filter:blur(10px); border:1px solid var(--card-border); border-radius:20px; padding:24px; box-shadow:var(--card-shadow); position:relative; overflow:hidden; margin-bottom:20px}
        .card::before{content:""; position:absolute; inset:auto -20% -30% auto; width:180px; height:180px; border-radius:50%; background: radial-gradient(closest-side, rgba(14,165,233,0.1), transparent 70%); transform: rotate(15deg)}
        .section-title{font-weight:800; font-size:1.1rem; color:var(--primary-700); margin-bottom:14px}

                /* Form + grid */
        .grid-2{display:grid; grid-template-columns:1fr 1fr; gap:14px}
        .form-group{display:flex; flex-direction:column; gap:6px}
        label{font-size:.85rem; color:var(--gray-600); font-weight:600}
        input,textarea,select{width:100%; padding:.75rem 1rem; border:1px solid var(--gray-200); border-radius:12px; background:#fff; outline:none; transition:.2s; color:var(--gray-800)}
        input:focus,textarea:focus,select:focus{border-color:var(--primary-300); box-shadow:0 0 0 3px rgba(14,165,233,0.12); background:rgba(255,255,255,0.95)}
        textarea{resize:vertical; min-height:90px}

/* Toolbar dalam card */
.toolbar{display:flex;gap:10px;align-items:center;justify-content:space-between;margin-bottom:12px;flex-wrap:wrap}
.toolbar-right{display:flex;gap:10px;align-items:center;flex:1;justify-content:flex-end}
.search{display:flex;align-items:center;gap:.5rem;background:rgba(255,255,255,.75);border:1px solid var(--gray-200);border-radius:14px;padding:.55rem .8rem;min-width:260px;flex:1;max-width:400px}
.search input{border:none;outline:none;background:transparent;width:100%}

/* Table */
.table-wrap{border:1px solid var(--card-border);border-radius:16px;overflow:hidden;background:var(--card-bg)}
table{width:100%;border-collapse:collapse}
thead th{background:linear-gradient(135deg, rgba(14,165,233,.06), rgba(2,132,199,.08));text-align:left;font-size:.85rem;color:var(--gray-600);padding:.9rem;border-bottom:1px solid var(--gray-200);font-weight:800}
tbody td{padding:.9rem;border-bottom:1px solid var(--gray-200)}
tbody tr:last-child td{border-bottom:none}
.actions{display:flex;gap:.4rem;flex-wrap:wrap}


/* Buttons */
.btn{display:inline-flex;align-items:center;gap:.45rem;padding:.6rem .9rem;border-radius:12px;border:1px solid transparent;cursor:pointer;font-weight:700;font-size:.9rem}
.btn-success{background:var(--primary-500);color:#fff}
.btn-success:hover{background:var(--primary-600)}
.btn-primary{background:var(--primary-600);color:#fff}
.btn-primary:hover{background:var(--primary-700)}
.btn-danger{background:var(--danger);color:#fff}
.btn-ghost{background:rgba(255,255,255,.8);border:1px solid var(--gray-200);color:var(--gray-800)}
.btn-ghost:hover{border-color:var(--primary-300)}

/* Alerts */
.alert{border:1px solid;padding:.8rem;border-radius:12px;margin:16px 20px 0;display:flex;gap:.7rem;align-items:center}
.alert-success{background:#ecfeff;border-color:#bae6fd;color:#075985}
.alert-error{background:#fef2f2;border-color:#fecaca;color:#dc2626}
.close{margin-left:auto;opacity:.6;cursor:pointer}

/* ===== Modal Tambah (compact) ===== */
.modal{position:fixed;inset:0;display:none;z-index:80;align-items:center;justify-content:center;padding:14px}
.modal.show{display:flex}
.modal .backdrop{position:absolute;inset:0;background:rgba(2,6,23,.55);backdrop-filter:blur(3px)}
.modal-dialog{position:relative;width:100%;max-width:560px;background:var(--card-bg);border:1px solid var(--card-border);border-radius:14px;box-shadow:var(--card-shadow);overflow:hidden;z-index:1;animation:fadeIn .18s ease-out}
.modal-header,.modal-footer{padding:10px 14px;background:rgba(255,255,255,.75);display:flex;align-items:center}
.modal-header{border-bottom:1px solid var(--gray-200);justify-content:space-between}
.modal-title{font-weight:800;color:var(--primary-800)}
.modal-body{padding:12px;max-height:calc(82vh - 84px);overflow:auto}
.modal-footer{border-top:1px solid var(--gray-200);justify-content:flex-end;gap:8px}
.modal-close{border:1px solid var(--gray-200);background:#fff;border-radius:10px;padding:5px;cursor:pointer}
.form-group{display:flex;flex-direction:column;gap:6px}
label{font-size:.85rem;color:var(--gray-600);font-weight:600}
input,textarea{width:100%;padding:.65rem .9rem;border:1px solid var(--gray-200);border-radius:10px;background:#fff}
input:focus,textarea:focus{border-color:var(--primary-300);box-shadow:0 0 0 3px rgba(14,165,233,.1)}
textarea{min-height:80px;resize:vertical}

@keyframes fadeIn{from{opacity:0;transform:translateY(6px)}to{opacity:1;transform:translateY(0)}}

/* Responsive */
@media (max-width:768px){
  .main{margin-left:0}
  .toolbar{flex-direction:column;align-items:stretch}
  .search{min-width:auto;max-width:none}
  .modal-dialog{max-width:92vw}
}
</style>
</head>
<body>
<input type="checkbox" id="nav-toggle" class="nav-toggle" />

<div class="app">
  <?php
    $BASE_PATH   = '../';
    $ACTIVE_MENU = 'kategori';
    include dirname(__DIR__) . '/partials/sidebar.php';
  ?>

  <main class="main">
    <div class="topbar">
      <div class="topbar-inner">
        <div>
          <div class="page-title">Manajemen Kategori</div>
          <div class="greet">Halo, <?= e($nama_user) ?></div>
        </div>
      </div>
    </div>

    <?php if (isset($_GET['success'])): ?>
      <div class="alert alert-success">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><path d="M22 4L12 14.01l-3-3"/></svg>
        Aksi berhasil dilakukan.
        <span class="close" onclick="this.closest('.alert').remove()">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M18 6L6 18M6 6l12 12"/></svg>
        </span>
      </div>
    <?php elseif (isset($_GET['error'])): ?>
      <div class="alert alert-error">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><path d="M12 9v4"/><path d="M12 17h.01"/></svg>
        Terjadi kesalahan: <?= e($_GET['error']) ?>
        <span class="close" onclick="this.closest('.alert').remove()">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M18 6L6 18M6 6l12 12"/></svg>
        </span>
      </div>
    <?php endif; ?>

    <!-- ===== Card: Daftar Kategori + Toolbar (search kiri, tombol kanan) ===== -->
    <div class="card">
      <div class="toolbar">
        <h3 class="section-title" style="margin:0">Daftar Kategori</h3>
        <div class="toolbar-right">
          <div class="search">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"><circle cx="11" cy="11" r="8"/><path d="M21 21l-4.3-4.3"/></svg>
            <input type="text" id="q" placeholder="Cari nama/desk...">
          </div>
          <button class="btn btn-success" id="btnOpenModal">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M12 5v14M5 12h14"/></svg>
            Tambah Kategori
          </button>
        </div>
      </div>

      <div class="table-wrap">
        <table id="tbl">
          <thead>
          <tr>
            <th>Nama Kategori</th>
            <th>Deskripsi</th>
            <th>Jumlah Barang</th>
            <th style="min-width:200px">Aksi</th>
          </tr>
          </thead>
          <tbody>
          <?php foreach ($kategori as $k): ?>
            <tr>
              <td><?= e($k['nama_kategori']) ?></td>
              <td><?= e($k['deskripsi'] ?? '-') ?></td>
              <td>
                <span class="btn-ghost" style="padding:.35rem .6rem;border-radius:999px;border:1px solid var(--gray-200);display:inline-block">
                  <?= (int)$k['total_barang'] ?> barang
                </span>
              </td>
              <td>
                <div class="actions">
                  <a href="edit.php?id=<?= (int)$k['id_kategori'] ?>" class="btn btn-primary">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M12 20h9"/><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4 12.5-12.5z"/></svg>
                    Edit
                  </a>
                  <a href="index.php?delete=<?= (int)$k['id_kategori'] ?>" class="btn btn-danger"
                     onclick="return confirm('Hapus kategori ini? Tindakan tidak bisa dibatalkan.')">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>
                    Hapus
                  </a>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
          <?php if (empty($kategori)): ?>
            <tr>
              <td colspan="4" style="color:var(--gray-500);text-align:center;padding:14px">Belum ada data kategori.</td>
            </tr>
          <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </main>
</div>

<!-- ===== Modal Tambah Kategori ===== -->
<div class="modal" id="modalTambah" aria-hidden="true">
  <div class="backdrop" data-close></div>
  <div class="modal-dialog" role="document" aria-modal="true">
    <div class="modal-header">
      <div class="modal-title">Tambah Kategori Baru</div>
      <button class="modal-close" type="button" data-close aria-label="Tutup">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M18 6L6 18M6 6l12 12"/></svg>
      </button>
    </div>
    <form method="POST" autocomplete="off">
      <input type="hidden" name="tambah" value="1">
      <div class="modal-body">
        <div class="form-group">
          <label for="nama_kategori">Nama Kategori</label>
          <input type="text" id="nama_kategori" name="nama_kategori" required placeholder="Contoh: Minuman">
        </div>
        <div class="form-group">
          <label for="deskripsi">Deskripsi</label>
          <textarea id="deskripsi" name="deskripsi" rows="3" placeholder="Opsional"></textarea>
        </div>
      </div>
      <div class="modal-footer">
        <button class="btn btn-ghost" type="button" data-close>Batal</button>
        <button class="btn btn-success" type="submit">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M12 5v14M5 12h14"/></svg>
          Simpan
        </button>
      </div>
    </form>
  </div>
</div>

<script>
// Pencarian client-side
(function(){
  const input = document.getElementById('q');
  if (!input) return;
  const rows = Array.from(document.querySelectorAll('#tbl tbody tr'));
  input.addEventListener('input', function(){
    const q = this.value.trim().toLowerCase();
    rows.forEach(tr => tr.style.display = tr.innerText.toLowerCase().includes(q) ? '' : 'none');
  });
})();

// Modal open/close
(function(){
  const modal = document.getElementById('modalTambah');
  const openBtn = document.getElementById('btnOpenModal');
  const closes = modal.querySelectorAll('[data-close]');
  function open(){ modal.classList.add('show'); document.body.style.overflow='hidden'; }
  function close(){ modal.classList.remove('show'); document.body.style.overflow=''; }
  openBtn.addEventListener('click', open);
  closes.forEach(el=>el.addEventListener('click', close));
  window.addEventListener('keydown', e=>{ if(e.key==='Escape') close(); });
})();
</script>
</body>
</html>

<?php
require_once '../config/database.php';
checkLogin();
checkRole([2, 3]); // Admin Perusahaan (2) & Admin Cabang (3)

$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// ===== Session
$perusahaan_id = $_SESSION['perusahaan_id'] ?? null;
$toko_id       = $_SESSION['toko_id'] ?? null;
$user_role     = (int)($_SESSION['role'] ?? 0);
$nama_user     = $_SESSION['nama_lengkap'] ?? 'User';

// ===== Helper esc - FIXED: Replaced arrow function with regular function
function esc($s) {
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

// =======================
// Generate kode supplier otomatis
// =======================
function generateKodeSupplier($pdo, $perusahaan_id) {
    $stmt = $pdo->prepare("
        SELECT kode_supplier FROM supplier 
        WHERE id_perusahaan = ? 
        ORDER BY id_supplier DESC 
        LIMIT 1
    ");
    $stmt->execute([$perusahaan_id]);
    $lastSupplier = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($lastSupplier && preg_match('/SPL-(\d+)/', $lastSupplier['kode_supplier'], $matches)) {
        $nextNumber = (int)$matches[1] + 1;
        return 'SPL-' . str_pad($nextNumber, 3, '0', STR_PAD_LEFT);
    }
    
    return 'SPL-001';
}

// Generate kode supplier untuk form
$kode_supplier_otomatis = generateKodeSupplier($pdo, $perusahaan_id);

// =======================
// Handle: CREATE (tambah)
// =======================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['tambah'])) {
    $kode_supplier = trim($_POST['kode_supplier'] ?? '');
    $nama_supplier = trim($_POST['nama_supplier'] ?? '');
    $alamat        = trim($_POST['alamat'] ?? '');
    $telepon       = trim($_POST['telepon'] ?? '');
    $email         = trim($_POST['email'] ?? '');
    $kontak        = trim($_POST['kontak_person'] ?? '');

    if (!$perusahaan_id || $kode_supplier === '' || $nama_supplier === '') {
        header('Location: index.php?error=invalid_input');
        exit();
    }

    $alamat  = ($alamat  === '') ? null : $alamat;
    $telepon = ($telepon === '') ? null : $telepon;
    $email   = ($email   === '') ? null : $email;
    $kontak  = ($kontak  === '') ? null : $kontak;

    try {
        $stmt = $pdo->prepare("
            INSERT INTO supplier 
                (id_perusahaan, kode_supplier, nama_supplier, alamat, telepon, email, kontak_person, status)
            VALUES
                (:pid, :kode, :nama, :alamat, :telp, :email, :kontak, 'active')
        ");
        $stmt->execute([
            ':pid'   => $perusahaan_id,
            ':kode'  => $kode_supplier,
            ':nama'  => $nama_supplier,
            ':alamat'=> $alamat,
            ':telp'  => $telepon,
            ':email' => $email,
            ':kontak'=> $kontak,
        ]);

        header('Location: index.php?success=1');
        exit();
    } catch (PDOException $e) {
        header('Location: index.php?error=duplicate_or_db_error');
        exit();
    }
}

// ============= DELETE =============
$delete_id = filter_input(INPUT_GET, 'delete', FILTER_VALIDATE_INT);
if ($delete_id) {
    try {
        $stmt = $pdo->prepare("DELETE FROM supplier WHERE id_supplier = :id AND id_perusahaan = :pid");
        $stmt->execute([':id' => $delete_id, ':pid' => $perusahaan_id]);
        header('Location: index.php?success=1');
        exit();
    } catch (PDOException $e) {
        header('Location: index.php?error=cannot_delete');
        exit();
    }
}

// ============= TOGGLE STATUS =============
$toggle_id = filter_input(INPUT_GET, 'toggle_status', FILTER_VALIDATE_INT);
if ($toggle_id) {
    $stmt = $pdo->prepare("
        UPDATE supplier SET status = IF(status='active','inactive','active')
        WHERE id_supplier = :id AND id_perusahaan = :pid
    ");
    $stmt->execute([':id' => $toggle_id, ':pid' => $perusahaan_id]);
    header('Location: index.php?success=1');
    exit();
}

// ============= DATA =============
$stmt = $pdo->prepare("SELECT * FROM supplier WHERE id_perusahaan=? ORDER BY nama_supplier");
$stmt->execute([$perusahaan_id]);
$supplier = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>Manajemen Supplier</title>
<style>
/* ====== TEMA EMERALD GREEN YANG SOFT ====== */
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
  --warning: #f59e0b;
  --success: #16a34a;
}

*{margin:0;padding:0;box-sizing:border-box}
body{
  font-family:'Inter', ui-sans-serif, system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif;
  background:var(--bg-page);
  color:var(--gray-800);
  line-height: 1.6;
  -webkit-font-smoothing: antialiased;
  -moz-osx-font-smoothing: grayscale;
}
.nav-toggle{display:none}
.app{display:flex;min-height:100vh;position:relative}

/* ===== Sidebar (dengan scrollbar emerald green) ===== */
.sidebar{
  width:280px; position:fixed; inset:0 auto 0 0;
  background:var(--sb-bg); backdrop-filter:blur(20px); -webkit-backdrop-filter:blur(20px);
  color:var(--gray-800); border-right:1px solid var(--sb-border); box-shadow:var(--sb-shadow);
  overflow-y:auto; z-index:60;
  scrollbar-width: thin; scrollbar-color: rgba(16, 185, 129, .5) transparent; /* Firefox */
}
.sidebar::-webkit-scrollbar{width:6px}
.sidebar::-webkit-scrollbar-track{background:transparent}
.sidebar::-webkit-scrollbar-thumb{background:rgba(16, 185, 129, .3); border-radius:6px}
.sidebar::-webkit-scrollbar-thumb:hover{background:rgba(16, 185, 129, .5)}

.brand{
  padding:20px 16px; 
  border-bottom:1px solid rgba(16, 185, 129, 0.1); 
  display:flex; align-items:center; gap:12px
}
.brand-logo{
  width:42px;height:42px;border-radius:12px;
  display:grid;place-items:center;
  background: linear-gradient(135deg, var(--primary-500), var(--primary-600));
  box-shadow: 0 4px 12px rgba(16, 185, 129, 0.25);
}
.brand-logo::before{content:"K";font-weight:800;color:#fff;font-size:20px}
.brand h2{
  font-size:1.15rem;font-weight:800;
  background:linear-gradient(135deg, var(--primary-600), var(--primary-800));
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
  display:flex; align-items:center; gap:12px; text-decoration:none; color:var(--gray-700);
  padding:12px 14px; margin:4px 6px; border-radius:12px; 
  transition: all 0.25s cubic-bezier(0.4, 0, 0.2, 1); font-weight:500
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
  margin-top:12px
}
.nav a.logout:hover{
  background:rgba(239,68,68,.08); 
  color:#dc2626
}
.icon{width:20px;height:20px;display:grid;place-items:center}
.icon svg{width:18px;height:18px;stroke:currentColor}

/* ===== Main & Topbar ===== */
.main{flex:1; min-height:100vh; margin-left:280px; display:flex; flex-direction:column}
.topbar{position:sticky; top:0; z-index:50; background:transparent}
.topbar-inner{
  background:var(--hd-bar); 
  backdrop-filter:blur(16px); -webkit-backdrop-filter:blur(16px);
  border:1px solid var(--hd-border); 
  box-shadow:var(--hd-shadow);
  margin:16px 20px; border-radius:16px; padding:16px 20px;
  display:flex; align-items:center; justify-content:space-between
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
  color:var(--primary-800)
}
.greet{
  color:var(--gray-600);
  font-size:.9rem;
  font-weight:500
}
.content{flex:1; padding:20px 20px 32px}

/* ===== Card ===== */
.card{
  background:var(--card-bg); 
  backdrop-filter:blur(12px); -webkit-backdrop-filter:blur(12px);
  border:1px solid var(--card-border); 
  box-shadow:var(--card-shadow);
  border-radius:18px; padding:18px; margin:16px 20px; position:relative; overflow:hidden;
  transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
}
.card:hover{
  box-shadow: var(--card-shadow-hover);
}
.card::before{
  content:""; position:absolute; inset:auto -20% -30% auto; width:180px; height:180px; border-radius:50%;
  background: radial-gradient(closest-side, rgba(16, 185, 129, 0.08), transparent 70%); transform: rotate(15deg)
}
.section-title{font-weight:800;color:var(--primary-700);margin-bottom:12px}

/* ===== Toolbar ===== */
.toolbar{display:flex;gap:10px;align-items:center;justify-content:space-between;margin-bottom:12px;flex-wrap:wrap}
.toolbar-left{display:flex;gap:10px;align-items:center;flex:1}
.toolbar-right{display:flex;gap:10px;align-items:center}

/* ===== Search ===== */
.search{
  display:flex;align-items:center;gap:.5rem;background:rgba(255,255,255,.75);
  border:1px solid var(--gray-200);border-radius:14px;padding:.55rem .8rem;min-width:260px;flex:1;
  transition: all 0.2s ease;
}
.search input{border:none;outline:none;background:transparent;width:100%}
.search:focus-within{
  background:rgba(255,255,255,.9); 
  border-color:var(--primary-300); 
  box-shadow:0 0 0 3px rgba(16, 185, 129, .1)
}

/* ===== Table ===== */
.table-wrap{
  border:1px solid var(--card-border); border-radius:16px; overflow:hidden; background:var(--card-bg);
  box-shadow:var(--card-shadow); backdrop-filter:blur(12px); -webkit-backdrop-filter:blur(12px)
}
table{width:100%;border-collapse:collapse}
thead th{
  background:linear-gradient(135deg, rgba(16, 185, 129, .06), rgba(5, 150, 105, .08));
  text-align:left; font-size:.85rem; color:var(--gray-600); padding:.9rem; border-bottom:1px solid var(--gray-200); font-weight:800
}
tbody td{padding:.9rem;border-bottom:1px solid var(--gray-200)}
tbody tr:last-child td{border-bottom:none}
tbody tr:hover{background:rgba(16, 185, 129, .06)}
.actions{display:flex;gap:.4rem;flex-wrap:wrap}

/* ===== Buttons ===== */
.btn{
  display:inline-flex;align-items:center;gap:.45rem;padding:.6rem .9rem;border-radius:12px;border:1px solid transparent;cursor:pointer;font-weight:700;font-size:.9rem;
  transition: all 0.2s ease;
}
.btn-success{background:var(--primary-500);color:#fff}
.btn-success:hover{background:var(--primary-600); transform:translateY(-1px)}
.btn-primary{background:var(--primary-600);color:#fff}
.btn-primary:hover{background:var(--primary-700); transform:translateY(-1px)}
.btn-warning{background:var(--warning);color:#1e293b}
.btn-warning:hover{background:#eab308; transform:translateY(-1px)}
.btn-danger{background:var(--danger);color:#fff}
.btn-danger:hover{background:#dc2626; transform:translateY(-1px)}
.btn-ghost{
  background:rgba(255,255,255,.8);border:1px solid var(--gray-200);color:var(--gray-800)
}
.btn-ghost:hover{
  border-color:var(--primary-300);
  box-shadow:0 2px 8px rgba(5, 150, 105, .12);
  transform:translateY(-1px)
}

/* ===== Chips & Alerts ===== */
.chip{
  display:inline-flex;align-items:center;gap:.4rem;font-size:.75rem;padding:.45rem .7rem;border-radius:999px;border:1px solid
}
.chip-success{color:var(--primary-700);background:var(--primary-50);border-color:var(--primary-200)}
.chip-danger{color:#dc2626;background:#fef2f2;border-color:#fecaca}
.alert{
  border:1px solid;padding:.8rem;border-radius:12px;margin:16px 20px 0;display:flex;gap:.7rem;align-items:center
}
.alert-success{background:#ecfeff;border-color:#bae6fd;color:#075985}
.alert-error{background:#fef2f2;border-color:#fecaca;color:#dc2626}
.close{margin-left:auto;opacity:.6;cursor:pointer}

/* ===== Modal (compact) ===== */
.modal{
  position:fixed;inset:0;display:none;z-index:80;align-items:center;justify-content:center;padding:14px
}
.modal.show{display:flex}
.modal .backdrop{
  position:absolute;inset:0;
  background:rgba(6, 31, 23, .55);
  backdrop-filter:blur(3px)
}
.modal-dialog{
  position:relative;width:100%;max-width:560px;background:var(--card-bg);border:1px solid var(--card-border);border-radius:14px;box-shadow:var(--card-shadow);overflow:hidden;z-index:1;animation:fadeIn .18s ease-out
}
.modal-header,.modal-footer{padding:10px 14px;background:rgba(255,255,255,.75);display:flex;align-items:center}
.modal-header{border-bottom:1px solid var(--gray-200);justify-content:space-between}
.modal-title{font-weight:800;color:var(--primary-800)}
.modal-body{padding:12px;max-height:calc(82vh - 84px);overflow:auto}
.modal-footer{border-top:1px solid var(--gray-200);justify-content:flex-end;gap:8px}
.modal-close{
  border:1px solid var(--gray-200);background:#fff;border-radius:10px;padding:5px;cursor:pointer;
  transition: all 0.2s ease;
}
.modal-close:hover{
  background:var(--primary-50);
  border-color:var(--primary-300)
}

/* ===== Form bits ===== */
.grid-2{display:grid;grid-template-columns:1fr 1fr;gap:12px}
.form-group{display:flex;flex-direction:column;gap:6px}
label{font-size:.85rem;color:var(--gray-600);font-weight:600}
input,textarea,select{
  width:100%;padding:.65rem .9rem;border:1px solid var(--gray-200);border-radius:10px;background:#fff;
  transition: all 0.2s ease;
}
input:focus,textarea:focus,select:focus{
  border-color:var(--primary-300);
  box-shadow:0 0 0 3px rgba(16, 185, 129, .1)
}
textarea{min-height:80px;resize:vertical}

/* Email input khusus */
.email-input-group {
  display: flex;
  align-items: center;
}
.email-input-group input:first-child {
  border-radius: 10px 0 0 10px;
  border-right: none;
}
.email-suffix {
  background: var(--gray-100);
  padding: 0 12px;
  border: 1px solid var(--gray-200);
  border-left: none;
  border-radius: 0 10px 10px 0;
  color: var(--gray-600);
  font-size: 14px;
  height: 42px;
  display: flex;
  align-items: center;
  white-space: nowrap;
}

/* ===== Responsive ===== */
@keyframes fadeIn{from{opacity:0;transform:translateY(6px)}to{opacity:1;transform:translateY(0)}}
@media (max-width:768px){
  .main{margin-left:0}
  .hamburger{display:block}
  .topbar-inner{margin:12px 12px}
  .toolbar{flex-direction:column;align-items:stretch}
  .toolbar-left{width:100%}
  .search{min-width:auto}
  .modal-dialog{max-width:92vw}
  table{display:block;overflow-x:auto}
  .email-input-group{flex-direction:column}
  .email-input-group input:first-child{border-radius:10px;border-right:1px solid var(--gray-200)}
  .email-suffix{border-radius:10px;border:1px solid var(--gray-200);margin-top:4px;justify-content:center}
}
@media (min-width:769px) and (max-width:1024px){
  .sidebar{width:240px}
  .main{margin-left:240px}
}

</style>
</head>
<body>
<input type="checkbox" id="nav-toggle" class="nav-toggle" />

<div class="app">
  <?php
    $BASE_PATH    = '../';
    $ACTIVE_MENU  = 'supplier';
    $role         = $user_role;
    $nama_lengkap = $nama_user;
    include dirname(__DIR__) . '/partials/sidebar.php';
  ?>

  <main class="main">
    <div class="topbar">
      <div class="topbar-inner">
        <div>
          <div class="page-title">Manajemen Supplier</div>
          <div class="greet">Halo, <?= esc($nama_user) ?></div>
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
        Terjadi kesalahan: <?= esc($_GET['error']) ?>
        <span class="close" onclick="this.closest('.alert').remove()">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M18 6L6 18M6 6l12 12"/></svg>
        </span>
      </div>
    <?php endif; ?>

    <!-- ===== Card: Daftar Supplier + Toolbar (search kiri, tombol kanan) ===== -->
    <div class="card">
      <div class="toolbar">
        <div class="toolbar-left">
          <h3 class="section-title" style="margin:0">Daftar Supplier</h3>
        </div>
        <div class="toolbar-right" style="flex:1">
          <div class="search">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"><circle cx="11" cy="11" r="8"/><path d="M21 21l-4.3-4.3"/></svg>
            <input type="text" id="q" placeholder="Cari kode/nama/telepon/email...">
          </div>
          <button class="btn btn-success" id="btnOpenModal">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M12 5v14M5 12h14"/></svg>
            Tambah Supplier
          </button>
        </div>
      </div>

      <div class="table-wrap">
        <table id="tbl">
          <thead>
            <tr>
              <th style="min-width:120px">Kode</th>
              <th style="min-width:220px">Nama Supplier</th>
              <th>Kontak</th>
              <th>Telepon</th>
              <th>Email</th>
              <th>Status</th>
              <th style="min-width:220px">Aksi</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($supplier as $s): ?>
            <tr>
              <td><strong><?= esc($s['kode_supplier']) ?></strong></td>
              <td><?= esc($s['nama_supplier']) ?></td>
              <td><?= esc($s['kontak_person'] ?? '-') ?></td>
              <td><?= $s['telepon'] ? '<a href="tel:'.esc($s['telepon']).'">'.esc($s['telepon']).'</a>' : '-' ?></td>
              <td><?= $s['email'] ? '<a href="mailto:'.esc($s['email']).'">'.esc($s['email']).'</a>' : '-' ?></td>
              <td>
                <?php $isActive = strtolower((string)$s['status']) === 'active'; ?>
                <span class="chip <?= $isActive ? 'chip-success':'chip-danger' ?>"><?= $isActive ? 'ACTIVE' : 'INACTIVE' ?></span>
              </td>
              <td>
                <div class="actions">
                  <a class="btn btn-primary" href="edit.php?id=<?= (int)$s['id_supplier'] ?>">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M12 20h9"/><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4 12.5-12.5z"/></svg>
                    Edit
                  </a>
                  <a class="btn btn-warning" href="index.php?toggle_status=<?= (int)$s['id_supplier'] ?>" onclick="return confirm('Ubah status supplier ini?')">
                    <?= $isActive ? 'Nonaktifkan' : 'Aktifkan' ?>
                  </a>
                  <a class="btn btn-danger" href="index.php?delete=<?= (int)$s['id_supplier'] ?>" onclick="return confirm('Hapus supplier ini?')">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>
                    Hapus
                  </a>
                </div>
              </td>
            </tr>
            <?php endforeach; ?>
            <?php if (empty($supplier)): ?>
            <tr><td colspan="7" style="color:var(--gray-500);text-align:center;padding:14px">Belum ada data supplier.</td></tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </main>
</div>

<!-- ===== Modal Tambah Supplier (lebih kecil) ===== -->
<div class="modal" id="modalTambah" aria-hidden="true">
  <div class="backdrop" data-close></div>
  <div class="modal-dialog" role="document" aria-modal="true">
    <div class="modal-header">
      <div class="modal-title">Tambah Supplier Baru</div>
      <button class="modal-close" type="button" data-close aria-label="Tutup">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M18 6L6 18M6 6l12 12"/></svg>
      </button>
    </div>
    <form method="POST" autocomplete="off" id="formTambahSupplier">
      <input type="hidden" name="tambah" value="1">
      <div class="modal-body">
        <div class="grid-2">
          <div class="form-group">
            <label for="kode_supplier">Kode Supplier</label>
            <div style="display: flex; gap: 8px; align-items: center;">
              <input type="text" id="kode_supplier" name="kode_supplier" required 
                     value="<?= esc($kode_supplier_otomatis) ?>" 
                     style="flex: 1;" readonly>
              <button type="button" class="btn btn-ghost" id="btnGenerateKode" 
                      style="padding: 8px 12px; font-size: 12px; white-space: nowrap;">
                Generate
              </button>
            </div>
          </div>
          <div class="form-group">
            <label for="nama_supplier">Nama Supplier</label>
            <input type="text" id="nama_supplier" name="nama_supplier" required 
                   placeholder="Nama Supplier" oninput="generateEmailOtomatis()">
          </div>
        </div>

        <div class="form-group">
          <label for="alamat">Alamat</label>
          <textarea id="alamat" name="alamat" rows="3" placeholder="Jl. Contoh No. 123, Kota"></textarea>
        </div>

        <div class="grid-2">
          <div class="form-group">
            <label for="telepon">Telepon</label>
            <input type="text" id="telepon" name="telepon" placeholder="08xxxxxxxxxx">
          </div>
          <div class="form-group">
            <label for="email">Email</label>
            <div class="email-input-group">
              <input type="text" id="email_prefix" name="email_prefix" 
                     placeholder="namasupplier" 
                     oninput="updateEmailFull()">
              <span class="email-suffix">@gmail.com</span>
            </div>
            <input type="hidden" id="email" name="email">
            <small style="color: var(--gray-500); font-size: 12px; margin-top: 4px;">
              Email otomatis: <span id="email_preview"><?= esc($kode_supplier_otomatis) ?>@gmail.com</span>
            </small>
          </div>
        </div>

        <div class="form-group">
          <label for="kontak_person">Kontak Person</label>
          <input type="text" id="kontak_person" name="kontak_person" placeholder="Nama Kontak Person">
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
// Search client-side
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
  
  function open(){ 
    modal.classList.add('show'); 
    document.body.style.overflow='hidden'; 
    // Reset form ketika modal dibuka
    document.getElementById('formTambahSupplier').reset();
    document.getElementById('kode_supplier').value = '<?= esc($kode_supplier_otomatis) ?>';
    generateEmailOtomatis();
  }
  
  function close(){ 
    modal.classList.remove('show'); 
    document.body.style.overflow=''; 
  }
  
  openBtn.addEventListener('click', open);
  closes.forEach(el=>el.addEventListener('click', close));
  window.addEventListener('keydown', e=>{ if(e.key==='Escape') close(); });
})();

// Generate kode supplier otomatis
document.getElementById('btnGenerateKode').addEventListener('click', function() {
  const currentKode = document.getElementById('kode_supplier').value;
  if (currentKode && currentKode.startsWith('SPL-')) {
    const currentNum = parseInt(currentKode.split('-')[1]);
    const nextNum = currentNum + 1;
    const newKode = 'SPL-' + nextNum.toString().padStart(3, '0');
    document.getElementById('kode_supplier').value = newKode;
    generateEmailOtomatis();
  }
});

// Generate email otomatis dari nama supplier
function generateEmailOtomatis() {
  const namaSupplier = document.getElementById('nama_supplier').value.trim();
  const kodeSupplier = document.getElementById('kode_supplier').value.trim();
  
  let emailPrefix = '';
  
  if (namaSupplier) {
    // Buat email dari nama supplier: lowercase, hapus spasi, karakter khusus
    emailPrefix = namaSupplier
      .toLowerCase()
      .replace(/\s+/g, '') // Hapus spasi
      .replace(/[^a-z0-9]/g, '') // Hanya huruf dan angka
      .substring(0, 20); // Maksimal 20 karakter
  } else if (kodeSupplier) {
    // Jika nama supplier kosong, gunakan kode supplier
    emailPrefix = kodeSupplier.toLowerCase();
  }
  
  if (emailPrefix) {
    document.getElementById('email_prefix').value = emailPrefix;
    updateEmailFull();
  }
}

// Update email full ketika prefix berubah
function updateEmailFull() {
  const emailPrefix = document.getElementById('email_prefix').value.trim();
  if (emailPrefix) {
    const fullEmail = emailPrefix + '@gmail.com';
    document.getElementById('email').value = fullEmail;
    document.getElementById('email_preview').textContent = fullEmail;
  } else {
    document.getElementById('email').value = '';
    document.getElementById('email_preview').textContent = '-';
  }
}

// Validasi form sebelum submit
document.getElementById('formTambahSupplier').addEventListener('submit', function(e) {
  // Pastikan email terisi jika ada prefix
  const emailPrefix = document.getElementById('email_prefix').value.trim();
  if (emailPrefix) {
    document.getElementById('email').value = emailPrefix + '@gmail.com';
  }
  
  // Validasi required fields
  const kodeSupplier = document.getElementById('kode_supplier').value.trim();
  const namaSupplier = document.getElementById('nama_supplier').value.trim();
  
  if (!kodeSupplier || !namaSupplier) {
    e.preventDefault();
    alert('Kode Supplier dan Nama Supplier harus diisi!');
    return false;
  }
});

// Inisialisasi email saat pertama kali load
document.addEventListener('DOMContentLoaded', function() {
  generateEmailOtomatis();
});
</script>
</body>
</html>
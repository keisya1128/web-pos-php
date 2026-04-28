<?php
require_once '../config/database.php';
checkLogin();
checkRole([2,3]); // Admin perusahaan & admin cabang

$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// ===== Session
$perusahaan_id = (int)($_SESSION['perusahaan_id'] ?? 0);
$user_role     = (int)($_SESSION['role'] ?? 0);
$nama_user     = $_SESSION['nama_lengkap'] ?? 'User';
$toko_id_sess  = (int)($_SESSION['toko_id'] ?? 0); // Tambahkan ini

// Helper
if (!function_exists('e')) {
  function e($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
}

// --- Tab aktif: kel=Kelompok, kat=Kategori, sat=Satuan
$tab = $_GET['tab'] ?? 'kel';
if (!in_array($tab, ['kel','kat','sat'], true)) $tab = 'kel';

// ===================== HANDLERS (CREATE) =====================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['tambah'])) {
  try {
    if (!$perusahaan_id) throw new Exception('Sesi tidak valid.');

    if ($tab === 'kel') {
      $nama = trim($_POST['nama_kelompok'] ?? '');
      $desk = trim($_POST['deskripsi'] ?? '');
      if ($nama === '') throw new Exception('Nama kelompok wajib diisi.');

      $stmt = $pdo->prepare("INSERT INTO kelompok (id_perusahaan, id_toko, nama_kelompok, deskripsi) VALUES (?, ?, ?, ?)");
      $stmt->execute([$perusahaan_id, $toko_id_sess, $nama, $desk !== '' ? $desk : null]);
      header('Location: index.php?success=1&tab=kel'); exit;

    } elseif ($tab === 'kat') {
      $nama = trim($_POST['nama_kategori'] ?? '');
      $desk = trim($_POST['deskripsi'] ?? '');
      if ($nama === '') throw new Exception('Nama kategori wajib diisi.');

      $stmt = $pdo->prepare("INSERT INTO kategori (id_perusahaan, id_toko, nama_kategori, deskripsi) VALUES (?, ?, ?, ?)");
      $stmt->execute([$perusahaan_id, $toko_id_sess, $nama, $desk !== '' ? $desk : null]);
      header('Location: index.php?success=1&tab=kat'); exit;

    } else { // sat
      $nama = trim($_POST['nama_satuan'] ?? '');
      $kode = trim($_POST['kode_satuan'] ?? '');
      if ($nama === '') throw new Exception('Nama satuan wajib diisi.');

      $stmt = $pdo->prepare("INSERT INTO satuan (id_perusahaan, id_toko, nama_satuan, kode_satuan) VALUES (?, ?, ?, ?)");
      $stmt->execute([$perusahaan_id, $toko_id_sess, $nama, $kode !== '' ? $kode : null]);
      header('Location: index.php?success=1&tab=sat'); exit;
    }
  } catch (Throwable $e) {
    header('Location: index.php?error='.urlencode($e->getMessage()).'&tab='.$tab); exit;
  }
}

// ===================== HANDLERS (DELETE) =====================
$delete_id = filter_input(INPUT_GET,'delete', FILTER_VALIDATE_INT);
if ($delete_id) {
  try {
    if ($tab === 'kel') {
      // PERBAIKAN: Cek apakah kelompok digunakan di barang toko ini saja
      $check = $pdo->prepare("SELECT COUNT(*) FROM barang b WHERE b.id_kelompok=? AND b.id_toko=?");
      $check->execute([$delete_id, $toko_id_sess]);
      if ((int)$check->fetchColumn() > 0) throw new Exception('Kelompok dipakai barang, tidak dapat dihapus.');

      $stmt = $pdo->prepare("DELETE FROM kelompok WHERE id_kelompok=? AND id_perusahaan=? AND id_toko=?");
      $stmt->execute([$delete_id, $perusahaan_id, $toko_id_sess]);
      header('Location: index.php?success=1&tab=kel'); exit;

    } elseif ($tab === 'kat') {
      // PERBAIKAN: Cek apakah kategori digunakan di barang toko ini saja
      $check = $pdo->prepare("SELECT COUNT(*) FROM barang b WHERE b.id_kategori=? AND b.id_toko=?");
      $check->execute([$delete_id, $toko_id_sess]);
      if ((int)$check->fetchColumn() > 0) throw new Exception('Kategori dipakai barang, tidak dapat dihapus.');

      $stmt = $pdo->prepare("DELETE FROM kategori WHERE id_kategori=? AND id_perusahaan=? AND id_toko=?");
      $stmt->execute([$delete_id, $perusahaan_id, $toko_id_sess]);
      header('Location: index.php?success=1&tab=kat'); exit;

    } else { // sat
      // PERBAIKAN: Cek apakah satuan digunakan di barang toko ini saja
      $check = $pdo->prepare("SELECT COUNT(*) FROM barang b WHERE b.id_satuan=? AND b.id_toko=?");
      $check->execute([$delete_id, $toko_id_sess]);
      if ((int)$check->fetchColumn() > 0) throw new Exception('Satuan dipakai barang, tidak dapat dihapus.');

      $stmt = $pdo->prepare("DELETE FROM satuan WHERE id_satuan=? AND id_perusahaan=? AND id_toko=?");
      $stmt->execute([$delete_id, $perusahaan_id, $toko_id_sess]);
      header('Location: index.php?success=1&tab=sat'); exit;
    }
  } catch (Throwable $e) {
    header('Location: index.php?error='.urlencode($e->getMessage()).'&tab='.$tab); exit;
  }
}

// ===================== LIST DATA PER TAB =====================
$kategori = $kelompok = $satuan = [];

// PERBAIKAN: Tambahkan filter id_toko dalam query
if ($tab === 'kel') {
  $stmt = $pdo->prepare("
    SELECT k.*,(SELECT COUNT(*) FROM barang b WHERE b.id_kelompok=k.id_kelompok AND b.id_toko=?) total_barang
    FROM kelompok k WHERE k.id_perusahaan=? AND k.id_toko=? ORDER BY k.nama_kelompok
  "); 
  $stmt->execute([$toko_id_sess, $perusahaan_id, $toko_id_sess]);
  $kelompok = $stmt->fetchAll(PDO::FETCH_ASSOC);

} elseif ($tab === 'kat') {
  $stmt = $pdo->prepare("
    SELECT k.*,(SELECT COUNT(*) FROM barang b WHERE b.id_kategori=k.id_kategori AND b.id_toko=?) total_barang
    FROM kategori k WHERE k.id_perusahaan=? AND k.id_toko=? ORDER BY k.nama_kategori
  "); 
  $stmt->execute([$toko_id_sess, $perusahaan_id, $toko_id_sess]);
  $kategori = $stmt->fetchAll(PDO::FETCH_ASSOC);

} else {
  $stmt = $pdo->prepare("
    SELECT s.*,(SELECT COUNT(*) FROM barang b WHERE b.id_satuan=s.id_satuan AND b.id_toko=?) total_barang
    FROM satuan s WHERE s.id_perusahaan=? AND s.id_toko=? ORDER BY s.nama_satuan
  "); 
  $stmt->execute([$toko_id_sess, $perusahaan_id, $toko_id_sess]);
  $satuan = $stmt->fetchAll(PDO::FETCH_ASSOC);
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>Manajemen KKS (Kelompok • Kategori • Satuan)</title>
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
  --sb-text: var(--gray-800); --sb-muted: var(--gray-600);
  --sb-hover: rgba(16, 185, 129, .08); 
  --sb-active: rgba(16, 185, 129, .15);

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
  margin-bottom:2px;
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
  background:var(--sb-hover); 
  transform:translateX(4px); 
  color:var(--primary-700)
}
.nav a.active{
  background:var(--sb-active); 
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
.toolbar-right{display:flex;gap:10px;align-items:center;flex:1;justify-content:flex-end}

/* ===== Search ===== */
.search{
  display:flex;align-items:center;gap:.5rem;background:rgba(255,255,255,.75);
  border:1px solid var(--gray-200);border-radius:14px;padding:.55rem .8rem;min-width:260px;flex:1;max-width:400px;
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

/* ===== Alerts ===== */
.alert{
  border:1px solid;padding:.8rem;border-radius:12px;margin:0 0 12px;display:flex;gap:.7rem;align-items:center
}
.alert-success{background:#ecfeff;border-color:#bae6fd;color:#075985}
.alert-error{background:#fef2f2;border-color:#fecaca;color:#dc2626}
.close{margin-left:auto;opacity:.6;cursor:pointer}

/* ===== Tabs ===== */
.tabs{display:flex;gap:8px;flex-wrap:wrap;padding:4px;background:rgba(255,255,255,.8);border:1px solid var(--card-border);border-radius:12px;margin:0 0 10px}
.tab{padding:.55rem .9rem;border-radius:10px;border:1px solid transparent;text-decoration:none;color:var(--gray-700);font-weight:800;transition: all 0.2s ease}
.tab:hover{background:var(--sb-hover)}
.tab.active{background:var(--sb-active);border-color:var(--primary-200);color:var(--primary-800)}

/* ===== Grid Layout Baru ===== */
.dashboard-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
  gap: 20px;
  margin-bottom: 20px;
}

.stat-card {
  background: var(--card-bg);
  backdrop-filter: blur(12px);
  border: 1px solid var(--card-border);
  border-radius: 16px;
  padding: 20px;
  box-shadow: var(--card-shadow);
  transition: all 0.3s ease;
  text-align: center;
}

.stat-card:hover {
  transform: translateY(-5px);
  box-shadow: var(--card-shadow-hover);
}

.stat-number {
  font-size: 2.5rem;
  font-weight: 800;
  color: var(--primary-600);
  margin-bottom: 8px;
}

.stat-label {
  font-size: 0.9rem;
  color: var(--gray-600);
  font-weight: 600;
}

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

/* ===== Responsive ===== */
@keyframes fadeIn{from{opacity:0;transform:translateY(6px)}to{opacity:1;transform:translateY(0)}}
@media (max-width:768px){
  .sidebar{transform:translateX(-100%);transition:transform .3s cubic-bezier(.4,0,.2,1)}
  .nav-toggle:checked ~ .app .sidebar{transform:translateX(0)}
  .nav-toggle:checked ~ .overlay{display:block}
  .main{margin-left:0}
  .hamburger{display:block}
  .topbar-inner{margin:12px;border-radius:14px;padding:14px 16px}
  .search{min-width:auto;max-width:none}
  .toolbar{flex-direction:column;align-items:stretch}
  .toolbar-left{width:100%}
  .modal-dialog{max-width:92vw}
  table{display:block;overflow-x:auto}
  .dashboard-grid{grid-template-columns:1fr}
}
@media (min-width:769px) and (max-width:1024px){
  .sidebar{width:240px}
  .main{margin-left:240px}
}

/* Overlay mobile */
.overlay{display:none;position:fixed;inset:0;background:rgba(2,6,23,.5);backdrop-filter:blur(4px);z-index:40}
</style>
</head>
<body>
<input type="checkbox" id="nav-toggle" class="nav-toggle" />

<div class="app">
  <?php
    $BASE_PATH   = '../';
    $ACTIVE_MENU = 'kks';
    include dirname(__DIR__) . '/partials/sidebar.php';
  ?>

  <!-- Overlay mobile -->
  <label class="overlay" for="nav-toggle" aria-hidden="true"></label>

  <main class="main">
    <div class="topbar">
      <div class="topbar-inner">
        <div class="left">
          <label class="hamburger" for="nav-toggle" aria-label="Buka menu">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M3 6h18M3 12h18M3 18h18"/></svg>
          </label>
          <div>
            <div class="page-title">Manajemen KKS</div>
            <div class="greet">Halo, <?= e($nama_user) ?> - Toko: <?= e($_SESSION['nama_toko'] ?? 'Toko') ?></div>
          </div>
        </div>
      </div>
    </div>

    <section class="content">
      <!-- Alerts -->
      <?php if (isset($_GET['success'])): ?>
        <div class="alert alert-success">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><path d="M22 4L12 14.01l-3-3"/></svg>
          Berhasil disimpan/dihapus.
          <span class="close" onclick="this.closest('.alert').remove()">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M18 6L6 18M6 6l12 12"/></svg>
          </span>
        </div>
      <?php elseif (isset($_GET['error'])): ?>
        <div class="alert alert-error">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><path d="M12 9v4"/><path d="M12 17h.01"/></svg>
          <?= e($_GET['error']) ?>
          <span class="close" onclick="this.closest('.alert').remove()">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M18 6L6 18M6 6l12 12"/></svg>
          </span>
        </div>
      <?php endif; ?>

      <!-- Statistik Dashboard -->
      <div class="dashboard-grid">
        <div class="stat-card" onclick="window.location.href='?tab=kel'">
          <div class="stat-number"><?= count($kelompok) ?></div>
          <div class="stat-label">Total Kelompok</div>
        </div>
        <div class="stat-card" onclick="window.location.href='?tab=kat'">
          <div class="stat-number"><?= count($kategori) ?></div>
          <div class="stat-label">Total Kategori</div>
        </div>
        <div class="stat-card" onclick="window.location.href='?tab=sat'">
          <div class="stat-number"><?= count($satuan) ?></div>
          <div class="stat-label">Total Satuan</div>
        </div>
      </div>

      <!-- Tabs -->
      <div class="tabs">
        <a class="tab <?= $tab==='kel'?'active':'' ?>" href="?tab=kel">Kelompok</a>
        <a class="tab <?= $tab==='kat'?'active':'' ?>" href="?tab=kat">Kategori</a>
        <a class="tab <?= $tab==='sat'?'active':'' ?>" href="?tab=sat">Satuan</a>
      </div>

      <!-- ===== CARD LIST PER TAB ===== -->
      <div class="card">
        <div class="toolbar">
          <h3 class="section-title" style="margin:0">
            <?= $tab==='kel' ? 'Daftar Kelompok' : ($tab==='kat' ? 'Daftar Kategori' : 'Daftar Satuan') ?>
            <small style="font-size: 0.8rem; color: var(--gray-500); font-weight: normal; margin-left: 8px;">
              (Toko: <?= e($_SESSION['nama_toko'] ?? 'Toko') ?>)
            </small>
          </h3>
          <div class="toolbar-right">
            <div class="search">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"><circle cx="11" cy="11" r="8"/><path d="M21 21l-4.3-4.3"/></svg>
              <input type="text" id="q" placeholder="Cari...">
            </div>
            <button class="btn btn-success" id="btnOpenModal">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M12 5v14M5 12h14"/></svg>
              Tambah <?= $tab==='kel'?'Kelompok':($tab==='kat'?'Kategori':'Satuan') ?>
            </button>
          </div>
        </div>

        <div class="table-wrap">
          <table id="tbl">
            <thead>
              <tr>
                <?php if ($tab==='sat'): ?>
                  <th>Nama Satuan</th><th>Kode</th><th>Jumlah Barang</th><th style="min-width:200px">Aksi</th>
                <?php else: ?>
                  <th>Nama <?= $tab==='kel'?'Kelompok':'Kategori' ?></th><th>Deskripsi</th><th>Jumlah Barang</th><th style="min-width:200px">Aksi</th>
                <?php endif; ?>
              </tr>
            </thead>
            <tbody>
              <?php if ($tab==='kel'): foreach ($kelompok as $k): ?>
                <tr>
                  <td><?= e($k['nama_kelompok']) ?></td>
                  <td><?= e($k['deskripsi'] ?? '-') ?></td>
                  <td><?= (int)$k['total_barang'] ?> barang</td>
                  <td class="actions">
                    <a href="../kelompok/edit.php?id=<?= (int)$k['id_kelompok'] ?>" class="btn btn-primary">Edit</a>
                    <a href="index.php?tab=kel&delete=<?= (int)$k['id_kelompok'] ?>" class="btn btn-danger" onclick="return confirm('Hapus kelompok ini?')">Hapus</a>
                  </td>
                </tr>
              <?php endforeach; endif; ?>

              <?php if ($tab==='kat'): foreach ($kategori as $k): ?>
                <tr>
                  <td><?= e($k['nama_kategori']) ?></td>
                  <td><?= e($k['deskripsi'] ?? '-') ?></td>
                  <td><?= (int)$k['total_barang'] ?> barang</td>
                  <td class="actions">
                    <a href="../kategori/edit.php?id=<?= (int)$k['id_kategori'] ?>" class="btn btn-primary">Edit</a>
                    <a href="index.php?tab=kat&delete=<?= (int)$k['id_kategori'] ?>" class="btn btn-danger" onclick="return confirm('Hapus kategori ini?')">Hapus</a>
                  </td>
                </tr>
              <?php endforeach; endif; ?>

              <?php if ($tab==='sat'): foreach ($satuan as $s): ?>
                <tr>
                  <td><?= e($s['nama_satuan']) ?></td>
                  <td><?= e($s['kode_satuan'] ?? '-') ?></td>
                  <td><?= (int)$s['total_barang'] ?> barang</td>
                  <td class="actions">
                    <a href="../satuan/edit_satuan.php?id=<?= (int)$s['id_satuan'] ?>" class="btn btn-primary">Edit</a>
                    <a href="index.php?tab=sat&delete=<?= (int)$s['id_satuan'] ?>" class="btn btn-danger" onclick="return confirm('Hapus satuan ini?')">Hapus</a>
                  </td>
                </tr>
              <?php endforeach; endif; ?>

              <?php
              $empty =
                ($tab==='kel' && empty($kelompok)) ||
                ($tab==='kat' && empty($kategori)) ||
                ($tab==='sat' && empty($satuan));
              if ($empty): ?>
                <tr>
                  <td colspan="4" style="text-align:center;color:var(--gray-600);padding:16px">Belum ada data untuk toko ini.</td>
                </tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </section>
  </main>
</div>

<!-- ===== Modal Tambah ===== -->
<div class="modal" id="modalTambah" aria-hidden="true">
  <div class="backdrop" data-close></div>
  <div class="modal-dialog" role="dialog" aria-modal="true">
    <div class="modal-header">
      <div class="modal-title">Tambah <?= $tab==='kel'?'Kelompok':($tab==='kat'?'Kategori':'Satuan') ?></div>
      <button class="modal-close" type="button" data-close aria-label="Tutup">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M18 6L6 18M6 6l12 12"/></svg>
      </button>
    </div>
    <form method="POST" autocomplete="off">
      <input type="hidden" name="tambah" value="1">
      <div class="modal-body">
        <?php if ($tab==='kel'): ?>
          <div class="form-group">
            <label for="nama_kelompok">Nama Kelompok</label>
            <input type="text" id="nama_kelompok" name="nama_kelompok" required placeholder="Contoh: Elektronik, Makanan, Pakaian">
          </div>
          <div class="form-group">
            <label for="deskripsi">Deskripsi (opsional)</label>
            <textarea id="deskripsi" name="deskripsi" rows="3" placeholder="Deskripsi singkat tentang kelompok"></textarea>
          </div>
        <?php elseif ($tab==='kat'): ?>
          <div class="form-group">
            <label for="nama_kategori">Nama Kategori</label>
            <input type="text" id="nama_kategori" name="nama_kategori" required placeholder="Contoh: Smartphone, Snack, Baju">
          </div>
          <div class="form-group">
            <label for="deskripsi">Deskripsi (opsional)</label>
            <textarea id="deskripsi" name="deskripsi" rows="3" placeholder="Deskripsi singkat tentang kategori"></textarea>
          </div>
        <?php else: ?>
          <div class="form-group">
            <label for="nama_satuan">Nama Satuan</label>
            <input type="text" id="nama_satuan" name="nama_satuan" required placeholder="Contoh: PCS, BOX, LTR">
          </div>
          <div class="form-group">
            <label for="kode_satuan">Kode Satuan (opsional)</label>
            <input type="text" id="kode_satuan" name="kode_satuan" placeholder="Mis. PCS/BOX">
          </div>
        <?php endif; ?>
      </div>
      <div class="modal-footer">
        <button class="btn btn-ghost" type="button" data-close>Batal</button>
        <button class="btn btn-success" type="submit">Simpan</button>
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
    const q = (this.value||'').trim().toLowerCase();
    rows.forEach(tr => tr.style.display = tr.innerText.toLowerCase().includes(q) ? '' : 'none');
  });
})();

// Modal open/close
(function(){
  const modal = document.getElementById('modalTambah');
  const openBtn = document.getElementById('btnOpenModal');
  if (openBtn){
    const open = ()=>{ modal.classList.add('show'); document.body.style.overflow='hidden'; };
    const close= ()=>{ modal.classList.remove('show'); document.body.style.overflow=''; };
    openBtn.addEventListener('click', open);
    modal.querySelectorAll('[data-close]').forEach(el=>el.addEventListener('click', close));
    window.addEventListener('keydown', e=>{ if(e.key==='Escape') close(); });
  }
})();
</script>
</body>
</html>
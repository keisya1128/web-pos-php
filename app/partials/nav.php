<?php
// partials/nav.php
// Sidebar reusable untuk semua halaman. Pastikan checkLogin() sudah dipanggil sebelum include ini.

if (!isset($ROOT)) { $ROOT = ''; }          // base path relatif ('' di root, '../' di subfolder)
if (!isset($active)) { $active = ''; }      // kunci menu aktif untuk highlight

$role          = (int)($_SESSION['role'] ?? 0);
$namaLengkap   = $_SESSION['nama_lengkap'] ?? 'User';

// Nama role
$roleName = [
  1 => 'Super Admin',
  2 => 'Admin Perusahaan',
  3 => 'Admin Cabang',
  4 => 'Kasir',
][$role] ?? 'User';

// Helper aman
$e = static function($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };

// Hak tampil menu menurut role (ringkas)
$canPerusahaan     = ($role === 1);
$canToko           = in_array($role, [1,2], true);
$canUsers          = in_array($role, [1,2,3], true);

$canMasterBarang   = in_array($role, [2,3], true);        // Kategori, Kelompok, Satuan (matrix: 2 ✓, 3 opsional → kita tampilkan, nanti kontrol CRUD di halamannya)
$canBarang         = in_array($role, [2,3], true);
$canSupplier       = in_array($role, [2,3], true);
$canPelanggan      = in_array($role, [2,3,4], true);

$canPembelian      = in_array($role, [2,3], true);
$canPOS            = in_array($role, [3,4], true);
$canDataPenjualan  = in_array($role, [3,4], true);

$canLaporan        = in_array($role, [2,3], true);        // laporan penjualan, pembelian, stok
$canSetting        = in_array($role, [1,2], true);        // Setting (Sistem, Jenis Transaksi, Metode Bayar)

// Helper link
$L = static function(string $href, string $label, string $key, string $svgPath) use ($active){
    $isActive = ($active === $key) ? 'active' : '';
    return <<<HTML
      <a href="{$href}" class="{$isActive}" title="{$label}">
        <span class="icon">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor">{$svgPath}</svg>
        </span>
        <span>{$label}</span>
      </a>
HTML;
};

// Ikon path (biar ringkas)
$ic = [
  'home'      => '<path d="M3 9l9-7 9 7"/><path d="M9 22V12h6v10"/><path d="M21 22H3"/>',
  'building'  => '<path d="M3 21h18M6 21V3h6v18M12 7h6v14"/>',
  'store'     => '<path d="M4 10l1-5h14l1 5M5 10h14v10H5z"/>',
  'users'     => '<path d="M16 21v-2a4 4 0 0 0-3-3.87M7 21v-2a4 4 0 0 1 3-3.87M12 7a4 4 0 1 1 0 8"/>',
  'box'       => '<path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><path d="M3.3 7L12 12l8.7-5"/>',
  'truck'     => '<path d="M10 17a2 2 0 1 1-4 0 2 2 0 0 1 4 0zM20 17a2 2 0 1 1-4 0 2 2 0 0 1 4 0z"/><path d="M2 16V6a1 1 0 0 1 1-1h11v11M14 8h4l4 4v4h-4"/>',
  'cart'      => '<circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 12.39A2 2 0 0 0 9.62 15H19a2 2 0 0 0 2-1.65l1-5.35H6"/>',
  'keypad'    => '<rect x="3" y="3" width="18" height="14" rx="2"/><path d="M7 21h10M12 17v4"/>',
  'table'     => '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 10h18M9 10v10"/>',
  'chart'     => '<path d="M3 3v18h18"/><path d="M7 13v5M12 9v9M17 5v13"/>',
  'settings'  => '<path d="M12 15a3 3 0 1 0 0-6z"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V22a2 2 0 1 1-4 0v-.09a1.65 1.65 0 0 0-1-1.51 1.65 1.65 0 0 0-1.82.33l-.06.06A2 2 0 1 1 3.3 17.9l.06-.06A1.65 1.65 0 0 0 3.7 16 1.65 1.65 0 0 0 2.2 15H2a2 2 0 1 1 0-4h.2c.6-.09 1.13-.45 1.35-.99"/>',
  'logout'    => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="M16 17l5-5-5-5"/><path d="M21 12H9"/>',
  'tag'       => '<path d="M3 7l9-4 9 4-9 4-9-4z"/><path d="M3 7v10l9 4 9-4V7"/><path d="M7 9h.01"/>', // generic tag for master
];

?>
<!-- Sidebar (shared) -->
<aside class="sidebar" aria-label="Sidebar Navigasi">
  <div class="brand">
    <div class="brand-logo" aria-hidden="true" style="width:32px;height:32px;background:rgba(255,255,255,.9);border-radius:8px;display:flex;align-items:center;justify-content:center;">💰</div>
    <h2>POS Dashboard</h2>
  </div>

  <div class="userbox">
    <div class="name"><?= $e($namaLengkap) ?></div>
    <div style="font-size:12px;color:#64748b;">Role: <?= $e($roleName) ?></div>
  </div>

  <div class="nav-title">MENU</div>
  <nav class="nav">

    <?= $L($ROOT.'dashboard.php','Dashboard','dashboard',$ic['home']) ?>

    <?php if ($canPerusahaan): ?>
      <?= $L($ROOT.'perusahaan/index.php','Manajemen Perusahaan','perusahaan',$ic['building']) ?>
    <?php endif; ?>

    <?php if ($canToko): ?>
      <?= $L($ROOT.'toko/index.php','Manajemen Toko','toko',$ic['store']) ?>
    <?php endif; ?>

    <?php if ($canUsers): ?>
      <?= $L($ROOT.'users/index.php','Manajemen User','users',$ic['users']) ?>
    <?php endif; ?>

    <?php if ($canBarang): ?>
      <?= $L($ROOT.'barang/index.php','Manajemen Barang','barang',$ic['box']) ?>
      <?= $L($ROOT.'supplier/index.php','Supplier','supplier',$ic['truck']) ?>
    <?php endif; ?>

    <?php if ($canPelanggan): ?>
      <?= $L($ROOT.'pelanggan/index.php','Pelanggan','pelanggan',$ic['table']) ?>
    <?php endif; ?>

    <?php if ($canMasterBarang): ?>
      <div class="nav-title">MASTER DATA</div>
      <?= $L($ROOT.'kategori/index.php','Kategori','kategori',$ic['tag']) ?>
      <?= $L($ROOT.'kelompok/index.php','Kelompok','kelompok',$ic['tag']) ?>
      <?= $L($ROOT.'satuan/index.php','Satuan','satuan',$ic['tag']) ?>
    <?php endif; ?>

    <?php if ($canPembelian): ?>
      <div class="nav-title">TRANSAKSI</div>
      <?= $L($ROOT.'pembelian/index.php','Pembelian','pembelian',$ic['cart']) ?>
    <?php endif; ?>

    <?php if ($canPOS): ?>
      <div class="nav-title"><?= $canPembelian ? '' : 'TRANSAKSI' ?></div>
      <?= $L($ROOT.'penjualan/pos.php','POS','pos',$ic['keypad']) ?>
    <?php endif; ?>

    <?php if ($canDataPenjualan): ?>
      <?= $L($ROOT.'penjualan/index.php','Data Penjualan','penjualan',$ic['table']) ?>
    <?php endif; ?>

    <?php if ($canLaporan): ?>
      <div class="nav-title">LAPORAN</div>
            <?= $L($ROOT.'laporan/pembelian.php','Laporan Pembelian','laporan-pembelian',$ic['chart']) ?>
      <?= $L($ROOT.'laporan/penjualan.php','Laporan Penjualan','laporan-penjualan',$ic['chart']) ?>
      <?= $L($ROOT.'laporan/stok.php','Laporan Stok','laporan-stok',$ic['chart']) ?>
    <?php endif; ?>

    <?php if ($canSetting): ?>
      <div class="nav-title">SETTING</div>
      <?= $L($ROOT.'setting/sistem.php','Sistem','setting-sistem',$ic['settings']) ?>
      <?= $L($ROOT.'setting/jenis_transaksi.php','Jenis Transaksi','setting-jenis-transaksi',$ic['settings']) ?>
      <?= $L($ROOT.'setting/metode_bayar.php','Metode Bayar','setting-metode-bayar',$ic['settings']) ?>
    <?php endif; ?>

    <a class="logout" href="<?= $ROOT ?>logout.php" title="Logout">
      <span class="icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><?= $ic['logout'] ?></svg></span>
      <span>Logout</span>
    </a>
  </nav>
</aside>

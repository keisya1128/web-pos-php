<?php
require_once '../config/database.php';
checkLogin();
checkRole([2, 3]); // Admin perusahaan & admin cabang

// Tampilkan error DB sebagai exception biar gampang debug
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// Data sesi
$perusahaan_id = $_SESSION['perusahaan_id'] ?? null;
$user_role     = (int)($_SESSION['role'] ?? 0);

// Helper
function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

// ============================
// Validasi & ambil id_barang
// ============================
$id_barang = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id_barang) {
    http_response_code(400);
    die('ID barang tidak valid');
}

// ============================
// Ambil data barang (dibatasi perusahaan)
// ============================
$stmt = $pdo->prepare("
    SELECT * 
    FROM barang 
    WHERE id_barang = :id AND id_perusahaan = :pid
    LIMIT 1
");
$stmt->execute([':id' => $id_barang, ':pid' => $perusahaan_id]);
$barang = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$barang) {
    http_response_code(404);
    die('Barang tidak ditemukan');
}

// ============================
// Dropdown data
// ============================
$stmt = $pdo->prepare("SELECT * FROM supplier WHERE id_perusahaan = ? AND status = 'active' ORDER BY nama_supplier");
$stmt->execute([$perusahaan_id]);
$supplier = $stmt->fetchAll(PDO::FETCH_ASSOC);

$stmt = $pdo->prepare("SELECT * FROM satuan WHERE id_perusahaan = ? ORDER BY nama_satuan");
$stmt->execute([$perusahaan_id]);
$satuan = $stmt->fetchAll(PDO::FETCH_ASSOC);

$stmt = $pdo->prepare("SELECT * FROM kategori WHERE id_perusahaan = ? ORDER BY nama_kategori");
$stmt->execute([$perusahaan_id]);
$kategori = $stmt->fetchAll(PDO::FETCH_ASSOC);

$stmt = $pdo->prepare("SELECT * FROM kelompok WHERE id_perusahaan = ? ORDER BY nama_kelompok");
$stmt->execute([$perusahaan_id]);
$kelompok = $stmt->fetchAll(PDO::FETCH_ASSOC);

// ============================
// Handle UPDATE
// ============================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update'])) {
    // Ambil & sanitasi input
    $id_supplier        = (int)($_POST['id_supplier'] ?? 0);
    $id_satuan          = (int)($_POST['id_satuan'] ?? 0);
    $id_kategori        = ($_POST['id_kategori'] ?? '') !== '' ? (int)$_POST['id_kategori'] : null;
    $id_kelompok        = ($_POST['id_kelompok'] ?? '') !== '' ? (int)$_POST['id_kelompok'] : null;

    $kode_barang        = trim($_POST['kode_barang'] ?? '');
    $barcode_input      = trim($_POST['barcode'] ?? '');
    $nama_barang        = trim($_POST['nama_barang'] ?? '');
    $deskripsi_input    = trim($_POST['deskripsi'] ?? '');

    $harga_beli         = (float)($_POST['harga_beli'] ?? 0);
    $persentase_markup  = (float)($_POST['persentase_markup'] ?? 0);
    $harga_jual         = (float)($_POST['harga_jual'] ?? 0);
    $minimal_stok       = (int)($_POST['minimal_stok'] ?? 0);
    $status             = ($_POST['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active';

    // Validasi minimal
    if (!$id_supplier || !$id_satuan || $kode_barang === '' || $nama_barang === '') {
        header('Location: edit.php?id='.(int)$id_barang.'&error=invalid_input');
        exit();
    }

    // Field opsional → NULL bila kosong
    $barcode   = ($barcode_input === '') ? null : $barcode_input; // aman untuk unique (bisa multiple NULL)
    $deskripsi = ($deskripsi_input === '') ? null : $deskripsi_input;

    try {
        $stmt = $pdo->prepare("
            UPDATE barang SET 
                id_supplier = :sid,
                id_satuan = :satid,
                id_kategori = :kid,
                id_kelompok = :klid,
                kode_barang = :kode,
                barcode = :barcode,
                nama_barang = :nama,
                deskripsi = :desk,
                harga_beli = :hbeli,
                persentase_markup = :markup,
                harga_jual = :hjual,
                minimal_stok = :minstok,
                status = :status
            WHERE id_barang = :id AND id_perusahaan = :pid
        ");

        $stmt->execute([
            ':sid'     => $id_supplier,
            ':satid'   => $id_satuan,
            ':kid'     => $id_kategori,
            ':klid'    => $id_kelompok,
            ':kode'    => $kode_barang,
            ':barcode' => $barcode,
            ':nama'    => $nama_barang,
            ':desk'    => $deskripsi,
            ':hbeli'   => $harga_beli,
            ':markup'  => $persentase_markup,
            ':hjual'   => $harga_jual,
            ':minstok' => $minimal_stok,
            ':status'  => $status,
            ':id'      => $id_barang,
            ':pid'     => $perusahaan_id,
        ]);

        header('Location: index.php?success=1');
        exit();
    } catch (PDOException $e) {
        // Kemungkinan due to UNIQUE (kode_barang/barcode) atau FK
        header('Location: edit.php?id='.(int)$id_barang.'&error=save_failed');
        exit();
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Edit Barang</title>
    <style>
        body { font-family: Arial; margin: 20px; background: #f5f5f5; }
        .container { max-width: 1000px; margin: 0 auto; }
        .header { background: white; padding: 20px; border-radius: 5px; margin-bottom: 20px; }
        .card { background: white; padding: 20px; border-radius: 5px; margin-bottom: 20px; }
        .btn { padding: 8px 15px; border: none; border-radius: 3px; cursor: pointer; text-decoration: none; display: inline-block; }
        .btn-primary { background: #007bff; color: white; }
        .btn-success { background: #28a745; color: white; }
        .form-group { margin-bottom: 15px; }
        label { display: block; margin-bottom: 5px; font-weight: bold; }
        input, select, textarea { width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 3px; }
        .grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 15px; }
        .grid-3 { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 15px; }
        .grid-4 { display: grid; grid-template-columns: 1fr 1fr 1fr 1fr; gap: 15px; }
        .alert { padding: 10px 12px; border-radius: 4px; margin-bottom: 15px; }
        .alert-error { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>Edit Barang</h1>
            <a href="index.php" class="btn btn-primary">← Kembali</a>
        </div>

        <?php if (isset($_GET['error'])): ?>
            <div class="alert alert-error">Terjadi kesalahan: <?= e($_GET['error']) ?></div>
        <?php endif; ?>

        <div class="card">
            <form method="POST">
                <input type="hidden" name="update" value="1">

                <div class="grid-2">
                    <div class="form-group">
                        <label>Kode Barang</label>
                        <input type="text" name="kode_barang" value="<?= e($barang['kode_barang']) ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Barcode</label>
                        <input type="text" name="barcode" value="<?= e((string)$barang['barcode']) ?>" placeholder="Kosongkan untuk set NULL">
                    </div>
                </div>

                <div class="form-group">
                    <label>Nama Barang</label>
                    <input type="text" name="nama_barang" value="<?= e($barang['nama_barang']) ?>" required>
                </div>

                <div class="form-group">
                    <label>Deskripsi</label>
                    <textarea name="deskripsi" rows="2"><?= e((string)$barang['deskripsi']) ?></textarea>
                </div>

                <div class="grid-4">
                    <div class="form-group">
                        <label>Supplier</label>
                        <select name="id_supplier" required>
                            <option value="">- Pilih Supplier -</option>
                            <?php foreach ($supplier as $s): ?>
                                <option value="<?= (int)$s['id_supplier'] ?>" <?= ((int)$barang['id_supplier'] === (int)$s['id_supplier']) ? 'selected' : '' ?>>
                                    <?= e($s['nama_supplier']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Satuan</label>
                        <select name="id_satuan" required>
                            <option value="">- Pilih Satuan -</option>
                            <?php foreach ($satuan as $st): ?>
                                <option value="<?= (int)$st['id_satuan'] ?>" <?= ((int)$barang['id_satuan'] === (int)$st['id_satuan']) ? 'selected' : '' ?>>
                                    <?= e($st['nama_satuan']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Kategori</label>
                        <select name="id_kategori">
                            <option value="">- Pilih Kategori -</option>
                            <?php foreach ($kategori as $k): ?>
                                <option value="<?= (int)$k['id_kategori'] ?>" <?= ((int)$barang['id_kategori'] === (int)$k['id_kategori']) ? 'selected' : '' ?>>
                                    <?= e($k['nama_kategori']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Kelompok</label>
                        <select name="id_kelompok">
                            <option value="">- Pilih Kelompok -</option>
                            <?php foreach ($kelompok as $kl): ?>
                                <option value="<?= (int)$kl['id_kelompok'] ?>" <?= ((int)$barang['id_kelompok'] === (int)$kl['id_kelompok']) ? 'selected' : '' ?>>
                                    <?= e($kl['nama_kelompok']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="grid-3">
                    <div class="form-group">
                        <label>Harga Beli</label>
                        <input type="number" name="harga_beli" step="0.01" value="<?= e($barang['harga_beli']) ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Markup (%)</label>
                        <input type="number" name="persentase_markup" step="0.01" value="<?= e($barang['persentase_markup']) ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Harga Jual</label>
                        <input type="number" name="harga_jual" step="0.01" value="<?= e($barang['harga_jual']) ?>" required>
                    </div>
                </div>

                <div class="grid-2">
                    <div class="form-group">
                        <label>Minimal Stok</label>
                        <input type="number" name="minimal_stok" value="<?= e($barang['minimal_stok']) ?>" min="0">
                    </div>
                    <div class="form-group">
                        <label>Status</label>
                        <select name="status" required>
                            <option value="active"   <?= ($barang['status'] === 'active') ? 'selected' : '' ?>>Active</option>
                            <option value="inactive" <?= ($barang['status'] === 'inactive') ? 'selected' : '' ?>>Inactive</option>
                        </select>
                    </div>
                </div>

                <button type="submit" class="btn btn-success">Update Barang</button>
            </form>
        </div>
    </div>

    <script>
        // Auto calculate harga jual
        const hb = document.querySelector('input[name="harga_beli"]');
        const mk = document.querySelector('input[name="persentase_markup"]');
        const hj = document.querySelector('input[name="harga_jual"]');

        function calculateHargaJual() {
            const hargaBeli = parseFloat(hb.value) || 0;
            const markup = parseFloat(mk.value) || 0;
            const hargaJual = hargaBeli * (1 + (markup / 100));
            hj.value = hargaJual.toFixed(2);
        }

        hb.addEventListener('input', calculateHargaJual);
        mk.addEventListener('input', calculateHargaJual);
    </script>
</body>
</html>

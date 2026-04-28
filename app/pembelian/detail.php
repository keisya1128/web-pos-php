<?php
require_once '../config/database.php';
checkLogin();
checkRole([2, 3]); // Admin perusahaan & admin cabang

// Tampilkan error PDO sebagai exception
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// ===== Session data
$perusahaan_id = (int)($_SESSION['perusahaan_id'] ?? 0);

// ===== Helper
function e($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function n($x){ return number_format((float)$x, 0, ',', '.'); }

// ===== Validasi & ambil ID pembelian
$id_pembelian = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id_pembelian) {
    http_response_code(400);
    die('ID pembelian tidak valid.');
}

// ===== Ambil data header pembelian (pastikan milik perusahaan user)
$sqlPembelian = "
    SELECT 
        p.*,
        t.nama_toko,
        t.alamat  AS alamat_toko,
        t.telepon AS telepon_toko,
        s.nama_supplier,
        s.alamat  AS alamat_supplier,
        s.telepon AS telepon_supplier,
        u.nama_lengkap AS created_by_name
    FROM pembelian p
    JOIN toko t     ON p.id_toko = t.id_toko
    JOIN supplier s ON p.id_supplier = s.id_supplier
    JOIN users u    ON p.created_by = u.id_user
    WHERE p.id_pembelian = ? AND p.id_perusahaan = ?
    LIMIT 1
";
$stmt = $pdo->prepare($sqlPembelian);
$stmt->execute([$id_pembelian, $perusahaan_id]);
$pembelian = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$pembelian) {
    http_response_code(404);
    die('Data pembelian tidak ditemukan.');
}

// ===== Ambil detail item
$sqlDetail = "
    SELECT 
        pd.*,
        b.kode_barang,
        b.nama_barang,
        b.barcode,
        sat.nama_satuan
    FROM pembelian_detail pd
    JOIN barang b ON pd.id_barang = b.id_barang
    JOIN satuan sat ON b.id_satuan = sat.id_satuan
    WHERE pd.id_pembelian = ?
    ORDER BY pd.id_pembelian_detail
";
$stmt = $pdo->prepare($sqlDetail);
$stmt->execute([$id_pembelian]);
$detail = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html>
<head>
    <title>Detail Pembelian #<?= e($pembelian['no_faktur']) ?></title>
    <style>
        body { font-family: Arial; margin: 20px; background: #f5f5f5; }
        .container { max-width: 1000px; margin: 0 auto; }
        .header { background: white; padding: 20px; border-radius: 5px; margin-bottom: 20px; }
        .card { background: white; padding: 20px; border-radius: 5px; margin-bottom: 20px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 12px; text-align: left; border-bottom: 1px solid #ddd; }
        th { background: #f8f9fa; }
        .btn { padding: 8px 15px; border: none; border-radius: 3px; cursor: pointer; text-decoration: none; display: inline-block; }
        .btn-primary { background: #007bff; color: white; }
        .info-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 20px; }
        .info-section { background: #f8f9fa; padding: 15px; border-radius: 5px; }
        .total-section { background: #e9ecef; padding: 15px; border-radius: 5px; text-align: right; }
        .total-item { display: flex; justify-content: space-between; margin-bottom: 8px; }
        .total-grand { font-weight: bold; font-size: 18px; border-top: 2px solid #dee2e6; padding-top: 10px; }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>Detail Pembelian</h1>
            <a href="index.php" class="btn btn-primary">← Kembali ke Daftar</a>
        </div>

        <div class="card">
            <div class="info-grid">
                <div class="info-section">
                    <h3>Informasi Toko</h3>
                    <p><strong><?= e($pembelian['nama_toko']) ?></strong></p>
                    <p><?= e((string)$pembelian['alamat_toko']) ?></p>
                    <p>Tel: <?= e((string)$pembelian['telepon_toko']) ?></p>
                </div>
                
                <div class="info-section">
                    <h3>Informasi Supplier</h3>
                    <p><strong><?= e($pembelian['nama_supplier']) ?></strong></p>
                    <p><?= e((string)$pembelian['alamat_supplier']) ?></p>
                    <p>Tel: <?= e((string)$pembelian['telepon_supplier']) ?></p>
                </div>
            </div>

            <div class="info-grid">
                <div class="info-section">
                    <h3>Informasi Pembelian</h3>
                    <p><strong>No Faktur:</strong> <?= e($pembelian['no_faktur']) ?></p>
                    <p><strong>Tanggal:</strong> <?= e(date('d/m/Y', strtotime($pembelian['tanggal_pembelian']))) ?></p>
                    <p><strong>Input By:</strong> <?= e($pembelian['created_by_name']) ?></p>
                </div>
                
                <div class="info-section">
                    <h3>Status & Catatan</h3>
                    <p><strong>Status:</strong> 
                        <span style="color: <?= $pembelian['status'] === 'completed' ? 'green' : 'orange' ?>;">
                            <?= e(strtoupper($pembelian['status'])) ?>
                        </span>
                    </p>
                    <?php if (!empty($pembelian['catatan'])): ?>
                        <p><strong>Catatan:</strong> <?= e($pembelian['catatan']) ?></p>
                    <?php endif; ?>
                </div>
            </div>

            <h3>Detail Barang</h3>
            <table>
                <thead>
                    <tr>
                        <th>Kode Barang</th>
                        <th>Nama Barang</th>
                        <th>Qty</th>
                        <th>Harga Beli</th>
                        <th>Subtotal</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($detail)): ?>
                        <?php foreach ($detail as $d): ?>
                        <tr>
                            <td><?= e($d['kode_barang']) ?></td>
                            <td><?= e($d['nama_barang']) ?></td>
                            <td><?= (int)$d['qty'] . ' ' . e($d['nama_satuan']) ?></td>
                            <td>Rp <?= n($d['harga_beli']) ?></td>
                            <td>Rp <?= n($d['subtotal']) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr><td colspan="5" style="text-align:center; color:#6c757d;">Tidak ada detail barang.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>

            <div class="total-section">
                <div class="total-item">
                    <span>Total Barang:</span>
                    <span><?= (int)$pembelian['total_barang'] ?> item</span>
                </div>
                <div class="total-item total-grand">
                    <span>Total Pembelian:</span>
                    <span>Rp <?= n($pembelian['total_harga']) ?></span>
                </div>
            </div>
        </div>
    </div>
</body>
</html>

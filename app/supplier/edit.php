<?php
require_once '../config/database.php';
checkLogin();
checkRole([2, 3]); // Admin perusahaan & admin cabang

// Tampilkan error DB sebagai exception biar gampang debug
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// Data sesi
$perusahaan_id = $_SESSION['perusahaan_id'] ?? null;

// Helper escape
function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

// ============================
// Validasi & ambil id_supplier
// ============================
$id_supplier = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id_supplier) {
    http_response_code(400);
    die('ID supplier tidak valid');
}

// ============================
// Ambil data supplier milik perusahaan user
// ============================
$stmt = $pdo->prepare("
    SELECT * 
    FROM supplier 
    WHERE id_supplier = :id AND id_perusahaan = :pid
    LIMIT 1
");
$stmt->execute([':id' => $id_supplier, ':pid' => $perusahaan_id]);
$supplier = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$supplier) {
    http_response_code(404);
    die('Supplier tidak ditemukan');
}

// ============================
// Handle UPDATE
// ============================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update'])) {
    $kode_supplier = trim($_POST['kode_supplier'] ?? '');
    $nama_supplier = trim($_POST['nama_supplier'] ?? '');
    $alamat        = trim($_POST['alamat'] ?? '');
    $telepon       = trim($_POST['telepon'] ?? '');
    $email         = trim($_POST['email'] ?? '');
    $kontak        = trim($_POST['kontak_person'] ?? '');
    $status        = ($_POST['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active';

    if ($kode_supplier === '' || $nama_supplier === '') {
        header('Location: edit.php?id='.(int)$id_supplier.'&error=invalid_input');
        exit();
    }

    // Field opsional -> NULL jika kosong
    $alamat = ($alamat === '') ? null : $alamat;
    $telepon = ($telepon === '') ? null : $telepon;
    $email = ($email === '') ? null : $email;
    $kontak = ($kontak === '') ? null : $kontak;

    try {
        $stmt = $pdo->prepare("
            UPDATE supplier SET 
                kode_supplier = :kode,
                nama_supplier = :nama,
                alamat = :alamat,
                telepon = :telp,
                email = :email,
                kontak_person = :kontak,
                status = :status
            WHERE id_supplier = :id AND id_perusahaan = :pid
        ");
        $stmt->execute([
            ':kode'   => $kode_supplier,
            ':nama'   => $nama_supplier,
            ':alamat' => $alamat,
            ':telp'   => $telepon,
            ':email'  => $email,
            ':kontak' => $kontak,
            ':status' => $status,
            ':id'     => $id_supplier,
            ':pid'    => $perusahaan_id
        ]);

        header('Location: index.php?success=1');
        exit();
    } catch (PDOException $e) {
        // Bisa karena UNIQUE (id_perusahaan, kode_supplier) atau error lain
        header('Location: edit.php?id='.(int)$id_supplier.'&error=save_failed');
        exit();
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Edit Supplier</title>
    <style>
        body { font-family: Arial; margin: 20px; background: #f5f5f5; }
        .container { max-width: 800px; margin: 0 auto; }
        .header { background: white; padding: 20px; border-radius: 5px; margin-bottom: 20px; }
        .card { background: white; padding: 20px; border-radius: 5px; margin-bottom: 20px; }
        .btn { padding: 8px 15px; border: none; border-radius: 3px; cursor: pointer; text-decoration: none; display: inline-block; }
        .btn-primary { background: #007bff; color: white; }
        .btn-success { background: #28a745; color: white; }
        .form-group { margin-bottom: 15px; }
        label { display: block; margin-bottom: 5px; font-weight: bold; }
        input, textarea, select { width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 3px; }
        .grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 15px; }
        .alert { padding: 10px 12px; border-radius: 4px; margin-bottom: 15px; }
        .alert-error { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>Edit Supplier</h1>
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
                        <label>Kode Supplier</label>
                        <input type="text" name="kode_supplier" value="<?= e($supplier['kode_supplier']) ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Nama Supplier</label>
                        <input type="text" name="nama_supplier" value="<?= e($supplier['nama_supplier']) ?>" required>
                    </div>
                </div>

                <div class="form-group">
                    <label>Alamat</label>
                    <textarea name="alamat" rows="3"><?= e((string)$supplier['alamat']) ?></textarea>
                </div>

                <div class="grid-2">
                    <div class="form-group">
                        <label>Telepon</label>
                        <input type="text" name="telepon" value="<?= e((string)$supplier['telepon']) ?>">
                    </div>
                    <div class="form-group">
                        <label>Email</label>
                        <input type="email" name="email" value="<?= e((string)$supplier['email']) ?>">
                    </div>
                </div>

                <div class="form-group">
                    <label>Kontak Person</label>
                    <input type="text" name="kontak_person" value="<?= e((string)$supplier['kontak_person']) ?>">
                </div>

                <div class="form-group">
                    <label>Status</label>
                    <select name="status" required>
                        <option value="active"   <?= ($supplier['status'] === 'active') ? 'selected' : '' ?>>Active</option>
                        <option value="inactive" <?= ($supplier['status'] === 'inactive') ? 'selected' : '' ?>>Inactive</option>
                    </select>
                </div>

                <button type="submit" class="btn btn-success">Update Supplier</button>
            </form>
        </div>
    </div>
</body>
</html>

<?php
require_once '../config/database.php';
checkLogin();
checkRole([1, 2]); // Super admin & admin perusahaan

$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$perusahaan_id = $_SESSION['perusahaan_id'];
$user_role     = (int)$_SESSION['role'];

// Validasi id_toko dari GET
$id_toko = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id_toko) {
    http_response_code(400);
    die('ID toko tidak valid');
}

// Ambil data toko berdasar role
if ($user_role === 1) {
    $stmt = $pdo->prepare("
        SELECT t.*, p.nama_perusahaan 
        FROM toko t 
        JOIN perusahaan p ON t.id_perusahaan = p.id_perusahaan 
        WHERE t.id_toko = :id
        LIMIT 1
    ");
    $stmt->execute([':id' => $id_toko]);
} else {
    $stmt = $pdo->prepare("
        SELECT * 
        FROM toko 
        WHERE id_toko = :id AND id_perusahaan = :pid
        LIMIT 1
    ");
    $stmt->execute([':id' => $id_toko, ':pid' => $perusahaan_id]);
}
$toko = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$toko) {
    http_response_code(404);
    die('Toko tidak ditemukan');
}

// Handle update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update'])) {
    // Sanitasi input
    $kode_toko  = $_POST['kode_toko'] ?? '';
    $nama_toko  = $_POST['nama_toko'] ?? '';
    $alamat     = $_POST['alamat'] ?? null;
    $telepon    = $_POST['telepon'] ?? null;
    $email      = $_POST['email'] ?? null;
    $status     = $_POST['status'] ?? 'active';

    if ($user_role === 1) {
        // Super admin boleh ubah perusahaan toko
        $target_pid = filter_input(INPUT_POST, 'id_perusahaan', FILTER_VALIDATE_INT);
        if (!$target_pid) {
            http_response_code(400);
            die('Perusahaan tidak valid');
        }

        $stmt = $pdo->prepare("
            UPDATE toko SET 
                id_perusahaan = :pid,
                kode_toko     = :kode,
                nama_toko     = :nama,
                alamat        = :alamat,
                telepon       = :telp,
                email         = :email,
                status        = :status
            WHERE id_toko = :id
        ");
        $stmt->execute([
            ':pid'   => $target_pid,
            ':kode'  => $kode_toko,
            ':nama'  => $nama_toko,
            ':alamat'=> $alamat,
            ':telp'  => $telepon,
            ':email' => $email,
            ':status'=> $status,
            ':id'    => $id_toko
        ]);
    } else {
        // Admin perusahaan: dibatasi ke perusahaannya
        $stmt = $pdo->prepare("
            UPDATE toko SET 
                kode_toko = :kode,
                nama_toko = :nama,
                alamat    = :alamat,
                telepon   = :telp,
                email     = :email,
                status    = :status
            WHERE id_toko = :id AND id_perusahaan = :pid
        ");
        $stmt->execute([
            ':kode'  => $kode_toko,
            ':nama'  => $nama_toko,
            ':alamat'=> $alamat,
            ':telp'  => $telepon,
            ':email' => $email,
            ':status'=> $status,
            ':id'    => $id_toko,
            ':pid'   => $perusahaan_id
        ]);
    }

    header('Location: index.php?success=1');
    exit();
}

// Ambil list perusahaan untuk super admin
$perusahaan_list = [];
if ($user_role === 1) {
    $perusahaan_list = $pdo->query("SELECT id_perusahaan, nama_perusahaan FROM perusahaan ORDER BY nama_perusahaan")->fetchAll(PDO::FETCH_ASSOC);
}

// Helper escape
function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
?>
<!DOCTYPE html>
<html>
<head>
    <title>Edit Toko</title>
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
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>Edit Toko</h1>
            <a href="index.php" class="btn btn-primary">← Kembali</a>
        </div>

        <div class="card">
            <form method="POST">
                <input type="hidden" name="update" value="1">

                <?php if ($user_role === 1): ?>
                <div class="form-group">
                    <label>Perusahaan</label>
                    <select name="id_perusahaan" required>
                        <?php foreach ($perusahaan_list as $pl): ?>
                            <option value="<?= (int)$pl['id_perusahaan'] ?>" <?= ((int)$toko['id_perusahaan'] === (int)$pl['id_perusahaan']) ? 'selected' : '' ?>>
                                <?= e($pl['nama_perusahaan']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>

                <div class="grid-2">
                    <div class="form-group">
                        <label>Kode Toko</label>
                        <input type="text" name="kode_toko" value="<?= e($toko['kode_toko']) ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Nama Toko</label>
                        <input type="text" name="nama_toko" value="<?= e($toko['nama_toko']) ?>" required>
                    </div>
                </div>

                <div class="form-group">
                    <label>Alamat</label>
                    <textarea name="alamat" rows="3"><?= e($toko['alamat']) ?></textarea>
                </div>

                <div class="grid-2">
                    <div class="form-group">
                        <label>Telepon</label>
                        <input type="text" name="telepon" value="<?= e($toko['telepon']) ?>">
                    </div>
                    <div class="form-group">
                        <label>Email</label>
                        <input type="email" name="email" value="<?= e($toko['email']) ?>">
                    </div>
                </div>

                <div class="form-group">
                    <label>Status</label>
                    <select name="status" required>
                        <option value="active"   <?= ($toko['status'] === 'active')   ? 'selected' : '' ?>>Active</option>
                        <option value="inactive" <?= ($toko['status'] === 'inactive') ? 'selected' : '' ?>>Inactive</option>
                    </select>
                </div>

                <button type="submit" class="btn btn-success">Update Toko</button>
            </form>
        </div>
    </div>
</body>
</html>

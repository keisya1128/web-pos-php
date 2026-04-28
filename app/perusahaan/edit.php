<?php
require_once '../config/database.php';
checkLogin();
checkRole([1]); // Hanya super admin

// Pastikan PDO lempar exception (biar gampang debug)
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// Validasi & ambil id dari query string
$id_perusahaan = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id_perusahaan) {
    http_response_code(400);
    die('ID perusahaan tidak valid');
}

// Ambil data perusahaan
$stmt = $pdo->prepare("SELECT * FROM perusahaan WHERE id_perusahaan = :id");
$stmt->execute([':id' => $id_perusahaan]);
$perusahaan = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$perusahaan) {
    http_response_code(404);
    die('Perusahaan tidak ditemukan');
}

// Handle update (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update'])) {
    try {
        $stmt = $pdo->prepare("
            UPDATE perusahaan SET 
                kode_perusahaan = :kode_perusahaan,
                nama_perusahaan = :nama_perusahaan,
                alamat         = :alamat,
                telepon        = :telepon,
                email          = :email,
                logo           = :logo
            WHERE id_perusahaan = :id
        ");

        $stmt->execute([
            ':kode_perusahaan' => $_POST['kode_perusahaan'],
            ':nama_perusahaan' => $_POST['nama_perusahaan'],
            ':alamat'          => $_POST['alamat'] ?? null,
            ':telepon'         => $_POST['telepon'] ?? null,
            ':email'           => $_POST['email'] ?? null,
            ':logo'            => $_POST['logo'] ?? null,
            ':id'              => $id_perusahaan
        ]);

        header('Location: index.php?success=1');
        exit();
    } catch (PDOException $e) {
        // Contoh: jika kode_perusahaan duplikat, dsb.
        $error_msg = $e->getMessage();
    }
}

// Helper untuk escape output HTML
function e($str) {
    return htmlspecialchars($str ?? '', ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Edit Perusahaan</title>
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
        input, textarea { width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 3px; }
        .grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 15px; }
        .alert { padding: 10px 12px; background: #ffecec; color: #a40000; border: 1px solid #ffbdbd; border-radius: 4px; margin-bottom: 15px; }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>Edit Perusahaan</h1>
            <a href="index.php" class="btn btn-primary">← Kembali</a>
        </div>

        <div class="card">
            <?php if (!empty($error_msg)): ?>
                <div class="alert"><?= e($error_msg) ?></div>
            <?php endif; ?>

            <form method="POST">
                <input type="hidden" name="update" value="1">

                <div class="grid-2">
                    <div class="form-group">
                        <label>Kode Perusahaan</label>
                        <input type="text" name="kode_perusahaan" value="<?= e($perusahaan['kode_perusahaan']) ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Nama Perusahaan</label>
                        <input type="text" name="nama_perusahaan" value="<?= e($perusahaan['nama_perusahaan']) ?>" required>
                    </div>
                </div>

                <div class="form-group">
                    <label>Alamat</label>
                    <textarea name="alamat" rows="3"><?= e($perusahaan['alamat']) ?></textarea>
                </div>

                <div class="grid-2">
                    <div class="form-group">
                        <label>Telepon</label>
                        <input type="text" name="telepon" value="<?= e($perusahaan['telepon']) ?>">
                    </div>
                    <div class="form-group">
                        <label>Email</label>
                        <input type="email" name="email" value="<?= e($perusahaan['email']) ?>">
                    </div>
                </div>

               

                <button type="submit" class="btn btn-success">Update Perusahaan</button>
            </form>
        </div>
    </div>
</body>
</html>

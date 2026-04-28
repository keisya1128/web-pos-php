<?php
require_once '../config/database.php';
checkLogin();
checkRole([1, 2]); // Super admin & admin perusahaan

$perusahaan_id = $_SESSION['perusahaan_id'];
$user_role = $_SESSION['role'];

// Handle actions
if ($_POST && isset($_POST['tambah'])) {
    $stmt = $pdo->prepare("INSERT INTO jenis_transaksi (id_perusahaan, nama_jenis, deskripsi) VALUES (?, ?, ?)");
    
    $stmt->execute([
        $perusahaan_id,
        $_POST['nama_jenis'],
        $_POST['deskripsi']
    ]);
    
    header('Location: jenis_transaksi.php?success=1');
    exit();
}

if (isset($_GET['delete'])) {
    $stmt = $pdo->prepare("DELETE FROM jenis_transaksi WHERE id_jenis_transaksi = ? AND id_perusahaan = ?");
    $stmt->execute([$_GET['delete'], $perusahaan_id]);
    header('Location: jenis_transaksi.php?success=1');
    exit();
}

// Get jenis transaksi list
if ($user_role == 1) {
    $jenis_transaksi = $pdo->query("
        SELECT jt.*, p.nama_perusahaan 
        FROM jenis_transaksi jt
        JOIN perusahaan p ON jt.id_perusahaan = p.id_perusahaan 
        ORDER BY p.nama_perusahaan, jt.nama_jenis
    ")->fetchAll();
} else {
    $jenis_transaksi = $pdo->prepare("
        SELECT * FROM jenis_transaksi 
        WHERE id_perusahaan = ? 
        ORDER BY nama_jenis
    ")->execute([$perusahaan_id])->fetchAll();
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Setting Jenis Transaksi</title>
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
        .btn-danger { background: #dc3545; color: white; }
        .btn-success { background: #28a745; color: white; }
        .form-group { margin-bottom: 15px; }
        label { display: block; margin-bottom: 5px; font-weight: bold; }
        input, textarea { width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 3px; }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>Setting Jenis Transaksi</h1>
            <a href="../dashboard.php" class="btn btn-primary">← Dashboard</a>
        </div>

        <?php if (isset($_GET['success'])): ?>
            <div class="card" style="background: #d4edda; color: #155724;">
                Data berhasil disimpan!
            </div>
        <?php endif; ?>

        <div class="card">
            <h3>Tambah Jenis Transaksi Baru</h3>
            <form method="POST">
                <?php if ($user_role == 1): ?>
                <div class="form-group">
                    <label>Perusahaan</label>
                    <select name="id_perusahaan" required>
                        <?php 
                        $perusahaan_list = $pdo->query("SELECT * FROM perusahaan")->fetchAll();
                        foreach ($perusahaan_list as $pl): 
                        ?>
                            <option value="<?= $pl['id_perusahaan'] ?>"><?= $pl['nama_perusahaan'] ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php else: ?>
                    <input type="hidden" name="id_perusahaan" value="<?= $perusahaan_id ?>">
                <?php endif; ?>

                <div class="form-group">
                    <label>Nama Jenis Transaksi</label>
                    <input type="text" name="nama_jenis" required>
                </div>

                <div class="form-group">
                    <label>Deskripsi</label>
                    <textarea name="deskripsi" rows="3"></textarea>
                </div>

                <button type="submit" name="tambah" class="btn btn-success">Tambah Jenis Transaksi</button>
            </form>
        </div>

        <div class="card">
            <h3>Daftar Jenis Transaksi</h3>
            <table>
                <thead>
                    <tr>
                        <?php if ($user_role == 1): ?>
                            <th>Perusahaan</th>
                        <?php endif; ?>
                        <th>Nama Jenis</th>
                        <th>Deskripsi</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($jenis_transaksi as $jt): ?>
                    <tr>
                        <?php if ($user_role == 1): ?>
                            <td><?= $jt['nama_perusahaan'] ?></td>
                        <?php endif; ?>
                        <td><?= $jt['nama_jenis'] ?></td>
                        <td><?= $jt['deskripsi'] ?: '-' ?></td>
                        <td>
                            <a href="edit_jenis_transaksi.php?id=<?= $jt['id_jenis_transaksi'] ?>" class="btn btn-primary">Edit</a>
                            <a href="jenis_transaksi.php?delete=<?= $jt['id_jenis_transaksi'] ?>" class="btn btn-danger" 
                               onclick="return confirm('Hapus jenis transaksi ini?')">Hapus</a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</body>
</html>
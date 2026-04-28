<?php
require_once '../config/database.php';
checkLogin();
checkRole([1, 2]); // Super admin & admin perusahaan

$perusahaan_id = $_SESSION['perusahaan_id'] ?? null;
$user_role      = $_SESSION['role'] ?? null;

// ===== TAMBAH DATA
if (isset($_POST['tambah'])) {
    $id_perusahaan = ($user_role == 1) ? $_POST['id_perusahaan'] : $perusahaan_id;

    // Handle upload QRIS
    $qris_image = null;
    if (isset($_FILES['qris_image']) && $_FILES['qris_image']['error'] === UPLOAD_ERR_OK) {
        $uploadDir = '../uploads/qris/';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }
        
        $fileExtension = pathinfo($_FILES['qris_image']['name'], PATHINFO_EXTENSION);
        $allowedExtensions = ['jpg', 'jpeg', 'png', 'gif'];
        
        if (in_array(strtolower($fileExtension), $allowedExtensions)) {
            $fileName = uniqid('qris_') . '.' . $fileExtension;
            $filePath = $uploadDir . $fileName;
            
            if (move_uploaded_file($_FILES['qris_image']['tmp_name'], $filePath)) {
                $qris_image = $filePath;
            }
        }
    }

    $stmt = $pdo->prepare("
        INSERT INTO metode_bayar 
        (id_perusahaan, nama_metode, jenis, nama_rekening, no_rekening, bank, logo, qris_image, status)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'active')
    ");
    $stmt->execute([
        $id_perusahaan,
        $_POST['nama_metode'],
        $_POST['jenis'],
        $_POST['nama_rekening'] ?: null,
        $_POST['no_rekening'] ?: null,
        $_POST['bank'] ?: null,
        $_POST['logo'] ?: null,
        $qris_image
    ]);

    header('Location: metode_bayar.php?success=1');
    exit();
}

// ===== HAPUS DATA
if (isset($_GET['delete'])) {
    // Hapus file QRIS jika ada
    $stmt = $pdo->prepare("SELECT qris_image FROM metode_bayar WHERE id_metode_bayar = ? AND id_perusahaan = ?");
    $stmt->execute([$_GET['delete'], $perusahaan_id]);
    $metode = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($metode && $metode['qris_image'] && file_exists($metode['qris_image'])) {
        unlink($metode['qris_image']);
    }
    
    $stmt = $pdo->prepare("DELETE FROM metode_bayar WHERE id_metode_bayar = ? AND id_perusahaan = ?");
    $stmt->execute([$_GET['delete'], $perusahaan_id]);
    header('Location: metode_bayar.php?deleted=1');
    exit();
}

// ===== TOGGLE STATUS
if (isset($_GET['toggle_status'])) {
    $stmt = $pdo->prepare("
        UPDATE metode_bayar 
        SET status = IF(status='active','inactive','active') 
        WHERE id_metode_bayar = ? AND id_perusahaan = ?
    ");
    $stmt->execute([$_GET['toggle_status'], $perusahaan_id]);
    header('Location: metode_bayar.php?toggled=1');
    exit();
}

// ===== AMBIL DATA
if ($user_role == 1) {
    $stmt = $pdo->query("
        SELECT mb.*, p.nama_perusahaan 
        FROM metode_bayar mb
        JOIN perusahaan p ON mb.id_perusahaan = p.id_perusahaan 
        ORDER BY p.nama_perusahaan, mb.nama_metode
    ");
    $metode_bayar = $stmt->fetchAll(PDO::FETCH_ASSOC);
} else {
    $stmt = $pdo->prepare("
        SELECT * FROM metode_bayar 
        WHERE id_perusahaan = ? 
        ORDER BY nama_metode
    ");
    $stmt->execute([$perusahaan_id]);
    $metode_bayar = $stmt->fetchAll(PDO::FETCH_ASSOC);
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Setting Metode Bayar</title>
    <style>
        body { font-family: Arial; margin: 20px; background: #f5f5f5; }
        .container { max-width: 1200px; margin: 0 auto; }
        .header { background: white; padding: 20px; border-radius: 5px; margin-bottom: 20px; }
        .card { background: white; padding: 20px; border-radius: 5px; margin-bottom: 20px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 12px; text-align: left; border-bottom: 1px solid #ddd; }
        th { background: #f8f9fa; }
        .btn { padding: 8px 15px; border: none; border-radius: 3px; cursor: pointer; text-decoration: none; display: inline-block; }
        .btn-primary { background: #007bff; color: white; }
        .btn-danger { background: #dc3545; color: white; }
        .btn-success { background: #28a745; color: white; }
        .btn-warning { background: #ffc107; color: #212529; }
        .btn-info { background: #17a2b8; color: white; }
        .form-group { margin-bottom: 15px; }
        label { display: block; margin-bottom: 5px; font-weight: bold; }
        input, select { width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 3px; }
        .grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 15px; }
        .status-active { color: green; font-weight: bold; }
        .status-inactive { color: red; font-weight: bold; }
        .qris-preview { max-width: 200px; max-height: 200px; margin-top: 10px; border: 1px solid #ddd; padding: 5px; border-radius: 5px; }
        .qris-image { max-width: 100px; max-height: 100px; object-fit: contain; }
        .field-group { margin-bottom: 15px; padding: 15px; border: 1px solid #e9ecef; border-radius: 5px; }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>Setting Metode Bayar</h1>
            <a href="../dashboard.php" class="btn btn-primary">← Dashboard</a>
        </div>

        <?php if (isset($_GET['success'])): ?>
            <div class="card" style="background:#d4edda;color:#155724;">✅ Data berhasil disimpan!</div>
        <?php elseif (isset($_GET['deleted'])): ?>
            <div class="card" style="background:#f8d7da;color:#721c24;">🗑️ Data berhasil dihapus!</div>
        <?php elseif (isset($_GET['toggled'])): ?>
            <div class="card" style="background:#fff3cd;color:#856404;">🔄 Status metode bayar diubah!</div>
        <?php endif; ?>

        <div class="card">
            <h3>Tambah Metode Bayar Baru</h3>
            <form method="POST" enctype="multipart/form-data">
                <?php if ($user_role == 1): ?>
                <div class="form-group">
                    <label>Perusahaan</label>
                    <select name="id_perusahaan" required>
                        <option value="">-- Pilih Perusahaan --</option>
                        <?php
                        $perusahaan_list = $pdo->query("SELECT * FROM perusahaan ORDER BY nama_perusahaan")->fetchAll();
                        foreach ($perusahaan_list as $pl):
                        ?>
                            <option value="<?= $pl['id_perusahaan'] ?>"><?= htmlspecialchars($pl['nama_perusahaan']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>

                <div class="grid-2">
                    <div class="form-group">
                        <label>Nama Metode</label>
                        <input type="text" name="nama_metode" required>
                    </div>
                    <div class="form-group">
                        <label>Jenis</label>
                        <select name="jenis" id="jenis" required onchange="toggleFields()">
                            <option value="cash">Cash (Tunai)</option>
                            <option value="transfer">Transfer</option>
                            <option value="qris">QRIS</option>
                            <option value="debit">Kartu Debit</option>
                        </select>
                    </div>
                </div>

                <div id="transfer-fields" class="field-group" style="display:none;">
                    <h4>Informasi Transfer</h4>
                    <div class="grid-2">
                        <div class="form-group">
                            <label>Nama Rekening</label>
                            <input type="text" name="nama_rekening">
                        </div>
                        <div class="form-group">
                            <label>No Rekening</label>
                            <input type="text" name="no_rekening">
                        </div>
                    </div>
                    <div class="form-group">
                        <label>Bank</label>
                        <input type="text" name="bank">
                    </div>
                </div>

                <div id="qris-fields" class="field-group" style="display:none;">
                    <h4>QRIS Settings</h4>
                    <div class="form-group">
                        <label>Upload QR Code Image</label>
                        <input type="file" name="qris_image" id="qris_image" accept="image/*" onchange="previewQRIS(this)">
                        <small>Format: JPG, PNG, GIF (Maksimal 2MB)</small>
                        <div id="qris-preview" class="qris-preview" style="display:none;">
                            <img id="qris-preview-img" src="" alt="QRIS Preview" class="qris-image">
                        </div>
                    </div>
                </div>

                <div class="form-group">
                    <label>Logo/Icon (URL)</label>
                    <input type="text" name="logo" placeholder="https://example.com/logo.png">
                </div>

                <button type="submit" name="tambah" class="btn btn-success">Tambah Metode Bayar</button>
            </form>
        </div>

        <div class="card">
            <h3>Daftar Metode Bayar</h3>
            <table>
                <thead>
                    <tr>
                        <?php if ($user_role == 1): ?><th>Perusahaan</th><?php endif; ?>
                        <th>Nama Metode</th>
                        <th>Jenis</th>
                        <th>Rekening/Bank/QRIS</th>
                        <th>Status</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($metode_bayar as $mb): ?>
                    <tr>
                        <?php if ($user_role == 1): ?>
                            <td><?= htmlspecialchars($mb['nama_perusahaan'] ?? '-') ?></td>
                        <?php endif; ?>
                        <td>
                            <?= htmlspecialchars($mb['nama_metode']) ?>
                            <?php if ($mb['qris_image']): ?>
                                <br><small style="color:#28a745;">✅ QRIS Available</small>
                            <?php endif; ?>
                        </td>
                        <td><?= strtoupper(htmlspecialchars($mb['jenis'])) ?></td>
                        <td>
                            <?php if ($mb['jenis'] == 'transfer'): ?>
                                <?= htmlspecialchars($mb['nama_rekening']) ?> - <?= htmlspecialchars($mb['bank']) ?> (<?= htmlspecialchars($mb['no_rekening']) ?>)
                            <?php elseif ($mb['jenis'] == 'qris' && $mb['qris_image']): ?>
                                <img src="<?= htmlspecialchars($mb['qris_image']) ?>" alt="QRIS" class="qris-image" 
                                     onclick="showQRISModal('<?= htmlspecialchars($mb['qris_image']) ?>', '<?= htmlspecialchars($mb['nama_metode']) ?>')"
                                     style="cursor:pointer;" title="Klik untuk melihat QRIS">
                            <?php else: ?>
                                -
                            <?php endif; ?>
                        </td>
                        <td>
                            <span class="status-<?= $mb['status'] ?>"><?= strtoupper($mb['status']) ?></span>
                        </td>
                        <td>
                            <a href="metode_bayar.php?toggle_status=<?= $mb['id_metode_bayar'] ?>" class="btn btn-warning">
                                <?= $mb['status'] == 'active' ? 'Nonaktifkan' : 'Aktifkan' ?>
                            </a>
                            <?php if ($mb['jenis'] == 'qris' && $mb['qris_image']): ?>
                                <button class="btn btn-info" onclick="showQRISModal('<?= htmlspecialchars($mb['qris_image']) ?>', '<?= htmlspecialchars($mb['nama_metode']) ?>')">
                                    Lihat QRIS
                                </button>
                            <?php endif; ?>
                            <a href="metode_bayar.php?delete=<?= $mb['id_metode_bayar'] ?>" 
                               class="btn btn-danger" onclick="return confirm('Hapus metode bayar ini?')">Hapus</a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Modal untuk menampilkan QRIS -->
    <div id="qrisModal" style="display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(0,0,0,0.8); z-index:1000; justify-content:center; align-items:center;">
        <div style="background:white; padding:20px; border-radius:10px; text-align:center; max-width:90%; max-height:90%;">
            <h3 id="modalTitle">QRIS</h3>
            <img id="modalQRIS" src="" alt="QRIS" style="max-width:300px; max-height:300px; margin:15px 0;">
            <div>
                <button onclick="closeQRISModal()" class="btn btn-primary">Tutup</button>
                <button onclick="downloadQRIS()" class="btn btn-success">Download QRIS</button>
            </div>
        </div>
    </div>

    <script>
    function toggleFields() {
        const jenis = document.getElementById('jenis').value;
        const transferFields = document.getElementById('transfer-fields');
        const qrisFields = document.getElementById('qris-fields');
        
        transferFields.style.display = (jenis === 'transfer') ? 'block' : 'none';
        qrisFields.style.display = (jenis === 'qris') ? 'block' : 'none';
    }

    function previewQRIS(input) {
        const preview = document.getElementById('qris-preview');
        const previewImg = document.getElementById('qris-preview-img');
        
        if (input.files && input.files[0]) {
            const reader = new FileReader();
            reader.onload = function(e) {
                previewImg.src = e.target.result;
                preview.style.display = 'block';
            }
            reader.readAsDataURL(input.files[0]);
        } else {
            preview.style.display = 'none';
        }
    }

    function showQRISModal(imageSrc, title) {
        document.getElementById('modalQRIS').src = imageSrc;
        document.getElementById('modalTitle').textContent = 'QRIS - ' + title;
        document.getElementById('qrisModal').style.display = 'flex';
    }

    function closeQRISModal() {
        document.getElementById('qrisModal').style.display = 'none';
    }

    function downloadQRIS() {
        const imageSrc = document.getElementById('modalQRIS').src;
        const link = document.createElement('a');
        link.href = imageSrc;
        link.download = 'qris_' + Date.now() + '.png';
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
    }

    // Close modal when clicking outside
    document.getElementById('qrisModal').addEventListener('click', function(e) {
        if (e.target === this) {
            closeQRISModal();
        }
    });

    // Initialize on page load
    document.addEventListener('DOMContentLoaded', function() {
        toggleFields();
    });
    </script>
</body>
</html>
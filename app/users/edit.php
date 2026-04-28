<?php
require_once '../config/database.php';
checkLogin();
checkRole([1, 2, 3]); // Super admin, admin perusahaan, admin cabang

// Biar error DB langsung lempar exception (lebih mudah debug)
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$perusahaan_id = $_SESSION['perusahaan_id'] ?? null;
$toko_id       = $_SESSION['toko_id'] ?? null;
$user_role     = (int)($_SESSION['role'] ?? 0);

// Ambil id_user dari GET dengan validasi int
$id_user = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id_user) {
    http_response_code(400);
    die('ID user tidak valid');
}

// ============================
// GET user data sesuai role
// ============================
if ($user_role === 1) {
    $stmt = $pdo->prepare("SELECT * FROM users WHERE id_user = :id LIMIT 1");
    $stmt->execute([':id' => $id_user]);
} elseif ($user_role === 2) {
    $stmt = $pdo->prepare("SELECT * FROM users WHERE id_user = :id AND id_perusahaan = :pid LIMIT 1");
    $stmt->execute([':id' => $id_user, ':pid' => $perusahaan_id]);
} else {
    $stmt = $pdo->prepare("SELECT * FROM users WHERE id_user = :id AND id_perusahaan = :pid AND id_toko = :tid LIMIT 1");
    $stmt->execute([':id' => $id_user, ':pid' => $perusahaan_id, ':tid' => $toko_id]);
}
$user = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$user) {
    http_response_code(404);
    die('User tidak ditemukan');
}

// ============================
// Dropdown: toko list & level
// ============================
if ($user_role === 1) {
    // Super admin: bisa lihat semua toko
    $toko_stmt = $pdo->query("SELECT * FROM toko ORDER BY nama_toko");
    $toko_list = $toko_stmt->fetchAll(PDO::FETCH_ASSOC);
} elseif ($user_role === 2) {
    // PERBAIKAN: Admin perusahaan hanya bisa lihat toko dari perusahaannya sendiri
    $toko_stmt = $pdo->prepare("SELECT * FROM toko WHERE id_perusahaan = :pid ORDER BY nama_toko");
    $toko_stmt->execute([':pid' => $perusahaan_id]);
    $toko_list = $toko_stmt->fetchAll(PDO::FETCH_ASSOC);
} else {
    // Admin cabang: hanya bisa lihat tokonya sendiri
    $toko_stmt = $pdo->prepare("SELECT * FROM toko WHERE id_toko = :tid ORDER BY nama_toko");
    $toko_stmt->execute([':tid' => $toko_id]);
    $toko_list = $toko_stmt->fetchAll(PDO::FETCH_ASSOC);
}

$level_stmt = $pdo->query("SELECT * FROM level ORDER BY id_level");
$level_list = $level_stmt->fetchAll(PDO::FETCH_ASSOC);

// ============================
// Handle UPDATE
// ============================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update'])) {
    // Kumpulkan input
    $id_toko_new  = (int)($_POST['id_toko'] ?? 0);
    $id_level_new = (int)($_POST['id_level'] ?? 0);
    $username     = $_POST['username']      ?? '';
    $nama_lengkap = $_POST['nama_lengkap']  ?? '';
    $email        = $_POST['email']         ?? null;
    $telepon      = $_POST['telepon']       ?? null;
    $status       = $_POST['status']        ?? 'active';
    $password_raw = $_POST['password']      ?? '';

    // Validasi dasar
    if (!$id_level_new || !$username || !$nama_lengkap) {
        die('Input tidak lengkap');
    }

    // PERBAIKAN: Untuk admin perusahaan, toko tidak wajib
    if ($user_role === 2 && $id_level_new === 2) {
        // Jika yang diedit adalah admin perusahaan, set id_toko = NULL
        $id_toko_new = null;
    }

    // Siapkan bagian SET dan parameter
    $setParts = [
        "id_level = :lvl",
        "username = :user",
        "nama_lengkap = :nama",
        "email = :email",
        "telepon = :telp",
        "status = :status"
    ];
    $params = [
        ':lvl'   => $id_level_new,
        ':user'  => $username,
        ':nama'  => $nama_lengkap,
        ':email' => $email,
        ':telp'  => $telepon,
        ':status'=> $status,
        ':id'    => $id_user
    ];

    // PERBAIKAN: Handle toko berdasarkan role dan level
    if ($id_level_new === 2) {
        // Jika level adalah admin perusahaan, set toko menjadi NULL
        $setParts[] = "id_toko = NULL";
    } else {
        // Untuk level lain (admin cabang, dll), tetap pakai toko
        $setParts[] = "id_toko = :tid";
        $params[':tid'] = $id_toko_new;
        
        // Validasi toko untuk level selain admin perusahaan
        if ($user_role === 2) {
            // Pastikan toko yang dipilih milik perusahaan yang sama
            $check_toko = $pdo->prepare("SELECT id_perusahaan FROM toko WHERE id_toko = ?");
            $check_toko->execute([$id_toko_new]);
            $toko_data = $check_toko->fetch(PDO::FETCH_ASSOC);
            
            if (!$toko_data || (int)$toko_data['id_perusahaan'] !== (int)$perusahaan_id) {
                die('Toko tidak valid atau tidak termasuk dalam perusahaan Anda');
            }
        }
    }

    // Password opsional
    if (!empty($password_raw)) {
        $setParts[]     = "password = :pass";
        $params[':pass'] = password_hash($password_raw, PASSWORD_DEFAULT);
    }

    // Admin cabang tidak boleh mengubah ke super admin
    if ($user_role === 3 && $id_level_new === 1) {
        die('Admin cabang tidak diizinkan mengubah level ke super_admin');
    }

    // PERBAIKAN: Admin perusahaan tidak boleh mengubah ke super admin
    if ($user_role === 2 && $id_level_new === 1) {
        die('Admin perusahaan tidak diizinkan mengubah level ke super_admin');
    }

    if ($user_role === 1) {
        // Super admin: pastikan id_perusahaan sinkron
        if ($id_level_new === 2) {
            // Untuk admin perusahaan, id_perusahaan tetap dari user yang sedang diedit
            $setParts[] = "id_perusahaan = :pid_old";
            $params[':pid_old'] = $user['id_perusahaan'];
        } else {
            // Untuk level lain, sinkronkan dengan toko yang dipilih
            $q = $pdo->prepare("SELECT id_perusahaan FROM toko WHERE id_toko = :tid LIMIT 1");
            $q->execute([':tid' => $id_toko_new]);
            $row = $q->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                die('Toko tidak valid');
            }
            $id_perusahaan_new = (int)$row['id_perusahaan'];
            $setParts[] = "id_perusahaan = :pid_new";
            $params[':pid_new'] = $id_perusahaan_new;
        }

        $sql = "UPDATE users SET " . implode(', ', $setParts) . " WHERE id_user = :id";
    } elseif ($user_role === 2) {
        // PERBAIKAN: Admin perusahaan - pastikan user yang diedit masih dalam perusahaan yang sama
        $sql = "UPDATE users SET " . implode(', ', $setParts) . " WHERE id_user = :id AND id_perusahaan = :pid_cond";
        $params[':pid_cond'] = $perusahaan_id;
    } else {
        // Admin cabang: hanya boleh pakai tokonya sendiri
        if ($id_toko_new !== (int)$toko_id && $id_level_new !== 2) {
            die('Admin cabang hanya dapat mengubah ke toko miliknya sendiri');
        }
        $sql = "UPDATE users SET " . implode(', ', $setParts) . " WHERE id_user = :id AND id_perusahaan = :pid_cond AND id_toko = :tid_cond";
        $params[':pid_cond'] = $perusahaan_id;
        $params[':tid_cond'] = $toko_id;
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    header('Location: index.php?success=1');
    exit();
}

// Helper escape
function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

// PERBAIKAN: Fungsi untuk menentukan apakah field toko harus ditampilkan
function shouldShowTokoField($user_role, $current_level, $selected_level = null) {
    if ($user_role === 1) {
        // Super admin: selalu tampilkan, tapi untuk admin perusahaan akan dihandle JS
        return true;
    } elseif ($user_role === 2) {
        // Admin perusahaan: tampilkan hanya jika level bukan admin perusahaan
        return ($current_level !== 2 && ($selected_level === null || $selected_level !== 2));
    } else {
        // Admin cabang: selalu tampilkan (tapi hanya bisa pilih tokonya sendiri)
        return true;
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Edit User</title>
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
        input, select { width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 3px; }
        .grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 15px; }
        .info-box { 
            background: #e7f3ff; 
            border: 1px solid #b3d9ff; 
            border-radius: 5px; 
            padding: 10px; 
            margin-bottom: 15px;
            font-size: 14px;
        }
        .toko-field { transition: all 0.3s ease; }
        .hidden { display: none; }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>Edit User</h1>
            <a href="index.php" class="btn btn-primary">← Kembali</a>
        </div>

        <div class="card">
            <?php if ($user_role === 2): ?>
            <div class="info-box">
                <strong>Info:</strong> Anda hanya dapat mengedit user dalam perusahaan Anda sendiri. 
                <strong>Admin perusahaan tidak memerlukan pilihan toko.</strong>
            </div>
            <?php elseif ($user_role === 3): ?>
            <div class="info-box">
                <strong>Info:</strong> Anda hanya dapat mengedit user dalam toko Anda sendiri.
            </div>
            <?php endif; ?>

            <form method="POST" id="userForm">
                <input type="hidden" name="update" value="1">

                <div class="grid-2">
                    <div class="form-group">
                        <label>Username</label>
                        <input type="text" name="username" value="<?= e($user['username']) ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Password Baru</label>
                        <input type="password" name="password" placeholder="Kosongkan jika tidak ingin mengubah">
                    </div>
                </div>

                <div class="form-group">
                    <label>Nama Lengkap</label>
                    <input type="text" name="nama_lengkap" value="<?= e($user['nama_lengkap']) ?>" required>
                </div>

                <div class="grid-2">
                    <div class="form-group">
                        <label>Email</label>
                        <input type="email" name="email" value="<?= e($user['email']) ?>">
                    </div>
                    <div class="form-group">
                        <label>Telepon</label>
                        <input type="text" name="telepon" value="<?= e($user['telepon']) ?>">
                    </div>
                </div>

                <div class="grid-2">
                    <div class="form-group toko-field" id="tokoField" style="<?= ($user['id_level'] === 2) ? 'display: none;' : '' ?>">
                        <label>Toko</label>
                        <select name="id_toko" id="id_toko">
                            <option value="">- Pilih Toko -</option>
                            <?php foreach ($toko_list as $tl): ?>
                                <option value="<?= (int)$tl['id_toko'] ?>" <?= ((int)$user['id_toko'] === (int)$tl['id_toko']) ? 'selected' : '' ?>>
                                    <?= e($tl['nama_toko']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?php if ($user_role === 2): ?>
                        <small style="color: #666;">Hanya menampilkan toko dalam perusahaan Anda</small>
                        <?php elseif ($user_role === 3): ?>
                        <small style="color: #666;">Hanya menampilkan toko Anda sendiri</small>
                        <?php endif; ?>
                    </div>
                    <div class="form-group">
                        <label>Role/Level</label>
                        <select name="id_level" id="id_level" required onchange="toggleTokoField()">
                            <option value="">- Pilih Role -</option>
                            <?php foreach ($level_list as $ll): ?>
                                <?php 
                                // Filter level berdasarkan role user yang login
                                if ($user_role === 2 && (int)$ll['id_level'] === 1) continue; // Admin perusahaan tidak bisa set ke super admin
                                if ($user_role === 3 && (int)$ll['id_level'] === 1) continue; // Admin cabang tidak bisa set ke super admin
                                ?>
                                <option value="<?= (int)$ll['id_level'] ?>" <?= ((int)$user['id_level'] === (int)$ll['id_level']) ? 'selected' : '' ?>>
                                    <?= e($ll['nama_level']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?php if ($user_role === 2 || $user_role === 3): ?>
                        <small style="color: #666;">Tidak dapat memilih level Super Admin</small>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="form-group">
                    <label>Status</label>
                    <select name="status" required>
                        <option value="active"   <?= ($user['status'] === 'active') ? 'selected' : '' ?>>Active</option>
                        <option value="inactive" <?= ($user['status'] === 'inactive') ? 'selected' : '' ?>>Inactive</option>
                    </select>
                </div>

                <button type="submit" class="btn btn-success">Update User</button>
            </form>
        </div>
    </div>

    <script>
    function toggleTokoField() {
        const levelSelect = document.getElementById('id_level');
        const tokoField = document.getElementById('tokoField');
        const tokoSelect = document.getElementById('id_toko');
        
        const selectedLevel = parseInt(levelSelect.value);
        
        // Jika yang dipilih adalah Admin Perusahaan (level 2), sembunyikan field toko
        if (selectedLevel === 2) {
            tokoField.style.display = 'none';
            tokoSelect.removeAttribute('required');
            tokoSelect.value = ''; // Kosongkan pilihan toko
        } else {
            tokoField.style.display = 'block';
            tokoSelect.setAttribute('required', 'required');
        }
    }

    // Jalankan sekali saat halaman dimuat
    document.addEventListener('DOMContentLoaded', function() {
        toggleTokoField();
    });

    // Validasi form sebelum submit
    document.getElementById('userForm').addEventListener('submit', function(e) {
        const levelSelect = document.getElementById('id_level');
        const tokoSelect = document.getElementById('id_toko');
        const selectedLevel = parseInt(levelSelect.value);
        
        // Jika bukan admin perusahaan, pastikan toko dipilih
        if (selectedLevel !== 2 && !tokoSelect.value) {
            e.preventDefault();
            alert('Harap pilih toko untuk role ini');
            tokoSelect.focus();
            return false;
        }
    });
    </script>
</body>
</html>
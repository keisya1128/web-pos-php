<?php
// monitoring/tenant.php
session_start();
if (!isset($_SESSION['role']) || !in_array($_SESSION['role'], [2, 3])) {
    header('Location: ../login.php');
    exit;
}

$BASE_PATH = '../';
$ACTIVE_MENU = 'monitoring-tenant';
require_once '../config/database.php';

// Query untuk mendapatkan data tenant (dalam konteks ini = perusahaan)
try {
    // Data perusahaan (tenant)
    $sql_perusahaan = "SELECT 
                        p.id_perusahaan,
                        p.kode_perusahaan,
                        p.nama_perusahaan,
                        p.alamat,
                        p.telepon,
                        p.email,
                        p.status,
                        p.created_at,
                        COUNT(DISTINCT t.id_toko) as total_toko,
                        COUNT(DISTINCT u.id_user) as total_user,
                        MAX(pen.tanggal_penjualan) as last_transaction
                    FROM perusahaan p
                    LEFT JOIN toko t ON p.id_perusahaan = t.id_perusahaan
                    LEFT JOIN users u ON p.id_perusahaan = u.id_perusahaan
                    LEFT JOIN penjualan pen ON p.id_perusahaan = pen.id_perusahaan
                    GROUP BY p.id_perusahaan
                    ORDER BY p.created_at DESC";
    
    $stmt_perusahaan = $pdo->prepare($sql_perusahaan);
    $stmt_perusahaan->execute();
    $perusahaan = $stmt_perusahaan->fetchAll(PDO::FETCH_ASSOC);
    
    // Stats summary
    $stats_sql = "SELECT 
                    COUNT(*) as total_perusahaan,
                    SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active_perusahaan,
                    SUM(CASE WHEN status = 'inactive' THEN 1 ELSE 0 END) as inactive_perusahaan,
                    SUM(CASE WHEN status = 'suspended' THEN 1 ELSE 0 END) as suspended_perusahaan
                FROM perusahaan";
    
    $stats_stmt = $pdo->prepare($stats_sql);
    $stats_stmt->execute();
    $stats = $stats_stmt->fetch(PDO::FETCH_ASSOC);
    
    // Data transaksi terbaru untuk activity feed
    $activity_sql = "SELECT 
                        pen.id_penjualan,
                        pen.no_struk,
                        pen.tanggal_penjualan,
                        pen.grand_total,
                        p.nama_perusahaan,
                        t.nama_toko
                    FROM penjualan pen
                    JOIN perusahaan p ON pen.id_perusahaan = p.id_perusahaan
                    JOIN toko t ON pen.id_toko = t.id_toko
                    ORDER BY pen.tanggal_penjualan DESC 
                    LIMIT 10";
    
    $activity_stmt = $pdo->prepare($activity_sql);
    $activity_stmt->execute();
    $activities = $activity_stmt->fetchAll(PDO::FETCH_ASSOC);
    
} catch (PDOException $e) {
    $error = "Error: " . $e->getMessage();
    $perusahaan = [];
    $stats = [
        'total_perusahaan' => 0,
        'active_perusahaan' => 0,
        'inactive_perusahaan' => 0,
        'suspended_perusahaan' => 0
    ];
    $activities = [];
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Monitoring Perusahaan - KasirKu</title>
    
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <!-- DataTables -->
    <link rel="stylesheet" href="https://cdn.datatables.net/1.11.5/css/dataTables.bootstrap5.min.css">
    
    <style>
    :root {
        --primary-50: #ecfdf5;
        --primary-100: #d1fae5;
        --primary-200: #a7f3d0;
        --primary-300: #6ee7b7;
        --primary-400: #34d399;
        --primary-500: #10b981;
        --primary-600: #059669;
        --primary-700: #047857;
        --primary-800: #065f46;
        --primary-900: #064e3b;
    }
    
    .status-badge {
        padding: 0.5rem 1rem;
        border-radius: 20px;
        font-weight: 600;
        font-size: 0.8rem;
    }
    
    .status-active {
        background-color: var(--primary-100);
        color: var(--primary-800);
        border: 1px solid var(--primary-300);
    }
    
    .status-inactive {
        background-color: #fef3c7;
        color: #92400e;
        border: 1px solid #f59e0b;
    }
    
    .status-suspended {
        background-color: #fee2e2;
        color: #991b1b;
        border: 1px solid #ef4444;
    }
    
    .stat-card {
        border-radius: 12px;
        border: none;
        box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
        transition: all 0.3s ease;
    }
    
    .stat-card:hover {
        transform: translateY(-2px);
        box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
    }
    
    .stat-icon {
        width: 48px;
        height: 48px;
        border-radius: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.5rem;
    }
    
    .main-content {
        margin-left: 280px;
        padding: 2rem;
        background-color: #f8fafc;
        min-height: 100vh;
    }
    
    @media (max-width: 768px) {
        .main-content {
            margin-left: 0;
            padding: 1rem;
        }
    }
    
    .page-header {
        background: white;
        padding: 1.5rem;
        border-radius: 12px;
        box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
        margin-bottom: 2rem;
        border-left: 4px solid var(--primary-500);
    }
    
    .table-container {
        background: white;
        border-radius: 12px;
        box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
        overflow: hidden;
    }
    
    .activity-item {
        border-left: 3px solid var(--primary-500);
        padding-left: 1rem;
        margin-bottom: 1rem;
    }
    
    .activity-time {
        font-size: 0.8rem;
        color: #6b7280;
    }
    
    .filter-buttons .btn {
        margin-right: 0.5rem;
        margin-bottom: 0.5rem;
    }
    </style>
</head>
<body>
    <!-- Sidebar -->
    <?php include '../partials/sidebar.php'; ?>
    
    <!-- Main Content -->
    <div class="main-content">
        <!-- Page Header -->
        <div class="page-header">
            <div class="row align-items-center">
                <div class="col">
                    <h1 class="h3 mb-0 text-gray-800">
                        <i class="fas fa-building me-2 text-primary"></i>
                        Monitoring Perusahaan
                    </h1>
                    <p class="mb-0 text-muted">Pantau status dan aktivitas semua perusahaan dalam sistem</p>
                </div>
                <div class="col-auto">
                    <button class="btn btn-primary" onclick="location.reload()">
                        <i class="fas fa-sync-alt me-2"></i>Refresh Data
                    </button>
                </div>
            </div>
        </div>

        <!-- Statistics Cards -->
        <div class="row mb-4">
            <div class="col-xl-3 col-md-6 mb-4">
                <div class="stat-card card border-left-primary h-100 py-2">
                    <div class="card-body">
                        <div class="row no-gutters align-items-center">
                            <div class="col mr-2">
                                <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">
                                    Total Perusahaan
                                </div>
                                <div class="h5 mb-0 font-weight-bold text-gray-800">
                                    <?= number_format($stats['total_perusahaan']) ?>
                                </div>
                            </div>
                            <div class="col-auto">
                                <div class="stat-icon bg-primary text-white">
                                    <i class="fas fa-building"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-xl-3 col-md-6 mb-4">
                <div class="stat-card card border-left-success h-100 py-2">
                    <div class="card-body">
                        <div class="row no-gutters align-items-center">
                            <div class="col mr-2">
                                <div class="text-xs font-weight-bold text-success text-uppercase mb-1">
                                    Perusahaan Aktif
                                </div>
                                <div class="h5 mb-0 font-weight-bold text-gray-800">
                                    <?= number_format($stats['active_perusahaan']) ?>
                                </div>
                            </div>
                            <div class="col-auto">
                                <div class="stat-icon bg-success text-white">
                                    <i class="fas fa-check-circle"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-xl-3 col-md-6 mb-4">
                <div class="stat-card card border-left-warning h-100 py-2">
                    <div class="card-body">
                        <div class="row no-gutters align-items-center">
                            <div class="col mr-2">
                                <div class="text-xs font-weight-bold text-warning text-uppercase mb-1">
                                    Perusahaan Non-Aktif
                                </div>
                                <div class="h5 mb-0 font-weight-bold text-gray-800">
                                    <?= number_format($stats['inactive_perusahaan']) ?>
                                </div>
                            </div>
                            <div class="col-auto">
                                <div class="stat-icon bg-warning text-white">
                                    <i class="fas fa-pause-circle"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-xl-3 col-md-6 mb-4">
                <div class="stat-card card border-left-danger h-100 py-2">
                    <div class="card-body">
                        <div class="row no-gutters align-items-center">
                            <div class="col mr-2">
                                <div class="text-xs font-weight-bold text-danger text-uppercase mb-1">
                                    Perusahaan Ditangguhkan
                                </div>
                                <div class="h5 mb-0 font-weight-bold text-gray-800">
                                    <?= number_format($stats['suspended_perusahaan']) ?>
                                </div>
                            </div>
                            <div class="col-auto">
                                <div class="stat-icon bg-danger text-white">
                                    <i class="fas fa-ban"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="row">
            <!-- Perusahaan Table -->
            <div class="col-lg-8">
                <div class="table-container">
                    <div class="card">
                        <div class="card-header bg-white d-flex justify-content-between align-items-center">
                            <h5 class="card-title mb-0">
                                <i class="fas fa-list me-2"></i>Daftar Semua Perusahaan
                            </h5>
                            <div class="filter-buttons">
                                <button class="btn btn-sm btn-outline-primary filter-btn" data-status="all">Semua</button>
                                <button class="btn btn-sm btn-outline-success filter-btn" data-status="active">Aktif</button>
                                <button class="btn btn-sm btn-outline-warning filter-btn" data-status="inactive">Non-Aktif</button>
                                <button class="btn btn-sm btn-outline-danger filter-btn" data-status="suspended">Ditangguhkan</button>
                            </div>
                        </div>
                        <div class="card-body">
                            <?php if (isset($error)): ?>
                                <div class="alert alert-danger">
                                    <i class="fas fa-exclamation-triangle me-2"></i>
                                    <?= $error ?>
                                </div>
                            <?php endif; ?>
                            
                            <div class="table-responsive">
                                <table id="perusahaanTable" class="table table-hover table-striped">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Kode</th>
                                            <th>Nama Perusahaan</th>
                                            <th>Kontak</th>
                                            <th>Status</th>
                                            <th>Registrasi</th>
                                            <th>Toko</th>
                                            <th>User</th>
                                            <th>Transaksi Terakhir</th>
                                            <th>Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($perusahaan as $pt): ?>
                                            <tr>
                                                <td>
                                                    <span class="badge bg-secondary"><?= htmlspecialchars($pt['kode_perusahaan']) ?></span>
                                                </td>
                                                <td>
                                                    <div class="fw-bold"><?= htmlspecialchars($pt['nama_perusahaan']) ?></div>
                                                    <small class="text-muted"><?= htmlspecialchars($pt['alamat']) ?></small>
                                                </td>
                                                <td>
                                                    <div><?= htmlspecialchars($pt['telepon']) ?></div>
                                                    <small class="text-muted"><?= htmlspecialchars($pt['email']) ?></small>
                                                </td>
                                                <td>
                                                    <?php
                                                    $status_class = '';
                                                    switch ($pt['status']) {
                                                        case 'active':
                                                            $status_class = 'status-active';
                                                            $icon = 'fa-check-circle';
                                                            break;
                                                        case 'inactive':
                                                            $status_class = 'status-inactive';
                                                            $icon = 'fa-pause-circle';
                                                            break;
                                                        case 'suspended':
                                                            $status_class = 'status-suspended';
                                                            $icon = 'fa-ban';
                                                            break;
                                                        default:
                                                            $status_class = 'status-inactive';
                                                            $icon = 'fa-question-circle';
                                                    }
                                                    ?>
                                                    <span class="status-badge <?= $status_class ?>">
                                                        <i class="fas <?= $icon ?> me-1"></i>
                                                        <?= ucfirst($pt['status']) ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <?= date('d M Y', strtotime($pt['created_at'])) ?>
                                                </td>
                                                <td>
                                                    <span class="badge bg-primary rounded-pill">
                                                        <?= $pt['total_toko'] ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <span class="badge bg-info rounded-pill">
                                                        <?= $pt['total_user'] ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <?php if ($pt['last_transaction']): ?>
                                                        <small class="text-success">
                                                            <i class="fas fa-clock me-1"></i>
                                                            <?= date('d M Y', strtotime($pt['last_transaction'])) ?>
                                                        </small>
                                                    <?php else: ?>
                                                        <small class="text-muted">Belum ada transaksi</small>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <div class="btn-group btn-group-sm">
                                                        <button class="btn btn-outline-primary" title="Detail" onclick="showDetail(<?= $pt['id_perusahaan'] ?>)">
                                                            <i class="fas fa-eye"></i>
                                                        </button>
                                                        <button class="btn btn-outline-warning" title="Edit" onclick="editPerusahaan(<?= $pt['id_perusahaan'] ?>)">
                                                            <i class="fas fa-edit"></i>
                                                        </button>
                                                        <?php if ($pt['status'] == 'active'): ?>
                                                            <button class="btn btn-outline-danger" title="Nonaktifkan" onclick="toggleStatus(<?= $pt['id_perusahaan'] ?>, 'inactive')">
                                                                <i class="fas fa-pause"></i>
                                                            </button>
                                                        <?php else: ?>
                                                            <button class="btn btn-outline-success" title="Aktifkan" onclick="toggleStatus(<?= $pt['id_perusahaan'] ?>, 'active')">
                                                                <i class="fas fa-play"></i>
                                                            </button>
                                                        <?php endif; ?>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Activity Sidebar -->
            <div class="col-lg-4">
                <div class="card">
                    <div class="card-header bg-white">
                        <h5 class="card-title mb-0">
                            <i class="fas fa-history me-2"></i>Aktivitas Terbaru
                        </h5>
                    </div>
                    <div class="card-body">
                        <?php if (!empty($activities)): ?>
                            <?php foreach ($activities as $activity): ?>
                                <div class="activity-item">
                                    <div class="fw-bold"><?= htmlspecialchars($activity['no_struk']) ?></div>
                                    <div class="small">
                                        <?= htmlspecialchars($activity['nama_perusahaan']) ?> - 
                                        <?= htmlspecialchars($activity['nama_toko']) ?>
                                    </div>
                                    <div class="text-success fw-bold">
                                        Rp <?= number_format($activity['grand_total'], 0, ',', '.') ?>
                                    </div>
                                    <div class="activity-time">
                                        <i class="fas fa-clock me-1"></i>
                                        <?= date('d M Y H:i', strtotime($activity['tanggal_penjualan'])) ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <p class="text-muted text-center">Tidak ada aktivitas transaksi</p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- JavaScript Libraries -->
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.datatables.net/1.11.5/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/1.11.5/js/dataTables.bootstrap5.min.js"></script>
    
    <script>
    $(document).ready(function() {
        // Initialize DataTable
        const table = $('#perusahaanTable').DataTable({
            language: {
                search: "Cari perusahaan:",
                lengthMenu: "Tampilkan _MENU_ perusahaan per halaman",
                info: "Menampilkan _START_ sampai _END_ dari _TOTAL_ perusahaan",
                infoEmpty: "Menampilkan 0 sampai 0 dari 0 perusahaan",
                paginate: {
                    first: "Pertama",
                    last: "Terakhir",
                    next: "Berikutnya",
                    previous: "Sebelumnya"
                }
            },
            order: [[4, 'desc']], // Sort by registration date
            responsive: true
        });
        
        // Status filter buttons
        $('.filter-btn').click(function() {
            const status = $(this).data('status');
            
            if (status === 'all') {
                table.search('').columns().search('').draw();
            } else {
                table.column(3).search(status).draw();
            }
            
            // Update active button
            $('.filter-btn').removeClass('active');
            $(this).addClass('active');
        });
    });

    function showDetail(id) {
        alert('Detail perusahaan ID: ' + id);
        // Implement detail modal here
    }

    function editPerusahaan(id) {
        alert('Edit perusahaan ID: ' + id);
        // Implement edit modal here
    }

    function toggleStatus(id, newStatus) {
        if (confirm('Apakah Anda yakin ingin mengubah status perusahaan?')) {
            // Implement AJAX status update here
            alert('Status perusahaan ID ' + id + ' diubah menjadi: ' + newStatus);
            location.reload();
        }
    }
    </script>
</body>
</html>
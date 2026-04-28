<?php
// penjualan/pos_api.php
declare(strict_types=1);
require_once '../config/database.php';
checkLogin();
checkRole([3, 4]); // Admin cabang & Kasir

// Pastikan JSON
header('Content-Type: application/json; charset=utf-8');

// Buat error PDO meledak biar jelas
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// Session & defaults
$perusahaan_id = (int)($_SESSION['perusahaan_id'] ?? 0);
$toko_id       = (int)($_SESSION['toko_id'] ?? 0);
if ($perusahaan_id <= 0 || $toko_id <= 0) {
    echo json_encode(['ok' => false, 'error' => 'Sesi tidak valid']); exit;
}

// Default markup kalau barang.persentase_markup kosong/0
$defaultMarkup = 30; // %

$action = $_GET['action'] ?? 'search';
$term   = trim((string)($_GET['term'] ?? ''));
$limit  = max(1, min(50, (int)($_GET['limit'] ?? 20)));

// ✅ PERBAIKAN: Cek rate limiting sederhana
$request_key = md5($action . $term . $perusahaan_id . $toko_id);
if (isset($_SESSION['last_api_request']) && $_SESSION['last_api_request'] === $request_key) {
    // Request sama dalam waktu singkat, return cached response atau error
    echo json_encode(['ok' => false, 'error' => 'Request terlalu cepat']); 
    exit;
}

$_SESSION['last_api_request'] = $request_key;

try {

    // Subquery latest HB per barang (MySQL 8 ROW_NUMBER)
    $latestPriceJoin = "
      LEFT JOIN (
        SELECT id_barang, harga_beli_terakhir FROM (
          SELECT 
            pd.id_barang,
            pd.harga_beli AS harga_beli_terakhir,
            ROW_NUMBER() OVER (
              PARTITION BY pd.id_barang
              ORDER BY p.tanggal_pembelian DESC, pd.id_pembelian_detail DESC
            ) AS rn
          FROM pembelian_detail pd
          JOIN pembelian p ON p.id_pembelian = pd.id_pembelian
          WHERE p.id_perusahaan = :pid
        ) t
        WHERE t.rn = 1
      ) lp ON lp.id_barang = b.id_barang
    ";

    // Kolom harga_jual yang terjamin (master >0 ATAU hitung HB terakhir + markup)
    $priceExpr = "
      CASE 
        WHEN COALESCE(b.harga_jual,0) > 0 THEN b.harga_jual
        WHEN lp.harga_beli_terakhir IS NOT NULL THEN ROUND(
          lp.harga_beli_terakhir * (1 + (CASE 
            WHEN b.persentase_markup IS NULL OR b.persentase_markup = 0 THEN :defmk
            ELSE b.persentase_markup
          END)/100), 0)
        ELSE 0
      END
    ";

    if ($action === 'scan') {
        // EXACT: barcode atau kode_barang
        $sql = "
          SELECT 
            b.id_barang, b.nama_barang, b.kode_barang, b.barcode,
            $priceExpr AS harga_jual,
            s.stok_akhir, sat.nama_satuan,
            COALESCE(b.give_points, 1) as give_points  -- ✅ TAMBAH INI
          FROM barang b
          JOIN stok s      ON s.id_barang = b.id_barang AND s.id_toko = :tid
          JOIN satuan sat  ON sat.id_satuan = b.id_satuan
          $latestPriceJoin
          WHERE b.id_perusahaan = :pid
            AND b.status = 'active'
            AND s.stok_akhir > 0
            AND (b.barcode = :term OR b.kode_barang = :term)
          LIMIT 1
        ";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':pid' => $perusahaan_id,
            ':tid' => $toko_id,
            ':term'=> $term,
            ':defmk' => $defaultMarkup,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        echo json_encode([
            'ok' => true,
            'item' => $row ?: null
        ]);
        exit;
    }

    // Default: LIVE SEARCH by nama/kode/barcode (LIKE)
    $like = '%' . $term . '%';
    $sql = "
      SELECT 
        b.id_barang, b.nama_barang, b.kode_barang, b.barcode,
        $priceExpr AS harga_jual,
        s.stok_akhir, sat.nama_satuan,
        COALESCE(b.give_points, 1) as give_points  -- ✅ TAMBAH INI
      FROM barang b
      JOIN stok s      ON s.id_barang = b.id_barang AND s.id_toko = :tid
      JOIN satuan sat  ON sat.id_satuan = b.id_satuan
      $latestPriceJoin
      WHERE b.id_perusahaan = :pid
        AND b.status = 'active'
        AND s.stok_akhir > 0
        AND (
          b.nama_barang LIKE :q OR
          b.kode_barang LIKE :q OR
          b.barcode     LIKE :q
        )
      ORDER BY b.nama_barang
      LIMIT {$limit}
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':pid' => $perusahaan_id,
        ':tid' => $toko_id,
        ':q'   => $like,
        ':defmk' => $defaultMarkup,
    ]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode([
        'ok' => true,
        'items' => $rows,
        'count' => count($rows)
    ]);
} catch (Throwable $e) {
    error_log("POS API Error: " . $e->getMessage());
    echo json_encode(['ok' => false, 'error' => 'System error: ' . $e->getMessage()]);
}

// ✅ PERBAIKAN: Clear session request data setelah processing
unset($_SESSION['last_api_request']);
?>
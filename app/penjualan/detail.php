<?php
require_once '../config/database.php';
checkLogin();
// Boleh dibuka oleh admin perusahaan/cabang/kasir
checkRole([2,3,4]);

$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

function e($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function rupiah($n){ return 'Rp '.number_format((float)$n, 0, ',', '.'); }

$perusahaan_id = (int)($_SESSION['perusahaan_id'] ?? 0);
$id_penjualan  = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if ($perusahaan_id <= 0 || !$id_penjualan) {
    http_response_code(400);
    exit('Parameter tidak valid.');
}

/** Header penjualan */
$sqlHeader = "
    SELECT p.*,
           t.nama_toko, t.alamat       AS alamat_toko, t.telepon AS telepon_toko,
           COALESCE(m.nama_member,'Umum') AS nama_pelanggan,
           m.kode_member,
           m.level as tipe_member,
           m.diskon_percent,
           m.total_poin,
           mb.nama_metode,
           u.nama_lengkap AS kasir
    FROM penjualan p
    LEFT JOIN toko        t  ON t.id_toko = p.id_toko
    LEFT JOIN members     m ON m.id = p.id_pelanggan
    LEFT JOIN metode_bayar mb ON mb.id_metode_bayar = p.id_metode_bayar
    LEFT JOIN users       u  ON u.id_user = p.created_by
    WHERE p.id_penjualan = ? AND p.id_perusahaan = ?
    LIMIT 1
";
$stmt = $pdo->prepare($sqlHeader);
$stmt->execute([$id_penjualan, $perusahaan_id]);
$penjualan = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$penjualan) {
    http_response_code(404);
    exit('Transaksi tidak ditemukan / bukan milik perusahaan Anda.');
}

/** Detail item */
$sqlDetail = "
    SELECT pd.id_penjualan_detail, pd.id_barang, pd.qty, pd.harga_jual, pd.subtotal,
           b.nama_barang, b.barcode
    FROM penjualan_detail pd
    JOIN barang b ON b.id_barang = pd.id_barang
    WHERE pd.id_penjualan = ?
    ORDER BY pd.id_penjualan_detail
";
$stmt = $pdo->prepare($sqlDetail);
$stmt->execute([$id_penjualan]);
$detail = $stmt->fetchAll(PDO::FETCH_ASSOC);

/** Hitung kembalian / kurang bayar untuk tampilan */
$kembalian     = (float)$penjualan['kembalian'];
$kurangBayar   = 0.0;
$kembalianTeks = rupiah(max(0, $kembalian));
if ($kembalian < 0) {
    $kurangBayar = abs($kembalian);
}

// Auto print setelah halaman load
$auto_print = isset($_GET['print']) && $_GET['print'] === 'auto';
$paper_size = isset($_GET['paper']) ? $_GET['paper'] : 'thermal'; // thermal, a4, a3
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Struk #<?= e($penjualan['no_struk']) ?></title>
    <style>
        /* Reset untuk print */
        * { 
            margin: 0; 
            padding: 0; 
            box-sizing: border-box;
        }
        
        /* Common Styles untuk semua ukuran kertas */
        body { 
            font-family: "Courier New", Courier, monospace; 
            line-height: 1.2;
            background: white;
            color: black;
        }
        
        .struk-container {
            margin: 0 auto;
            padding: 10px;
        }
        
        .header { 
            text-align: center; 
            margin-bottom: 10px;
            padding-bottom: 10px;
            border-bottom: 1px dashed #000;
        }
        
        .header h2 { 
            font-weight: bold;
            text-transform: uppercase;
        }
        
        .info-transaksi {
            margin: 10px 0;
            padding-bottom: 10px;
            border-bottom: 1px dashed #000;
        }
        
        .row {
            display: flex;
            justify-content: space-between;
            margin: 4px 0;
        }
        
        .items {
            margin: 10px 0;
        }
        
        .item {
            margin: 6px 0;
            padding: 4px 0;
        }
        
        .item-name {
            font-weight: bold;
            margin-bottom: 2px;
        }
        
        .item-detail {
            color: #555;
        }
        
        .item-price {
            text-align: right;
            font-weight: bold;
        }
        
        .totals {
            margin: 10px 0;
            padding: 10px 0;
            border-top: 1px dashed #000;
            border-bottom: 1px dashed #000;
        }
        
        .total-row {
            display: flex;
            justify-content: space-between;
            margin: 5px 0;
        }
        
        .grand-total {
            font-weight: bold;
            margin: 8px 0;
        }
        
        .footer {
            text-align: center;
            margin-top: 15px;
            padding-top: 10px;
            border-top: 1px dashed #000;
        }
        
        .text-center { text-align: center; }
        .text-right { text-align: right; }
        .text-bold { font-weight: bold; }
        
        /* STYLES UNTUK THERMAL 80mm */
        <?php if ($paper_size === 'thermal'): ?>
        body { 
            font-size: 12px;
            width: 80mm;
            padding: 5px;
        }
        
        .struk-container {
            width: 100%;
            max-width: 80mm;
        }
        
        .header h2 { 
            font-size: 14px; 
            margin-bottom: 4px;
        }
        
        .header p {
            font-size: 10px;
            margin: 2px 0;
        }
        
        .item-detail {
            font-size: 10px;
        }
        
        .footer {
            font-size: 10px;
        }
        
        /* Print styles untuk thermal */
        @media print {
            @page {
                margin: 0;
                padding: 0;
                size: 80mm auto;
            }
            
            body {
                width: 80mm;
                margin: 0;
                padding: 5px;
                font-size: 12px;
            }
        }
        <?php endif; ?>
        
        /* STYLES UNTUK A4 */
        <?php if ($paper_size === 'a4'): ?>
        body { 
            font-size: 14px;
            width: 210mm; /* Lebar A4 */
            padding: 15mm;
        }
        
        .struk-container {
            width: 100%;
            max-width: 180mm;
        }
        
        .header h2 { 
            font-size: 24px; 
            margin-bottom: 8px;
        }
        
        .header p {
            font-size: 16px;
            margin: 4px 0;
        }
        
        .info-transaksi {
            font-size: 16px;
        }
        
        .item-detail {
            font-size: 14px;
        }
        
        .footer {
            font-size: 14px;
        }
        
        /* Print styles untuk A4 */
        @media print {
            @page {
                margin: 15mm;
                size: A4;
            }
            
            body {
                width: 210mm;
                margin: 0;
                padding: 0;
                font-size: 14px;
            }
            
            .struk-container {
                width: 180mm;
                margin: 0 auto;
            }
        }
        <?php endif; ?>
        
        /* STYLES UNTUK A3 */
        <?php if ($paper_size === 'a3'): ?>
        body { 
            font-size: 16px;
            width: 297mm; /* Lebar A3 */
            padding: 20mm;
        }
        
        .struk-container {
            width: 100%;
            max-width: 257mm;
        }
        
        .header h2 { 
            font-size: 32px; 
            margin-bottom: 12px;
        }
        
        .header p {
            font-size: 20px;
            margin: 6px 0;
        }
        
        .info-transaksi {
            font-size: 18px;
        }
        
        .items {
            margin: 20px 0;
        }
        
        .item {
            margin: 10px 0;
            padding: 8px 0;
            border-bottom: 1px solid #eee;
        }
        
        .item-detail {
            font-size: 16px;
        }
        
        .totals {
            margin: 20px 0;
            padding: 15px;
            background: #f9f9f9;
            border: 2px solid #333;
        }
        
        .footer {
            font-size: 16px;
            margin-top: 25px;
            padding: 15px;
            background: #f0f0f0;
        }
        
        /* Print styles untuk A3 */
        @media print {
            @page {
                margin: 20mm;
                size: A3;
            }
            
            body {
                width: 297mm;
                margin: 0;
                padding: 0;
                font-size: 16px;
            }
            
            .struk-container {
                width: 257mm;
                margin: 0 auto;
            }
        }
        <?php endif; ?>
        
        /* Tombol hanya untuk screen */
        .screen-only {
            display: none;
        }
        
        .paper-selector {
            text-align: center;
            margin: 20px 0;
            padding: 15px;
            background: #f5f5f5;
            border-radius: 8px;
        }
        
        .paper-btn {
            display: inline-block;
            padding: 10px 20px;
            margin: 0 5px;
            background: #6c757d;
            color: white;
            text-decoration: none;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-family: Arial, sans-serif;
        }
        
        .paper-btn.active {
            background: #007bff;
            font-weight: bold;
        }
        
        .paper-btn:hover {
            opacity: 0.8;
        }
        
        /* Print styles - hide everything except struk */
        @media print {
            .screen-only {
                display: none !important;
            }
            
            .paper-selector {
                display: none !important;
            }
            
            /* Hindari page break di tengah struk */
            .struk-container {
                page-break-inside: avoid;
                break-inside: avoid;
            }
        }
        
        /* Styles untuk screen preview */
        @media screen {
            body {
                background: #f0f0f0;
                padding: 20px;
            }
            
            .struk-container {
                background: white;
                padding: 20px;
                border: 1px solid #ccc;
                box-shadow: 0 2px 10px rgba(0,0,0,0.1);
                margin-bottom: 20px;
            }
            
            .screen-only {
                display: block;
            }
            
            .btn {
                display: inline-block;
                padding: 12px 24px;
                margin: 0 10px;
                background: #007bff;
                color: white;
                text-decoration: none;
                border: none;
                border-radius: 4px;
                cursor: pointer;
                font-family: Arial, sans-serif;
                font-size: 16px;
            }
            
            .btn:hover {
                background: #0056b3;
            }
            
            .btn-success {
                background: #28a745;
            }
            
            .btn-success:hover {
                background: #1e7e34;
            }
        }
    </style>
</head>
<body onload="<?= $auto_print ? 'setTimeout(() => window.print(), 500);' : '' ?>">
    <!-- Paper Size Selector -->
    <div class="screen-only paper-selector">
        <h3>Pilih Ukuran Kertas:</h3>
        <a href="?id=<?= $id_penjualan ?>&paper=thermal" class="paper-btn <?= $paper_size === 'thermal' ? 'active' : '' ?>">Thermal 80mm</a>
        <a href="?id=<?= $id_penjualan ?>&paper=a4" class="paper-btn <?= $paper_size === 'a4' ? 'active' : '' ?>">A4</a>
        <a href="?id=<?= $id_penjualan ?>&paper=a3" class="paper-btn <?= $paper_size === 'a3' ? 'active' : '' ?>">A3</a>
    </div>

    <div class="struk-container">
        <!-- Header Toko -->
        <div class="header">
            <h2><?= e($penjualan['nama_toko'] ?? 'TOKO') ?></h2>
            <p><?= e($penjualan['alamat_toko'] ?? '-') ?></p>
            <p>Tel: <?= e($penjualan['telepon_toko'] ?? '-') ?></p>
        </div>

        <!-- Info Transaksi -->
        <div class="info-transaksi">
            <div class="row">
                <div>No Struk: <strong><?= e($penjualan['no_struk']) ?></strong></div>
                <div><?= date('d/m/Y H:i', strtotime($penjualan['tanggal_penjualan'])) ?></div>
            </div>
            <div class="row">
                <div>Kasir: <?= e($penjualan['kasir'] ?? '-') ?></div>
                <div>Pelanggan: <?= e($penjualan['nama_pelanggan']) ?></div>
            </div>
        </div>

        <!-- Daftar Items -->
        <div class="items">
            <?php foreach ($detail as $d): ?>
                <div class="item">
                    <div class="row">
                        <div style="flex: 1;">
                            <div class="item-name"><?= e($d['nama_barang']) ?></div>
                            <?php if (!empty($d['barcode'])): ?>
                                <div class="item-detail">Barcode: <?= e($d['barcode']) ?></div>
                            <?php endif; ?>
                            <div class="item-detail">Harga Satuan: <?= rupiah($d['harga_jual']) ?></div>
                        </div>
                        <div class="text-right" style="min-width: 100px;">
                            <div><?= (int)$d['qty'] ?> x <?= rupiah($d['harga_jual']) ?></div>
                            <div class="item-price"><?= rupiah($d['subtotal']) ?></div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <!-- Total Pembayaran -->
        <div class="totals">
            <div class="total-row">
                <div>Total Barang:</div>
                <div><?= (int)$penjualan['total_barang'] ?> item</div>
            </div>
            <div class="total-row">
                <div>Total Harga:</div>
                <div><?= rupiah($penjualan['total_harga']) ?></div>
            </div>
            
            <?php if ($penjualan['diskon'] > 0): ?>
            <div class="total-row">
                <div>Diskon:</div>
                <div>- <?= rupiah($penjualan['diskon']) ?></div>
            </div>
            <?php endif; ?>
            
            <div class="total-row grand-total">
                <div>GRAND TOTAL:</div>
                <div><?= rupiah($penjualan['grand_total']) ?></div>
            </div>
            
            <div class="total-row">
                <div>Bayar:</div>
                <div><?= rupiah($penjualan['jumlah_bayar']) ?></div>
            </div>

            <?php if ($kembalian >= 0): ?>
                <div class="total-row text-bold">
                    <div>Kembali:</div>
                    <div><?= $kembalianTeks ?></div>
                </div>
            <?php else: ?>
                <div class="total-row text-bold">
                    <div style="color: #dc2626">Kurang Bayar:</div>
                    <div style="color: #dc2626"><?= rupiah($kurangBayar) ?></div>
                </div>
            <?php endif; ?>
        </div>

        <!-- Footer -->
        <div class="footer">
            <div class="text-bold">Metode Bayar: <?= e($penjualan['nama_metode'] ?? 'Tunai') ?></div>
            <div style="margin: 10px 0;">Terima kasih atas kunjungan Anda</div>
            <div>Barang yang sudah dibeli tidak dapat ditukar/dikembalikan</div>
        </div>
    </div>

    <!-- Tombol hanya tampil di screen -->
    <div class="screen-only" style="text-align: center; margin-top: 20px;">
        <button class="btn" onclick="cetakLangsung()">🖨️ CETAK STRUK</button>
        <a class="btn btn-success" href="../dashboard.php">🏠 KEMBALI KE DASHBOARD</a>
        <button class="btn" onclick="cetakOtomatis()">🔄 AUTO PRINT</button>
    </div>

    <script>
    function cetakLangsung() {
        // Sembunyikan tombol sebelum print
        document.querySelector('.screen-only').style.display = 'none';
        
        // Print langsung tanpa dialog
        window.print();
        
        // Kembalikan tombol setelah 2 detik
        setTimeout(() => {
            document.querySelector('.screen-only').style.display = 'block';
        }, 2000);
    }

    function cetakOtomatis() {
        // Redirect dengan parameter auto print
        const url = new URL(window.location.href);
        url.searchParams.set('print', 'auto');
        window.location.href = url.toString();
    }

    // Auto print jika parameter print=auto
    <?php if ($auto_print): ?>
    setTimeout(() => {
        window.print();
    }, 1000);
    <?php endif; ?>

    // Event setelah print selesai
    window.addEventListener('afterprint', function(event) {
        console.log('Print selesai');
    });
    </script>
</body>
</html>
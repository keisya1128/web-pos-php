<?php
require_once '../config/database.php';

echo "<h2>Debug Perusahaan</h2>";

try {
    // Test koneksi
    echo "✅ Koneksi database berhasil<br>";
    
    // Check tabel perusahaan
    $stmt = $pdo->query("SHOW TABLES LIKE 'perusahaan'");
    $tableExists = $stmt->fetch();
    
    if (!$tableExists) {
        echo "❌ Tabel 'perusahaan' tidak ada!<br>";
        echo "Membuat tabel...<br>";
        
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS perusahaan (
                id_perusahaan INT AUTO_INCREMENT PRIMARY KEY,
                kode_perusahaan VARCHAR(20) UNIQUE NOT NULL,
                nama_perusahaan VARCHAR(255) NOT NULL,
                alamat TEXT,
                telepon VARCHAR(20),
                email VARCHAR(100),
                status_enum ENUM('active', 'inactive') DEFAULT 'active',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        echo "✅ Tabel 'perusahaan' dibuat<br>";
    } else {
        echo "✅ Tabel 'perusahaan' ada<br>";
    }
    
    // Test insert data
    echo "<h3>Test Insert Data:</h3>";
    $testKode = 'TEST-' . time();
    
    $stmt = $pdo->prepare("
        INSERT INTO perusahaan (kode_perusahaan, nama_perusahaan, alamat, telepon, email, status_enum) 
        VALUES (?, ?, ?, ?, ?, ?)
    ");
    
    $result = $stmt->execute([
        $testKode,
        'Perusahaan Test',
        'Alamat Test',
        '08123456789',
        'test@example.com',
        'active'
    ]);
    
    if ($result) {
        echo "✅ Data test berhasil disimpan (Kode: $testKode)<br>";
    } else {
        echo "❌ Gagal menyimpan data test<br>";
    }
    
    // Tampilkan semua data
    echo "<h3>Data di tabel perusahaan:</h3>";
    $data = $pdo->query("SELECT * FROM perusahaan ORDER BY id_perusahaan DESC")->fetchAll(PDO::FETCH_ASSOC);
    
    if (empty($data)) {
        echo "❌ Tidak ada data di tabel<br>";
    } else {
        echo "<table border='1' cellpadding='8'>";
        echo "<tr><th>ID</th><th>Kode</th><th>Nama</th><th>Telepon</th><th>Email</th><th>Status</th></tr>";
        foreach ($data as $row) {
            echo "<tr>";
            echo "<td>{$row['id_perusahaan']}</td>";
            echo "<td>{$row['kode_perusahaan']}</td>";
            echo "<td>{$row['nama_perusahaan']}</td>";
            echo "<td>{$row['telepon']}</td>";
            echo "<td>{$row['email']}</td>";
            echo "<td>{$row['status_enum']}</td>";
            echo "</tr>";
        }
        echo "</table>";
    }
    
} catch (Exception $e) {
    echo "❌ Error: " . $e->getMessage() . "<br>";
}
?>
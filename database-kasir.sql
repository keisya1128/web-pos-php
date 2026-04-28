-- phpMyAdmin SQL Dump
-- version 4.8.5
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Nov 09, 2025 at 07:20 AM
-- Server version: 10.1.38-MariaDB
-- PHP Version: 7.3.2

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET AUTOCOMMIT = 0;
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `database-kasir`
--

-- --------------------------------------------------------

--
-- Table structure for table `audit_log`
--

CREATE TABLE `audit_log` (
  `id_log` int(11) NOT NULL,
  `id_perusahaan` int(11) DEFAULT NULL,
  `id_user` int(11) NOT NULL,
  `action` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `table_name` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `record_id` int(11) DEFAULT NULL,
  `description` text COLLATE utf8mb4_unicode_ci,
  `ip_address` varchar(45) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `user_agent` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `barang`
--

CREATE TABLE `barang` (
  `id_barang` int(11) NOT NULL,
  `id_perusahaan` int(11) NOT NULL,
  `id_toko` int(11) DEFAULT NULL,
  `id_supplier` int(11) NOT NULL,
  `id_satuan` int(11) NOT NULL,
  `id_kategori` int(11) DEFAULT NULL,
  `id_kelompok` int(11) DEFAULT NULL,
  `kode_barang` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `barcode` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `nama_barang` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `deskripsi` text COLLATE utf8mb4_unicode_ci,
  `harga_beli` decimal(15,2) NOT NULL DEFAULT '0.00',
  `persentase_markup` decimal(5,2) NOT NULL DEFAULT '0.00',
  `harga_jual` decimal(15,2) NOT NULL DEFAULT '0.00',
  `minimal_stok` int(11) DEFAULT '0',
  `status` enum('active','inactive') COLLATE utf8mb4_unicode_ci DEFAULT 'active',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `barang`
--

INSERT INTO `barang` (`id_barang`, `id_perusahaan`, `id_toko`, `id_supplier`, `id_satuan`, `id_kategori`, `id_kelompok`, `kode_barang`, `barcode`, `nama_barang`, `deskripsi`, `harga_beli`, `persentase_markup`, `harga_jual`, `minimal_stok`, `status`, `created_at`, `updated_at`) VALUES
(1, 17, NULL, 6, 2, 5, 1, 'BRG-001', '100001', 'Minyak Goreng Sunco 2L', NULL, '36000.00', '30.00', '46800.00', 0, 'active', '2025-10-17 11:34:48', '2025-10-17 13:54:59'),
(2, 17, NULL, 7, 3, 3, 2, 'BRG-002', '100002', 'Teh Pucuk Botol 350ml', NULL, '4000.00', '30.00', '5200.00', 0, 'active', '2025-10-17 11:35:31', '2025-10-17 13:56:54'),
(3, 17, NULL, 6, 4, 2, 3, 'BRG-003', '100003', 'Royco Ayam 8gr', NULL, '1000.00', '30.00', '1300.00', 0, 'active', '2025-10-17 12:42:11', '2025-10-17 12:46:34'),
(4, 17, NULL, 7, 5, NULL, 3, 'BRG-004', '100004', 'Beras Pandan Wangi', NULL, '13000.00', '30.00', '16900.00', 0, 'active', '2025-10-17 12:43:19', '2025-10-17 13:56:54'),
(7, 18, 6, 8, 7, 10, 4, 'BRG-001', 'PRSH-005-1017213825', 'beras ramos', NULL, '13000.00', '30.00', '16900.00', 0, 'active', '2025-10-17 14:38:25', '2025-10-20 16:20:18'),
(10, 18, 6, 9, 9, 11, 6, 'BRG-002', 'PRSH-005-1017213911', 'Royco Ayam 8gr', NULL, '1500.00', '30.00', '1950.00', 0, 'active', '2025-10-17 14:39:11', '2025-10-20 16:20:41'),
(13, 18, 6, 8, 10, 12, 5, 'BRG-003', 'PRSH-005-1017214025', 'Aqua Boto; 600ml', NULL, '3000.00', '30.00', '3900.00', 0, 'active', '2025-10-17 14:40:25', '2025-10-20 16:16:26'),
(16, 18, 6, 9, 8, 9, 4, 'BRG-004', 'PRSH-005-1017214109', 'minyak goreng bimoli 1L', NULL, '18000.00', '30.00', '23400.00', 0, 'active', '2025-10-17 14:41:09', '2025-10-20 16:21:02'),
(31, 18, 9, 9, 13, 6, 13, 'BRG-001', '010001', 'beras ramos', NULL, '17500.00', '30.00', '22750.00', 0, 'active', '2025-10-20 14:29:14', '2025-11-09 04:32:13'),
(32, 18, 9, 8, 11, 5, 11, 'BRG-002', '010002', 'Aqua botol 600ml', NULL, '3550.00', '30.00', '4615.00', 0, 'active', '2025-10-20 17:06:40', '2025-11-09 04:31:15'),
(33, 18, 6, 8, 10, 12, 5, 'BRG-005', '010003', 'air vit 600ml', NULL, '0.00', '30.00', '0.00', 0, 'active', '2025-10-21 06:15:23', '2025-10-21 06:15:23'),
(34, 18, 6, 10, 9, 11, 6, 'BRG-006', '010004', 'ladaku', NULL, '0.00', '30.00', '0.00', 0, 'active', '2025-11-06 11:07:39', '2025-11-06 11:07:39'),
(35, 18, 9, 10, 12, 8, 12, 'BRG-003', '010005', 'sajiku bumbu nasi goreng', NULL, '2550.00', '30.00', '3315.00', 0, 'active', '2025-11-06 12:05:10', '2025-11-09 04:31:40');

--
-- Triggers `barang`
--
DELIMITER $$
CREATE TRIGGER `before_barang_insert` BEFORE INSERT ON `barang` FOR EACH ROW BEGIN
    DECLARE company_code VARCHAR(10);
    DECLARE timestamp_code VARCHAR(20);

    -- Ambil kode perusahaan
    SELECT kode_perusahaan INTO company_code
    FROM perusahaan WHERE id_perusahaan = NEW.id_perusahaan;

    -- Generate timestamp unik (yyyyMMddHHmmss... tanpa 4 char awal agar lebih pendek)
    SET timestamp_code = REPLACE(REPLACE(REPLACE(NOW(), ' ', ''), ':', ''), '-', '');
    SET timestamp_code = SUBSTRING(timestamp_code, 5);

    -- Generate barcode unik bila kosong
    IF NEW.barcode IS NULL OR NEW.barcode = '' THEN
        SET NEW.barcode = CONCAT(company_code, '-', timestamp_code);
    END IF;

    -- Auto-calc harga jual bila persentase_markup > 0
    IF NEW.persentase_markup > 0 AND NEW.harga_beli > 0 THEN
        SET NEW.harga_jual = NEW.harga_beli * (1 + (NEW.persentase_markup / 100));
    END IF;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `jenis_transaksi`
--

CREATE TABLE `jenis_transaksi` (
  `id_jenis_transaksi` int(11) NOT NULL,
  `id_perusahaan` int(11) NOT NULL,
  `nama_jenis` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `deskripsi` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `kategori`
--

CREATE TABLE `kategori` (
  `id_kategori` int(11) NOT NULL,
  `id_perusahaan` int(11) NOT NULL,
  `id_toko` int(11) DEFAULT NULL,
  `nama_kategori` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `deskripsi` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `kategori`
--

INSERT INTO `kategori` (`id_kategori`, `id_perusahaan`, `id_toko`, `nama_kategori`, `deskripsi`, `created_at`) VALUES
(5, 18, 9, 'air mineral', NULL, '2025-10-20 16:03:47'),
(6, 18, 9, 'beras', NULL, '2025-10-20 16:05:36'),
(7, 18, 9, 'minyak goreng', NULL, '2025-10-20 16:05:45'),
(8, 18, 9, 'penyedap', NULL, '2025-10-20 16:05:55'),
(9, 18, 6, 'minyak goreng', NULL, '2025-10-20 16:07:52'),
(10, 18, 6, 'beras', NULL, '2025-10-20 16:08:01'),
(11, 18, 6, 'penyedap rasa', NULL, '2025-10-20 16:08:09'),
(12, 18, 6, 'air mineral', NULL, '2025-10-20 16:08:23');

-- --------------------------------------------------------

--
-- Table structure for table `kelompok`
--

CREATE TABLE `kelompok` (
  `id_kelompok` int(11) NOT NULL,
  `id_perusahaan` int(11) NOT NULL,
  `id_toko` int(11) DEFAULT NULL,
  `nama_kelompok` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `deskripsi` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `kelompok`
--

INSERT INTO `kelompok` (`id_kelompok`, `id_perusahaan`, `id_toko`, `nama_kelompok`, `deskripsi`, `created_at`) VALUES
(1, 17, NULL, 'Sembako', NULL, '2025-10-17 11:26:58'),
(2, 17, NULL, 'Minuman', NULL, '2025-10-17 11:27:19'),
(3, 17, NULL, 'Bumbu & Masakan', NULL, '2025-10-17 11:27:37'),
(4, 18, 6, 'sembako', NULL, '2025-10-17 14:32:05'),
(5, 18, 6, 'minuman', NULL, '2025-10-17 14:32:20'),
(6, 18, 6, 'bumbu dapur', NULL, '2025-10-17 14:32:38'),
(7, 18, NULL, 'sembako', NULL, '2025-10-20 15:40:56'),
(8, 18, NULL, 'minuman', NULL, '2025-10-20 15:41:07'),
(9, 18, NULL, 'bumbu dapur', NULL, '2025-10-20 15:41:17'),
(11, 18, 9, 'minuman', NULL, '2025-10-20 16:03:36'),
(12, 18, 9, 'bumbu dapur', NULL, '2025-10-20 16:04:49'),
(13, 18, 9, 'sembako', NULL, '2025-10-20 16:05:04');

-- --------------------------------------------------------

--
-- Table structure for table `kel_pelanggan`
--

CREATE TABLE `kel_pelanggan` (
  `id_kel_pelanggan` int(11) NOT NULL,
  `id_perusahaan` int(11) NOT NULL,
  `nama_kelompok` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `diskon` decimal(5,2) DEFAULT '0.00',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `kel_pelanggan`
--

INSERT INTO `kel_pelanggan` (`id_kel_pelanggan`, `id_perusahaan`, `nama_kelompok`, `diskon`, `created_at`) VALUES
(1, 1, 'REGULER', '0.00', '2025-10-02 03:13:25'),
(2, 1, 'SILVER', '5.00', '2025-10-02 03:13:25'),
(3, 1, 'GOLD', '10.00', '2025-10-02 03:13:25'),
(4, 1, 'PLATINUM', '15.00', '2025-10-02 03:13:25'),
(5, 2, 'REGULER', '0.00', '2025-10-02 03:13:25'),
(6, 2, 'MEMBER', '8.00', '2025-10-02 03:13:25');

-- --------------------------------------------------------

--
-- Table structure for table `level`
--

CREATE TABLE `level` (
  `id_level` int(11) NOT NULL,
  `nama_level` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `deskripsi` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `level`
--

INSERT INTO `level` (`id_level`, `nama_level`, `deskripsi`, `created_at`) VALUES
(1, 'super_admin', 'Super Administrator - Akses penuh seluruh sistem', '2025-10-02 03:13:25'),
(2, 'admin_perusahaan', 'Admin Perusahaan - Mengelola perusahaan dan cabang', '2025-10-02 03:13:25'),
(3, 'admin_cabang', 'Admin Cabang - Mengelola cabang tertentu', '2025-10-02 03:13:25'),
(4, 'kasir', 'Kasir - Melakukan transaksi penjualan', '2025-10-02 03:13:25');

-- --------------------------------------------------------

--
-- Table structure for table `members`
--

CREATE TABLE `members` (
  `id` int(11) NOT NULL,
  `id_toko` int(11) NOT NULL,
  `kode_member` varchar(20) NOT NULL,
  `nama_member` varchar(100) NOT NULL,
  `no_telepon` varchar(15) DEFAULT NULL,
  `email` varchar(100) DEFAULT NULL,
  `alamat` text,
  `level` enum('bronze','silver','gold','platinum') DEFAULT 'bronze',
  `total_poin` int(11) DEFAULT '0',
  `diskon_percent` decimal(5,2) DEFAULT '2.00',
  `bergabung_sejak` date DEFAULT NULL,
  `status` enum('active','inactive') DEFAULT 'active',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

--
-- Dumping data for table `members`
--

INSERT INTO `members` (`id`, `id_toko`, `kode_member`, `nama_member`, `no_telepon`, `email`, `alamat`, `level`, `total_poin`, `diskon_percent`, `bergabung_sejak`, `status`, `created_at`, `updated_at`) VALUES
(1, 9, 'MEM-001', 'Ahmad Santoso', '081234567890', 'ahmad@email.com', NULL, 'gold', 5250, '7.00', '2024-01-15', 'active', '2025-10-20 17:16:51', '2025-10-20 17:55:26'),
(2, 9, 'MEM-002', 'Siti Rahayu', '081298765432', 'siti@email.com', NULL, 'silver', 1200, '4.00', '2024-02-20', 'active', '2025-10-20 17:16:51', '2025-10-20 17:55:34'),
(3, 9, 'MEM-003', 'Budi Prasetyo', '081112223344', 'budi@email.com', NULL, 'bronze', 450, '2.00', '2024-03-10', 'active', '2025-10-20 17:16:51', '2025-10-20 17:55:41'),
(4, 9, 'MEM-004', 'Maria Wijaya', '081334455667', 'maria@email.com', NULL, 'platinum', 12800, '10.00', '2024-04-05', 'active', '2025-10-20 17:16:51', '2025-10-20 17:55:48'),
(5, 9, 'MEM-005', 'Elina Karimova', '081234567890', 'winter@gmail.com', 'JL . Cinta bertepuk sebelah tangan\r\n', 'silver', 148, '4.00', '2025-10-21', 'active', '2025-10-21 01:28:44', '2025-11-06 14:38:04'),
(6, 9, 'MEM-006', 'intan dwi', '080987654321', 'intan79@gmail.com', 'JL . Randegan', 'silver', 144, '4.00', '2025-10-21', 'active', '2025-10-21 02:44:46', '2025-11-09 06:16:45'),
(7, 9, 'MEM-007', 'amelia', '083412567834', 'amelia@gmail.com', '', 'bronze', 0, '2.00', '2025-10-21', 'inactive', '2025-10-21 04:06:24', '2025-10-21 04:06:29');

--
-- Triggers `members`
--
DELIMITER $$
CREATE TRIGGER `update_member_level` BEFORE UPDATE ON `members` FOR EACH ROW BEGIN
    IF NEW.total_poin >= 500 THEN
        SET NEW.level = 'platinum', NEW.diskon_percent = 10.00;
    ELSEIF NEW.total_poin >= 200 THEN
        SET NEW.level = 'gold', NEW.diskon_percent = 7.00;
    ELSEIF NEW.total_poin >= 50 THEN
        SET NEW.level = 'silver', NEW.diskon_percent = 4.00;
    ELSE
        SET NEW.level = 'bronze', NEW.diskon_percent = 2.00;
    END IF;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `member_transactions`
--

CREATE TABLE `member_transactions` (
  `id` int(11) NOT NULL,
  `member_id` int(11) DEFAULT NULL,
  `transaction_id` int(11) DEFAULT NULL,
  `poin_earned` int(11) DEFAULT NULL,
  `poin_redeemed` int(11) DEFAULT NULL,
  `total_poin_after` int(11) DEFAULT NULL,
  `transaction_date` timestamp NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

--
-- Dumping data for table `member_transactions`
--

INSERT INTO `member_transactions` (`id`, `member_id`, `transaction_id`, `poin_earned`, `poin_redeemed`, `total_poin_after`, `transaction_date`) VALUES
(1, 5, 19, 20, 0, 120, '2025-10-21 04:07:14'),
(2, 5, 26, 28, 0, 148, '2025-11-06 14:38:04'),
(3, 6, 27, 3, 0, 3, '2025-11-06 14:39:06'),
(4, 6, 28, 17, 0, 20, '2025-11-06 14:56:27'),
(5, 6, 29, 2, 0, 22, '2025-11-06 15:15:30'),
(6, 6, 31, 6, 0, 28, '2025-11-08 11:30:47'),
(7, 6, 33, 6, 0, 34, '2025-11-08 12:16:14'),
(8, 6, 34, 17, 0, 51, '2025-11-08 12:32:15'),
(9, 6, 35, 28, 0, 79, '2025-11-08 12:33:20'),
(10, 6, 36, 30, 0, 109, '2025-11-09 04:52:52'),
(11, 6, 37, 35, 0, 144, '2025-11-09 06:16:45');

-- --------------------------------------------------------

--
-- Table structure for table `metode_bayar`
--

CREATE TABLE `metode_bayar` (
  `id_metode_bayar` int(11) NOT NULL,
  `id_perusahaan` int(11) NOT NULL,
  `nama_metode` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `jenis` enum('cash','transfer','qris','debit') COLLATE utf8mb4_unicode_ci NOT NULL,
  `nama_rekening` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `no_rekening` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `bank` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `logo` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` enum('active','inactive') COLLATE utf8mb4_unicode_ci DEFAULT 'active',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `metode_bayar`
--

INSERT INTO `metode_bayar` (`id_metode_bayar`, `id_perusahaan`, `nama_metode`, `jenis`, `nama_rekening`, `no_rekening`, `bank`, `logo`, `status`, `created_at`, `updated_at`) VALUES
(1, 11, 'Tunai', 'cash', NULL, NULL, NULL, NULL, 'active', '2025-10-17 13:21:57', '2025-10-17 13:21:57'),
(2, 11, 'Transfer BCA', 'transfer', 'PT LEZAT', '1111111111', 'BCA', NULL, 'active', '2025-10-17 13:21:57', '2025-10-17 13:21:57'),
(3, 11, 'QRIS', 'qris', NULL, NULL, NULL, NULL, 'active', '2025-10-17 13:21:57', '2025-10-17 13:21:57'),
(4, 12, 'Tunai', 'cash', NULL, NULL, NULL, NULL, 'active', '2025-10-17 13:21:57', '2025-10-17 13:21:57'),
(5, 12, 'Transfer BNI', 'transfer', 'PT BERKAH', '2222222222', 'BNI', NULL, 'active', '2025-10-17 13:21:57', '2025-10-17 13:21:57'),
(6, 12, 'QRIS', 'qris', NULL, NULL, NULL, NULL, 'active', '2025-10-17 13:21:57', '2025-10-17 13:21:57'),
(7, 15, 'Tunai', 'cash', NULL, NULL, NULL, NULL, 'active', '2025-10-17 13:21:57', '2025-10-17 13:21:57'),
(8, 15, 'Transfer Mandiri', 'transfer', 'PT JAYA', '3333333333', 'Mandiri', NULL, 'active', '2025-10-17 13:21:57', '2025-10-17 13:21:57'),
(9, 15, 'QRIS', 'qris', NULL, NULL, NULL, NULL, 'active', '2025-10-17 13:21:57', '2025-10-17 13:21:57'),
(10, 17, 'Tunai', 'cash', NULL, NULL, NULL, NULL, 'active', '2025-10-17 13:21:57', '2025-10-17 13:21:57'),
(11, 17, 'Transfer BRI', 'transfer', 'PT CAPONTA', '4444444444', 'BRI', NULL, 'active', '2025-10-17 13:21:57', '2025-10-17 13:21:57'),
(12, 17, 'QRIS', 'qris', NULL, NULL, NULL, NULL, 'active', '2025-10-17 13:21:57', '2025-10-17 13:21:57'),
(13, 18, 'Tunai', 'cash', NULL, NULL, NULL, NULL, 'active', '2025-10-17 14:49:30', '2025-10-17 14:49:30'),
(15, 18, 'QRIS', 'qris', NULL, NULL, NULL, NULL, 'active', '2025-10-17 14:49:30', '2025-10-17 14:49:30'),
(16, 10, 'tunai', 'cash', '', '', '', NULL, 'active', '2025-10-18 06:17:49', '2025-10-18 06:17:49');

-- --------------------------------------------------------

--
-- Table structure for table `pelanggan`
--

CREATE TABLE `pelanggan` (
  `id_pelanggan` int(11) NOT NULL,
  `id_perusahaan` int(11) NOT NULL,
  `id_kel_pelanggan` int(11) DEFAULT NULL,
  `kode_pelanggan` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `nama_pelanggan` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `alamat` text COLLATE utf8mb4_unicode_ci,
  `telepon` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `email` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `poin` int(11) DEFAULT '0',
  `total_poin` int(11) DEFAULT '0',
  `level_pelanggan` enum('Regular','Silver','Gold','Platinum') COLLATE utf8mb4_unicode_ci DEFAULT 'Regular',
  `total_belanja` decimal(15,2) DEFAULT '0.00',
  `status` enum('active','inactive') COLLATE utf8mb4_unicode_ci DEFAULT 'active',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `pelanggan`
--

INSERT INTO `pelanggan` (`id_pelanggan`, `id_perusahaan`, `id_kel_pelanggan`, `kode_pelanggan`, `nama_pelanggan`, `alamat`, `telepon`, `email`, `poin`, `total_poin`, `level_pelanggan`, `total_belanja`, `status`, `created_at`, `updated_at`) VALUES
(1, 1, 1, 'C1-0001', 'Bapak Andi', NULL, '081234567890', NULL, 0, 0, 'Regular', '0.00', 'active', '2025-10-02 06:41:58', '2025-10-02 06:41:58'),
(2, 2, 5, 'C2-0001', 'Ibu Sari', NULL, '081298765432', NULL, 0, 0, 'Regular', '0.00', 'active', '2025-10-02 06:41:58', '2025-10-02 06:41:58'),
(4, 2, 5, 'UMUM', 'Pelanggan Umum', NULL, NULL, NULL, 0, 0, 'Regular', '0.00', 'active', '2025-10-02 06:52:15', '2025-10-02 06:52:15');

-- --------------------------------------------------------

--
-- Table structure for table `pembelian`
--

CREATE TABLE `pembelian` (
  `id_pembelian` int(11) NOT NULL,
  `id_perusahaan` int(11) NOT NULL,
  `id_toko` int(11) NOT NULL,
  `id_supplier` int(11) NOT NULL,
  `no_faktur` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `tanggal_pembelian` date NOT NULL,
  `total_barang` int(11) DEFAULT '0',
  `total_harga` decimal(15,2) DEFAULT '0.00',
  `status` enum('draft','completed','cancelled') COLLATE utf8mb4_unicode_ci DEFAULT 'draft',
  `catatan` text COLLATE utf8mb4_unicode_ci,
  `created_by` int(11) NOT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `pembelian`
--

INSERT INTO `pembelian` (`id_pembelian`, `id_perusahaan`, `id_toko`, `id_supplier`, `no_faktur`, `tanggal_pembelian`, `total_barang`, `total_harga`, `status`, `catatan`, `created_by`, `created_at`, `updated_at`) VALUES
(1, 17, 5, 6, 'FAK-20251017-0001', '2025-10-17', 22, '372000.00', 'completed', NULL, 42, '2025-10-17 13:54:59', '2025-10-17 13:54:59'),
(2, 17, 5, 7, 'FAK-20251017-0002', '2025-10-17', 11, '134000.00', 'completed', NULL, 42, '2025-10-17 13:56:54', '2025-10-17 13:56:54'),
(3, 18, 6, 8, 'FAK-20251017-0001', '2025-10-17', 10, '30000.00', 'completed', NULL, 45, '2025-10-17 14:42:02', '2025-10-17 14:42:02'),
(4, 18, 6, 8, 'FAK-20251017-0002', '2025-10-17', 10, '130000.00', 'completed', NULL, 45, '2025-10-17 14:42:40', '2025-10-17 14:42:40'),
(5, 18, 6, 9, 'FAK-20251017-0003', '2025-10-17', 6, '108000.00', 'completed', NULL, 45, '2025-10-17 14:43:20', '2025-10-17 14:43:20'),
(6, 18, 6, 9, 'FAK-20251017-0004', '2025-10-17', 12, '12000.00', 'completed', NULL, 45, '2025-10-17 14:43:40', '2025-10-17 14:43:40'),
(7, 18, 6, 9, 'FAK-20251019-0001', '2025-10-19', 5, '10000.00', 'completed', NULL, 45, '2025-10-19 07:00:34', '2025-10-19 07:00:34'),
(8, 18, 6, 9, 'FAK-20251019-0002', '2025-10-19', 2, '3000.00', 'completed', NULL, 45, '2025-10-19 07:03:28', '2025-10-19 07:03:28'),
(9, 18, 6, 9, 'FAK-20251019-0003', '2025-10-19', 1, '18000.00', 'completed', NULL, 45, '2025-10-19 07:25:35', '2025-10-19 07:25:35'),
(10, 18, 6, 9, 'FAK-20251020-0001', '2025-10-20', 5, '90000.00', 'completed', NULL, 45, '2025-10-20 12:49:54', '2025-10-20 12:49:54'),
(11, 18, 9, 9, 'FAK-20251020-0002', '2025-10-20', 10, '140000.00', 'completed', NULL, 50, '2025-10-20 14:44:00', '2025-10-20 14:44:00'),
(12, 18, 9, 8, 'FAK-20251020-0003', '2025-10-20', 10, '30000.00', 'completed', NULL, 50, '2025-10-20 17:07:09', '2025-10-20 17:07:09'),
(13, 18, 9, 9, 'FAK-20251021-0001', '2025-10-21', 8, '112000.00', 'completed', NULL, 50, '2025-10-21 02:45:37', '2025-10-21 02:45:37'),
(14, 18, 9, 8, 'FAK-20251021-0002', '2025-10-21', 8, '24000.00', 'completed', NULL, 50, '2025-10-21 02:45:50', '2025-10-21 02:45:50'),
(15, 18, 6, 8, 'FAK-20251021-0003', '2025-10-21', 2, '6000.00', 'completed', NULL, 45, '2025-10-21 06:16:37', '2025-10-21 06:16:37'),
(16, 18, 9, 10, 'FAK-20251106-0001', '2025-11-06', 10, '20000.00', 'completed', NULL, 50, '2025-11-06 12:06:21', '2025-11-06 12:06:21'),
(17, 18, 9, 8, 'FAK-20251106-0002', '2025-11-06', 10, '30000.00', 'completed', NULL, 50, '2025-11-06 14:19:39', '2025-11-06 14:19:39'),
(18, 18, 9, 9, 'FAK-20251106-0003', '2025-11-06', 10, '140000.00', 'completed', NULL, 50, '2025-11-06 14:20:01', '2025-11-06 14:20:01'),
(19, 18, 9, 9, 'FAK-20251108-0001', '2025-11-08', 5, '70000.00', 'completed', NULL, 50, '2025-11-08 08:22:52', '2025-11-08 08:22:52'),
(20, 18, 9, 10, 'FAK-20251108-0002', '2025-11-08', 4, '8000.00', 'completed', NULL, 50, '2025-11-08 08:23:14', '2025-11-08 08:23:14'),
(21, 18, 9, 8, 'FAK-20251108-0003', '2025-11-08', 6, '18000.00', 'completed', NULL, 50, '2025-11-08 08:23:23', '2025-11-08 08:23:23'),
(22, 18, 9, 8, 'FAK-20251109-0001', '2025-11-09', 2, '7000.00', 'completed', NULL, 50, '2025-11-09 03:18:36', '2025-11-09 03:18:36'),
(23, 18, 9, 10, 'FAK-20251109-0002', '2025-11-09', 1, '2500.00', 'completed', NULL, 50, '2025-11-09 03:18:54', '2025-11-09 03:18:54'),
(24, 18, 9, 9, 'FAK-20251109-0003', '2025-11-09', 5, '85000.00', 'completed', NULL, 50, '2025-11-09 03:19:23', '2025-11-09 03:19:23'),
(25, 18, 9, 8, 'FAK-20251109-0004', '2025-11-09', 3, '10650.00', 'completed', NULL, 50, '2025-11-09 04:31:15', '2025-11-09 04:31:15'),
(26, 18, 9, 10, 'FAK-20251109-0005', '2025-11-09', 5, '12750.00', 'completed', NULL, 50, '2025-11-09 04:31:40', '2025-11-09 04:31:40'),
(27, 18, 9, 9, 'FAK-20251109-0006', '2025-11-09', 1, '17500.00', 'completed', NULL, 50, '2025-11-09 04:32:13', '2025-11-09 04:32:13');

-- --------------------------------------------------------

--
-- Table structure for table `pembelian_detail`
--

CREATE TABLE `pembelian_detail` (
  `id_pembelian_detail` int(11) NOT NULL,
  `id_pembelian` int(11) NOT NULL,
  `id_barang` int(11) NOT NULL,
  `qty` int(11) NOT NULL,
  `harga_beli` decimal(15,2) NOT NULL,
  `subtotal` decimal(15,2) NOT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `pembelian_detail`
--

INSERT INTO `pembelian_detail` (`id_pembelian_detail`, `id_pembelian`, `id_barang`, `qty`, `harga_beli`, `subtotal`, `created_at`) VALUES
(1, 1, 1, 10, '36000.00', '360000.00', '2025-10-17 13:54:59'),
(2, 1, 3, 12, '1000.00', '12000.00', '2025-10-17 13:54:59'),
(3, 2, 4, 10, '13000.00', '130000.00', '2025-10-17 13:56:54'),
(4, 2, 2, 1, '4000.00', '4000.00', '2025-10-17 13:56:54'),
(5, 3, 13, 10, '3000.00', '30000.00', '2025-10-17 14:42:02'),
(6, 4, 7, 10, '13000.00', '130000.00', '2025-10-17 14:42:40'),
(7, 5, 16, 6, '18000.00', '108000.00', '2025-10-17 14:43:20'),
(8, 6, 10, 12, '1000.00', '12000.00', '2025-10-17 14:43:40'),
(9, 7, 10, 5, '2000.00', '10000.00', '2025-10-19 07:00:34'),
(10, 8, 10, 2, '1500.00', '3000.00', '2025-10-19 07:03:28'),
(11, 9, 16, 1, '18000.00', '18000.00', '2025-10-19 07:25:35'),
(12, 10, 16, 5, '18000.00', '90000.00', '2025-10-20 12:49:54'),
(13, 11, 31, 10, '14000.00', '140000.00', '2025-10-20 14:44:00'),
(14, 12, 32, 10, '3000.00', '30000.00', '2025-10-20 17:07:09'),
(15, 13, 31, 8, '14000.00', '112000.00', '2025-10-21 02:45:37'),
(16, 14, 32, 8, '3000.00', '24000.00', '2025-10-21 02:45:50'),
(17, 15, 13, 2, '3000.00', '6000.00', '2025-10-21 06:16:37'),
(18, 16, 35, 10, '2000.00', '20000.00', '2025-11-06 12:06:21'),
(19, 17, 32, 10, '3000.00', '30000.00', '2025-11-06 14:19:39'),
(20, 18, 31, 10, '14000.00', '140000.00', '2025-11-06 14:20:01'),
(21, 19, 31, 5, '14000.00', '70000.00', '2025-11-08 08:22:52'),
(22, 20, 35, 4, '2000.00', '8000.00', '2025-11-08 08:23:14'),
(23, 21, 32, 6, '3000.00', '18000.00', '2025-11-08 08:23:23'),
(24, 22, 32, 2, '3500.00', '7000.00', '2025-11-09 03:18:37'),
(25, 23, 35, 1, '2500.00', '2500.00', '2025-11-09 03:18:54'),
(26, 24, 31, 5, '17000.00', '85000.00', '2025-11-09 03:19:23'),
(27, 25, 32, 3, '3550.00', '10650.00', '2025-11-09 04:31:15'),
(28, 26, 35, 5, '2550.00', '12750.00', '2025-11-09 04:31:40'),
(29, 27, 31, 1, '17500.00', '17500.00', '2025-11-09 04:32:13');

--
-- Triggers `pembelian_detail`
--
DELIMITER $$
CREATE TRIGGER `after_pembelian_detail_insert` AFTER INSERT ON `pembelian_detail` FOR EACH ROW BEGIN
    DECLARE toko_id INT;

    -- Ambil id_toko dari pembelian header
    SELECT id_toko INTO toko_id
    FROM pembelian
    WHERE id_pembelian = NEW.id_pembelian;

    -- Insert/Update stok
    INSERT INTO stok (id_barang, id_toko, stok_masuk, stok_akhir)
    VALUES (NEW.id_barang, toko_id, NEW.qty, NEW.qty)
    ON DUPLICATE KEY UPDATE
        stok_masuk = stok_masuk + NEW.qty,
        stok_akhir = stok_akhir + NEW.qty,
        last_update = NOW();
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `penjualan`
--

CREATE TABLE `penjualan` (
  `id_penjualan` int(11) NOT NULL,
  `id_perusahaan` int(11) NOT NULL,
  `id_toko` int(11) NOT NULL,
  `id_pelanggan` int(11) DEFAULT NULL,
  `id_metode_bayar` int(11) DEFAULT NULL,
  `id_jenis_transaksi` int(11) NOT NULL,
  `no_struk` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `tanggal_penjualan` datetime NOT NULL,
  `total_barang` int(11) DEFAULT '0',
  `total_harga` decimal(15,2) DEFAULT '0.00',
  `diskon` decimal(15,2) DEFAULT '0.00',
  `grand_total` decimal(15,2) DEFAULT '0.00',
  `jumlah_bayar` decimal(15,2) DEFAULT '0.00',
  `kembalian` decimal(15,2) DEFAULT '0.00',
  `status` enum('completed','cancelled') COLLATE utf8mb4_unicode_ci DEFAULT 'completed',
  `created_by` int(11) NOT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `penjualan`
--

INSERT INTO `penjualan` (`id_penjualan`, `id_perusahaan`, `id_toko`, `id_pelanggan`, `id_metode_bayar`, `id_jenis_transaksi`, `no_struk`, `tanggal_penjualan`, `total_barang`, `total_harga`, `diskon`, `grand_total`, `jumlah_bayar`, `kembalian`, `status`, `created_by`, `created_at`) VALUES
(1, 2, 3, NULL, 7, 3, 'STR-20251011-0001', '2025-10-11 08:59:18', 1, '15600.00', '0.00', '15600.00', '10000.00', '-5600.00', 'completed', 15, '2025-10-11 01:59:18'),
(2, 2, 3, NULL, 5, 3, 'STR-20251011-0002', '2025-10-11 09:14:27', 2, '31200.00', '0.00', '31200.00', '50000.00', '18800.00', 'completed', 15, '2025-10-11 02:14:27'),
(3, 17, 5, NULL, 10, 1, 'STR-20251017-0001', '2025-10-17 21:16:32', 3, '68900.00', '0.00', '68900.00', '100000.00', '31100.00', 'completed', 42, '2025-10-17 14:16:32'),
(4, 18, 6, NULL, 13, 1, 'STR-20251017-0001', '2025-10-17 21:50:48', 4, '65000.00', '0.00', '65000.00', '100000.00', '35000.00', 'completed', 47, '2025-10-17 14:50:48'),
(7, 18, 6, NULL, 15, 1, 'STR-20251019-0003', '2025-10-19 13:37:24', 4, '45500.00', '0.00', '45500.00', '100000.00', '54500.00', 'completed', 45, '2025-10-19 06:37:24'),
(8, 18, 6, NULL, 15, 1, 'STR-20251019-0004', '2025-10-19 14:01:40', 2, '5200.00', '0.00', '5200.00', '10000.00', '4800.00', 'completed', 45, '2025-10-19 07:01:40'),
(9, 18, 6, NULL, 13, 1, 'STR-20251020-0001', '2025-10-20 11:17:46', 1, '23400.00', '0.00', '23400.00', '50000.00', '26600.00', 'completed', 45, '2025-10-20 04:17:46'),
(10, 18, 9, NULL, 13, 1, 'STR-20251020-0002', '2025-10-20 22:07:50', 1, '18200.00', '0.00', '18200.00', '20000.00', '1800.00', 'completed', 51, '2025-10-20 15:07:50'),
(11, 18, 9, NULL, 13, 1, 'STR-20251020-0003', '2025-10-21 01:23:19', 2, '22100.00', '0.00', '22100.00', '50000.00', '27900.00', 'completed', 51, '2025-10-20 18:23:19'),
(12, 18, 9, NULL, 13, 1, 'STR-20251020-0004', '2025-10-21 01:29:56', 3, '26000.00', '0.00', '26000.00', '50000.00', '24000.00', 'completed', 51, '2025-10-20 18:29:56'),
(13, 18, 9, 4, 13, 1, 'STR-20251020-0005', '2025-10-21 01:46:32', 1, '18200.00', '1820.00', '16380.00', '20000.00', '3620.00', 'completed', 51, '2025-10-20 18:46:32'),
(14, 18, 9, 5, 13, 1, 'STR-20251021-0001', '2025-10-21 08:35:33', 2, '22100.00', '442.00', '21658.00', '30000.00', '8342.00', 'completed', 51, '2025-10-21 01:35:33'),
(15, 18, 9, 5, 13, 1, 'STR-20251021-0002', '2025-10-21 09:47:24', 3, '26000.00', '520.00', '25480.00', '50000.00', '24520.00', 'completed', 51, '2025-10-21 02:47:24'),
(16, 18, 9, NULL, 15, 1, 'STR-20251021-0003', '2025-10-21 09:56:04', 2, '22100.00', '0.00', '22100.00', '30000.00', '7900.00', 'completed', 51, '2025-10-21 02:56:04'),
(17, 18, 9, 5, 13, 1, 'STR-20251021-0004', '2025-10-21 09:56:49', 1, '18200.00', '728.00', '17472.00', '20000.00', '2528.00', 'completed', 51, '2025-10-21 02:56:49'),
(18, 18, 9, 5, 13, 1, 'STR-20251021-0005', '2025-10-21 10:47:10', 3, '11700.00', '468.00', '11232.00', '15000.00', '3768.00', 'completed', 51, '2025-10-21 03:47:10'),
(19, 18, 9, 5, 15, 1, 'STR-20251021-0006', '2025-10-21 11:07:14', 1, '18200.00', '728.00', '17472.00', '20000.00', '2528.00', 'completed', 51, '2025-10-21 04:07:14'),
(20, 18, 6, NULL, 13, 1, 'STR-20251021-0007', '2025-10-21 13:00:09', 2, '3900.00', '0.00', '3900.00', '4000.00', '100.00', 'completed', 47, '2025-10-21 06:00:09'),
(21, 18, 6, NULL, 13, 1, 'STR-20251021-0008', '2025-10-21 13:02:29', 1, '16900.00', '0.00', '16900.00', '16900.00', '0.00', 'completed', 47, '2025-10-21 06:02:29'),
(22, 18, 6, NULL, 13, 1, 'STR-20251021-0009', '2025-10-21 13:08:25', 1, '23400.00', '0.00', '23400.00', '23400.00', '0.00', 'completed', 47, '2025-10-21 06:08:25'),
(23, 18, 6, NULL, 13, 1, 'STR-20251021-0010', '2025-10-21 13:09:19', 1, '3900.00', '0.00', '3900.00', '3900.00', '0.00', 'completed', 47, '2025-10-21 06:09:19'),
(24, 18, 6, NULL, 13, 1, 'STR-20251021-0011', '2025-10-21 13:18:55', 1, '3900.00', '0.00', '3900.00', '3900.00', '0.00', 'completed', 47, '2025-10-21 06:18:55'),
(25, 18, 6, NULL, 13, 1, 'STR-20251021-0012', '2025-10-21 13:19:41', 2, '7800.00', '0.00', '7800.00', '7800.00', '0.00', 'completed', 47, '2025-10-21 06:19:41'),
(26, 18, 9, 5, 13, 1, 'STR-20251106-0001', '2025-11-06 21:38:03', 3, '24700.00', '988.00', '23712.00', '50000.00', '26288.00', 'completed', 51, '2025-11-06 14:38:03'),
(27, 18, 9, 6, 15, 1, 'STR-20251106-0002', '2025-11-06 21:39:05', 1, '3900.00', '78.00', '3822.00', '5000.00', '1178.00', 'completed', 51, '2025-11-06 14:39:05'),
(28, 18, 9, 6, 13, 1, 'STR-20251106-0003', '2025-11-06 21:56:27', 1, '18200.00', '364.00', '17836.00', '20000.00', '2164.00', 'completed', 51, '2025-11-06 14:56:27'),
(29, 18, 9, 6, 13, 1, 'STR-20251106-0004', '2025-11-06 22:15:29', 1, '2600.00', '52.00', '2548.00', '5000.00', '2452.00', 'completed', 51, '2025-11-06 15:15:29'),
(30, 18, 9, NULL, NULL, 1, 'STR-20251108-0001', '2025-11-08 18:29:16', 1, '18200.00', '0.00', '18200.00', '19000.00', '800.00', 'completed', 51, '2025-11-08 11:29:16'),
(31, 18, 9, 6, NULL, 1, 'STR-20251108-0002', '2025-11-08 18:30:46', 2, '6500.00', '130.00', '6370.00', '10000.00', '3630.00', 'completed', 51, '2025-11-08 11:30:46'),
(32, 18, 9, NULL, 13, 1, 'STR-20251108-0003', '2025-11-08 19:14:45', 1, '18200.00', '0.00', '18200.00', '19000.00', '800.00', 'completed', 51, '2025-11-08 12:14:45'),
(33, 18, 9, 6, 13, 1, 'STR-20251108-0004', '2025-11-08 19:16:14', 2, '6500.00', '130.00', '6370.00', '10000.00', '3630.00', 'completed', 51, '2025-11-08 12:16:14'),
(34, 18, 9, 6, 13, 1, 'STR-20251108-0005', '2025-11-08 19:32:15', 1, '18200.00', '364.00', '17836.00', '19000.00', '1164.00', 'completed', 51, '2025-11-08 12:32:15'),
(35, 18, 9, 6, 13, 1, 'STR-20251108-0006', '2025-11-08 19:33:20', 3, '24700.00', '988.00', '23712.00', '25000.00', '1288.00', 'completed', 51, '2025-11-08 12:33:20'),
(36, 18, 9, 6, 13, 1, 'STR-20251109-0001', '2025-11-09 11:52:51', 2, '26065.00', '1043.00', '25022.00', '30000.00', '4978.00', 'completed', 51, '2025-11-09 04:52:51'),
(37, 18, 9, 6, 13, 1, 'STR-20251109-0002', '2025-11-09 13:16:44', 3, '30680.00', '1227.00', '29453.00', '50000.00', '20547.00', 'completed', 51, '2025-11-09 06:16:44');

--
-- Triggers `penjualan`
--
DELIMITER $$
CREATE TRIGGER `before_penjualan_insert` BEFORE INSERT ON `penjualan` FOR EACH ROW BEGIN
    SET NEW.grand_total = (IFNULL(NEW.total_harga,0) - IFNULL(NEW.diskon,0));
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `penjualan_detail`
--

CREATE TABLE `penjualan_detail` (
  `id_penjualan_detail` int(11) NOT NULL,
  `id_penjualan` int(11) NOT NULL,
  `id_barang` int(11) NOT NULL,
  `qty` int(11) NOT NULL,
  `harga_jual` decimal(15,2) NOT NULL,
  `subtotal` decimal(15,2) NOT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `penjualan_detail`
--

INSERT INTO `penjualan_detail` (`id_penjualan_detail`, `id_penjualan`, `id_barang`, `qty`, `harga_jual`, `subtotal`, `created_at`) VALUES
(1, 1, 4, 1, '15600.00', '15600.00', '2025-10-11 01:59:18'),
(2, 2, 4, 2, '15600.00', '31200.00', '2025-10-11 02:14:27'),
(3, 3, 1, 1, '46800.00', '46800.00', '2025-10-17 14:16:32'),
(4, 3, 4, 1, '16900.00', '16900.00', '2025-10-17 14:16:33'),
(5, 3, 2, 1, '5200.00', '5200.00', '2025-10-17 14:16:33'),
(6, 4, 16, 2, '23400.00', '46800.00', '2025-10-17 14:50:48'),
(7, 4, 7, 1, '16900.00', '16900.00', '2025-10-17 14:50:48'),
(8, 4, 10, 1, '1300.00', '1300.00', '2025-10-17 14:50:48'),
(9, 5, 16, 1, '23400.00', '23400.00', '2025-10-19 06:26:42'),
(10, 5, 7, 1, '16900.00', '16900.00', '2025-10-19 06:26:42'),
(11, 5, 13, 2, '3900.00', '7800.00', '2025-10-19 06:26:42'),
(12, 6, 16, 1, '23400.00', '23400.00', '2025-10-19 06:28:36'),
(13, 6, 7, 1, '16900.00', '16900.00', '2025-10-19 06:28:36'),
(14, 6, 13, 2, '3900.00', '7800.00', '2025-10-19 06:28:36'),
(15, 7, 16, 1, '23400.00', '23400.00', '2025-10-19 06:37:25'),
(16, 7, 7, 1, '16900.00', '16900.00', '2025-10-19 06:37:25'),
(17, 7, 10, 1, '1300.00', '1300.00', '2025-10-19 06:37:25'),
(18, 7, 13, 1, '3900.00', '3900.00', '2025-10-19 06:37:25'),
(19, 8, 10, 2, '2600.00', '5200.00', '2025-10-19 07:01:40'),
(20, 9, 16, 1, '23400.00', '23400.00', '2025-10-20 04:17:46'),
(21, 10, 31, 1, '18200.00', '18200.00', '2025-10-20 15:07:50'),
(22, 11, 32, 1, '3900.00', '3900.00', '2025-10-20 18:23:19'),
(23, 11, 31, 1, '18200.00', '18200.00', '2025-10-20 18:23:19'),
(24, 12, 31, 1, '18200.00', '18200.00', '2025-10-20 18:29:56'),
(25, 12, 32, 2, '3900.00', '7800.00', '2025-10-20 18:29:56'),
(26, 13, 31, 1, '18200.00', '18200.00', '2025-10-20 18:46:32'),
(27, 14, 32, 1, '3900.00', '3900.00', '2025-10-21 01:35:33'),
(28, 14, 31, 1, '18200.00', '18200.00', '2025-10-21 01:35:33'),
(29, 15, 31, 1, '18200.00', '18200.00', '2025-10-21 02:47:24'),
(30, 15, 32, 2, '3900.00', '7800.00', '2025-10-21 02:47:24'),
(31, 16, 32, 1, '3900.00', '3900.00', '2025-10-21 02:56:04'),
(32, 16, 31, 1, '18200.00', '18200.00', '2025-10-21 02:56:04'),
(33, 17, 31, 1, '18200.00', '18200.00', '2025-10-21 02:56:49'),
(34, 18, 32, 3, '3900.00', '11700.00', '2025-10-21 03:47:10'),
(35, 19, 31, 1, '18200.00', '18200.00', '2025-10-21 04:07:14'),
(36, 20, 10, 2, '1950.00', '3900.00', '2025-10-21 06:00:09'),
(37, 21, 7, 1, '16900.00', '16900.00', '2025-10-21 06:02:29'),
(38, 22, 16, 1, '23400.00', '23400.00', '2025-10-21 06:08:25'),
(39, 23, 13, 1, '3900.00', '3900.00', '2025-10-21 06:09:19'),
(40, 24, 13, 1, '3900.00', '3900.00', '2025-10-21 06:18:55'),
(41, 25, 13, 2, '3900.00', '7800.00', '2025-10-21 06:19:41'),
(42, 26, 31, 1, '18200.00', '18200.00', '2025-11-06 14:38:03'),
(43, 26, 35, 1, '2600.00', '2600.00', '2025-11-06 14:38:04'),
(44, 26, 32, 1, '3900.00', '3900.00', '2025-11-06 14:38:04'),
(45, 27, 32, 1, '3900.00', '3900.00', '2025-11-06 14:39:05'),
(46, 28, 31, 1, '18200.00', '18200.00', '2025-11-06 14:56:27'),
(47, 29, 35, 1, '2600.00', '2600.00', '2025-11-06 15:15:29'),
(48, 30, 31, 1, '18200.00', '18200.00', '2025-11-08 11:29:17'),
(49, 31, 32, 1, '3900.00', '3900.00', '2025-11-08 11:30:46'),
(50, 31, 35, 1, '2600.00', '2600.00', '2025-11-08 11:30:46'),
(51, 32, 31, 1, '18200.00', '18200.00', '2025-11-08 12:14:45'),
(52, 33, 32, 1, '3900.00', '3900.00', '2025-11-08 12:16:14'),
(53, 33, 35, 1, '2600.00', '2600.00', '2025-11-08 12:16:14'),
(54, 34, 31, 1, '18200.00', '18200.00', '2025-11-08 12:32:15'),
(55, 35, 32, 1, '3900.00', '3900.00', '2025-11-08 12:33:20'),
(56, 35, 31, 1, '18200.00', '18200.00', '2025-11-08 12:33:20'),
(57, 35, 35, 1, '2600.00', '2600.00', '2025-11-08 12:33:20'),
(58, 36, 31, 1, '22750.00', '22750.00', '2025-11-09 04:52:51'),
(59, 36, 35, 1, '3315.00', '3315.00', '2025-11-09 04:52:51'),
(60, 37, 32, 1, '4615.00', '4615.00', '2025-11-09 06:16:45'),
(61, 37, 31, 1, '22750.00', '22750.00', '2025-11-09 06:16:45'),
(62, 37, 35, 1, '3315.00', '3315.00', '2025-11-09 06:16:45');

--
-- Triggers `penjualan_detail`
--
DELIMITER $$
CREATE TRIGGER `after_penjualan_detail_insert` AFTER INSERT ON `penjualan_detail` FOR EACH ROW BEGIN
    DECLARE toko_id INT;

    -- Ambil id_toko dari penjualan header
    SELECT id_toko INTO toko_id
    FROM penjualan
    WHERE id_penjualan = NEW.id_penjualan;

    -- Pastikan baris stok ada, lalu kurangi stok
    INSERT INTO stok (id_barang, id_toko, stok_keluar, stok_akhir)
    VALUES (NEW.id_barang, toko_id, NEW.qty, 0 - NEW.qty)
    ON DUPLICATE KEY UPDATE
        stok_keluar = stok_keluar + NEW.qty,
        stok_akhir  = stok_akhir  - NEW.qty,
        last_update = NOW();
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `perusahaan`
--

CREATE TABLE `perusahaan` (
  `id_perusahaan` int(11) NOT NULL,
  `kode_perusahaan` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `nama_perusahaan` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `alamat` text COLLATE utf8mb4_unicode_ci,
  `telepon` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `email` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status_enum` enum('active','inactive') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'active',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `perusahaan`
--

INSERT INTO `perusahaan` (`id_perusahaan`, `kode_perusahaan`, `nama_perusahaan`, `alamat`, `telepon`, `email`, `status_enum`, `created_at`, `updated_at`) VALUES
(11, 'PRSH-001', 'PT  LEZAT', 'jl kh amin', '08213865389', 'lezattt@gmail.com', 'active', '2025-10-13 03:18:04', '2025-10-16 07:22:03'),
(12, 'PRSH-002', 'PT BERKAH', 'JL.Sindangkasih', '08213865389', 'berkah@gmail.com', 'active', '2025-10-16 07:36:18', '2025-10-16 12:40:57'),
(15, 'PRSH-003', 'PT JAYA', 'JL.CIMARAGAS', '089812347568', 'jaya@gmail.com', 'active', '2025-10-16 17:35:07', '2025-10-17 00:51:04'),
(17, 'PRSH-004', 'PT CAPONTA', 'JL.pamarican', '085436789657', 'caponta@gmail.com', 'active', '2025-10-17 11:21:31', '2025-10-17 11:21:31'),
(18, 'PRSH-005', 'PT Berkah Makmur', 'JL.Pamarican', '08987345646', 'berkahmakmur@gmail.com', 'active', '2025-10-17 14:23:25', '2025-10-17 14:23:25');

-- --------------------------------------------------------

--
-- Table structure for table `satuan`
--

CREATE TABLE `satuan` (
  `id_satuan` int(11) NOT NULL,
  `id_perusahaan` int(11) NOT NULL,
  `id_toko` int(11) DEFAULT NULL,
  `nama_satuan` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `kode_satuan` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `satuan`
--

INSERT INTO `satuan` (`id_satuan`, `id_perusahaan`, `id_toko`, `nama_satuan`, `kode_satuan`, `created_at`) VALUES
(2, 17, NULL, 'liter', NULL, '2025-10-17 11:29:45'),
(3, 17, NULL, 'liter', NULL, '2025-10-17 11:30:14'),
(4, 17, NULL, 'bungkus', NULL, '2025-10-17 11:30:35'),
(5, 17, NULL, 'pcs', NULL, '2025-10-17 11:30:40'),
(6, 17, NULL, 'botol', NULL, '2025-10-17 11:31:00'),
(7, 18, 6, 'kg', NULL, '2025-10-17 14:34:33'),
(8, 18, 6, 'liter', NULL, '2025-10-17 14:34:43'),
(9, 18, 6, 'bungkus', NULL, '2025-10-17 14:34:52'),
(10, 18, 6, 'botol', NULL, '2025-10-17 14:35:04'),
(11, 18, 9, 'liter', NULL, '2025-10-20 15:56:45'),
(12, 18, 9, 'bungkus', NULL, '2025-10-20 15:56:52'),
(13, 18, 9, 'kg', NULL, '2025-10-20 15:57:00'),
(14, 18, 9, 'botol', NULL, '2025-10-20 15:57:18');

-- --------------------------------------------------------

--
-- Table structure for table `setting_sistem`
--

CREATE TABLE `setting_sistem` (
  `id_setting` int(11) NOT NULL,
  `id_perusahaan` int(11) DEFAULT NULL,
  `setting_key` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `setting_value` text COLLATE utf8mb4_unicode_ci,
  `deskripsi` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `setting_sistem`
--

INSERT INTO `setting_sistem` (`id_setting`, `id_perusahaan`, `setting_key`, `setting_value`, `deskripsi`, `created_at`, `updated_at`) VALUES
(1, NULL, 'app_name', 'Kasir Multi-Tenant', 'Nama aplikasi', '2025-10-02 03:13:25', '2025-10-17 13:02:40'),
(2, NULL, 'default_markup', '30', 'Persentase markup default', '2025-10-02 03:13:25', '2025-10-17 13:02:40'),
(3, 1, 'company_theme', 'blue', 'Theme warna perusahaan 1', '2025-10-02 03:13:25', '2025-10-02 03:13:25'),
(4, 2, 'company_theme', 'green', 'Theme warna perusahaan 2', '2025-10-02 03:13:25', '2025-10-02 03:13:25'),
(5, NULL, 'company_name', '', 'Setting dari sistem', '2025-10-17 13:02:40', '2025-10-17 13:02:40'),
(6, NULL, 'company_address', '', 'Setting dari sistem', '2025-10-17 13:02:40', '2025-10-17 13:02:40'),
(7, NULL, 'company_phone', '', 'Setting dari sistem', '2025-10-17 13:02:40', '2025-10-17 13:02:40'),
(8, NULL, 'company_email', '', 'Setting dari sistem', '2025-10-17 13:02:40', '2025-10-17 13:02:40'),
(9, NULL, 'tax_rate', '10', 'Setting dari sistem', '2025-10-17 13:02:40', '2025-10-17 13:02:40'),
(10, NULL, 'currency', 'IDR', 'Setting dari sistem', '2025-10-17 13:02:40', '2025-10-17 13:02:40'),
(11, NULL, 'low_stock_threshold', '5', 'Setting dari sistem', '2025-10-17 13:02:40', '2025-10-17 13:02:40'),
(12, NULL, 'receipt_footer', 'Terima kasih atas kunjungan Anda', 'Setting dari sistem', '2025-10-17 13:02:40', '2025-10-17 13:02:40');

-- --------------------------------------------------------

--
-- Table structure for table `stok`
--

CREATE TABLE `stok` (
  `id_stok` int(11) NOT NULL,
  `id_barang` int(11) NOT NULL,
  `id_toko` int(11) NOT NULL,
  `stok_awal` int(11) DEFAULT '0',
  `stok_masuk` int(11) DEFAULT '0',
  `stok_keluar` int(11) DEFAULT '0',
  `stok_akhir` int(11) DEFAULT '0',
  `last_update` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `stok`
--

INSERT INTO `stok` (`id_stok`, `id_barang`, `id_toko`, `stok_awal`, `stok_masuk`, `stok_keluar`, `stok_akhir`, `last_update`) VALUES
(1, 1, 5, 0, 10, 1, 9, '2025-10-17 14:16:32'),
(2, 3, 5, 0, 12, 0, 12, '2025-10-17 13:54:59'),
(3, 4, 5, 0, 10, 1, 9, '2025-10-17 14:16:33'),
(4, 2, 5, 0, 1, 1, 0, '2025-10-17 14:16:33'),
(8, 13, 6, 0, 12, 9, -2, '2025-10-21 06:19:41'),
(9, 7, 6, 0, 10, 5, 3, '2025-10-21 06:02:29'),
(10, 16, 6, 0, 12, 7, 2, '2025-10-21 06:08:25'),
(11, 10, 6, 0, 19, 6, 8, '2025-10-21 06:00:09'),
(31, 31, 9, 0, 39, 17, 9, '2025-11-09 06:16:45'),
(33, 32, 9, 0, 39, 16, 9, '2025-11-09 06:16:45'),
(57, 35, 9, 0, 20, 7, 9, '2025-11-09 06:16:45');

-- --------------------------------------------------------

--
-- Table structure for table `supplier`
--

CREATE TABLE `supplier` (
  `id_supplier` int(11) NOT NULL,
  `id_perusahaan` int(11) NOT NULL,
  `kode_supplier` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `nama_supplier` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `alamat` text COLLATE utf8mb4_unicode_ci,
  `telepon` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `email` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `kontak_person` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` enum('active','inactive') COLLATE utf8mb4_unicode_ci DEFAULT 'active',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `supplier`
--

INSERT INTO `supplier` (`id_supplier`, `id_perusahaan`, `kode_supplier`, `nama_supplier`, `alamat`, `telepon`, `email`, `kontak_person`, `status`, `created_at`, `updated_at`) VALUES
(1, 10, 'SPL-001', 'kenny', 'Jl. Raya Pamarican No. 45, Dusun Sukamaju, Desa Pamarican, Kecamatan Pamarican, Kabupaten Ciamis, Jawa Barat 46361', '080987654321', 'kenny@gmail.com', NULL, 'active', '2025-10-16 05:43:54', '2025-10-16 05:43:54'),
(2, 12, 'SPL-001', 'Danu', 'JL.jakarta utara', '08987654321', 'danu@gmail.com', NULL, 'active', '2025-10-17 03:01:31', '2025-10-17 03:01:38'),
(3, 12, 'SPL-002', 'rahmat', 'JL.JAkARTA TIMUR', '089764423234', 'rahmat@gmail.com', NULL, 'active', '2025-10-17 03:12:07', '2025-10-17 03:12:07'),
(4, 15, 'SPL-001', 'angel', 'JL.gosting', '08987755367', 'angel@gmail.com', NULL, 'active', '2025-10-17 09:55:17', '2025-10-17 09:55:17'),
(5, 15, 'SPL-002', 'fikka', 'jl.tdgfujgj', '083254673456', 'fikka@gmail.com', NULL, 'active', '2025-10-17 09:55:38', '2025-10-17 09:55:38'),
(6, 17, 'SPL-001', 'dadang', 'JL.cibenda', '089876123456', 'dadang@gmail.com', NULL, 'active', '2025-10-17 11:31:56', '2025-10-17 11:31:56'),
(7, 17, 'SPL-002', 'siti', 'JL.pamarican', '086789562345', 'siti@gmail.com', NULL, 'active', '2025-10-17 11:32:25', '2025-10-17 11:32:25'),
(8, 18, 'SPL-001', 'dadang', 'JL.cibenda', '089763452876', 'dadang@gmail.com', 'dadang suplier', 'active', '2025-10-17 14:36:06', '2025-10-17 14:36:19'),
(9, 18, 'SPL-002', 'udin', 'JL. neglasari', '089876542134', 'udin@gmail.com', 'udin supplier', 'active', '2025-10-17 14:37:10', '2025-10-17 14:37:10'),
(10, 18, 'SPL-003', 'mamat', 'JL. batuputih', '089876123465', 'mamat@gmail.com', 'pa mamat', 'active', '2025-10-20 14:33:10', '2025-10-20 14:33:10');

-- --------------------------------------------------------

--
-- Table structure for table `toko`
--

CREATE TABLE `toko` (
  `id_toko` int(11) NOT NULL,
  `id_perusahaan` int(11) NOT NULL,
  `kode_toko` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `nama_toko` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `alamat` text COLLATE utf8mb4_unicode_ci,
  `telepon` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `email` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` enum('active','inactive') COLLATE utf8mb4_unicode_ci DEFAULT 'active',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `toko`
--

INSERT INTO `toko` (`id_toko`, `id_perusahaan`, `kode_toko`, `nama_toko`, `alamat`, `telepon`, `email`, `status`, `created_at`, `updated_at`) VALUES
(2, 11, 'KDTK-001', 'Lezatee', 'JL. sindangkasih', '080987654321', 'lezatee@gmail.com', 'active', '2025-10-16 13:21:10', '2025-10-16 13:21:10'),
(3, 12, 'KDTK-002', 'Toko Berkah Sembako', 'Jl. Raya Utama No. 45, Jakarta', '080987564382', 'toko.berkah.sembako@gmail.com', 'active', '2025-10-17 02:34:53', '2025-10-17 05:38:19'),
(5, 17, 'KDTK-001', 'Toko sembako caponta', 'JL.Pamarican', '089876543210', 'toko.sembako.caponta@gmail.com', 'active', '2025-10-17 11:24:27', '2025-10-17 11:24:27'),
(6, 18, 'KDTK-001', 'Toko Makmur Sembako Banjar', 'JL.Pahlawan 45', '084312568743', 'toko.makmur.sembako@gmail.com', 'active', '2025-10-17 14:26:23', '2025-10-20 11:40:01'),
(9, 18, 'KDTK-002', 'Toko Makmur Sembako Ciamis', 'JL.Ciamis 49', '089845674321', 'toko.makmur.sembako.ciamis@gmail.com', 'active', '2025-10-20 12:28:42', '2025-10-20 12:28:42');

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id_user` int(11) NOT NULL,
  `id_perusahaan` int(11) NOT NULL,
  `id_toko` int(11) DEFAULT NULL,
  `id_level` int(11) NOT NULL,
  `username` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `password` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `nama_lengkap` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `telepon` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `foto` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` enum('active','inactive') COLLATE utf8mb4_unicode_ci DEFAULT 'active',
  `last_login` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id_user`, `id_perusahaan`, `id_toko`, `id_level`, `username`, `password`, `nama_lengkap`, `email`, `telepon`, `foto`, `status`, `last_login`, `created_at`, `updated_at`) VALUES
(1, 1, NULL, 1, 'superadmin', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Super Administrator', 'superadmin@system.com', NULL, NULL, 'active', '2025-10-20 11:27:54', '2025-10-02 03:13:25', '2025-10-20 11:27:54'),
(22, 10, 6, 2, 'adminperusahaan', '$2y$10$bT5XOsWPcIT1TsDyKfnAeeWy32qP/pyj/ABJknAUStzlgemO71lUu', 'Admin Perusahaan', 'angel@gmail.com', '09876543234567', NULL, 'active', '2025-10-18 06:17:08', '2025-10-13 04:18:13', '2025-10-18 06:17:08'),
(23, 10, 6, 3, 'admincabang', '$2y$10$O4jJDfPROhxrbQajX5F4aehbdu7lRtixFxTIoR4EKYoKH7Dijn/T2', 'admincabang', 'admin@gmail.com', '0987654444', NULL, 'active', '2025-10-16 06:22:10', '2025-10-14 01:05:42', '2025-10-16 06:22:10'),
(31, 11, 2, 2, 'adminperusahaan_lezatee', '$2y$10$OIP8PPle2ymA0gIRRQuqkeEclAwtaQzZohmV7r6adssj7MX44NYoe', 'wawan', 'wawan123@gmail.com', '080987654321', NULL, 'active', '2025-10-16 17:20:16', '2025-10-16 13:23:22', '2025-10-16 17:20:16'),
(32, 11, 2, 3, 'admintokolezatee', '$2y$10$yhnYl7ZdDhUT4zCONI6OYOCeovCgnsSy9x0ZxCchNfDLQRxCbq6zK', 'wiwin', 'wiwin321@gamil.com', '082347859025', NULL, 'active', '2025-10-16 17:21:30', '2025-10-16 13:25:23', '2025-10-16 17:21:30'),
(33, 11, 2, 4, 'kasir_lezatee1', '$2y$10$H/Q6m4Na3h11.YnYXtRe5.Gm3cNa/O.Xm.M02qfMxJ.60pTduawye', 'winter', 'winter@gmail.com', '080987654321', NULL, 'active', '2025-10-16 17:23:47', '2025-10-16 17:22:57', '2025-10-16 17:23:47'),
(35, 12, NULL, 2, 'Adminperusahaan_berkah', '$2y$10$AHYyM7vQnqew6bHSWBW2GO0x9lj0jeyp4sf9kHC6zy2cyvFN0i9Ie', 'aidan', 'aidan@gmail.com', '089876543256', NULL, 'active', '2025-10-17 11:14:16', '2025-10-17 02:30:32', '2025-10-17 11:14:16'),
(36, 12, 3, 3, 'admintoko_berkah', '$2y$10$6zJMif8TNHIeTBE.XaF1tOqjDtxBwsuv.ji6bT4hgyV8VIgdQyNme', 'aisyah', 'aisyah79@gmail.com', '08098735641', NULL, 'active', '2025-10-17 04:00:08', '2025-10-17 02:35:44', '2025-10-17 04:00:08'),
(37, 12, 3, 4, 'kasirberkah_1', '$2y$10$L0SEi9t3KDUjVDkZ7Ktbr.MTjNhXYBgejODczrCdDBZEOsPM5I7zm', 'maryam', 'maryam90@gmail.com', '081245788634', NULL, 'active', '2025-10-17 09:27:40', '2025-10-17 02:36:40', '2025-10-17 09:27:40'),
(41, 17, NULL, 2, 'adminperusahaan_caponta', '$2y$10$tKtFcNEtoprRiF1e1y16yOA90ybEZTM9I0NnFiDApFRijQ5om07Oa', 'amelia', 'amelia@gmail.com', '082345678901', NULL, 'active', '2025-10-17 14:14:25', '2025-10-17 11:23:08', '2025-10-17 14:14:25'),
(42, 17, 5, 3, 'admintoko_caponta', '$2y$10$Vz2UC64hqXPwz2f3RSIlZOEPhrorWEhSoV0Kn0pbh.NotocH7wShq', 'arsylla', 'arsylla45@gmail.com', '089867435756', NULL, 'active', '2025-10-17 14:15:43', '2025-10-17 11:25:36', '2025-10-17 14:15:43'),
(43, 17, 5, 4, 'kasircaponta_1', '$2y$10$DJeGyu.6qBEH3R6CTSJVVeKJ1iAPJhw63JerMhjMr8fJXhhzOrVHG', 'anjani', 'anjani@gmail.com', '089876234576', NULL, 'active', NULL, '2025-10-17 11:33:27', '2025-10-17 11:33:27'),
(44, 18, NULL, 2, 'adminperusahaan_Bermuk', '$2y$10$rVPvAnwlbPQcNOoDa9vwBuBEDg2HgBcJ6HGuGhE4SW5UWn72raZYS', 'mamat', 'mamat@gmail.com', '089812348765', NULL, 'active', '2025-10-20 15:04:06', '2025-10-17 14:24:52', '2025-10-20 15:04:06'),
(45, 18, 6, 3, 'admintoko_bermuksembako_bjr', '$2y$10$qjeakYtUeuX2K.GjpXedBeXHAbifh.7oLeEM45yCH7nZbtXE/piJa', 'Elis', 'Elis79@gmail.com', '086745672389', NULL, 'active', '2025-11-06 11:06:18', '2025-10-17 14:28:45', '2025-11-06 11:06:18'),
(47, 18, 6, 4, 'kasirbermuksembako_1_bjr', '$2y$10$xbNkmBUzfyiVH1UJzO4qPebXfZNL0t/jlxeR19FldGtask9l3gjaW', 'amelia', 'amelia@gmail.com', '087384572589', NULL, 'active', '2025-10-21 06:17:17', '2025-10-17 14:31:28', '2025-10-21 06:17:17'),
(50, 18, 9, 3, 'admintoko_bermuksembako_Cms', '$2y$10$n.G3UvjIdJiaNycUSq.WGOx1uI17BNCzkE9.TfoC0FyGeJDgnC/ni', 'yayah', 'yaya79@gmail.com', '08987612348735', NULL, 'active', '2025-11-09 04:53:43', '2025-10-20 12:29:44', '2025-11-09 04:53:43'),
(51, 18, 9, 4, 'kasirbermuksembako_1_Cms', '$2y$10$MYHpDjht6bRnjPThnnxfIeN0HM/m3I2YIMwE61fAp9SiGL36XYw1e', 'julia', 'juliajule@gmail.com', '089876541298', NULL, 'active', '2025-11-09 06:15:32', '2025-10-20 15:05:25', '2025-11-09 06:15:32');

-- --------------------------------------------------------

--
-- Stand-in structure for view `view_penjualan_lengkap`
-- (See below for the actual view)
--
CREATE TABLE `view_penjualan_lengkap` (
`id_penjualan` int(11)
,`no_struk` varchar(50)
,`tanggal_penjualan` datetime
,`nama_toko` varchar(100)
,`nama_pelanggan` varchar(100)
,`metode_bayar` varchar(50)
,`jenis_bayar` enum('cash','transfer','qris','debit')
,`jenis_transaksi` varchar(50)
,`kasir` varchar(100)
,`total_barang` int(11)
,`total_harga` decimal(15,2)
,`diskon` decimal(15,2)
,`grand_total` decimal(15,2)
,`jumlah_bayar` decimal(15,2)
,`kembalian` decimal(15,2)
);

-- --------------------------------------------------------

--
-- Stand-in structure for view `view_stok_toko`
-- (See below for the actual view)
--
CREATE TABLE `view_stok_toko` (
`id_stok` int(11)
,`kode_barang` varchar(20)
,`barcode` varchar(50)
,`nama_barang` varchar(100)
,`nama_toko` varchar(100)
,`nama_perusahaan` varchar(100)
,`nama_satuan` varchar(50)
,`stok_akhir` int(11)
,`last_update` timestamp
);

-- --------------------------------------------------------

--
-- Structure for view `view_penjualan_lengkap`
--
DROP TABLE IF EXISTS `view_penjualan_lengkap`;

CREATE ALGORITHM=UNDEFINED DEFINER=`root`@`localhost` SQL SECURITY DEFINER VIEW `view_penjualan_lengkap`  AS  select `p`.`id_penjualan` AS `id_penjualan`,`p`.`no_struk` AS `no_struk`,`p`.`tanggal_penjualan` AS `tanggal_penjualan`,`t`.`nama_toko` AS `nama_toko`,`pl`.`nama_pelanggan` AS `nama_pelanggan`,`mb`.`nama_metode` AS `metode_bayar`,`mb`.`jenis` AS `jenis_bayar`,`jt`.`nama_jenis` AS `jenis_transaksi`,`u`.`nama_lengkap` AS `kasir`,`p`.`total_barang` AS `total_barang`,`p`.`total_harga` AS `total_harga`,`p`.`diskon` AS `diskon`,`p`.`grand_total` AS `grand_total`,`p`.`jumlah_bayar` AS `jumlah_bayar`,`p`.`kembalian` AS `kembalian` from (((((`penjualan` `p` join `toko` `t` on((`p`.`id_toko` = `t`.`id_toko`))) join `users` `u` on((`p`.`created_by` = `u`.`id_user`))) left join `pelanggan` `pl` on((`p`.`id_pelanggan` = `pl`.`id_pelanggan`))) join `metode_bayar` `mb` on((`p`.`id_metode_bayar` = `mb`.`id_metode_bayar`))) join `jenis_transaksi` `jt` on((`p`.`id_jenis_transaksi` = `jt`.`id_jenis_transaksi`))) ;

-- --------------------------------------------------------

--
-- Structure for view `view_stok_toko`
--
DROP TABLE IF EXISTS `view_stok_toko`;

CREATE ALGORITHM=UNDEFINED DEFINER=`root`@`localhost` SQL SECURITY DEFINER VIEW `view_stok_toko`  AS  select `s`.`id_stok` AS `id_stok`,`b`.`kode_barang` AS `kode_barang`,`b`.`barcode` AS `barcode`,`b`.`nama_barang` AS `nama_barang`,`t`.`nama_toko` AS `nama_toko`,`p`.`nama_perusahaan` AS `nama_perusahaan`,`sat`.`nama_satuan` AS `nama_satuan`,`s`.`stok_akhir` AS `stok_akhir`,`s`.`last_update` AS `last_update` from ((((`stok` `s` join `barang` `b` on((`s`.`id_barang` = `b`.`id_barang`))) join `toko` `t` on((`s`.`id_toko` = `t`.`id_toko`))) join `perusahaan` `p` on((`t`.`id_perusahaan` = `p`.`id_perusahaan`))) join `satuan` `sat` on((`b`.`id_satuan` = `sat`.`id_satuan`))) ;

--
-- Indexes for dumped tables
--

--
-- Indexes for table `audit_log`
--
ALTER TABLE `audit_log`
  ADD PRIMARY KEY (`id_log`),
  ADD KEY `id_perusahaan` (`id_perusahaan`),
  ADD KEY `id_user` (`id_user`);

--
-- Indexes for table `barang`
--
ALTER TABLE `barang`
  ADD PRIMARY KEY (`id_barang`),
  ADD UNIQUE KEY `unique_barcode` (`barcode`),
  ADD UNIQUE KEY `unique_kode_per_toko` (`id_perusahaan`,`id_toko`,`kode_barang`),
  ADD KEY `id_supplier` (`id_supplier`),
  ADD KEY `id_satuan` (`id_satuan`),
  ADD KEY `id_kategori` (`id_kategori`),
  ADD KEY `id_kelompok` (`id_kelompok`),
  ADD KEY `idx_barang_barcode` (`barcode`),
  ADD KEY `idx_barang_nama` (`nama_barang`),
  ADD KEY `idx_barang_kode` (`kode_barang`);

--
-- Indexes for table `jenis_transaksi`
--
ALTER TABLE `jenis_transaksi`
  ADD PRIMARY KEY (`id_jenis_transaksi`),
  ADD KEY `id_perusahaan` (`id_perusahaan`);

--
-- Indexes for table `kategori`
--
ALTER TABLE `kategori`
  ADD PRIMARY KEY (`id_kategori`),
  ADD KEY `id_perusahaan` (`id_perusahaan`),
  ADD KEY `id_toko` (`id_toko`);

--
-- Indexes for table `kelompok`
--
ALTER TABLE `kelompok`
  ADD PRIMARY KEY (`id_kelompok`),
  ADD KEY `id_perusahaan` (`id_perusahaan`),
  ADD KEY `id_toko` (`id_toko`);

--
-- Indexes for table `kel_pelanggan`
--
ALTER TABLE `kel_pelanggan`
  ADD PRIMARY KEY (`id_kel_pelanggan`),
  ADD KEY `id_perusahaan` (`id_perusahaan`);

--
-- Indexes for table `level`
--
ALTER TABLE `level`
  ADD PRIMARY KEY (`id_level`);

--
-- Indexes for table `members`
--
ALTER TABLE `members`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `kode_member` (`kode_member`);

--
-- Indexes for table `member_transactions`
--
ALTER TABLE `member_transactions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `member_id` (`member_id`);

--
-- Indexes for table `metode_bayar`
--
ALTER TABLE `metode_bayar`
  ADD PRIMARY KEY (`id_metode_bayar`),
  ADD KEY `id_perusahaan` (`id_perusahaan`);

--
-- Indexes for table `pelanggan`
--
ALTER TABLE `pelanggan`
  ADD PRIMARY KEY (`id_pelanggan`),
  ADD UNIQUE KEY `unique_kode_pelanggan` (`id_perusahaan`,`kode_pelanggan`),
  ADD KEY `id_kel_pelanggan` (`id_kel_pelanggan`),
  ADD KEY `idx_pelanggan_nama` (`nama_pelanggan`),
  ADD KEY `idx_pelanggan_kode` (`kode_pelanggan`);

--
-- Indexes for table `pembelian`
--
ALTER TABLE `pembelian`
  ADD PRIMARY KEY (`id_pembelian`),
  ADD UNIQUE KEY `unique_no_faktur` (`id_perusahaan`,`no_faktur`),
  ADD KEY `id_toko` (`id_toko`),
  ADD KEY `created_by` (`created_by`),
  ADD KEY `idx_pembelian_tanggal` (`tanggal_pembelian`),
  ADD KEY `idx_pembelian_supplier` (`id_supplier`);

--
-- Indexes for table `pembelian_detail`
--
ALTER TABLE `pembelian_detail`
  ADD PRIMARY KEY (`id_pembelian_detail`),
  ADD KEY `id_pembelian` (`id_pembelian`),
  ADD KEY `id_barang` (`id_barang`);

--
-- Indexes for table `penjualan`
--
ALTER TABLE `penjualan`
  ADD PRIMARY KEY (`id_penjualan`),
  ADD UNIQUE KEY `unique_no_struk` (`id_perusahaan`,`no_struk`),
  ADD KEY `id_pelanggan` (`id_pelanggan`),
  ADD KEY `id_metode_bayar` (`id_metode_bayar`),
  ADD KEY `id_jenis_transaksi` (`id_jenis_transaksi`),
  ADD KEY `created_by` (`created_by`),
  ADD KEY `idx_penjualan_tanggal` (`tanggal_penjualan`),
  ADD KEY `idx_penjualan_toko` (`id_toko`);

--
-- Indexes for table `penjualan_detail`
--
ALTER TABLE `penjualan_detail`
  ADD PRIMARY KEY (`id_penjualan_detail`),
  ADD KEY `id_penjualan` (`id_penjualan`),
  ADD KEY `id_barang` (`id_barang`);

--
-- Indexes for table `perusahaan`
--
ALTER TABLE `perusahaan`
  ADD PRIMARY KEY (`id_perusahaan`),
  ADD UNIQUE KEY `kode_perusahaan` (`kode_perusahaan`);

--
-- Indexes for table `satuan`
--
ALTER TABLE `satuan`
  ADD PRIMARY KEY (`id_satuan`),
  ADD KEY `id_perusahaan` (`id_perusahaan`),
  ADD KEY `id_toko` (`id_toko`);

--
-- Indexes for table `setting_sistem`
--
ALTER TABLE `setting_sistem`
  ADD PRIMARY KEY (`id_setting`),
  ADD UNIQUE KEY `unique_setting_key` (`id_perusahaan`,`setting_key`);

--
-- Indexes for table `stok`
--
ALTER TABLE `stok`
  ADD PRIMARY KEY (`id_stok`),
  ADD UNIQUE KEY `unique_barang_toko` (`id_barang`,`id_toko`),
  ADD KEY `id_toko` (`id_toko`),
  ADD KEY `idx_stok_barang_toko` (`id_barang`,`id_toko`);

--
-- Indexes for table `supplier`
--
ALTER TABLE `supplier`
  ADD PRIMARY KEY (`id_supplier`),
  ADD UNIQUE KEY `unique_kode_supplier` (`id_perusahaan`,`kode_supplier`);

--
-- Indexes for table `toko`
--
ALTER TABLE `toko`
  ADD PRIMARY KEY (`id_toko`),
  ADD UNIQUE KEY `unique_kode_perusahaan_toko` (`id_perusahaan`,`kode_toko`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id_user`),
  ADD UNIQUE KEY `username` (`username`),
  ADD KEY `id_perusahaan` (`id_perusahaan`),
  ADD KEY `idx_users_username` (`username`),
  ADD KEY `idx_users_level` (`id_level`),
  ADD KEY `idx_users_toko` (`id_toko`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `audit_log`
--
ALTER TABLE `audit_log`
  MODIFY `id_log` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `barang`
--
ALTER TABLE `barang`
  MODIFY `id_barang` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=36;

--
-- AUTO_INCREMENT for table `jenis_transaksi`
--
ALTER TABLE `jenis_transaksi`
  MODIFY `id_jenis_transaksi` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `kategori`
--
ALTER TABLE `kategori`
  MODIFY `id_kategori` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=13;

--
-- AUTO_INCREMENT for table `kelompok`
--
ALTER TABLE `kelompok`
  MODIFY `id_kelompok` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=14;

--
-- AUTO_INCREMENT for table `kel_pelanggan`
--
ALTER TABLE `kel_pelanggan`
  MODIFY `id_kel_pelanggan` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `level`
--
ALTER TABLE `level`
  MODIFY `id_level` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `members`
--
ALTER TABLE `members`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `member_transactions`
--
ALTER TABLE `member_transactions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=12;

--
-- AUTO_INCREMENT for table `metode_bayar`
--
ALTER TABLE `metode_bayar`
  MODIFY `id_metode_bayar` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=17;

--
-- AUTO_INCREMENT for table `pelanggan`
--
ALTER TABLE `pelanggan`
  MODIFY `id_pelanggan` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `pembelian`
--
ALTER TABLE `pembelian`
  MODIFY `id_pembelian` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=28;

--
-- AUTO_INCREMENT for table `pembelian_detail`
--
ALTER TABLE `pembelian_detail`
  MODIFY `id_pembelian_detail` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=30;

--
-- AUTO_INCREMENT for table `penjualan`
--
ALTER TABLE `penjualan`
  MODIFY `id_penjualan` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=38;

--
-- AUTO_INCREMENT for table `penjualan_detail`
--
ALTER TABLE `penjualan_detail`
  MODIFY `id_penjualan_detail` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=63;

--
-- AUTO_INCREMENT for table `perusahaan`
--
ALTER TABLE `perusahaan`
  MODIFY `id_perusahaan` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=19;

--
-- AUTO_INCREMENT for table `satuan`
--
ALTER TABLE `satuan`
  MODIFY `id_satuan` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=15;

--
-- AUTO_INCREMENT for table `setting_sistem`
--
ALTER TABLE `setting_sistem`
  MODIFY `id_setting` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=13;

--
-- AUTO_INCREMENT for table `stok`
--
ALTER TABLE `stok`
  MODIFY `id_stok` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=66;

--
-- AUTO_INCREMENT for table `supplier`
--
ALTER TABLE `supplier`
  MODIFY `id_supplier` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- AUTO_INCREMENT for table `toko`
--
ALTER TABLE `toko`
  MODIFY `id_toko` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id_user` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=52;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `audit_log`
--
ALTER TABLE `audit_log`
  ADD CONSTRAINT `audit_log_ibfk_1` FOREIGN KEY (`id_perusahaan`) REFERENCES `perusahaan` (`id_perusahaan`) ON DELETE SET NULL,
  ADD CONSTRAINT `audit_log_ibfk_2` FOREIGN KEY (`id_user`) REFERENCES `users` (`id_user`);

--
-- Constraints for table `jenis_transaksi`
--
ALTER TABLE `jenis_transaksi`
  ADD CONSTRAINT `jenis_transaksi_ibfk_1` FOREIGN KEY (`id_perusahaan`) REFERENCES `perusahaan` (`id_perusahaan`) ON DELETE CASCADE;

--
-- Constraints for table `kategori`
--
ALTER TABLE `kategori`
  ADD CONSTRAINT `kategori_ibfk_1` FOREIGN KEY (`id_toko`) REFERENCES `toko` (`id_toko`);

--
-- Constraints for table `kelompok`
--
ALTER TABLE `kelompok`
  ADD CONSTRAINT `kelompok_ibfk_1` FOREIGN KEY (`id_toko`) REFERENCES `toko` (`id_toko`);

--
-- Constraints for table `member_transactions`
--
ALTER TABLE `member_transactions`
  ADD CONSTRAINT `member_transactions_ibfk_1` FOREIGN KEY (`member_id`) REFERENCES `members` (`id`);

--
-- Constraints for table `satuan`
--
ALTER TABLE `satuan`
  ADD CONSTRAINT `satuan_ibfk_1` FOREIGN KEY (`id_toko`) REFERENCES `toko` (`id_toko`);
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;

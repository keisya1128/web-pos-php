<?php
$host = 'localhost';
$dbname = 'database-kasir';
$username = 'root';
$password = '';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch(PDOException $e) {
    die("Koneksi database gagal: " . $e->getMessage());
}

session_start();

// Fungsi check login
function checkLogin() {
    if (!isset($_SESSION['user_id'])) {
        header('Location: ../login.php');
        exit();
    }
}

// Fungsi check role
function checkRole($allowed_roles) {
    if (!in_array($_SESSION['role'], $allowed_roles)) {
        die('Akses ditolak. Role Anda tidak memiliki izin untuk mengakses halaman ini.');
    }
}

// Get user info
function getUserInfo($pdo, $user_id) {
    $stmt = $pdo->prepare("
        SELECT u.*, p.nama_perusahaan, t.nama_toko, l.nama_level 
        FROM users u 
        LEFT JOIN perusahaan p ON u.id_perusahaan = p.id_perusahaan 
        LEFT JOIN toko t ON u.id_toko = t.id_toko 
        JOIN level l ON u.id_level = l.id_level 
        WHERE u.id_user = ?
    ");
    $stmt->execute([$user_id]);
    return $stmt->fetch();
}

// Helper functions dengan pengecekan agar tidak redeclare
if (!function_exists('e')) {
    function e($s){ 
        return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); 
    }
}

if (!function_exists('rp')) {
    function rp($n){ 
        return 'Rp '.number_format((float)$n, 0, ',', '.'); 
    }
}

if (!function_exists('rupiah')) {
    function rupiah($n){ 
        return 'Rp '.number_format((float)$n, 0, ',', '.'); 
    }
}

// Base URL helper
function base_url($path = '') {
    return '/database-kasir/app/' . ltrim($path, '/');
}

// Redirect helper
function redirect($url) {
    header('Location: ' . $url);
    exit();
}

// Flash message helper
function setFlash($message, $type = 'success') {
    $_SESSION['flash'] = [
        'message' => $message,
        'type' => $type
    ];
}

function getFlash() {
    if (isset($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}

// Date formatter
function formatDate($date, $format = 'd/m/Y H:i') {
    if (empty($date)) return '-';
    $datetime = new DateTime($date);
    return $datetime->format($format);
}

// Validation helper
function isPost() {
    return $_SERVER['REQUEST_METHOD'] === 'POST';
}

function getOld($key, $default = '') {
    return $_POST[$key] ?? $default;
}

// CSRF protection (basic)
function generateCsrfToken() {
    if (!isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verifyCsrfToken($token) {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}
?>
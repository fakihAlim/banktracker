<?php
$host = 'localhost';
$db   = 'bca_tracker';
$user = 'root';
$pass = ''; // Sesuaikan jika ada password
$charset = 'utf8mb4';

$dsn = "mysql:host=$host;dbname=$db;charset=$charset";
$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
     $pdo = new PDO($dsn, $user, $pass, $options);
} catch (\PDOException $e) {
     $errorMessage = $e->getMessage();
     include 'database_error.php';
     exit;
}

// Set session timeout (15 minutes = 900 seconds)
$timeout_duration = 900;
ini_set('session.gc_maxlifetime', $timeout_duration);
session_set_cookie_params($timeout_duration);

session_start();

// Handle Session Timeout
if (isLoggedIn()) {
    if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity'] > $timeout_duration)) {
        session_unset();
        session_destroy();
        header("Location: login.php?msg=timeout");
        exit;
    }
    $_SESSION['last_activity'] = time();
}

function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

function redirect($url) {
    header("Location: $url");
    exit;
}

// Global Auth Check for protected pages
// (This will be included in protected pages)
function checkAuth() {
    if (!isLoggedIn()) {
        redirect('login.php');
    }
}

function isAdmin() {
    return isset($_SESSION['role']) && $_SESSION['role'] === 'admin';
}

function checkAdminAuth() {
    if (!isAdmin()) {
        die("Akses ditolak. Anda bukan admin. <a href='index.php'>Kembali ke Dashboard</a>");
    }
}

/**
 * Escape output for XSS protection
 */
function e($string) {
    return htmlspecialchars($string, ENT_QUOTES, 'UTF-8');
}
?>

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

// Secure Session Cookie Settings
session_set_cookie_params([
    'lifetime' => $timeout_duration,
    'path' => '/',
    'domain' => '',
    'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on',
    'httponly' => true,
    'samesite' => 'Lax'
]);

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

// Generate CSRF Token if not set
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

/**
 * Get current CSRF token
 */
function getCsrfToken() {
    return $_SESSION['csrf_token'] ?? '';
}

/**
 * Output CSRF hidden input field
 */
function csrfField() {
    return '<input type="hidden" name="csrf_token" value="' . e(getCsrfToken()) . '">';
}

/**
 * Validate CSRF token from POST request
 */
function validateCsrfToken() {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $token = $_POST['csrf_token'] ?? '';
        if (empty($token) || !hash_equals(getCsrfToken(), $token)) {
            http_response_code(403);
            die("Error: Request validation failed (CSRF token invalid).");
        }
    }
}

/**
 * Validate CSRF token from GET query string
 */
function validateCsrfGetToken() {
    $token = $_GET['csrf_token'] ?? '';
    if (empty($token) || !hash_equals(getCsrfToken(), $token)) {
        http_response_code(403);
        die("Error: Request validation failed (CSRF token invalid).");
    }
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

    // Whitelist active_bank session variable to prevent SQL Injection
    if (isset($_SESSION['active_bank'])) {
        $allowed_banks = ['bca', 'bsi', 'maybank', 'cimb'];
        if (!in_array($_SESSION['active_bank'], $allowed_banks)) {
            unset($_SESSION['active_bank']);
            redirect('dashboard.php');
        }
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

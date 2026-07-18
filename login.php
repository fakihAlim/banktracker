<?php
require 'config.php';

if (isLoggedIn()) {
    redirect('dashboard.php');
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validateCsrfToken();
    $username = $_POST['username'] ?? '';
    $password = $_POST['password'] ?? '';

    if ($username && $password) {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ?");
        $stmt->execute([$username]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password'])) {
            // Prevent Session Fixation by regenerating session ID on successful login
            session_regenerate_id(true);

            $_SESSION['user_id'] = $user['id'];
            $_SESSION['username'] = $user['username'];
            $_SESSION['role'] = $user['role'] ?? 'admin';
            redirect('dashboard.php');
        } else {
            $error = 'Username atau Password salah!';
        }
    } else {
        $error = 'Silakan isi semua field!';
    }
}

$timeout_msg = '';
if (isset($_GET['msg']) && $_GET['msg'] === 'timeout') {
    $timeout_msg = 'Sesi Anda telah berakhir (15 menit). Silakan login kembali.';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Bank Tracker</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background-color: #f0f2f5; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
        .login-container { max-width: 400px; margin-top: 100px; }
        .card { border: none; border-radius: 12px; box-shadow: 0 4px 12px rgba(0,0,0,0.1); }
        .btn-bca { background-color: #005696; color: white; font-weight: 600; }
        .btn-bca:hover { background-color: #00447a; color: white; }
        .login-header { color: #005696; font-weight: 700; text-align: center; margin-bottom: 20px; }
    </style>
</head>
<body>
<div class="container d-flex justify-content-center">
    <div class="login-container w-100">
        <div class="card p-4">
            <h3 class="login-header">Bank Tracker</h3>
            <?php if ($error): ?>
                <div class="alert alert-danger py-2"><?php echo e($error); ?></div>
            <?php endif; ?>
            <?php if ($timeout_msg): ?>
                <div class="alert alert-warning py-2 small"><?php echo e($timeout_msg); ?></div>
            <?php endif; ?>
            <form method="POST">
                <?php echo csrfField(); ?>
                <div class="mb-3">
                    <label class="form-label">Username</label>
                    <input type="text" name="username" class="form-control" required autofocus>
                </div>
                <div class="mb-3">
                    <label class="form-label">Password</label>
                    <input type="password" name="password" class="form-control" required>
                </div>
                <button type="submit" class="btn btn-bca w-100 py-2">LOG IN</button>
            </form>
        </div>
    </div>
</div>
</body>
</html>

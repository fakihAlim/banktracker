<?php
require 'config.php';
checkAuth();
checkAdminAuth();

// Initialize variables
$message = '';
$status = '';
$action = $_GET['action'] ?? 'list';
$id = $_GET['id'] ?? null;

// Handle Delete
if ($action === 'delete' && $id) {
    validateCsrfGetToken();
    if ($id == $_SESSION['user_id']) {
        $message = "Anda tidak dapat menghapus akun Anda sendiri!";
        $status = 'danger';
    } else {
        $stmt = $pdo->prepare("DELETE FROM users WHERE id = ?");
        $stmt->execute([$id]);
        $message = "User berhasil dihapus.";
        $status = 'success';
    }
    $action = 'list';
}


// Handle Form Submission (Add / Edit)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validateCsrfToken();
    $username = $_POST['username'] ?? '';
    $role = $_POST['role'] ?? 'user';
    // Strict Whitelist validation for user roles
    if (!in_array($role, ['admin', 'user'])) {
        $role = 'user';
    }
    $password = $_POST['password'] ?? '';
    $user_id = $_POST['user_id'] ?? null;

    if ($user_id) {
        // Edit mode
        if (!empty($password)) {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare("UPDATE users SET username = ?, role = ?, password = ? WHERE id = ?");
            $stmt->execute([$username, $role, $hash, $user_id]);
        } else {
            $stmt = $pdo->prepare("UPDATE users SET username = ?, role = ? WHERE id = ?");
            $stmt->execute([$username, $role, $user_id]);
        }
        $message = "User berhasil diperbarui.";
        $status = 'success';
        $action = 'list';
    } else {
        // Add mode
        if (empty($password)) {
            $message = "Password wajib diisi untuk user baru.";
            $status = 'danger';
            $action = 'add';
        } else {
            // Check if username exists
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE username = ?");
            $stmt->execute([$username]);
            if ($stmt->fetchColumn() > 0) {
                $message = "Username sudah digunakan!";
                $status = 'danger';
                $action = 'add';
            } else {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare("INSERT INTO users (username, password, role) VALUES (?, ?, ?)");
                $stmt->execute([$username, $hash, $role]);
                $new_user_id = $pdo->lastInsertId();


                $message = "User berhasil ditambahkan.";
                $status = 'success';
                $action = 'list';
            }
        }
    }
}

// Fetch Users for List View
if ($action === 'list') {
    $users = $pdo->query("SELECT u.id, u.username, u.role FROM users u ORDER BY u.id ASC")->fetchAll();
}

// Fetch single User for Edit View
$edit_user = null;
if ($action === 'edit' && $id) {
    $stmt = $pdo->prepare("SELECT id, username, role FROM users WHERE id = ?");
    $stmt->execute([$id]);
    $edit_user = $stmt->fetch();
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manajemen Akun - BCA Tracker</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.datatables.net/1.13.4/css/dataTables.bootstrap5.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <style>
        :root { --bca-blue: #005696; --bca-yellow: #fadb00; }
        body { background-color: #f8f9fa; font-family: 'Inter', sans-serif; }
        .sidebar { background-color: var(--bca-blue); color: white; min-height: 100vh; width: 250px; position: fixed; box-shadow: 2px 0 5px rgba(0,0,0,0.1); }
        .sidebar .nav-link { color: rgba(255,255,255,0.8); margin: 5px 15px; border-radius: 8px; }
        .sidebar .nav-link.active { background-color: rgba(255,255,255,0.2); color: white; }
        .sidebar .nav-link:hover { background-color: rgba(255,255,255,0.1); color: white; }
        .main-content { margin-left: 250px; padding: 20px; }
        .card { border: none; border-radius: 12px; box-shadow: 0 4px 6px rgba(0,0,0,0.05); }
        .card-header { background: white; border-bottom: 1px solid #eee; font-weight: 700; color: var(--bca-blue); }
        #sessionTimerBadge { border-radius: 6px; font-weight: 700; color: #ffc107; background: rgba(0,0,0,0.3); padding: 5px 10px; margin-top: 15px; display: inline-block; }
    </style>
</head>
<body>

<div class="sidebar d-flex flex-column p-3">
    <h4 class="text-center py-4 fw-bold"><i class="fa-solid fa-building-columns me-2"></i>BCA Tracker</h4>
    <nav class="nav flex-column">
        <a class="nav-link" href="index.php"><i class="fa-solid fa-chart-line me-2"></i> Dashboard</a>
        <a class="nav-link" href="upload.php"><i class="fa-solid fa-cloud-arrow-up me-2"></i> Upload Statement</a>
        <a class="nav-link" href="export.php"><i class="fa-solid fa-file-export me-2"></i> Export Data</a>
        <?php if (isAdmin()): ?>
        <hr class="mx-3 text-white-50">
        <div class="px-3 mb-2 small text-white-50 fw-bold text-uppercase">Admin Area</div>
        <a class="nav-link active" href="users.php"><i class="fa-solid fa-users me-2"></i> Manajemen Akun</a>
        <?php endif; ?>
        <hr class="mx-3">
        <a class="nav-link" href="logout.php"><i class="fa-solid fa-right-from-bracket me-2"></i> Logout</a>
    </nav>
    <div class="mt-auto px-1 text-center border-top pt-3" style="border-top: 1px solid rgba(255,255,255,0.1) !important;">
        <small class="d-block mb-1 text-white-50">Sesi Berakhir Dalam:</small>
        <span id="sessionTimerBadge"><i class="fa-solid fa-clock me-1"></i> <span id="timerText">15:00</span></span>
    </div>
</div>

<div class="main-content">
    <div class="container-fluid">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2 class="fw-bold mb-0">Manajemen Akun</h2>
                <div class="text-muted small mt-1">
                    <i class="fa-solid fa-user-circle me-1"></i> Login sebagai Admin: <strong><?php echo e($_SESSION['username'] ?? 'Admin'); ?></strong>
                </div>
            </div>
            <?php if ($action === 'list'): ?>
                <a href="users.php?action=add" class="btn btn-primary"><i class="fa-solid fa-plus me-1"></i> Tambah User Baru</a>
            <?php else: ?>
                <a href="users.php" class="btn btn-secondary"><i class="fa-solid fa-arrow-left me-1"></i> Kembali</a>
            <?php endif; ?>
        </div>

        <?php if ($message): ?>
            <div class="alert alert-<?php echo e($status); ?> alert-dismissible fade show" role="alert">
                <?php echo e($message); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <?php if ($action === 'list'): ?>
            <div class="card">
                <div class="card-header p-3">
                    <i class="fa-solid fa-users me-2"></i> Daftar Pengguna Sistem
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table id="usersTable" class="table table-hover align-middle">
                            <thead class="table-light">
                                <tr>
                                    <th>ID</th>
                                    <th>Username</th>
                                    <th>Role</th>
                                    <th class="text-end" style="width: 200px;">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($users as $u): ?>
                                <tr>
                                    <td><?php echo e($u['id']); ?></td>
                                    <td class="fw-bold"><?php echo e($u['username']); ?></td>
                                    <td>
                                        <?php if ($u['role'] === 'admin'): ?>
                                            <span class="badge bg-primary">Admin</span>
                                        <?php else: ?>
                                            <span class="badge bg-secondary">User</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end">

                                        <a href="users.php?action=edit&id=<?php echo $u['id']; ?>" class="btn btn-sm btn-outline-primary me-1"><i class="fa-solid fa-pen-to-square"></i> Edit</a>
                                        <?php if ($u['id'] != $_SESSION['user_id']): ?>
                                        <a href="users.php?action=delete&id=<?php echo $u['id']; ?>&csrf_token=<?php echo urlencode(getCsrfToken()); ?>" class="btn btn-sm btn-outline-danger" onclick="return confirm('Apakah Anda yakin ingin menghapus user ini?')"><i class="fa-solid fa-trash"></i> Hapus</a>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        <?php elseif ($action === 'add' || $action === 'edit'): ?>
            <div class="card" style="max-width: 600px;">
                <div class="card-header p-3">
                    <i class="fa-solid fa-user-<?php echo $action === 'edit' ? 'pen' : 'plus'; ?> me-2"></i> 
                    <?php echo $action === 'edit' ? 'Edit User' : 'Tambah User Baru'; ?>
                </div>
                <div class="card-body p-4">
                    <form method="POST" action="users.php?action=<?php echo $action; ?>">
                        <?php echo csrfField(); ?>
                        <?php if ($action === 'edit'): ?>
                            <input type="hidden" name="user_id" value="<?php echo $edit_user['id']; ?>">
                        <?php endif; ?>
                        
                        <div class="mb-3">
                            <label class="form-label fw-bold">Username</label>
                            <input type="text" name="username" class="form-control" required value="<?php echo e($edit_user['username'] ?? ''); ?>">
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label fw-bold">Role (Hak Akses)</label>
                            <select name="role" class="form-select" required>
                                <option value="user" <?php echo (($edit_user['role'] ?? '') === 'user') ? 'selected' : ''; ?>>User (Fitur Sama, Tanpa Manajemen Akun)</option>
                                <option value="admin" <?php echo (($edit_user['role'] ?? '') === 'admin') ? 'selected' : ''; ?>>Admin (Akses Penuh)</option>
                            </select>
                        </div>
                        
                        <div class="mb-4">
                            <label class="form-label fw-bold">Password</label>
                            <input type="password" name="password" class="form-control" <?php echo $action === 'add' ? 'required' : ''; ?>>
                            <?php if ($action === 'edit'): ?>
                                <div class="form-text">Biarkan kosong jika tidak ingin mengubah password.</div>
                            <?php endif; ?>
                        </div>
                        
                        <button type="submit" class="btn btn-primary w-100 py-2"><i class="fa-solid fa-save me-2"></i> Simpan Data User</button>
                    </form>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
    let timeLeft = <?php echo $timeout_duration; ?>;
    const timerText = document.getElementById('timerText');
    function updateTimer() {
        const min = Math.floor(timeLeft / 60);
        const sec = timeLeft % 60;
        timerText.innerText = `${min}:${sec < 10 ? '0' : ''}${sec}`;
        if (timeLeft <= 0) {
            window.location.href = 'logout.php?msg=timeout';
        }
        timeLeft--;
    }
    setInterval(updateTimer, 1000);
    updateTimer();
</script>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.datatables.net/1.13.4/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.4/js/dataTables.bootstrap5.min.js"></script>
<script>
    $(document).ready(function() {
        $('#usersTable').DataTable({
            pageLength: 50,
            language: {
                search: "Cari User:",
                lengthMenu: "Tampilkan _MENU_ baris",
                info: "Menampilkan _START_ sampai _END_ dari _TOTAL_ data"
            }
        });
    });
</script>
</body>
</html>

<?php
require 'config.php';
checkAuth();

if (!isset($_SESSION['active_bank'])) {
    redirect('dashboard.php');
}
$active_bank = $_SESSION['active_bank'];
// Strict whitelist check
if (!in_array($active_bank, ['bca', 'bsi', 'maybank', 'cimb'])) {
    redirect('dashboard.php');
}

$message = '';
$error_message = '';

if (isset($_SESSION['import_success_msg'])) {
    $message = $_SESSION['import_success_msg'];
    unset($_SESSION['import_success_msg']);
}

// Handle Settings Update
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validateCsrfToken();
    if (isset($_POST['update_initial'])) {
        $bal_raw = $_POST['initial_balance'];
        // Remove spaces and currency symbols if any
        $bal_raw = preg_replace('/[^\d,.\-]/', '', $bal_raw);
        if (strpos($bal_raw, ',') !== false && strpos($bal_raw, '.') !== false) {
            $bal = (strrpos($bal_raw, ',') > strrpos($bal_raw, '.')) ? (float)str_replace(',', '.', str_replace('.', '', $bal_raw)) : (float)str_replace(',', '', $bal_raw);
        } else {
            $bal = (float)str_replace(',', '.', $bal_raw);
        }
        $date = $_POST['initial_date'];
        $uid = $_SESSION['user_id'];
        
        $stmt = $pdo->prepare("INSERT INTO settings (setting_key, setting_value, user_id) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE setting_value = ?");
        $stmt->execute([$active_bank . '_initial_balance', $bal, $uid, $bal]);
        $stmt = $pdo->prepare("INSERT INTO settings (setting_key, setting_value, user_id) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE setting_value = ?");
        $stmt->execute([$active_bank . '_initial_date', $date, $uid, $date]);
        $message = "Saldo awal berhasil diperbarui!";
    } elseif (isset($_POST['reset_data'])) {
        $stmt = $pdo->prepare("DELETE FROM mutasi_$active_bank WHERE user_id = ?");
        $stmt->execute([$_SESSION['user_id']]);
        $message = "Semua riwayat mutasi Anda telah dihapus!";
    } elseif (isset($_POST['delete_selected']) && !empty($_POST['selected_ids'])) {
        $ids = $_POST['selected_ids'];
        $in  = str_repeat('?,', count($ids) - 1) . '?';
        $params = array_merge([$_SESSION['user_id']], $ids);
        $stmt = $pdo->prepare("DELETE FROM mutasi_$active_bank WHERE user_id = ? AND id IN ($in)");
        $stmt->execute($params);
        $message = count($ids) . " data mutasi terpilih berhasil dihapus!";
    } elseif (isset($_POST['execute_bulk_edit']) && !empty($_POST['bulk_ids'])) {
        $ids = $_POST['bulk_ids'];
        $new_type = $_POST['new_type'] ?? 'KEEP';
        $new_nominal_raw = $_POST['new_nominal'] ?? '';
        
        $new_nominal = null;
        if (trim($new_nominal_raw) !== '') {
            $nom_raw = preg_replace('/[^\d,.]/', '', $new_nominal_raw);
            $new_nominal = (strpos($nom_raw, ',') !== false && strrpos($nom_raw, ',') > strrpos($nom_raw, '.')) ? (float)str_replace(',', '.', str_replace('.', '', $nom_raw)) : (float)str_replace(',', '.', str_replace(',', '', $nom_raw));
        }

        $updates = [];
        $params = [];
        
        if ($new_type !== 'KEEP') {
            $updates[] = "tipe = ?";
            $params[] = ($new_type === 'DB' ? 'DB' : 'CR');
        }
        
        if ($new_nominal !== null) {
            $updates[] = "nominal = ?";
            $params[] = $new_nominal;
        }

        if (!empty($updates)) {
            $in = str_repeat('?,', count($ids) - 1) . '?';
            $sql = "UPDATE IGNORE mutasi_$active_bank SET " . implode(', ', $updates) . " WHERE user_id = ? AND id IN ($in)";
            $execute_params = array_merge($params, [$_SESSION['user_id']], $ids);
            
            try {
                $stmt = $pdo->prepare($sql);
                $stmt->execute($execute_params);
                $message = count($ids) . " data mutasi terpilih berhasil diperbarui secara massal!";
            } catch (PDOException $e) {
                $error_message = "Gagal melakukan bulk edit: " . $e->getMessage();
            }
        } else {
            $error_message = "Tidak ada perubahan yang dipilih untuk diedit secara massal.";
        }
    } elseif (isset($_POST['save_transaction'])) {
        $id = $_POST['transaction_id'] ?? null;
        $tanggal = $_POST['tanggal'];
        $keterangan = $_POST['keterangan'];
        $tipe = $_POST['tipe'];
        // Generic number cleaner for nominal
        $nom_raw = preg_replace('/[^\d,.]/', '', $_POST['nominal']);
        $nominal = (strpos($nom_raw, ',') !== false && strrpos($nom_raw, ',') > strrpos($nom_raw, '.')) ? (float)str_replace(',', '.', str_replace('.', '', $nom_raw)) : (float)str_replace(',', '.', str_replace(',', '', $nom_raw));
        
        $uid = $_SESSION['user_id'];
        try {
            if ($id) {
                // Edit
                $stmt = $pdo->prepare("UPDATE mutasi_$active_bank SET tanggal = ?, keterangan = ?, tipe = ?, nominal = ? WHERE id = ? AND user_id = ?");
                $stmt->execute([$tanggal, $keterangan, $tipe, $nominal, $id, $uid]);
                $message = "Transaksi berhasil diperbarui!";
            } else {
                // Add
                $stmt = $pdo->prepare("INSERT INTO mutasi_$active_bank (user_id, tanggal, keterangan, tipe, nominal, saldo_akhir) VALUES (?, ?, ?, ?, ?, 0.00)");
                $stmt->execute([$uid, $tanggal, $keterangan, $tipe, $nominal]);
                $message = "Transaksi baru berhasil ditambahkan!";
            }
        } catch (PDOException $e) {
            if ($e->getCode() == '23000') {
                $error_message = "Gagal menyimpan: Transaksi serupa sudah ada di database (memicu duplikasi data).";
            } else {
                $error_message = "Gagal menyimpan transaksi: " . $e->getMessage();
            }
        }
    }
}

// Get Settings
$stmt = $pdo->prepare("SELECT setting_key, setting_value FROM settings WHERE user_id = ?");
$stmt->execute([$_SESSION['user_id']]);
$settings = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
$initial_balance = (float)($settings[$active_bank . '_initial_balance'] ?? 0);
$initial_date = $settings[$active_bank . '_initial_date'] ?? date('Y-m-d');

// Get Last Inputted Date
$stmt_last = $pdo->prepare("SELECT tanggal FROM mutasi_$active_bank WHERE user_id = ? ORDER BY created_at DESC, id DESC LIMIT 1");
$stmt_last->execute([$_SESSION['user_id']]);
$last_input_date = $stmt_last->fetchColumn();
$last_input_display = $last_input_date ? date('d/m/Y', strtotime($last_input_date)) : 'Belum ada data';

// Default filter month & year (last input date or current date)
$default_filter_month = date('n');
$default_filter_year = date('Y');
$default_start_date = date('Y-m-01');
$default_end_date = date('Y-m-t');
if ($last_input_date) {
    $default_filter_month = (int)date('m', strtotime($last_input_date));
    $default_filter_year = (int)date('Y', strtotime($last_input_date));
    
    $time = strtotime($last_input_date);
    $default_start_date = date('Y-m-01', $time);
    $default_end_date = date('Y-m-t', $time);
}

// Handle Filters
$filter_mode = $_GET['filter_mode'] ?? 'all';
$filter_start = $initial_date;
$filter_end = date('Y-m-d');
$is_filtered = false;

if ($filter_mode === 'range') {
    $filter_start = $_GET['start_date'] ?? $default_start_date;
    $filter_end = $_GET['end_date'] ?? $default_end_date;
    if ($filter_start < $initial_date) $filter_start = $initial_date;
    $is_filtered = true;
} elseif ($filter_mode === 'month') {
    $m = $_GET['filter_month'] ?? $default_filter_month;
    $y = $_GET['filter_year'] ?? $default_filter_year;
    $m = str_pad($m, 2, '0', STR_PAD_LEFT);
    $filter_start = "$y-$m-01";
    $filter_end = date('Y-m-t', strtotime($filter_start));
    if ($filter_start < $initial_date) $filter_start = $initial_date;
    $is_filtered = true;
} else {
    $filter_end = date('Y-m-d', strtotime('+100 years')); // show all
}

// Calculate starting balance up to filter_start if filtered
$starting_balance = $initial_balance;
if ($is_filtered && $filter_start > $initial_date) {
    $stmt_prev = $pdo->prepare("SELECT 
        SUM(CASE WHEN tipe = 'CR' THEN nominal ELSE 0 END) as sum_cr, 
        SUM(CASE WHEN tipe = 'DB' THEN nominal ELSE 0 END) as sum_db 
        FROM mutasi_$active_bank WHERE user_id = ? AND tanggal >= ? AND tanggal < ?");
    $stmt_prev->execute([$_SESSION['user_id'], $initial_date, $filter_start]);
    $prev_sums = $stmt_prev->fetch(PDO::FETCH_ASSOC);
    $starting_balance += ($prev_sums['sum_cr'] ?? 0);
    $starting_balance -= ($prev_sums['sum_db'] ?? 0);
}

$start_date_display = $is_filtered ? $filter_start : $initial_date;

// Get Data (Ordered Ascending for running balance calculation)
$stmt_list = $pdo->prepare("SELECT * FROM mutasi_$active_bank WHERE user_id = ? AND tanggal >= ? AND tanggal <= ? ORDER BY tanggal ASC, id ASC");
$stmt_list->execute([$_SESSION['user_id'], $filter_start, $filter_end]);
$mutasi_raw = $stmt_list->fetchAll();

// Calculate Running Balance
$running_balance = $starting_balance;
$total_cr = 0;
$total_db = 0;
$processed_mutasi = [];

foreach ($mutasi_raw as $row) {
    if ($row['tipe'] === 'CR') {
        $running_balance += $row['nominal']; // Kredit adds
        $total_cr += $row['nominal'];
    } else {
        $running_balance -= $row['nominal']; // Debet subtracts
        $total_db += $row['nominal'];
    }
    $row['dynamic_saldo'] = $running_balance;
    $processed_mutasi[] = $row;
}

// For display: Keep ascending as requested
$mutasi = $processed_mutasi;
$saldo_akhir = $running_balance;


// Define bank info for display
$bank_names = [
    'bca' => 'BCA',
    'bsi' => 'BSI',
    'maybank' => 'MayBank',
    'cimb' => 'CIMB Niaga'
];
$bank_name = $bank_names[$active_bank] ?? 'Bank';

// Colors
$theme_colors = [
    'bca' => '#005696',
    'bsi' => '#00a651',
    'maybank' => '#ffcc00',
    'cimb' => '#7b1113'
];
$theme_color = $theme_colors[$active_bank] ?? '#005696';
$sidebar_text = ($active_bank === 'maybank') ? '#333' : 'white';
$sidebar_hover = ($active_bank === 'maybank') ? 'rgba(0,0,0,0.1)' : 'rgba(255,255,255,0.1)';
$sidebar_active = ($active_bank === 'maybank') ? 'rgba(0,0,0,0.2)' : 'rgba(255,255,255,0.2)';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo e($bank_name); ?> - Bank Tracker</title>
    <!-- Bootstrap 5 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- DataTables CDN -->
    <link href="https://cdn.datatables.net/1.13.4/css/dataTables.bootstrap5.min.css" rel="stylesheet">
    <!-- FontAwesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <style>
        :root { --theme-color: <?php echo $theme_color; ?>; }
        body { background-color: #f8f9fa; font-family: 'Inter', sans-serif; }
        .sidebar { background-color: var(--theme-color); color: <?php echo $sidebar_text; ?>; min-height: 100vh; width: 250px; position: fixed; box-shadow: 2px 0 5px rgba(0,0,0,0.1); }
        .sidebar .nav-link { color: <?php echo $sidebar_text; ?>; opacity: 0.8; margin: 5px 15px; border-radius: 8px; }
        .sidebar .nav-link.active { background-color: <?php echo $sidebar_active; ?>; color: <?php echo $sidebar_text; ?>; opacity: 1; }
        .sidebar .nav-link:hover { background-color: <?php echo $sidebar_hover; ?>; color: <?php echo $sidebar_text; ?>; opacity: 1; }
        .main-content { margin-left: 250px; padding: 20px; }
        .stat-card { border: none; border-radius: 12px; box-shadow: 0 4px 6px rgba(0,0,0,0.05); }
        .card-header { background: white; border-bottom: 1px solid #eee; font-weight: 700; color: var(--theme-color); }
        .badge-db { background-color: #ffe6e6; color: #dc3545; }
        .badge-cr { background-color: #e6f7e9; color: #28a745; }
        #sessionTimerBadge { border-radius: 6px; font-weight: 700; color: #ffc107; background: rgba(0,0,0,0.3); padding: 5px 10px; margin-top: 15px; display: inline-block; }
        
        /* Floating Action Bar styling */
        .floating-action-bar {
            position: fixed;
            bottom: 25px;
            left: calc(50% + 125px); /* Offset by half of sidebar width */
            transform: translateX(-50%);
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(8px);
            -webkit-backdrop-filter: blur(8px);
            border: 1px solid rgba(0, 0, 0, 0.12);
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.15);
            border-radius: 50px;
            padding: 10px 25px;
            z-index: 1040;
            display: flex;
            align-items: center;
            gap: 15px;
            transition: all 0.3s ease-in-out;
        }
        @media (max-width: 768px) {
            .floating-action-bar {
                left: 50%;
                width: 90%;
            }
        }
    </style>
</head>
<body>

<div class="sidebar d-flex flex-column p-3">
    <h4 class="text-center py-4 fw-bold"><i class="fa-solid fa-building-columns me-2"></i>Bank Tracker</h4>
    <div class="text-center mb-4 pb-2 border-bottom" style="border-color: <?php echo $sidebar_hover; ?> !important; opacity: 0.9;">
        <strong><?php echo e($bank_name); ?></strong>
    </div>
    <nav class="nav flex-column">
        <a class="nav-link" href="dashboard.php"><i class="fa-solid fa-arrow-left me-2"></i> Ganti Bank</a>
        <a class="nav-link active" href="index.php"><i class="fa-solid fa-chart-line me-2"></i> Dashboard</a>
        <a class="nav-link" href="upload.php"><i class="fa-solid fa-cloud-arrow-up me-2"></i> Upload Statement</a>
        <a class="nav-link" href="export.php"><i class="fa-solid fa-file-export me-2"></i> Export Data</a>
        <?php if (isAdmin()): ?>
        <hr class="mx-3 text-white-50">
        <div class="px-3 mb-2 small text-white-50 fw-bold text-uppercase">Admin Area</div>
        <a class="nav-link" href="users.php"><i class="fa-solid fa-users me-2"></i> Manajemen Akun</a>
        <?php endif; ?>
        <hr class="mx-3" style="border-color: <?php echo $sidebar_hover; ?>; opacity: 1;">
        <a class="nav-link" href="logout.php"><i class="fa-solid fa-right-from-bracket me-2"></i> Logout</a>
    </nav>
    <div class="mt-auto px-1 text-center border-top pt-3" style="border-color: <?php echo $sidebar_hover; ?> !important;">
        <small class="d-block mb-1 text-white-50">Sesi Berakhir Dalam:</small>
        <span id="sessionTimerBadge"><i class="fa-solid fa-clock me-1"></i> <span id="timerText">15:00</span></span>
    </div>
</div>

<div class="main-content">
    <div class="container-fluid">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2 class="fw-bold mb-0"><?php echo e($bank_name); ?> - Mutasi</h2>
                <div class="text-muted small mt-1">
                    <i class="fa-solid fa-user-circle me-1"></i> Selamat datang, <strong><?php echo e($_SESSION['username'] ?? 'User'); ?></strong>
                    <span class="mx-2 text-muted-30">|</span>
                    <i class="fa-solid fa-calendar-day me-1"></i> Data Terakhir Diinput: <strong><?php echo $last_input_display; ?></strong>
                </div>
            </div>
            <div class="d-flex gap-2">

                <button class="btn btn-outline-primary btn-sm" data-bs-toggle="collapse" data-bs-target="#settingsCollapse">
                    <i class="fa-solid fa-gear me-1"></i> Pengaturan Saldo Awal
                </button>
                <button class="btn btn-primary btn-sm" onclick="openAddModal()">
                    <i class="fa-solid fa-plus me-1"></i> Tambah Transaksi
                </button>
                <form method="POST" onsubmit="return confirm('Hapus semua data mutasi?')">
                    <?php echo csrfField(); ?>
                    <button type="submit" name="reset_data" class="btn btn-outline-danger btn-sm">
                        <i class="fa-solid fa-trash-can me-1"></i> Kosongkan Data
                    </button>
                </form>
            </div>
        </div>

        <?php if (!empty($message)): ?>
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <?php echo e($message); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        <?php if (!empty($error_message)): ?>
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <i class="fa-solid fa-triangle-exclamation me-2"></i><?php echo e($error_message); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <!-- Settings Collapse -->
        <div class="collapse mb-4" id="settingsCollapse">
            <div class="card card-body shadow-sm border-0">
                <form method="POST" class="row g-3 align-items-end">
                    <?php echo csrfField(); ?>
                    <div class="col-md-4">
                        <label class="form-label small fw-bold">Tanggal Saldo Awal</label>
                        <input type="date" name="initial_date" class="form-control" value="<?php echo e($initial_date); ?>" required>
                    </div>
                    <div class="col-md-5">
                        <label class="form-label small fw-bold">Nominal Saldo Awal (Rp)</label>
                        <input type="text" name="initial_balance" class="form-control" value="<?php echo number_format($initial_balance, 2, '.', ''); ?>" placeholder="Contoh: 5000000.50" required>
                    </div>
                    <div class="col-md-3">
                        <button type="submit" name="update_initial" class="btn btn-primary w-100">Simpan Perubahan</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Filter Card -->
        <div class="card mb-4 shadow-sm border-0">
            <div class="card-body">
                <form method="GET" class="row g-3 align-items-end">
                    <div class="col-md-3">
                        <label class="form-label small fw-bold">Tipe Filter</label>
                        <select name="filter_mode" class="form-select" id="filterMode" onchange="toggleFilterInputs()">
                            <option value="all" <?php echo $filter_mode === 'all' ? 'selected' : ''; ?>>Semua Transaksi</option>
                            <option value="month" <?php echo $filter_mode === 'month' ? 'selected' : ''; ?>>Per Bulan</option>
                            <option value="range" <?php echo $filter_mode === 'range' ? 'selected' : ''; ?>>Rentang Tanggal</option>
                        </select>
                    </div>

                    <!-- Month Filter -->
                    <div class="col-md-3 filter-group-month" style="display: <?php echo $filter_mode === 'month' ? 'block' : 'none'; ?>;">
                        <label class="form-label small fw-bold">Bulan</label>
                        <select name="filter_month" class="form-select">
                            <?php 
                            $m_val = $_GET['filter_month'] ?? $default_filter_month;
                            $months = [1=>'Januari',2=>'Februari',3=>'Maret',4=>'April',5=>'Mei',6=>'Juni',7=>'Juli',8=>'Agustus',9=>'September',10=>'Oktober',11=>'November',12=>'Desember'];
                            foreach($months as $num => $name) {
                                $selected = ($num == $m_val) ? 'selected' : '';
                                echo "<option value='$num' $selected>$name</option>";
                            }
                            ?>
                        </select>
                    </div>
                    <div class="col-md-2 filter-group-month" style="display: <?php echo $filter_mode === 'month' ? 'block' : 'none'; ?>;">
                        <label class="form-label small fw-bold">Tahun</label>
                        <select name="filter_year" class="form-select">
                            <?php 
                            $y_val = $_GET['filter_year'] ?? $default_filter_year;
                            for($i = date('Y'); $i >= 2020; $i--) {
                                $selected = ($i == $y_val) ? 'selected' : '';
                                echo "<option value='$i' $selected>$i</option>";
                            }
                            ?>
                        </select>
                    </div>

                    <!-- Range Filter -->
                    <div class="col-md-3 filter-group-range" style="display: <?php echo $filter_mode === 'range' ? 'block' : 'none'; ?>;">
                        <label class="form-label small fw-bold">Tanggal Awal</label>
                        <input type="date" name="start_date" class="form-control" value="<?php echo $_GET['start_date'] ?? $default_start_date; ?>">
                    </div>
                    <div class="col-md-3 filter-group-range" style="display: <?php echo $filter_mode === 'range' ? 'block' : 'none'; ?>;">
                        <label class="form-label small fw-bold">Tanggal Akhir</label>
                        <input type="date" name="end_date" class="form-control" value="<?php echo $_GET['end_date'] ?? $default_end_date; ?>">
                    </div>

                    <div class="col-md-2">
                        <button type="submit" class="btn btn-primary w-100"><i class="fa-solid fa-filter me-1"></i> Terapkan</button>
                    </div>
                </form>
            </div>
        </div>

        <script>
            function toggleFilterInputs() {
                var mode = document.getElementById('filterMode').value;
                document.querySelectorAll('.filter-group-month').forEach(el => el.style.display = (mode === 'month') ? 'block' : 'none');
                document.querySelectorAll('.filter-group-range').forEach(el => el.style.display = (mode === 'range') ? 'block' : 'none');
            }
        </script>

        <!-- Account Summary Card -->
        <div class="card mb-4 stat-card shadow-sm">
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-borderless mb-0" style="background-color: #f2f2f2;">
                        <tbody>
                            <tr>
                                <td class="ps-4 fw-bold" style="color: <?php echo $theme_color; ?>; width: 250px;">Saldo Awal (<?php echo date('d/m/Y', strtotime($start_date_display)); ?>)</td>
                                <td class="text-center" style="width: 20px;">:</td>
                                <td class="pe-4 text-end fw-bold" style="color: <?php echo $theme_color; ?>;">
                                    <?php echo number_format($starting_balance, 2, '.', ','); ?>
                                </td>
                            </tr>
                            <tr style="background-color: #e8e8e8;">
                                <td class="ps-4 fw-bold" style="color: <?php echo $theme_color; ?>;">Total Kredit</td>
                                <td class="text-center">:</td>
                                <td class="pe-4 text-end fw-bold" style="color: <?php echo $theme_color; ?>;">
                                    <?php echo number_format($total_cr, 2, '.', ','); ?>
                                </td>
                            </tr>
                            <tr>
                                <td class="ps-4 fw-bold" style="color: <?php echo $theme_color; ?>;">Total Debet</td>
                                <td class="text-center">:</td>
                                <td class="pe-4 text-end fw-bold" style="color: <?php echo $theme_color; ?>;">
                                    <?php echo number_format($total_db, 2, '.', ','); ?>
                                </td>
                            </tr>
                            <tr style="background-color: #e8e8e8;">
                                <td class="ps-4 fw-bold" style="color: <?php echo $theme_color; ?>;">Saldo Akhir</td>
                                <td class="text-center">:</td>
                                <td class="pe-4 text-end fw-bold" style="color: <?php echo $theme_color; ?>;">
                                    <?php echo number_format($saldo_akhir, 2, '.', ','); ?>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="card-footer bg-white border-top-0 py-1"></div>
        </div>

        <!-- Transactions Table -->
        <div class="card stat-card">
            <div class="card-header p-3 d-flex justify-content-between align-items-center">
                <span><i class="fa-solid fa-list me-2"></i> Riwayat Mutasi Rekening</span>
                <div class="d-flex gap-2">
                    <button type="button" id="editBtn" class="btn btn-sm btn-warning d-none" onclick="openEditModal()">
                        <i class="fa-solid fa-pen-to-square me-1"></i> Edit
                    </button>
                    <button type="button" id="duplicateBtn" class="btn btn-sm btn-info d-none" onclick="openDuplicateModal()">
                        <i class="fa-solid fa-copy me-1"></i> Duplikat
                    </button>
                    <button type="button" id="bulkEditBtn" class="btn btn-sm btn-primary d-none" data-bs-toggle="modal" data-bs-target="#bulkEditModal">
                        <i class="fa-solid fa-right-left me-1"></i> Ubah Tipe (DB/CR)
                    </button>
                    <button type="submit" form="bulkDeleteForm" id="deleteBtn" name="delete_selected" class="btn btn-sm btn-danger d-none" onclick="return confirm('Hapus data yang dipilih?')">
                        <i class="fa-solid fa-trash me-1"></i> Hapus Terpilih
                    </button>
                </div>
            </div>
            <div class="card-body">
                <form id="bulkDeleteForm" method="POST">
                    <?php echo csrfField(); ?>
                <div class="table-responsive">
                    <table id="mutasiTable" class="table table-hover align-middle">
                        <thead class="table-light">
                            <tr>
                                <th style="width: 30px;" class="text-center">
                                    <input type="checkbox" class="form-check-input" id="selectAll">
                                </th>
                                <th>Tanggal</th>
                                <th>Keterangan</th>
                                <th>Tipe</th>
                                <th class="text-end">Debet</th>
                                <th class="text-end">Kredit</th>
                                <th class="text-end">Saldo</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($mutasi as $row): ?>
                            <tr>
                                <td class="text-center">
                                    <input type="checkbox" class="form-check-input row-checkbox" name="selected_ids[]" value="<?php echo e($row['id']); ?>"
                                           data-tanggal="<?php echo e($row['tanggal']); ?>"
                                           data-keterangan="<?php echo e($row['keterangan']); ?>" 
                                           data-tipe="<?php echo e($row['tipe']); ?>"
                                           data-nominal="<?php echo e($row['nominal']); ?>">
                                </td>
                                <td data-order="<?php echo e($row['tanggal']); ?>">
                                    <?php echo e(date('d/m/Y', strtotime($row['tanggal']))); ?>
                                </td>
                                <td><small class="text-muted"><?php echo e($row['keterangan']); ?></small></td>
                                <td>
                                    <?php if ($row['tipe'] === 'CR'): ?>
                                        <span class="badge badge-cr">CR</span>
                                    <?php else: ?>
                                        <span class="badge badge-db">DB</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end text-danger fw-semibold">
                                    <?php echo $row['tipe'] === 'DB' ? number_format($row['nominal'], 2, ',', '.') : '-'; ?>
                                </td>
                                <td class="text-end text-success fw-semibold">
                                    <?php echo $row['tipe'] === 'CR' ? number_format($row['nominal'], 2, ',', '.') : '-'; ?>
                                </td>
                                <td class="text-end fw-bold">Rp <?php echo number_format($row['dynamic_saldo'], 2, ',', '.'); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Transaction Modal -->
<div class="modal fade" id="transactionModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-light">
                <h5 class="modal-title fw-bold" id="modalTitle">Tambah Transaksi</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <?php echo csrfField(); ?>
                <div class="modal-body">
                    <input type="hidden" name="transaction_id" id="form_id">
                    <div class="mb-3">
                        <label class="form-label small fw-bold">Tanggal</label>
                        <input type="date" name="tanggal" id="form_tanggal" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold">Keterangan</label>
                        <textarea name="keterangan" id="form_keterangan" class="form-control" rows="3" required></textarea>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label small fw-bold">Tipe</label>
                            <select name="tipe" id="form_tipe" class="form-select" required>
                                <option value="CR">Kredit (Masuk)</option>
                                <option value="DB">Debet (Keluar)</option>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label small fw-bold">Nominal (Rp)</label>
                            <input type="text" name="nominal" id="form_nominal" class="form-control" placeholder="0.00" required>
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-light border-0">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" name="save_transaction" class="btn btn-primary px-4">Simpan Transaksi</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Bulk Edit Modal -->
<div class="modal fade" id="bulkEditModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content border-0 shadow">
            <form method="POST" id="bulkEditForm">
                <?php echo csrfField(); ?>
                <div class="modal-header bg-light">
                    <h5 class="modal-title fw-bold">Bulk Edit Transaksi</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p>Edit massal untuk <strong id="bulkEditCount">0</strong> transaksi terpilih.</p>
                    
                    <div class="mb-3">
                        <label class="form-label small fw-bold">Ubah Tipe</label>
                        <select name="new_type" class="form-select">
                            <option value="KEEP">-- Tetap (Tidak Diubah) --</option>
                            <option value="CR">Kredit (CR / Masuk)</option>
                            <option value="DB">Debet (DB / Keluar)</option>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-bold">Ubah Nominal (Rp)</label>
                        <input type="text" name="new_nominal" class="form-control" placeholder="Biarkan kosong jika tidak ingin mengubah nominal">
                        <div class="form-text small text-muted">Masukkan angka nominal baru jika ingin mengubah semua nominal transaksi terpilih.</div>
                    </div>

                    <!-- Hidden inputs container for selected IDs -->
                    <div id="bulkEditIdsContainer"></div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" name="execute_bulk_edit" class="btn btn-warning px-4 fw-bold">Simpan Perubahan</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Floating Action Bar for selected rows -->
<div id="floatingActionBar" class="floating-action-bar d-none">
    <span class="text-dark small fw-bold">
        <span id="selectedCountBadge" class="badge bg-secondary py-1.5 px-2.5 me-1">0</span> Terpilih
    </span>
    <div class="vr text-dark opacity-25" style="height: 20px;"></div>
    
    <!-- Edit button -->
    <button type="button" id="floatEditBtn" class="btn btn-sm btn-warning rounded-pill px-3 fw-semibold" onclick="openEditModal()">
        <i class="fa-solid fa-pen-to-square me-1"></i> Edit
    </button>
    
    <!-- Duplicate button -->
    <button type="button" id="floatDuplicateBtn" class="btn btn-sm btn-info text-white rounded-pill px-3 fw-semibold" onclick="openDuplicateModal()">
        <i class="fa-solid fa-copy me-1"></i> Duplikat
    </button>
    
    <!-- Bulk Edit Tipe -->
    <button type="button" id="floatBulkEditBtn" class="btn btn-sm btn-primary rounded-pill px-3 fw-semibold" data-bs-toggle="modal" data-bs-target="#bulkEditModal">
        <i class="fa-solid fa-right-left me-1"></i> Ubah Tipe
    </button>
    
    <!-- Delete button -->
    <button type="button" id="floatDeleteBtn" class="btn btn-sm btn-danger rounded-pill px-3 fw-semibold" onclick="submitBulkDeleteFromFloating()">
        <i class="fa-solid fa-trash me-1"></i> Hapus
    </button>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.datatables.net/1.13.4/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.4/js/dataTables.bootstrap5.min.js"></script>
<script>
    $(document).ready(function() {
        function updateActionButtons() {
            var selectedCount = $('.row-checkbox:checked').length;
            
            // Delete & Bulk Edit buttons: visible if at least one is selected
            if (selectedCount >= 1) {
                $('#deleteBtn').removeClass('d-none');
                $('#bulkEditBtn').removeClass('d-none');
                
                // Show floating action bar
                $('#floatingActionBar').removeClass('d-none');
                $('#selectedCountBadge').text(selectedCount);
            } else {
                $('#deleteBtn').addClass('d-none');
                $('#bulkEditBtn').addClass('d-none');
                
                // Hide floating action bar
                $('#floatingActionBar').addClass('d-none');
            }
            
            // Edit & Duplicate buttons: visible ONLY if exactly one is selected
            if (selectedCount === 1) {
                $('#editBtn').removeClass('d-none');
                $('#duplicateBtn').removeClass('d-none');
                
                $('#floatEditBtn').removeClass('d-none');
                $('#floatDuplicateBtn').removeClass('d-none');
            } else {
                $('#editBtn').addClass('d-none');
                $('#duplicateBtn').addClass('d-none');
                
                $('#floatEditBtn').addClass('d-none');
                $('#floatDuplicateBtn').addClass('d-none');
            }
        }

        // Handle Bulk Edit click (both header and floating buttons)
        $('#bulkEditBtn, #floatBulkEditBtn').on('click', function() {
            var selectedIds = [];
            $('.row-checkbox:checked').each(function() {
                selectedIds.push($(this).val());
            });
            
            $('#bulkEditCount').text(selectedIds.length);
            
            // Populate hidden inputs in the bulk edit form
            var container = $('#bulkEditIdsContainer');
            container.empty();
            selectedIds.forEach(function(id) {
                container.append('<input type="hidden" name="bulk_ids[]" value="' + id + '">');
            });
        });

        $('#selectAll').on('click', function() {
            var isChecked = $(this).is(':checked');
            $('.row-checkbox').prop('checked', isChecked);
            updateActionButtons();
        });

        $(document).on('change', '.row-checkbox', function() {
            if (!$(this).is(':checked')) {
                $('#selectAll').prop('checked', false);
            }
            updateActionButtons();
        });

        // Auto-submit filter form on input change
        $('#filterMode, select[name="filter_month"], select[name="filter_year"], input[name="start_date"], input[name="end_date"]').on('change', function() {
            $(this).closest('form').submit();
        });

        // Initialize DataTable
        var table = $('#mutasiTable').DataTable({
            order: [[1, 'asc']], 
            columnDefs: [{ orderable: false, targets: 0 }],
            pageLength: 50,
            language: {
                search: "Cari Transaksi:",
                lengthMenu: "Tampilkan _MENU_ baris",
                info: "Menampilkan _START_ sampai _END_ dari _TOTAL_ data"
            }
        });
        
        table.on('draw', function () {
            $('#selectAll').prop('checked', false);
            updateActionButtons();
        });

        // SESSION TIMER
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
    });

    function openAddModal() {
        $('#modalTitle').text('Tambah Transaksi Baru');
        $('#form_id').val('');
        $('#form_tanggal').val('<?php echo date('Y-m-d'); ?>');
        $('#form_keterangan').val('');
        $('#form_tipe').val('CR');
        $('#form_nominal').val('');
        var modal = new bootstrap.Modal(document.getElementById('transactionModal'));
        modal.show();
    }

    function openEditModal() {
        var $checked = $('.row-checkbox:checked');
        if ($checked.length !== 1) return;

        $('#modalTitle').text('Edit Transaksi');
        $('#form_id').val($checked.val());
        $('#form_tanggal').val($checked.data('tanggal'));
        $('#form_keterangan').val($checked.data('keterangan'));
        $('#form_tipe').val($checked.data('tipe'));
        $('#form_nominal').val($checked.data('nominal'));
        
        var modal = new bootstrap.Modal(document.getElementById('transactionModal'));
        modal.show();
    }

    function openDuplicateModal() {
        var $checked = $('.row-checkbox:checked');
        if ($checked.length !== 1) return;

        $('#modalTitle').text('Duplikat Transaksi');
        $('#form_id').val(''); // Clear ID to create new
        $('#form_tanggal').val($checked.data('tanggal'));
        
        // Handle D-(running number) logic
        let desc = $checked.data('keterangan');
        let match = desc.match(/ D-(\d+)$/);
        if (match) {
            let num = parseInt(match[1]) + 1;
            desc = desc.replace(/ D-\d+$/, " D-" + num);
        } else {
            desc = desc + " D-1";
        }
        
        $('#form_keterangan').val(desc);
        $('#form_tipe').val($checked.data('tipe'));
        $('#form_nominal').val($checked.data('nominal'));
        
        var modal = new bootstrap.Modal(document.getElementById('transactionModal'));
        modal.show();
    }

    function submitBulkDeleteFromFloating() {
        if (confirm('Hapus data yang dipilih?')) {
            $('#bulkDeleteForm').append('<input type="hidden" name="delete_selected" value="1">').submit();
        }
    }
</script>
</body>
</html>

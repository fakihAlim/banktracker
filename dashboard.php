<?php
require 'config.php';
checkAuth();

// Handle Bank Selection
if (isset($_GET['select_bank'])) {
    $allowed_banks = ['bca', 'bsi', 'maybank', 'cimb'];
    if (in_array($_GET['select_bank'], $allowed_banks)) {
        $_SESSION['active_bank'] = $_GET['select_bank'];
        redirect('index.php');
    }
}

// Fetch balances for each bank
$uid = $_SESSION['user_id'];
$balances = [];
$banks = [
    'bca' => ['name' => 'BCA', 'color' => '#005696'],
    'bsi' => ['name' => 'BSI', 'color' => '#00a651'],
    'maybank' => ['name' => 'MayBank', 'color' => '#ffcc00'],
    'cimb' => ['name' => 'CIMB Niaga', 'color' => '#7b1113']
];

foreach ($banks as $key => $info) {
    // get initial balance
    $stmt = $pdo->prepare("SELECT setting_value FROM settings WHERE user_id = ? AND setting_key = ?");
    $stmt->execute([$uid, $key . '_initial_balance']);
    $initial = (float)($stmt->fetchColumn() ?: 0);

    // get initial date
    $stmt = $pdo->prepare("SELECT setting_value FROM settings WHERE user_id = ? AND setting_key = ?");
    $stmt->execute([$uid, $key . '_initial_date']);
    $initial_date = $stmt->fetchColumn() ?: '2000-01-01';

    // get mutasi sum (only transactions on or after the initial date)
    $stmt = $pdo->prepare("SELECT SUM(CASE WHEN tipe='CR' THEN nominal ELSE 0 END) - SUM(CASE WHEN tipe='DB' THEN nominal ELSE 0 END) FROM mutasi_$key WHERE user_id = ? AND tanggal >= ?");
    $stmt->execute([$uid, $initial_date]);
    $mutasi_diff = (float)($stmt->fetchColumn() ?: 0);

    $balances[$key] = $initial + $mutasi_diff;

    // get last inputted transaction date
    $stmt = $pdo->prepare("SELECT tanggal FROM mutasi_$key WHERE user_id = ? ORDER BY created_at DESC, id DESC LIMIT 1");
    $stmt->execute([$uid]);
    $last_date = $stmt->fetchColumn();
    $last_updates[$key] = $last_date ? date('d/m/Y', strtotime($last_date)) : 'Belum ada data';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - Bank Tracker</title>
    <!-- Bootstrap 5 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { background-color: #f8f9fa; font-family: 'Inter', sans-serif; }
        .bca { background-color: #005696; color: white; }
        .bsi { background-color: #00a651; color: white; }
        .maybank { background-color: #ffcc00; color: #333; }
        .cimb { background-color: #7b1113; color: white; }
        .bank-card { 
            border: none; 
            border-radius: 12px; 
            box-shadow: 0 4px 12px rgba(0,0,0,0.1);
            transition: transform 0.2s, box-shadow 0.2s;
            cursor: pointer;
            text-decoration: none;
            display: block;
        }
        .bank-card:hover { 
            transform: translateY(-5px); 
            box-shadow: 0 8px 15px rgba(0,0,0,0.2); 
            opacity: 0.9;
        }
        .bank-title { font-size: 1.5rem; font-weight: 700; margin-bottom: 5px; }
        .bank-balance { font-size: 1.25rem; font-weight: 600; }
        .header-title { color: #005696; font-weight: 700; text-align: center; }
        .logout-btn { position: absolute; top: 20px; right: 20px; }
        a.bank-card { color: inherit; }
        a.bank-card:hover { color: inherit; }
        #sessionTimer { font-weight: 700; color: #ffc107; }
        .session-box { 
            position: absolute; 
            bottom: 20px; 
            left: 20px; 
            right: 20px; 
            background: rgba(0,0,0,0.2); 
            padding: 10px; 
            border-radius: 8px; 
            text-align: center;
            font-size: 0.85rem;
            color: rgba(255,255,255,0.8);
        }
    </style>
</head>
<body>
<div class="container mt-5 position-relative">
    <a href="logout.php" class="btn btn-outline-danger logout-btn"><i class="fa-solid fa-right-from-bracket"></i> Logout</a>
    <div class="text-center mb-5 mt-4">
        <h2 class="header-title"><i class="fa-solid fa-building-columns me-2"></i>Bank Tracker</h2>
        <p class="text-muted">Halo, <strong><?php echo e($_SESSION['username'] ?? 'User'); ?></strong>! Pilih bank yang ingin dikelola.</p>
    </div>

    <div class="row row-cols-1 row-cols-md-2 g-4 mx-auto" style="max-width: 800px;">
        <?php foreach ($banks as $key => $info): ?>
        <div class="col">
            <a href="dashboard.php?select_bank=<?php echo $key; ?>" class="card bank-card <?php echo $key; ?> h-100 p-4">
                <div class="card-body text-center">
                    <h3 class="bank-title"><?php echo e($info['name']); ?></h3>
                    <div class="mt-3">
                        <small style="opacity: 0.8; font-weight: 600;">Saldo Akhir</small>
                        <div class="bank-balance mt-1">Rp <?php echo number_format($balances[$key], 2, ',', '.'); ?></div>
                    </div>
                    <div class="mt-3 pt-2" style="border-top: 1px solid currentColor; opacity: 0.75;">
                        <small style="font-size: 0.8rem;">
                            <i class="fa-solid fa-calendar-day me-1"></i> Data Terakhir: <strong><?php echo $last_updates[$key]; ?></strong>
                        </small>
                    </div>
                </div>
            </a>
        </div>
        <?php endforeach; ?>
    </div>

    <div class="session-box">
        <i class="fa-solid fa-clock me-1"></i> Sesi berakhir dalam: <span id="sessionTimer">15:00</span>
    </div>
</div>

<script>
    let timeLeft = <?php echo $timeout_duration; ?>;
    const timerDisplay = document.getElementById('sessionTimer');
    
    function updateTimer() {
        const minutes = Math.floor(timeLeft / 60);
        const seconds = timeLeft % 60;
        timerDisplay.innerText = `${minutes}:${seconds < 10 ? '0' : ''}${seconds}`;
        
        if (timeLeft <= 0) {
            window.location.href = 'logout.php?msg=timeout';
        }
        timeLeft--;
    }
    
    setInterval(updateTimer, 1000);
    updateTimer();
</script>
</body>
</html>

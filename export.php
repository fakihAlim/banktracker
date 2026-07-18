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

$bank_names = [
    'bca' => 'BCA',
    'bsi' => 'BSI',
    'maybank' => 'MayBank',
    'cimb' => 'CIMB Niaga'
];
$bank_label = $bank_names[$active_bank] ?? strtoupper($active_bank);

$filename = "Mutasi_" . $bank_label . "_" . date('Ymd_His') . ".csv";

header('Content-Type: text/csv');
header('Content-Disposition: attachment; filename="' . $filename . '"');

$output = fopen('php://output', 'w');

// Header CSV
fputcsv($output, ['ID', 'Tanggal', 'Keterangan', 'Tipe', 'Nominal', 'Saldo Akhir', 'Created At']);

// Data Mutasi
$stmt = $pdo->prepare("SELECT * FROM mutasi_$active_bank WHERE user_id = ? ORDER BY tanggal DESC");
$stmt->execute([$_SESSION['user_id']]);
while ($row = $stmt->fetch()) {
    fputcsv($output, [
        $row['id'],
        $row['tanggal'],
        $row['keterangan'],
        $row['tipe'],
        $row['nominal'],
        $row['saldo_akhir'],
        $row['created_at']
    ]);
}

fclose($output);
exit;
?>

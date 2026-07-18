<?php
require 'vendor/autoload.php';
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
$status = '';

// Helper function to check if a transaction already exists in the database
function transactionExists($pdo, $active_bank, $uid, $tx) {
    $truncated_keterangan = substr(trim($tx['keterangan']), 0, 100);
    
    // Strict Whitelisting of bank table suffix to prevent SQL Injection
    $allowed_banks = ['bca', 'bsi', 'maybank', 'cimb'];
    if (!in_array($active_bank, $allowed_banks)) {
        return false;
    }

    // Check constraint unique_tx_refined: (user_id, tanggal, keterangan(100), nominal, tipe)
    $stmt1 = $pdo->prepare("SELECT id FROM mutasi_$active_bank WHERE user_id = ? AND tanggal = ? AND LEFT(keterangan, 100) = ? AND nominal = ? AND tipe = ? LIMIT 1");
    $stmt1->execute([$uid, $tx['tanggal'], $truncated_keterangan, $tx['nominal'], $tx['tipe']]);
    if ($stmt1->fetch() !== false) {
        return true;
    }
    
    // Check constraint unique_tx: (user_id, tanggal, keterangan(100), nominal, tipe, saldo_akhir)
    $stmt2 = $pdo->prepare("SELECT id FROM mutasi_$active_bank WHERE user_id = ? AND tanggal = ? AND LEFT(keterangan, 100) = ? AND nominal = ? AND tipe = ? AND saldo_akhir = ? LIMIT 1");
    $stmt2->execute([$uid, $tx['tanggal'], $truncated_keterangan, $tx['nominal'], $tx['tipe'], $tx['saldo']]);
    if ($stmt2->fetch() !== false) {
        return true;
    }
    
    return false;
}

// Handle Cancel Import
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cancel_import'])) {
    validateCsrfToken();
    unset($_SESSION['pending_import']);
    header("Location: upload.php");
    exit;
}

// Handle Confirm Import
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['confirm_import'])) {
    validateCsrfToken();
    if (isset($_SESSION['pending_import']) && $_SESSION['pending_import']['bank'] === $active_bank) {
        try {
            $transactions = $_SESSION['pending_import']['transactions'];
            $uid = $_SESSION['user_id'];
            $count = 0;
            
            $stmt = $pdo->prepare("INSERT INTO mutasi_$active_bank (user_id, tanggal, keterangan, nominal, tipe, saldo_akhir) VALUES (?, ?, ?, ?, ?, ?)");
            
            foreach ($transactions as $tx) {
                // Re-verify if not exists to prevent any concurrency race condition
                if (!$tx['exists'] && !transactionExists($pdo, $active_bank, $uid, $tx)) {
                    $stmt->execute([$uid, $tx['tanggal'], $tx['keterangan'], $tx['nominal'], $tx['tipe'], $tx['saldo']]);
                    $count++;
                }
            }
            
            // Detect the month and year of the imported data (from the first transaction)
            $redirect_url = 'index.php';
            if (!empty($transactions)) {
                $first_tx = reset($transactions);
                $tx_time = strtotime($first_tx['tanggal']);
                $m = date('n', $tx_time); // Month (1-12)
                $y = date('Y', $tx_time); // Year (4 digits)
                $redirect_url = "index.php?filter_mode=month&filter_month=$m&filter_year=$y";
            }
            
            unset($_SESSION['pending_import']);
            $_SESSION['import_success_msg'] = "Berhasil mengimpor $count transaksi baru.";
            redirect($redirect_url);
        } catch (Exception $e) {
            $message = "Error saat menyimpan ke database: " . $e->getMessage();
            $status = "danger";
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['statement'])) {
    validateCsrfToken();
    $file = $_FILES['statement'];
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    
    if ($ext !== 'pdf' && $ext !== 'csv') {
        $message = "Format file harus PDF atau CSV!";
        $status = "danger";
    } else {
        try {
            $current_year = date('Y');
            $transactions = [];

            $cleanNum = function($val) {
                $val = trim($val);
                if (empty($val)) return 0;
                // Remove non-numeric except dot and comma
                $val = preg_replace('/[^\d,.]/', '', $val);
                // Determine if comma is decimal (BCA uses comma for decimals)
                if (strpos($val, ',') !== false && strpos($val, '.') !== false) {
                    return (strrpos($val, ',') > strrpos($val, '.')) ? (float)str_replace(',', '.', str_replace('.', '', $val)) : (float)str_replace(',', '', $val);
                }
                return (float)str_replace(',', '.', $val); 
            };
            
            if ($ext === 'pdf') {
                $parser = new \Smalot\PdfParser\Parser();
                $pdf = $parser->parseFile($file['tmp_name']);
                $text = $pdf->getText(); 

                // Fallback for empty text
                if (empty(trim($text))) {
                    foreach ($pdf->getPages() as $page) {
                        $text .= $page->getText() . "\n";
                    }
                }

                $_SESSION['last_raw_text'] = trim($text);
                $_SESSION['page_count'] = count($pdf->getPages());
                $_SESSION['pdf_details'] = $pdf->getDetails();

                if (empty(trim($text))) {
                    throw new Exception("Raw Text Kosong: PDF ini tidak terbaca sebagai teks.");
                }

                $lines = explode("\n", str_replace("\r", "", $text));
                $temp_tx = null;

                    if ($active_bank === 'bca') {
                    // --- BCA PDF PARSER ---
                    
                    // Try to extract year from header (PERIODE : JANUARI 2016)
                    $extracted_year = date('Y');
                    foreach ($lines as $line) {
                        if (preg_match('/PERIODE\s*:\s*([A-Z]+)\s*(\d{4})/i', $line, $pm)) {
                            $extracted_year = $pm[2];
                            break;
                        }
                    }

                    foreach ($lines as $line) {
                        $line = trim($line);
                        if (empty($line)) continue;

                        if (preg_match('/TANGGAL|KETERANGAN|CBG|MUTASI|SALDO|SALDO AWAL :|MUTASI CR :|MUTASI DB :|SALDO AKHIR :|Bersambung/i', $line)) {
                            if ($temp_tx) { $transactions[] = $temp_tx; $temp_tx = null; }
                            continue;
                        }

                        // Try to match date at the beginning
                        if (preg_match('/^(\d{2}\/\d{2})\s+(.*)$/', $line, $matches)) {
                            if ($temp_tx) $transactions[] = $temp_tx;
                            
                            $raw_date = $matches[1];
                            $remaining = trim($matches[2]);
                            $date_parts = explode('/', $raw_date);
                            // Use extracted year instead of current year
                            $formatted_date = "$extracted_year-$date_parts[1]-$date_parts[0]";
                            
                            if (stripos($remaining, 'SALDO AWAL') !== false) { $temp_tx = null; continue; }
                            
                            $temp_tx = ['tanggal' => $formatted_date, 'keterangan' => $remaining, 'nominal' => 0, 'tipe' => 'CR', 'saldo' => 0];

                            // Enhanced regex to find amounts at the end of the line
                            // It looks for one or two occurrences of (Numeric_Value + Optional_DB/CR)
                            // Using negative lookarounds instead of \b to allow cases like 50,000.00DB (no space)
                            // Enhanced regex to find amounts: supports both US (1,000.00) and ID (1.000,00) formats
                            if (preg_match_all('/(?<![\d\.,])([\d\.,]+[,\.]\d{2})(?!\d)\s*(DB|CR)?/i', $remaining, $amt_matches, PREG_SET_ORDER)) {
                                $count = count($amt_matches);
                                if ($count >= 2) {
                                    // If 2 or more amounts, check if they are at the end of the line
                                    $mutasi_idx = -1;
                                    $saldo_idx = -1;

                                    // Let's re-verify the matches are likely column values
                                    // We'll take the LAST two matches that are at the end part of the string
                                    $mutasi_idx = $count - 2;
                                    $saldo_idx = $count - 1;
                                    
                                    $temp_tx['nominal'] = $cleanNum($amt_matches[$mutasi_idx][1]);
                                    $temp_tx['tipe'] = (stripos($amt_matches[$mutasi_idx][2] ?? '', 'DB') !== false) ? 'DB' : 'CR';
                                    $temp_tx['saldo'] = $cleanNum($amt_matches[$saldo_idx][1]);
                                    
                                    // Strip the amounts from keterangan
                                    $temp_tx['keterangan'] = trim(substr($remaining, 0, strpos($remaining, $amt_matches[$mutasi_idx][0])));
                                } elseif ($count == 1) {
                                    // If only 1 amount, it's definitely Nominal
                                    $temp_tx['nominal'] = $cleanNum($amt_matches[0][1]);
                                    $temp_tx['tipe'] = (stripos($amt_matches[0][2] ?? '', 'DB') !== false) ? 'DB' : 'CR';
                                    $temp_tx['keterangan'] = trim(substr($remaining, 0, strpos($remaining, $amt_matches[0][0])));
                                }
                            }
                        } else if ($temp_tx) {
                            // Non-date line: check if it contains amounts (for multi-line entries where amounts are on the last line)
                            if (preg_match_all('/(?<![\d\.,])([\d\.,]+[,\.]\d{2})(?!\d)\s*(DB|CR)?/i', $line, $amt_matches, PREG_SET_ORDER)) {
                                $count = count($amt_matches);
                                if ($count >= 2) {
                                    $mutasi_idx = $count - 2;
                                    $saldo_idx = $count - 1;
                                    $temp_tx['nominal'] = $cleanNum($amt_matches[$mutasi_idx][1]);
                                    $temp_tx['tipe'] = (stripos($amt_matches[$mutasi_idx][2] ?? '', 'DB') !== false) ? 'DB' : 'CR';
                                    $temp_tx['saldo'] = $cleanNum($amt_matches[$saldo_idx][1]);
                                    
                                    // Add the part of the line before the amount to keterangan
                                    $extra_desc = trim(substr($line, 0, strpos($line, $amt_matches[$mutasi_idx][0])));
                                    if (!empty($extra_desc)) $temp_tx['keterangan'] .= " " . $extra_desc;
                                } elseif ($count == 1) {
                                    $temp_tx['nominal'] = $cleanNum($amt_matches[0][1]);
                                    $temp_tx['tipe'] = (stripos($amt_matches[0][2] ?? '', 'DB') !== false) ? 'DB' : 'CR';
                                    $extra_desc = trim(substr($line, 0, strpos($line, $amt_matches[0][0])));
                                    if (!empty($extra_desc)) $temp_tx['keterangan'] .= " " . $extra_desc;
                                } else {
                                    $temp_tx['keterangan'] .= " " . $line;
                                }
                            } else {
                                $temp_tx['keterangan'] .= " " . $line;
                            }
                        } 
                    }
                if ($temp_tx) $transactions[] = $temp_tx;
            } elseif ($active_bank === 'maybank') {
                    // --- MAYBANK PDF PARSER ---
                    foreach ($lines as $line) {
                        $line = trim($line);
                        if (empty($line)) continue;
                        if (preg_match('/^(HALAMAN|Tanggal|Transaksi|Keterangan|Saldo Awal|Total|Nama Produk)/i', $line)) continue;

                        if (preg_match('/^(\d{2}\/\d{2}\/\d{4})(.*)$/', $line, $match)) {
                            if ($temp_tx) $transactions[] = $temp_tx;
                            
                            $date_parts = explode('/', $match[1]);
                            $formatted_date = "$date_parts[2]-$date_parts[1]-$date_parts[0]";
                            
                            $remainder = trim($match[2]);
                            $temp_tx = ['tanggal' => $formatted_date, 'keterangan' => '', 'nominal' => 0, 'tipe' => '', 'saldo' => 0];
                            
                            if (preg_match('/^(.*?)[\s\t]+(-?[\d\.]+,\d{2})[\s\t]+([\d\.]+,\d{2})[\s\t]+([\d\.]+,\d{2})$/', $remainder, $amt_match)) {
                                $temp_tx['keterangan'] = trim($amt_match[1]);
                                $db_val = $cleanNum($amt_match[2]);
                                $cr_val = $cleanNum($amt_match[3]);
                                
                                if ($cr_val > 0) {
                                    $temp_tx['tipe'] = 'CR';
                                    $temp_tx['nominal'] = $cr_val;
                                } else {
                                    $temp_tx['tipe'] = 'DB';
                                    $temp_tx['nominal'] = abs($db_val);
                                }
                                $temp_tx['saldo'] = $cleanNum($amt_match[4]);
                                
                                $transactions[] = $temp_tx;
                                $temp_tx = null;
                            } else {
                                $temp_tx['keterangan'] = $remainder;
                            }
                        } else if ($temp_tx) {
                            if (preg_match('/^(-?[\d\.]+,\d{2})[\s\t]+([\d\.]+,\d{2})[\s\t]+([\d\.]+,\d{2})$/', $line, $amt_match)) {
                                $db_val = $cleanNum($amt_match[1]);
                                $cr_val = $cleanNum($amt_match[2]);
                                if ($cr_val > 0) {
                                    $temp_tx['tipe'] = 'CR';
                                    $temp_tx['nominal'] = $cr_val;
                                } else {
                                    $temp_tx['tipe'] = 'DB';
                                    $temp_tx['nominal'] = abs($db_val);
                                }
                                $temp_tx['saldo'] = $cleanNum($amt_match[3]);
                                
                                $transactions[] = $temp_tx;
                                $temp_tx = null; 
                            } else {
                                $temp_tx['keterangan'] .= (empty($temp_tx['keterangan']) ? '' : ' ') . $line;
                            }
                        }
                    }
                    if ($temp_tx) $transactions[] = $temp_tx;
                } elseif ($active_bank === 'cimb') {
                    // --- CIMB PDF PARSER ---
                    $months_map = ['Jan'=>'01','Feb'=>'02','Mar'=>'03','Apr'=>'04','May'=>'05','Mei'=>'05','Jun'=>'06','Jul'=>'07','Aug'=>'08','Sep'=>'09','Oct'=>'10','Okt'=>'10','Nov'=>'11','Dec'=>'12','Des'=>'12'];
                    foreach ($lines as $line) {
                        $line = trim($line);
                        if (empty($line)) continue;
                        
                        if (preg_match('/TanggalDeskripsiDebitKreditSaldo(\d{2} [A-Za-z]{3} \d{4})/i', $line, $m)) {
                            $line = $m[1];
                        }
                        
                        if (preg_match('/^(Page \d|Laporan Rekening|Periode:|No\. Rekening|IMPORTANT!|User ID|Your User ID|Saldo AwalIDR|TanggalDeskripsi)/i', $line)) continue;

                        if (preg_match('/^(\d{2})\s+([A-Za-z]{3})\s+(\d{4})$/', $line, $match)) {
                            if ($temp_tx) $transactions[] = $temp_tx;
                            $m = $months_map[$match[2]] ?? '01';
                            $formatted_date = "$match[3]-$m-$match[1]";
                            $temp_tx = ['tanggal' => $formatted_date, 'keterangan' => '', 'nominal' => 0, 'tipe' => '', 'saldo' => 0];
                            continue;
                        }

                        if ($temp_tx) {
                            if (preg_match('/^\d{2}:\d{2}:\d{2}$/', $line)) continue;

                            if (preg_match('/(.*?)((-?[\d,]+\.\d{2})([\d,]+\.\d{2})(\d{2}\s+[A-Za-z]{3}\s+\d{4})?)$/', $line, $amt_match)) {
                                $remainder_text = trim($amt_match[1]);
                                $dbcr_str = $amt_match[3];
                                $saldo_str = $amt_match[4];
                                $next_date_str = $amt_match[5] ?? '';

                                if (!empty($remainder_text)) {
                                    $temp_tx['keterangan'] .= (empty($temp_tx['keterangan']) ? '' : ' ') . $remainder_text;
                                }

                                $dbcr_val = $cleanNum($dbcr_str);
                                if (strpos($dbcr_str, '-') !== false) {
                                    $temp_tx['tipe'] = 'DB';
                                    $temp_tx['nominal'] = abs($dbcr_val);
                                } else {
                                    $temp_tx['tipe'] = 'CR';
                                    $temp_tx['nominal'] = $dbcr_val;
                                }
                                $temp_tx['saldo'] = $cleanNum($saldo_str);
                                
                                $transactions[] = $temp_tx;
                                $temp_tx = null;

                                if (!empty($next_date_str)) {
                                    preg_match('/(\d{2})\s+([A-Za-z]{3})\s+(\d{4})/', $next_date_str, $d_match);
                                    $m = $months_map[$d_match[2]] ?? '01';
                                    $formatted_date = "$d_match[3]-$m-$d_match[1]";
                                    $temp_tx = ['tanggal' => $formatted_date, 'keterangan' => '', 'nominal' => 0, 'tipe' => '', 'saldo' => 0];
                                }
                            } else {
                                $temp_tx['keterangan'] .= (empty($temp_tx['keterangan']) ? '' : ' ') . $line;
                            }
                        }
                    }
                    if ($temp_tx) $transactions[] = $temp_tx;
                } elseif ($active_bank === 'bsi') {
                    // --- BSI PDF PARSER ---
                    $months_map = ['Jan'=>'01','Feb'=>'02','Mar'=>'03','Apr'=>'04','May'=>'05','Mei'=>'05','Jun'=>'06','Jul'=>'07','Aug'=>'08','Sep'=>'09','Oct'=>'10','Okt'=>'10','Nov'=>'11','Dec'=>'12','Des'=>'12'];
                    foreach ($lines as $line) {
                        $line = trim($line);
                        if (empty($line)) continue;
                        
                        if (preg_match('/^(SALDO BULAN LALU|Rp |RINGKASAN TRANSAKSI|TABUNGAN PAYROLL|LAPORAN REKENING|: 1\/|: \d{2} |YODI|VILLA ALAM|Selalu gunakan|Buka rekening|Date & Time|Mutasi Debit|Mutasi Kredit|Saldo Akhir|Saldo Awal)/i', $line)) continue;

                        if (preg_match('/^(\d{2}) ([A-Za-z]{3}) (\d{4})$/', $line, $match)) {
                            if ($temp_tx) $transactions[] = $temp_tx;
                            $m = $months_map[$match[2]] ?? '01';
                            $formatted_date = "$match[3]-$m-$match[1]";
                            $temp_tx = ['tanggal' => $formatted_date, 'keterangan' => '', 'nominal' => 0, 'tipe' => '', 'saldo' => 0];
                            continue;
                        }

                        if ($temp_tx) {
                            if (preg_match('/^\d{2}:\d{2}$/', $line)) continue;
                            
                            if (preg_match('/(.*?)(([\d\.]+,\d{2})[\s\t]+([\d\.]+,\d{2})[\s\t]+([\d\.]+,\d{2}))$/', $line, $amt_match)) {
                                $remainder_text = trim($amt_match[1]);
                                $db_str = $amt_match[3];
                                $cr_str = $amt_match[4];
                                $saldo_str = $amt_match[5];

                                if (!empty($remainder_text)) {
                                    $temp_tx['keterangan'] .= (empty($temp_tx['keterangan']) ? '' : ' ') . $remainder_text;
                                }

                                $db_val = $cleanNum($db_str);
                                $cr_val = $cleanNum($cr_str);
                                
                                if ($cr_val > 0) {
                                    $temp_tx['tipe'] = 'CR';
                                    $temp_tx['nominal'] = $cr_val;
                                } else {
                                    $temp_tx['tipe'] = 'DB';
                                    $temp_tx['nominal'] = $db_val;
                                }
                                $temp_tx['saldo'] = $cleanNum($saldo_str);
                                
                                $transactions[] = $temp_tx;
                                $temp_tx = null;
                            } else {
                                $temp_tx['keterangan'] .= (empty($temp_tx['keterangan']) ? '' : ' ') . $line;
                            }
                        }
                    }
                    if ($temp_tx) $transactions[] = $temp_tx;
                } else {
                    throw new Exception("Parser untuk bank " . strtoupper($active_bank) . " belum tersedia. Silakan upload contoh PDF ke developer.");
                }
        } else { // closes: if ($ext === 'pdf') {
                // Handle CSV
                if (($handle = fopen($file['tmp_name'], "r")) !== FALSE) {
                    $is_system_export = false;
                    $delimiter = ',';
                    $first_row = fgetcsv($handle, 1000, ",");
                    if ($first_row !== FALSE) {
                        // Check for semicolon delimiter if only 1 column is found and it has semicolon
                        if (count($first_row) === 1 && strpos($first_row[0], ';') !== false) {
                            $first_row_semi = explode(';', $first_row[0]);
                            if (isset($first_row_semi[0]) && trim($first_row_semi[0], '"\'') === 'ID' && isset($first_row_semi[1]) && trim($first_row_semi[1], '"\'') === 'Tanggal') {
                                $is_system_export = true;
                                $delimiter = ';';
                                rewind($handle);
                            }
                        } elseif (isset($first_row[0]) && $first_row[0] === 'ID' && isset($first_row[1]) && $first_row[1] === 'Tanggal') {
                            $is_system_export = true;
                            $delimiter = ',';
                        } else {
                            rewind($handle);
                        }
                    }

                    if ($is_system_export) {
                        // Skip header
                        fgetcsv($handle, 1000, $delimiter);
                        
                        while (($data = fgetcsv($handle, 1000, $delimiter)) !== FALSE) {
                            // Column mapping for system export:
                            // ['ID', 'Tanggal', 'Keterangan', 'Tipe', 'Nominal', 'Saldo Akhir', 'Created At']
                            $tanggal = $data[1] ?? '';
                            $keterangan = $data[2] ?? '';
                            $tipe = $data[3] ?? '';
                            $nominal = $data[4] ?? 0;
                            $saldo = $data[5] ?? 0;

                            if (empty($tanggal) || empty($keterangan)) continue;

                            // Validate date format YYYY-MM-DD
                            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
                                $transactions[] = [
                                    'tanggal' => $tanggal,
                                    'keterangan' => trim($keterangan),
                                    'nominal' => $cleanNum($nominal),
                                    'tipe' => strtoupper(trim($tipe)) === 'DB' ? 'DB' : 'CR',
                                    'saldo' => $cleanNum($saldo)
                                ];
                            }
                        }
                    } else {
                        // Standard Bank CSV (KlikBCA dsb.)
                        $row_count = 0;
                        while (($data = fgetcsv($handle, 1000, ",")) !== FALSE) {
                            $row_count++;
                            if ($row_count < 6) continue; // Skip metadata and header

                            $raw_date = $data[0] ?? ''; // DD/MM
                            $keterangan = $data[1] ?? '';
                            $raw_jumlah = $data[3] ?? '';
                            $raw_saldo = $data[5] ?? '';

                            if (empty($raw_date) || empty($raw_jumlah)) continue;

                            $date_parts = explode('/', $raw_date);
                            if (count($date_parts) == 2) {
                                $formatted_date = "$current_year-$date_parts[1]-$date_parts[0]";
                                $raw_jenis = $data[4] ?? '';
                                $is_db = (stripos($raw_jumlah, 'DB') !== false || stripos($raw_jenis, 'DB') !== false);
                                
                                $transactions[] = [
                                    'tanggal' => $formatted_date,
                                    'keterangan' => trim($keterangan),
                                    'nominal' => $cleanNum($raw_jumlah),
                                    'tipe' => $is_db ? 'DB' : 'CR',
                                    'saldo' => $cleanNum($raw_saldo)
                                ];
                            }
                        }
                    }
                    fclose($handle);
                }
            }

            // Check duplicates and structure pending import in session
            $uid = $_SESSION['user_id'];
            $processed_transactions = [];
            foreach ($transactions as $tx) {
                if ($tx['nominal'] > 0) {
                    $tx['exists'] = transactionExists($pdo, $active_bank, $uid, $tx);
                    $processed_transactions[] = $tx;
                }
            }

            if (empty($processed_transactions)) {
                $message = "Tidak ada transaksi valid yang ditemukan di dalam file.";
                $status = "warning";
            } else {
                $_SESSION['pending_import'] = [
                    'bank' => $active_bank,
                    'filename' => $file['name'],
                    'transactions' => $processed_transactions
                ];
            }
        } catch (Exception $e) {
            $message = "Error: " . $e->getMessage();
            $status = "danger";
        }
    }
}
?>
<?php
// Define bank info for display
$bank_names = [
    'bca' => 'BCA',
    'bsi' => 'BSI',
    'maybank' => 'MayBank',
    'cimb' => 'CIMB Niaga'
];
$bank_name = $bank_names[$active_bank] ?? 'Bank';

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
    <title>Upload - <?php echo e($bank_name); ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root { --theme-color: <?php echo $theme_color; ?>; }
        body { background-color: #f8f9fa; font-family: 'Inter', sans-serif; }
        .sidebar { background-color: var(--theme-color); color: <?php echo $sidebar_text; ?>; min-height: 100vh; width: 250px; position: fixed; }
        .sidebar .nav-link { color: <?php echo $sidebar_text; ?>; opacity: 0.8; margin: 5px 15px; border-radius: 8px; }
        .sidebar .nav-link:hover { background-color: <?php echo $sidebar_hover; ?>; color: <?php echo $sidebar_text; ?>; opacity: 1; }
        .sidebar .nav-link.active { background-color: <?php echo $sidebar_active; ?>; color: <?php echo $sidebar_text; ?>; opacity: 1; }
        .main-content { margin-left: 250px; padding: 20px; }
        .upload-card { max-width: 600px; border: none; border-radius: 12px; box-shadow: 0 4px 12px rgba(0,0,0,0.05); }
        .btn-theme { background-color: var(--theme-color); color: <?php echo $sidebar_text; ?>; border: none; }
        .btn-theme:hover { filter: brightness(0.9); color: <?php echo $sidebar_text; ?>; }
        .text-theme { color: var(--theme-color); }
        #sessionTimerBadge { border-radius: 6px; font-weight: 700; color: #ffc107; background: rgba(0,0,0,0.3); padding: 5px 10px; margin-top: 15px; display: inline-block; }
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
        <a class="nav-link" href="index.php"><i class="fa-solid fa-chart-line me-2"></i> Dashboard</a>
        <a class="nav-link active" href="upload.php"><i class="fa-solid fa-cloud-arrow-up me-2"></i> Upload Statement</a>
        <a class="nav-link" href="export.php"><i class="fa-solid fa-file-export me-2"></i> Export Data</a>
        <?php if (isAdmin()): ?>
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
                <h2 class="fw-bold mb-0">Upload <?php echo e($bank_name); ?> e-Statement</h2>
                <div class="text-muted small mt-1">
                    <i class="fa-solid fa-user-circle me-1"></i> Mengelola data untuk akun: <strong><?php echo e($_SESSION['username'] ?? 'User'); ?></strong>
                </div>
            </div>
        </div>

        <?php if ($message): ?>
            <div class="alert alert-<?php echo e($status); ?> alert-dismissible fade show" role="alert">
                <?php echo e($message); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <?php if (isset($_SESSION['pending_import']) && $_SESSION['pending_import']['bank'] === $active_bank): 
            $pending = $_SESSION['pending_import'];
            $new_count = 0;
            $dup_count = 0;
            foreach ($pending['transactions'] as $tx) {
                if ($tx['exists']) {
                    $dup_count++;
                } else {
                    $new_count++;
                }
            }
        ?>
            <!-- PREVIEW VIEW -->
            <div class="card border-0 rounded-3 shadow-sm p-4 mx-auto" style="max-width: 900px;">
                <div class="d-flex justify-content-between align-items-center mb-4 pb-3 border-bottom">
                    <div>
                        <h4 class="fw-bold mb-1 text-theme"><i class="fa-solid fa-magnifying-glass-chart me-2"></i>Pratinjau Impor Data</h4>
                        <span class="text-muted small">File: <strong><?php echo e($pending['filename']); ?></strong></span>
                    </div>
                    <div class="text-end">
                        <span class="badge bg-success py-2 px-3 fs-7 me-1">Baru: <?php echo $new_count; ?></span>
                        <span class="badge bg-secondary py-2 px-3 fs-7">Duplikat: <?php echo $dup_count; ?></span>
                    </div>
                </div>

                <?php if ($new_count === 0): ?>
                    <div class="alert alert-warning mb-4">
                        <i class="fa-solid fa-circle-exclamation me-2"></i> Semua data transaksi di dalam file ini sudah ada di database. Tidak ada data baru yang bisa diimpor.
                    </div>
                <?php else: ?>
                    <div class="alert alert-info mb-4">
                        <i class="fa-solid fa-circle-info me-2"></i> Menampilkan pratinjau transaksi. Transaksi berstatus <strong>Baru</strong> akan disimpan, sedangkan transaksi <strong>Sudah Ada</strong> akan otomatis dilewati.
                    </div>
                <?php endif; ?>

                <div class="table-responsive mb-4" style="max-height: 400px; overflow-y: auto; border: 1px solid #dee2e6; border-radius: 8px;">
                    <table class="table table-hover table-striped align-middle mb-0">
                        <thead class="table-light sticky-top">
                            <tr>
                                <th style="width: 120px;">Tanggal</th>
                                <th>Keterangan</th>
                                <th style="width: 80px;" class="text-center">Tipe</th>
                                <th style="width: 150px;" class="text-end">Nominal</th>
                                <th style="width: 150px;" class="text-end">Saldo Akhir</th>
                                <th style="width: 125px;" class="text-center">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($pending['transactions'] as $tx): ?>
                                <tr>
                                    <td><?php echo e(date('d-m-Y', strtotime($tx['tanggal']))); ?></td>
                                    <td class="small text-break"><?php echo e($tx['keterangan']); ?></td>
                                    <td class="text-center">
                                        <?php if (strtoupper($tx['tipe']) === 'DB'): ?>
                                            <span class="badge bg-danger-subtle text-danger px-2 py-1">DB</span>
                                        <?php else: ?>
                                            <span class="badge bg-success-subtle text-success px-2 py-1">CR</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end fw-semibold text-nowrap">Rp <?php echo number_format($tx['nominal'], 2, ',', '.'); ?></td>
                                    <td class="text-end text-muted text-nowrap">Rp <?php echo number_format($tx['saldo'], 2, ',', '.'); ?></td>
                                    <td class="text-center">
                                        <?php if ($tx['exists']): ?>
                                            <span class="badge bg-secondary-subtle text-secondary w-100 py-2"><i class="fa-solid fa-clone me-1"></i> Sudah Ada</span>
                                        <?php else: ?>
                                            <span class="badge bg-success-subtle text-success w-100 py-2"><i class="fa-solid fa-plus me-1"></i> Baru</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="mt-2 d-flex justify-content-end gap-2">
                    <form method="POST" class="m-0">
                        <?php echo csrfField(); ?>
                        <button type="submit" name="cancel_import" class="btn btn-outline-secondary px-4 py-2 fw-semibold">
                            <i class="fa-solid fa-times me-2"></i>Batal & Upload Ulang
                        </button>
                    </form>
                    <form method="POST" class="m-0">
                        <?php echo csrfField(); ?>
                        <button type="submit" name="confirm_import" class="btn btn-theme px-5 py-2 fw-semibold" <?php echo $new_count === 0 ? 'disabled' : ''; ?>>
                            <i class="fa-solid fa-check me-2"></i>Konfirmasi Import
                        </button>
                    </form>
                </div>
            </div>
        <?php else: ?>
            <!-- UPLOAD FORM VIEW -->
            <div class="card upload-card p-4 mx-auto">
                <form method="POST" enctype="multipart/form-data">
                    <?php echo csrfField(); ?>
                    <div class="mb-4 text-center">
                        <i class="fa-solid fa-file-invoice fa-4x text-theme mb-3"></i>
                        <h5>Pilih File PDF atau CSV</h5>
                        <p class="text-muted small">Mendukung upload statement bank <?php echo $bank_name; ?>.</p>
                    </div>
                    <div class="mb-3">
                        <input type="file" name="statement" class="form-control" accept=".pdf,.csv" required>
                    </div>
                    <button type="submit" class="btn btn-theme w-100 py-2 fw-bold">PROSES UPLOAD</button>
                </form>
            </div>
        <?php endif; ?>

        <div class="mt-5 max-w-600 mx-auto" style="max-width: 600px; margin: 0 auto;">
            <h6><i class="fa-solid fa-circle-info me-2 text-primary"></i>Catatan:</h6>
            <ul class="text-muted small">
                <li>Mendukung import file CSV hasil export sistem (dari <strong>export.php</strong>).</li>
                <li>Script ini menggunakan tahun berjalan (<?php echo date('Y'); ?>) untuk parsing PDF atau CSV mutasi bank standar.</li>
                <li>Data yang di-upload akan langsung masuk ke database mutasi.</li>
            </ul>

            <?php if (isset($_SESSION['last_raw_text'])): ?>
            <div class="mt-4">
                <p class="small text-muted mb-1">Page Count: <?php echo e($_SESSION['page_count'] ?? 0); ?></p>
                <p class="small text-muted">PDF Creator: <?php echo e($_SESSION['pdf_details']['Creator'] ?? 'Unknown'); ?></p>
                <button class="btn btn-sm btn-outline-secondary" type="button" data-bs-toggle="collapse" data-bs-target="#debugText">
                    Tampilkan Raw Text & Metadata (Debug)
                </button>
                <div class="collapse mt-2" id="debugText">
                    <div class="bg-dark text-white p-3 rounded small mb-2">
                        <strong>Metadata:</strong><br>
                        <pre style="white-space: pre-wrap; color: #aaa;"><?php echo e(print_r($_SESSION['pdf_details'], true)); ?></pre>
                    </div>
                    <strong>Raw Text:</strong><br>
                    <pre class="bg-dark text-white p-3 rounded small" style="max-height: 400px; overflow-y: auto;"><?php echo htmlspecialchars($_SESSION['last_raw_text']); ?></pre>
                </div>
            </div>
            <?php endif; ?>
        </div>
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
</body>
</html>

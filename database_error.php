<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Koneksi Terputus - Bank Tracker</title>
    <!-- Bootstrap 5 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- FontAwesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;800&display=swap" rel="stylesheet">
    <style>
        body {
            background-color: #f4f7f9;
            font-family: 'Inter', sans-serif;
            height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0;
        }
        .error-card {
            background: white;
            padding: 3rem;
            border-radius: 20px;
            box-shadow: 0 15px 35px rgba(0,0,0,0.1);
            max-width: 500px;
            text-align: center;
            border-top: 5px solid #dc3545;
        }
        .icon-box {
            font-size: 4rem;
            color: #dc3545;
            margin-bottom: 1.5rem;
            animation: pulse 2s infinite;
        }
        @keyframes pulse {
            0% { transform: scale(1); opacity: 1; }
            50% { transform: scale(1.1); opacity: 0.8; }
            100% { transform: scale(1); opacity: 1; }
        }
        h1 {
            font-weight: 800;
            color: #2d3436;
            margin-bottom: 1rem;
        }
        p {
            color: #636e72;
            line-height: 1.6;
            margin-bottom: 2rem;
        }
        .btn-retry {
            background-color: #005696;
            color: white;
            padding: 0.8rem 2rem;
            border-radius: 10px;
            text-decoration: none;
            font-weight: 600;
            transition: all 0.3s ease;
            display: inline-block;
        }
        .btn-retry:hover {
            background-color: #003d6b;
            transform: translateY(-2px);
            color: white;
        }
        .debug-info {
            margin-top: 2rem;
            font-size: 0.8rem;
            color: #b2bec3;
            background: #f8f9fa;
            padding: 1rem;
            border-radius: 8px;
            text-align: left;
            word-break: break-all;
        }
    </style>
</head>
<body>

<div class="error-card">
    <div class="icon-box">
        <i class="fa-solid fa-database"></i>
    </div>
    <h1>Database Offline</h1>
    <p>Maaf, kami tidak dapat terhubung ke database. Harap pastikan layanan MySQL di XAMPP telah dijalankan.</p>
    
    <a href="index.php" class="btn-retry">
        <i class="fa-solid fa-rotate-right me-2"></i> Coba Lagi
    </a>

    <?php if (isset($errorMessage)): ?>
    <div class="debug-info">
        <strong>Detail Error:</strong><br>
        <?php echo htmlspecialchars($errorMessage); ?>
    </div>
    <?php endif; ?>
</div>

</body>
</html>

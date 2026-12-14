<?php

// login.php - Halaman Login

session_start();
ob_start();

ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/app_config.php'; // Panggil konfigurasi

$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = trim($_POST['password'] ?? '');
    
    try {
        $db = new PDO('mysql:host=localhost;dbname=db_internet', 'root', 'Thambas19800');
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        
        // Ambil data user (tambahkan kolom status untuk validasi)
        $stmt = $db->prepare("SELECT id, username, password, role, bts, status FROM users WHERE username = ?");
        $stmt->execute([$username]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($user) {
            // Cek apakah user aktif
            if ($user['status'] !== 'aktif') {
                $error = "Akun Anda dinonaktifkan. Hubungi Superadmin.";
            } elseif (password_verify($password, $user['password'])) {
                // SIMPAN KE SESSION
                $_SESSION['user'] = [
                    'id'       => $user['id'],
                    'username' => $user['username'],
                    'role'     => $user['role'],
                    'bts'      => $user['bts'] ?? null
                ];

                // ==========================================
                // LOGIKA PENGALIHAN SETELAH LOGIN (BERDASARKAN ROLE)
                // ==========================================
                $redirect_url = get_redirect_url($user['role']);
                
                // Antisipasi jika role belum terdaftar di app_config.php
                if (empty($redirect_url)) {
                    $redirect_url = 'index.php';
                }

                header("Location: " . $redirect_url);
                exit();
                
            } else {
                $error = "Username/password salah!";
            }
        } else {
            $error = "User tidak ditemukan!";
        }
    } catch (PDOException $e) {
        $error = "Database error: " . $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login | ANUNET BILLING AND MIKROTIK MANAGEMENT SYSTEM</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/animate.css/4.1.1/animate.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --primary-blue: #4e73df;
            --primary-light: #eef2fb;
            --primary-soft: #dbe4f9;
            --light-gray: #f7f9fc;
            --medium-gray: #e8ecf3;
            --text-color: #2d3748;
            --text-muted: #718096;
            --danger-red: #e74a3b;
            --shadow-sm: 0 1px 3px rgba(0, 0, 0, 0.04);
            --shadow-md: 0 2px 8px rgba(0, 0, 0, 0.05);
            --shadow-lg: 0 4px 16px rgba(0, 0, 0, 0.08);
        }

        *, *::before, *::after { box-sizing: border-box; }
        html { line-height: 1.15; -webkit-text-size-adjust: 100%; }

        body {
            background-color: var(--light-gray);
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            font-size: 13px;
            color: var(--text-color);
            min-height: 100vh;
            -webkit-font-smoothing: antialiased;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
            margin: 0;
        }

        .login-container { width: 100%; max-width: 420px; animation: fadeInDown 0.6s ease; }
        .login-card { background: #ffffff; border: 1px solid var(--medium-gray); border-top: 3px solid var(--primary-blue); border-radius: 0; box-shadow: var(--shadow-md); overflow: hidden; }
        .logo-container { background: var(--primary-light); padding: 28px 20px 24px; text-align: center; border-bottom: 1px solid var(--medium-gray); }
        .company-logo { width: 180px; height: auto; margin-bottom: 12px; filter: none; }
        .logo-container h4 { color: var(--primary-blue); font-size: 14px; font-weight: 600; letter-spacing: 1px; margin: 0; text-transform: uppercase; }
        .card-body { padding: 30px; background: #ffffff; }
        .login-title { text-align: center; font-size: 16px; font-weight: 600; color: var(--text-color); margin-bottom: 22px; letter-spacing: 0.3px; }
        .form-floating { margin-bottom: 16px; }
        .form-control { padding: 12px 15px 12px 42px; border-radius: 0; border: 1px solid var(--medium-gray); font-size: 13px; color: var(--text-color); background-color: #ffffff; transition: border-color 0.2s ease, box-shadow 0.2s ease; height: 48px; }
        .form-control:focus { border-color: var(--primary-blue); box-shadow: 0 0 0 2px rgba(78, 115, 223, 0.15); outline: 0; }
        .form-floating > label { padding: 0.9rem 0.75rem 0.9rem 42px; color: var(--text-muted); font-size: 13px; }
        .input-icon { position: absolute; left: 14px; top: 50%; transform: translateY(-50%); color: var(--text-muted); font-size: 13px; pointer-events: none; z-index: 5; }
        .input-wrap { position: relative; }
        .btn-login { background-color: var(--primary-blue); color: #ffffff; border: 1px solid var(--primary-blue); border-radius: 0; padding: 12px; font-weight: 600; font-size: 13px; letter-spacing: 0.8px; text-transform: uppercase; width: 100%; transition: background-color 0.2s ease, border-color 0.2s ease; }
        .btn-login:hover { background-color: #3b5fc7; border-color: #3b5fc7; color: #ffffff; }
        .alert-danger { background-color: rgba(231, 74, 59, 0.08); border: 1px solid rgba(231, 74, 59, 0.25); color: var(--danger-red); border-radius: 0; font-size: 13px; padding: 10px 14px; margin-bottom: 18px; }
        .footer-text { text-align: center; margin-top: 20px; color: var(--text-muted); font-size: 12px; letter-spacing: 0.2px; }
        .wave-decoration { position: fixed; bottom: 0; left: 0; width: 100%; overflow: hidden; line-height: 0; z-index: -1; pointer-events: none; }
        .wave-decoration svg { position: relative; display: block; width: calc(100% + 1.3px); height: 140px; }
        .wave-decoration .shape-fill { fill: var(--primary-blue); opacity: 0.06; }
    </style>
</head>
<body>
    <div class="login-container">
        <div class="login-card">
            <div class="logo-container">
                <img src="logo_anunet_new.png" alt="Company Logo" class="company-logo animate__animated animate__fadeIn">
                <h4 class="animate__animated animate__fadeIn">Billing Management System</h4>
            </div>

            <div class="card-body">
                <div class="login-title">Admin Portal</div>

                <?php if ($error): ?>
                    <div class="alert alert-danger animate__animated animate__shakeX">
                        <i class="fas fa-exclamation-circle me-2"></i><?= htmlspecialchars($error) ?>
                    </div>
                <?php endif; ?>

                <form method="POST" action="">
                    <div class="form-floating input-wrap">
                        <i class="fas fa-user input-icon"></i>
                        <input type="text" class="form-control" id="username" name="username" placeholder="Username" required value="<?= htmlspecialchars($_POST['username'] ?? '') ?>">
                        <label for="username">Username</label>
                    </div>

                    <div class="form-floating input-wrap">
                        <i class="fas fa-lock input-icon"></i>
                        <input type="password" class="form-control" id="password" name="password" placeholder="Password" required>
                        <label for="password">Password</label>
                    </div>

                    <button type="submit" class="btn btn-login mt-2">
                        <i class="fas fa-sign-in-alt me-2"></i> Login
                    </button>
                </form>
            </div>
        </div>

        <div class="footer-text animate__animated animate__fadeInUp">
            &copy; <?= date('Y') ?> PT. AREA NEAR URBAN NETSINDO. All rights reserved.
        </div>
    </div>

    <div class="wave-decoration">
        <svg data-name="Layer 1" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1200 120" preserveAspectRatio="none">
            <path d="M0,0V46.29c47.79,22.2,103.59,32.17,158,28,70.36-5.37,136.33-33.31,206.8-37.5C438.64,32.43,512.34,53.67,583,72.05c69.27,18,138.3,24.88,209.4,13.08,36.15-6,69.85-17.84,104.45-29.34C989.49,25,1113-14.29,1200,52.47V0Z" opacity=".25" class="shape-fill"></path>
            <path d="M0,0V15.81C13,36.92,27.64,56.86,47.69,72.05,99.41,111.27,165,111,224.58,91.58c31.15-10.15,60.09-26.07,89.67-39.8,40.92-19,84.73-46,130.83-49.67,36.26-2.85,70.9,9.42,98.6,31.56,31.77,25.39,62.32,62,103.63,73,40.44,10.79,81.35-6.69,119.13-24.28s75.16-39,116.92-43.05c59.73-5.85,113.28,22.88,168.9,38.84,30.2,8.66,59,6.17,87.09-7.5,22.43-10.89,48-26.93,60.65-49.24V0Z" opacity=".5" class="shape-fill"></path>
            <path d="M0,0V5.63C149.93,59,314.09,71.32,475.83,42.57c43-7.64,84.23-20.12,127.61-26.46,59-8.63,112.48,12.24,165.56,35.4C827.93,77.22,886,95.24,951.2,90c86.53-7,172.46-45.71,248.8-84.81V0Z" class="shape-fill"></path>
        </svg>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
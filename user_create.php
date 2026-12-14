<?php

// user_create.php - Buat User Baru

session_start();
ob_start();

ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once 'auth_middleware.php';
require_login();

require_once __DIR__ . '/application/config/Database.php';
require_once __DIR__ . '/application/views/templates/sidebar.php';

$pdo_connection = connect_db();
$currentUserRole = $_SESSION['user_role'] ?? '';
$isSuperadmin = (strtolower(trim($currentUserRole)) === 'superadmin');

$message = '';

// Proses form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $username = trim($_POST['username']);
    $password = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];
    $role = $_POST['role'];
    
    // Data BTS & Router (jika mitra)
    $bts = trim($_POST['bts'] ?? '');
    $router_host = trim($_POST['router_host'] ?? '');
    $router_port = !empty($_POST['router_port']) ? (int)$_POST['router_port'] : 8728;
    
    $nama_lengkap = trim($_POST['nama_lengkap']);
    $no_telp = trim($_POST['no_telp']);
    $email = trim($_POST['email']);
    $alamat = trim($_POST['alamat']);
    $status = $_POST['status'];
    
    // Validasi
    $errors = [];
    
    if (empty($username)) {
        $errors[] = "Username wajib diisi";
    } elseif (strlen($username) < 3) {
        $errors[] = "Username minimal 3 karakter";
    }
    
    if (empty($password)) {
        $errors[] = "Password wajib diisi";
    } elseif (strlen($password) < 6) {
        $errors[] = "Password minimal 6 karakter";
    }
    
    if ($password != $confirm_password) {
        $errors[] = "Konfirmasi password tidak sesuai";
    }
    
    if (empty($role)) {
        $errors[] = "Role wajib dipilih";
    }

    // Validasi BTS & Router untuk role Mitra
    if ($role === 'mitra') {
        if (empty($bts)) $errors[] = "Nama BTS / POP wajib diisi untuk role Mitra";
        if (empty($router_host)) $errors[] = "Host/IP Router wajib diisi untuk role Mitra";
    }
    
    if (!empty($email) && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Format email tidak valid";
    }
    
    // Cek username sudah ada atau belum
    if (empty($errors)) {
        $checkStmt = $pdo_connection->prepare("SELECT id FROM users WHERE username = ?");
        $checkStmt->execute([$username]);
        if ($checkStmt->fetch()) {
            $errors[] = "Username '$username' sudah digunakan, silakan pilih username lain";
        }
    }
    
    // Cek email sudah ada atau belum
    if (empty($errors) && !empty($email)) {
        $checkStmt = $pdo_connection->prepare("SELECT id FROM users WHERE email = ?");
        $checkStmt->execute([$email]);
        if ($checkStmt->fetch()) {
            $errors[] = "Email '$email' sudah digunakan";
        }
    }
    
    // Jika tidak ada error, simpan ke database
    if (empty($errors)) {
        try {
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            
            // Kolom bts, router_host, dan router_port ditambahkan di query INSERT
            $stmt = $pdo_connection->prepare("INSERT INTO users 
                (username, password, role, bts, router_host, router_port, nama_lengkap, no_telp, email, alamat, status) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([
                $username, $hashed_password, $role, 
                ($role === 'mitra' ? $bts : null), 
                ($role === 'mitra' ? $router_host : null), 
                ($role === 'mitra' ? $router_port : null), 
                $nama_lengkap, $no_telp, $email, $alamat, $status
            ]);
            
            $_SESSION['success_message'] = "User '$username' berhasil ditambahkan!";
            header("Location: user_list.php");
            exit();
        } catch (PDOException $e) {
            $message = "<div class='alert alert-danger'>Error: " . $e->getMessage() . "</div>";
        }
    } else {
        $message = "<div class='alert alert-danger'><ul class='mb-0'>";
        foreach ($errors as $err) {
            $message .= "<li>$err</li>";
        }
        $message .= "</ul></div>";
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tambah User Baru</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <style>
        .form-section {
            background: #f8f9fa;
            border-radius: 10px;
            padding: 1.25rem;
            margin-bottom: 1.5rem;
        }
        .form-section-title {
            font-weight: 600;
            margin-bottom: 1rem;
            padding-bottom: 0.5rem;
            border-bottom: 2px solid #dee2e6;
        }
    </style>
</head>
<body>

<div class="main-content">
    <div class="container-fluid">
        <div class="row mb-4">
            <div class="col-12">
                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h5 class="mb-0">
                            <i class="bi bi-person-plus me-2"></i>
                            Tambah User Baru
                        </h5>
                        <a href="user_list.php" class="btn btn-secondary btn-sm">
                            <i class="bi bi-arrow-left"></i> Kembali
                        </a>
                    </div>
                    <div class="card-body">
                        <?= $message ?>
                        
                        <form method="POST" action="">
                            <!-- Informasi Akun -->
                            <div class="form-section">
                                <div class="form-section-title">
                                    <i class="bi bi-key me-2"></i> Informasi Akun
                                </div>
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Username *</label>
                                        <input type="text" class="form-control" name="username" value="<?= htmlspecialchars($_POST['username'] ?? '') ?>" required>
                                        <small class="text-muted">Minimal 3 karakter, tanpa spasi</small>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Role *</label>
                                        <select class="form-select" name="role" id="roleSelect" required onchange="toggleBts()">
                                            <option value="">-- Pilih Role --</option>
                                            <!-- 7 KATEGORI USER BARU -->
                                            <option value="superadmin" <?= ($_POST['role'] ?? '') == 'superadmin' ? 'selected' : '' ?>>Superadmin</option>
                                            <option value="supervisor" <?= ($_POST['role'] ?? '') == 'supervisor' ? 'selected' : '' ?>>Supervisor</option>
                                            <option value="mitra" <?= ($_POST['role'] ?? '') == 'mitra' ? 'selected' : '' ?>>Mitra / Reseller</option>
                                            <option value="support" <?= ($_POST['role'] ?? '') == 'support' ? 'selected' : '' ?>>Support (Teknisi)</option>
                                            <option value="support_admin" <?= ($_POST['role'] ?? '') == 'support_admin' ? 'selected' : '' ?>>Support Admin</option>
                                            <option value="sales" <?= ($_POST['role'] ?? '') == 'sales' ? 'selected' : '' ?>>Sales & Marketing</option>
                                            <option value="finance" <?= ($_POST['role'] ?? '') == 'finance' ? 'selected' : '' ?>>Finance</option>
                                        </select>
                                    </div>
                                </div>
                                
                                <!-- Input BTS & Router (Hanya muncul jika pilih Mitra) -->
                                <div id="mitraContainer" style="display: none;">
                                    <div class="row">
                                        <div class="col-md-4 mb-3">
                                            <label class="form-label">Nama BTS / POP *</label>
                                            <input type="text" class="form-control" name="bts" value="<?= htmlspecialchars($_POST['bts'] ?? '') ?>" placeholder="Contoh: POP MEKARJAYA">
                                        </div>
                                        <div class="col-md-5 mb-3">
                                            <label class="form-label">Host / IP Router *</label>
                                            <input type="text" class="form-control" name="router_host" value="<?= htmlspecialchars($_POST['router_host'] ?? '') ?>" placeholder="Contoh: idn99.tunnel.id atau 103.x.x.x">
                                        </div>
                                        <div class="col-md-3 mb-3">
                                            <label class="form-label">Port</label>
                                            <input type="number" class="form-control" name="router_port" value="<?= htmlspecialchars($_POST['router_port'] ?? '8728') ?>">
                                        </div>
                                    </div>
                                </div>

                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Password *</label>
                                        <input type="password" class="form-control" name="password" required>
                                        <small class="text-muted">Minimal 6 karakter</small>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Konfirmasi Password *</label>
                                        <input type="password" class="form-control" name="confirm_password" required>
                                    </div>
                                </div>
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Status</label>
                                        <select class="form-select" name="status">
                                            <option value="aktif" <?= ($_POST['status'] ?? '') == 'aktif' ? 'selected' : '' ?>>Aktif</option>
                                            <option value="nonaktif" <?= ($_POST['status'] ?? '') == 'nonaktif' ? 'selected' : '' ?>>Nonaktif</option>
                                        </select>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Data Diri -->
                            <div class="form-section">
                                <div class="form-section-title">
                                    <i class="bi bi-person-badge me-2"></i> Data Diri
                                </div>
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Nama Lengkap</label>
                                        <input type="text" class="form-control" name="nama_lengkap" value="<?= htmlspecialchars($_POST['nama_lengkap'] ?? '') ?>">
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">No Telepon</label>
                                        <input type="text" class="form-control" name="no_telp" value="<?= htmlspecialchars($_POST['no_telp'] ?? '') ?>">
                                    </div>
                                </div>
                                <div class="row">
                                    <div class="col-md-12 mb-3">
                                        <label class="form-label">Email</label>
                                        <input type="email" class="form-control" name="email" value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">
                                    </div>
                                </div>
                                <div class="row">
                                    <div class="col-md-12 mb-3">
                                        <label class="form-label">Alamat</label>
                                        <textarea class="form-control" name="alamat" rows="3"><?= htmlspecialchars($_POST['alamat'] ?? '') ?></textarea>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="d-flex justify-content-end mt-4">
                                <button type="reset" class="btn btn-secondary me-2">Reset</button>
                                <button type="submit" class="btn btn-primary"><i class="bi bi-save"></i> Simpan User</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
    function toggleBts() {
        var role = document.getElementById('roleSelect').value;
        var container = document.getElementById('mitraContainer');
        var inputs = container.querySelectorAll('input');
        
        if (role === 'mitra') {
            container.style.display = 'block';
            inputs[0].setAttribute('required', 'required'); // nama bts
            inputs[1].setAttribute('required', 'required'); // host router
        } else {
            container.style.display = 'none';
            inputs.forEach(function(el) { el.removeAttribute('required'); });
        }
    }

    document.addEventListener('DOMContentLoaded', function() {
        toggleBts();
    });
</script>

</body>
</html>

<?php 
define('APP_ROOT', __DIR__);
include APP_ROOT . '/application/views/templates/footer.php';
ob_end_flush();
?>
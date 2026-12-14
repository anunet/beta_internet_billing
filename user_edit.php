<?php

// user_edit.php - Edit User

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

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) {
    header("Location: user_list.php");
    exit();
}

// Ambil data user
$stmt = $pdo_connection->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$id]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    header("Location: user_list.php");
    exit();
}

$message = '';

// Proses form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $username = trim($_POST['username']);
    $role = $_POST['role'];
    $bts = trim($_POST['bts'] ?? ''); // Menggunakan input teks bebas
    $nama_lengkap = trim($_POST['nama_lengkap']);
    $no_telp = trim($_POST['no_telp']);
    $email = trim($_POST['email']);
    $alamat = trim($_POST['alamat']);
    $status = $_POST['status'];
    $new_password = $_POST['new_password'];
    $confirm_password = $_POST['confirm_password'];
    
    // Validasi
    $errors = [];
    
    if (empty($username)) {
        $errors[] = "Username wajib diisi";
    } elseif (strlen($username) < 3) {
        $errors[] = "Username minimal 3 karakter";
    }
    
    if (empty($role)) {
        $errors[] = "Role wajib dipilih";
    }

    // Validasi BTS untuk Mitra
    if ($role === 'mitra' && empty($bts)) {
        $errors[] = "BTS / Coverage Area wajib diisi untuk role Mitra";
    }
    
    if (!empty($email) && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Format email tidak valid";
    }
    
    // Cek username sudah ada atau belum (kecuali dirinya sendiri)
    $checkStmt = $pdo_connection->prepare("SELECT id FROM users WHERE username = ? AND id != ?");
    $checkStmt->execute([$username, $id]);
    if ($checkStmt->fetch()) {
        $errors[] = "Username '$username' sudah digunakan, silakan pilih username lain";
    }
    
    // Cek email sudah ada atau belum
    if (!empty($email)) {
        $checkStmt = $pdo_connection->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
        $checkStmt->execute([$email, $id]);
        if ($checkStmt->fetch()) {
            $errors[] = "Email '$email' sudah digunakan";
        }
    }
    
    // Jika ada password baru, validasi
    if (!empty($new_password)) {
        if (strlen($new_password) < 6) {
            $errors[] = "Password minimal 6 karakter";
        }
        if ($new_password != $confirm_password) {
            $errors[] = "Konfirmasi password tidak sesuai";
        }
    }
    
    // Jika tidak ada error, update database
    if (empty($errors)) {
        try {
            // Siapkan query dasar
            $query = "UPDATE users SET 
                        username = ?,
                        role = ?,
                        bts = ?,
                        nama_lengkap = ?,
                        no_telp = ?,
                        email = ?,
                        alamat = ?,
                        status = ?";
            
            $params = [$username, $role, $bts, $nama_lengkap, $no_telp, $email, $alamat, $status];

            // Jika password diisi, tambahkan ke query
            if (!empty($new_password)) {
                $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                $query .= ", password = ?";
                $params[] = $hashed_password;
            }

            $query .= " WHERE id = ?";
            $params[] = $id;

            $stmt = $pdo_connection->prepare($query);
            $stmt->execute($params);
            
            $_SESSION['success_message'] = "User '$username' berhasil diupdate!";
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
    <title>Edit User - <?= htmlspecialchars($user['username']) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="./assets/css/style.css">
    <style>
        /* ==== Tema clean/AdminLTE untuk halaman ini ==== */
        :root {
            --primary-blue: #4e73df;
            --primary-light: #eef2fb;
            --primary-soft: #dbe4f9;
            --success-green: #1cc88a;
            --danger-red: #e74a3b;
            --warning-yellow: #f6c23e;
            --info-cyan: #36b9cc;
            --light-gray: #f7f9fc;
            --medium-gray: #e8ecf3;
            --text-color: #2d3748;
            --text-muted: #718096;
            --white: #ffffff;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            font-size: 13px;
            background-color: var(--light-gray);
            color: var(--text-color);
            -webkit-font-smoothing: antialiased;
        }

        /* Breadcrumb */
        .breadcrumb {
            background: transparent;
            padding: 0;
            margin: 6px 0 0;
            font-size: 12px;
        }
        .breadcrumb-item a {
            color: var(--primary-blue);
            text-decoration: none;
        }
        .breadcrumb-item.active {
            color: var(--text-muted);
        }

        /* Card */
        .card {
            border: 1px solid var(--medium-gray);
            border-radius: 0;
            box-shadow: 0 1px 3px rgba(0,0,0,0.04);
            background-color: var(--white);
        }
        .card-header {
            background-color: var(--white);
            border-bottom: 1px solid var(--medium-gray);
            padding: 14px 18px;
        }
        .card-header h5,
        .card-header h6 {
            font-size: 14px;
            font-weight: 600;
            color: var(--text-color);
            margin: 0;
            letter-spacing: 0.2px;
        }
        .card-body {
            padding: 18px;
        }

        /* Form Section */
        .form-section {
            background: var(--white);
            border: 1px solid var(--medium-gray);
            border-radius: 0;
            padding: 1.25rem;
            margin-bottom: 1.5rem;
        }
        .form-section-title {
            font-weight: 600;
            margin-bottom: 1rem;
            padding-bottom: 0.5rem;
            border-bottom: 1px solid var(--medium-gray);
            color: var(--text-color);
            font-size: 13.5px;
        }

        /* Form input */
        .form-control,
        .form-select {
            border-radius: 0 !important;
            border: 1px solid var(--medium-gray);
            font-size: 13px;
            color: var(--text-color);
            background-color: #fff;
            padding: 0.5rem 0.75rem;
            transition: border-color 0.2s ease, box-shadow 0.2s ease;
        }
        .form-control:focus,
        .form-select:focus {
            border-color: var(--primary-blue);
            box-shadow: 0 0 0 2px rgba(78, 115, 223, 0.15);
            outline: 0;
        }
        .form-label {
            font-weight: 500;
            color: var(--text-color);
            margin-bottom: 0.4rem;
            font-size: 12.5px;
        }

        /* Tombol */
        .btn {
            border-radius: 0 !important;
            font-size: 12.5px;
            font-weight: 500;
            letter-spacing: 0.2px;
            padding: 0.4rem 0.85rem;
        }
        .btn-sm {
            font-size: 12px;
            padding: 0.32rem 0.7rem;
        }
        .btn-primary {
            background-color: var(--primary-blue);
            border-color: var(--primary-blue);
            color: #fff;
        }
        .btn-primary:hover {
            background-color: #3b5fc7;
            border-color: #3b5fc7;
        }
        .btn-secondary {
            background-color: #ffffff;
            border: 1px solid var(--medium-gray);
            color: var(--text-color);
        }
        .btn-secondary:hover {
            background: var(--primary-light);
            color: var(--primary-blue);
            border-color: var(--primary-blue);
        }

        /* Alert */
        .alert {
            border-radius: 0;
            font-size: 13px;
            border-width: 1px;
        }
        .alert-danger {
            background-color: rgba(231, 74, 59, 0.08);
            border-color: rgba(231, 74, 59, 0.25);
            color: var(--danger-red);
        }
        .alert-success {
            background-color: rgba(28, 200, 138, 0.08);
            border-color: rgba(28, 200, 138, 0.25);
            color: #16a34a;
        }
    </style>
</head>
<body>

<div class="main-content">
    <div class="container-fluid">
        
        <!-- HEADER (JUDUL & BREADCRUMB) -->
        <div class="d-flex justify-content-between align-items-center mb-3 mt-2">
            <div>
                <h1 class="h4 mb-0" style="font-size: 1.15rem; font-weight: 600; color: var(--text-color);">Edit User</h1>
                <nav aria-label="breadcrumb">
                    <ol class="breadcrumb mb-0 mt-1">
                        <li class="breadcrumb-item"><a href="dashboard.php">Dashboard</a></li>
                        <li class="breadcrumb-item"><a href="user_list.php">Data User</a></li>
                        <li class="breadcrumb-item active" aria-current="page">Edit User</li>
                    </ol>
                </nav>
            </div>
        </div>

        <div class="row mb-4">
            <div class="col-12">
                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h5 class="mb-0">
                            <i class="bi bi-pencil-square me-1"></i> Edit User - <?= htmlspecialchars($user['username']) ?>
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
                                        <input type="text" class="form-control" name="username" value="<?= htmlspecialchars($_POST['username'] ?? $user['username']) ?>" required>
                                        <small class="text-muted">Minimal 3 karakter, tanpa spasi</small>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Role *</label>
                                        <select class="form-select" name="role" id="roleSelect" required onchange="toggleBts()">
                                            <option value="">-- Pilih Role --</option>
                                            <option value="superadmin" <?= ($_POST['role'] ?? $user['role']) == 'superadmin' ? 'selected' : '' ?>>Superadmin</option>
                                            <option value="supervisor" <?= ($_POST['role'] ?? $user['role']) == 'supervisor' ? 'selected' : '' ?>>Supervisor</option>
                                            <option value="mitra" <?= ($_POST['role'] ?? $user['role']) == 'mitra' ? 'selected' : '' ?>>Mitra / Reseller</option>
                                        </select>
                                    </div>
                                </div>

                                <!-- Input BTS (Hanya muncul jika pilih Mitra) -->
                                <div class="row" id="btsContainer" style="display: none;">
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">BTS / Coverage Area *</label>
                                        <input type="text" class="form-control" name="bts" value="<?= htmlspecialchars($_POST['bts'] ?? $user['bts'] ?? '') ?>" placeholder="Contoh: POP MEKARJAYA">
                                        <small class="text-muted">Ketik nama BTS baru atau yang sudah ada.</small>
                                    </div>
                                </div>

                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Password Baru (Kosongkan jika tidak diubah)</label>
                                        <input type="password" class="form-control" name="new_password">
                                        <small class="text-muted">Minimal 6 karakter</small>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Konfirmasi Password Baru</label>
                                        <input type="password" class="form-control" name="confirm_password">
                                    </div>
                                </div>
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Status</label>
                                        <select class="form-select" name="status">
                                            <option value="aktif" <?= ($_POST['status'] ?? $user['status']) == 'aktif' ? 'selected' : '' ?>>Aktif</option>
                                            <option value="nonaktif" <?= ($_POST['status'] ?? $user['status']) == 'nonaktif' ? 'selected' : '' ?>>Nonaktif</option>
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
                                        <input type="text" class="form-control" name="nama_lengkap" value="<?= htmlspecialchars($_POST['nama_lengkap'] ?? $user['nama_lengkap'] ?? '') ?>">
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">No Telepon</label>
                                        <input type="text" class="form-control" name="no_telp" value="<?= htmlspecialchars($_POST['no_telp'] ?? $user['no_telp'] ?? '') ?>">
                                    </div>
                                </div>
                                <div class="row">
                                    <div class="col-md-12 mb-3">
                                        <label class="form-label">Email</label>
                                        <input type="email" class="form-control" name="email" value="<?= htmlspecialchars($_POST['email'] ?? $user['email'] ?? '') ?>">
                                    </div>
                                </div>
                                <div class="row">
                                    <div class="col-md-12 mb-3">
                                        <label class="form-label">Alamat</label>
                                        <textarea class="form-control" name="alamat" rows="3"><?= htmlspecialchars($_POST['alamat'] ?? $user['alamat'] ?? '') ?></textarea>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="d-flex justify-content-end mt-4">
                                <button type="reset" class="btn btn-secondary me-2">Reset</button>
                                <button type="submit" class="btn btn-primary"><i class="bi bi-save"></i> Update User</button>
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
    // Fungsi untuk menampilkan/menyembunyikan input BTS berdasarkan role
    function toggleBts() {
        var role = document.getElementById('roleSelect').value;
        var btsContainer = document.getElementById('btsContainer');
        var btsInput = btsContainer.querySelector('input');
        
        if (role === 'mitra') {
            btsContainer.style.display = 'flex';
            btsInput.setAttribute('required', 'required');
        } else {
            btsContainer.style.display = 'none';
            btsInput.removeAttribute('required');
            btsInput.value = ''; // Reset pilihan jika bukan mitra
        }
    }

    // Jalankan saat halaman dimuat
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
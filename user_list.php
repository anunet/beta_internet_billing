<?php
// user_list.php - List User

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

// Handle Delete User
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    $currentUserId = $_SESSION['user_id'] ?? 0;
    
    // Ambil data user yang akan dihapus
    $stmt = $pdo_connection->prepare("SELECT role FROM users WHERE id = ?");
    $stmt->execute([$id]);
    $userToDelete = $stmt->fetch(PDO::FETCH_ASSOC);
    
    // Cek apakah user yang akan dihapus adalah superadmin
    if ($userToDelete && $userToDelete['role'] == 'superadmin') {
        $_SESSION['error_message'] = "Tidak dapat menghapus user Superadmin!";
        header("Location: user_list.php");
        exit();
    }
    
    // Jangan biarkan menghapus diri sendiri
    if ($id != $currentUserId) {
        try {
            $stmt = $pdo_connection->prepare("DELETE FROM users WHERE id = ?");
            $stmt->execute([$id]);
            $_SESSION['success_message'] = "User berhasil dihapus!";
        } catch (PDOException $e) {
            $_SESSION['error_message'] = "Gagal menghapus user: " . $e->getMessage();
        }
    } else {
        $_SESSION['error_message'] = "Tidak dapat menghapus user sendiri!";
    }
    header("Location: user_list.php");
    exit();
}

// Handle Update Status
if (isset($_GET['status']) && isset($_GET['id'])) {
    $id = (int)$_GET['id'];
    $newStatus = $_GET['status'] == 'aktif' ? 'aktif' : 'nonaktif';
    
    // Ambil data user yang akan diubah statusnya
    $stmt = $pdo_connection->prepare("SELECT role FROM users WHERE id = ?");
    $stmt->execute([$id]);
    $userToUpdate = $stmt->fetch(PDO::FETCH_ASSOC);
    
    // Hitung jumlah superadmin aktif
    $countStmt = $pdo_connection->query("SELECT COUNT(*) as total FROM users WHERE role = 'superadmin' AND status = 'aktif'");
    $countSuperadmin = $countStmt->fetch(PDO::FETCH_ASSOC)['total'];
    
    // Jika user adalah superadmin dan ingin dinonaktifkan
    if ($userToUpdate && $userToUpdate['role'] == 'superadmin' && $newStatus == 'nonaktif') {
        if ($countSuperadmin <= 1) {
            $_SESSION['error_message'] = "Tidak dapat menonaktifkan Superadmin terakhir! Minimal harus ada 1 Superadmin aktif.";
            header("Location: user_list.php");
            exit();
        }
    }
    
    try {
        $stmt = $pdo_connection->prepare("UPDATE users SET status = ? WHERE id = ?");
        $stmt->execute([$newStatus, $id]);
        $_SESSION['success_message'] = "Status user berhasil diubah!";
    } catch (PDOException $e) {
        $_SESSION['error_message'] = "Gagal mengubah status: " . $e->getMessage();
    }
    header("Location: user_list.php");
    exit();
}

// Pagination
$perPage = isset($_GET['per_page']) ? (int)$_GET['per_page'] : 30;
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$role_filter = isset($_GET['role']) ? trim($_GET['role']) : '';

if ($page < 1) $page = 1;
$offset = ($page - 1) * $perPage;

// Query utama
$query = "SELECT * FROM users WHERE 1=1";
$params = [];

if (!empty($search)) {
    $query .= " AND (username LIKE ? OR nama_lengkap LIKE ? OR email LIKE ? OR no_telp LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

if (!empty($role_filter)) {
    $query .= " AND role = ?";
    $params[] = $role_filter;
}

$query .= " ORDER BY created_at DESC LIMIT $perPage OFFSET $offset";
$stmt = $pdo_connection->prepare($query);
$stmt->execute($params);
$users = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Hitung total data
$countQuery = "SELECT COUNT(*) as total FROM users WHERE 1=1";
$countParams = [];
if (!empty($search)) {
    $countQuery .= " AND (username LIKE ? OR nama_lengkap LIKE ? OR email LIKE ? OR no_telp LIKE ?)";
    $countParams[] = "%$search%";
    $countParams[] = "%$search%";
    $countParams[] = "%$search%";
    $countParams[] = "%$search%";
}
if (!empty($role_filter)) {
    $countQuery .= " AND role = ?";
    $countParams[] = $role_filter;
}
$countStmt = $pdo_connection->prepare($countQuery);
$countStmt->execute($countParams);
$totalData = $countStmt->fetch(PDO::FETCH_ASSOC)['total'];
$totalPages = ceil($totalData / $perPage);

// Statistik
$statsQuery = "SELECT 
                COUNT(*) as total_user,
                SUM(CASE WHEN role = 'superadmin' THEN 1 ELSE 0 END) as total_superadmin,
                SUM(CASE WHEN role = 'supervisor' THEN 1 ELSE 0 END) as total_supervisor,
                SUM(CASE WHEN role = 'mitra' THEN 1 ELSE 0 END) as total_mitra,
                SUM(CASE WHEN role = 'support' THEN 1 ELSE 0 END) as total_support,
                SUM(CASE WHEN role = 'support_admin' THEN 1 ELSE 0 END) as total_support_admin,
                SUM(CASE WHEN role = 'sales' THEN 1 ELSE 0 END) as total_sales,
                SUM(CASE WHEN role = 'finance' THEN 1 ELSE 0 END) as total_finance,
                SUM(CASE WHEN status = 'aktif' THEN 1 ELSE 0 END) as total_aktif
               FROM users";
$statsStmt = $pdo_connection->query($statsQuery);
$stats = $statsStmt->fetch(PDO::FETCH_ASSOC);

$success = $_SESSION['success_message'] ?? null;
$error = $_SESSION['error_message'] ?? null;
unset($_SESSION['success_message'], $_SESSION['error_message']);

// Ambil user_id dari session dengan aman
$currentUserId = $_SESSION['user_id'] ?? 0;
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manajemen User - Sistem Pembayaran ISP</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="./assets/css/style.css">
    <style>
        /* ==== Tema clean/AdminLTE ==== */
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

        .summary-card {
            border-radius: 0 !important;
            border: 1px solid var(--medium-gray) !important;
            box-shadow: none !important;
            padding: 0;
            margin-bottom: 1rem;
        }
        .summary-card:hover {
            transform: none !important;
            box-shadow: none !important;
        }
        .summary-card .p-3 { padding: 16px !important; }
        .summary-card h6 {
            font-size: 11px !important;
            font-weight: 600;
            letter-spacing: 0.4px;
            color: var(--text-muted) !important;
            text-transform: uppercase;
        }
        .summary-card h3 {
            font-size: 1.4rem !important;
            font-weight: 700;
            color: var(--text-color) !important;
        }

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
        .btn-success {
            background-color: var(--success-green);
            border-color: var(--success-green);
            color: #fff;
        }
        .btn-success:hover {
            background-color: #17a673;
            border-color: #17a673;
        }
        .btn-outline-warning {
            color: #b45309;
            border-color: var(--warning-yellow);
            background: transparent;
        }
        .btn-outline-warning:hover {
            background: var(--warning-yellow);
            color: #fff;
        }
        .btn-outline-danger {
            color: var(--danger-red);
            border-color: var(--danger-red);
            background: transparent;
        }
        .btn-outline-danger:hover {
            background: var(--danger-red);
            color: #fff;
        }
        .btn-outline-secondary {
            color: var(--text-color);
            border-color: var(--medium-gray);
            background: transparent;
        }
        .btn-outline-secondary:hover {
            background: var(--primary-light);
            color: var(--primary-blue);
            border-color: var(--primary-blue);
        }
        .btn-group .btn { border-radius: 0 !important; }

        .form-control,
        .form-select {
            border-radius: 0 !important;
            border: 1px solid var(--medium-gray);
            font-size: 13px;
            color: var(--text-color);
            background-color: #fff;
            padding: 0.4rem 0.65rem;
            transition: border-color 0.2s ease, box-shadow 0.2s ease;
        }
        .form-control:focus,
        .form-select:focus {
            border-color: var(--primary-blue);
            box-shadow: 0 0 0 2px rgba(78, 115, 223, 0.15);
            outline: 0;
        }

        .table-responsive {
            border: 1px solid var(--medium-gray);
            border-radius: 0;
        }
        .table {
            font-size: 12.5px;
            color: var(--text-color);
            margin-bottom: 0;
            border-collapse: separate;
            border-spacing: 0;
        }
        .table thead th {
            background-color: var(--light-gray) !important;
            color: var(--text-color);
            font-weight: 600;
            font-size: 11.5px;
            text-transform: uppercase;
            letter-spacing: 0.3px;
            padding: 10px 12px;
            border-bottom: 1px solid var(--medium-gray);
            white-space: nowrap;
        }
        .table tbody td {
            padding: 10px 12px;
            vertical-align: middle;
            border-bottom: 1px solid var(--medium-gray);
            transition: background-color 0.15s ease;
        }
        .table tbody tr:hover td {
            background-color: var(--primary-light);
        }
        .table tbody tr:last-child td {
            border-bottom: none;
        }

        /* Badge Styling untuk 7 Role */
        .badge {
            border-radius: 0 !important;
            font-weight: 500;
            font-size: 11px;
            padding: 0.3em 0.55em;
            letter-spacing: 0.3px;
        }
        .badge-superadmin { 
            background-color: rgba(231, 74, 59, 0.12) !important;
            color: var(--danger-red) !important;
            border: 1px solid rgba(231, 74, 59, 0.25);
        }
        .badge-supervisor { 
            background-color: rgba(78, 115, 223, 0.12) !important;
            color: var(--primary-blue) !important;
            border: 1px solid rgba(78, 115, 223, 0.25);
        }
        .badge-mitra { 
            background-color: rgba(139, 92, 246, 0.12) !important;
            color: #8b5cf6 !important;
            border: 1px solid rgba(139, 92, 246, 0.25);
        }
        .badge-support { 
            background-color: rgba(54, 185, 204, 0.12) !important;
            color: var(--info-cyan) !important;
            border: 1px solid rgba(54, 185, 204, 0.25);
        }
        .badge-support_admin { 
            background-color: rgba(246, 194, 62, 0.15) !important;
            color: #b45309 !important;
            border: 1px solid rgba(246, 194, 62, 0.35);
        }
        .badge-sales { 
            background-color: rgba(28, 200, 138, 0.12) !important;
            color: var(--success-green) !important;
            border: 1px solid rgba(28, 200, 138, 0.25);
        }
        .badge-finance { 
            background-color: rgba(255, 99, 132, 0.12) !important;
            color: #e83e8c !important;
            border: 1px solid rgba(255, 99, 132, 0.25);
        }
        .badge-aktif { 
            background-color: rgba(28, 200, 138, 0.12) !important;
            color: var(--success-green) !important;
            border: 1px solid rgba(28, 200, 138, 0.25);
        }
        .badge-nonaktif { 
            background-color: rgba(113, 128, 150, 0.12) !important;
            color: var(--text-muted) !important;
            border: 1px solid rgba(113, 128, 150, 0.25);
        }
        .badge.bg-info {
            background-color: rgba(54, 185, 204, 0.12) !important;
            color: var(--info-cyan) !important;
            border: 1px solid rgba(54, 185, 204, 0.25);
        }

        .alert {
            border-radius: 0;
            font-size: 13px;
            border-width: 1px;
        }
        .alert-success {
            background-color: rgba(28, 200, 138, 0.08);
            border-color: rgba(28, 200, 138, 0.25);
            color: #16a34a;
        }
        .alert-danger {
            background-color: rgba(231, 74, 59, 0.08);
            border-color: rgba(231, 74, 59, 0.25);
            color: var(--danger-red);
        }

        .pagination { margin-bottom: 0; }
        .pagination .page-link {
            border-radius: 0 !important;
            color: var(--primary-blue);
            border: 1px solid var(--medium-gray);
            margin: 0 2px;
            font-size: 12.5px;
            padding: 0.35rem 0.65rem;
            background-color: #fff;
            transition: all 0.15s ease;
        }
        .pagination .page-link:hover {
            background-color: var(--primary-light);
            color: var(--primary-blue);
            border-color: var(--primary-blue);
        }
        .pagination .page-item.active .page-link {
            background-color: var(--primary-blue);
            border-color: var(--primary-blue);
            color: #fff;
        }
        .pagination .page-item.disabled .page-link {
            color: var(--text-muted);
            background-color: var(--light-gray);
            border-color: var(--medium-gray);
        }

        .text-muted { color: var(--text-muted) !important; }
        .small, small { font-size: 11.5px; }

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
    </style>
</head>
<body>
    <div class="main-content">
        <div class="container-fluid">
            
            <!-- HEADER -->
            <div class="d-flex justify-content-between align-items-center mb-3 mt-2">
                <div>
                    <h1 class="h4 mb-0" style="font-size: 1.15rem; font-weight: 600; color: var(--text-color);">Manajemen User</h1>
                    <nav aria-label="breadcrumb">
                        <ol class="breadcrumb mb-0 mt-1" style="font-size: 12px; background: transparent; padding: 0;">
                            <li class="breadcrumb-item"><a href="index.php" style="color: var(--primary-blue); text-decoration: none;">Dashboard</a></li>
                            <li class="breadcrumb-item active" aria-current="page" style="color: var(--text-muted);">Data User</li>
                        </ol>
                    </nav>
                </div>
            </div>

            <div class="row mb-4">
                <div class="col-12">
                    <div class="card">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <h5 class="mb-0">
                                <i class="bi bi-people me-1"></i> Daftar Pengguna Aplikasi
                            </h5>
                        </div>
                        <div class="card-body">
                            <!-- Alert -->
                            <?php if ($success): ?>
                                <div class="alert alert-success alert-dismissible fade show"><?= $success ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
                            <?php endif; ?>
                            <?php if ($error): ?>
                                <div class="alert alert-danger alert-dismissible fade show"><?= $error ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
                            <?php endif; ?>

                            <!-- Statistik (Hanya menampilkan Role Utama) -->
                            <div class="row mb-4">
                                <div class="col-md-3">
                                    <div class="summary-card" style="background: linear-gradient(135deg, #f0f9ff 0%, #e0f2fe 100%);">
                                        <div class="d-flex justify-content-between p-3">
                                            <div>
                                                <h6 class="text-uppercase text-muted mb-1">Total User</h6>
                                                <h3 class="mb-0"><?= number_format($stats['total_user'] ?? 0) ?></h3>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="summary-card" style="background: linear-gradient(135deg, #fef2f2 0%, #fee2e2 100%);">
                                        <div class="d-flex justify-content-between p-3">
                                            <div>
                                                <h6 class="text-uppercase text-muted mb-1">Superadmin</h6>
                                                <h3 class="mb-0 text-danger"><?= number_format($stats['total_superadmin'] ?? 0) ?></h3>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="summary-card" style="background: linear-gradient(135deg, #eff6ff 0%, #dbeafe 100%);">
                                        <div class="d-flex justify-content-between p-3">
                                            <div>
                                                <h6 class="text-uppercase text-muted mb-1">Supervisor</h6>
                                                <h3 class="mb-0 text-primary"><?= number_format($stats['total_supervisor'] ?? 0) ?></h3>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="summary-card" style="background: linear-gradient(135deg, #f5f3ff 0%, #ede9fe 100%);">
                                        <div class="d-flex justify-content-between p-3">
                                            <div>
                                                <h6 class="text-uppercase text-muted mb-1">Mitra / Reseller</h6>
                                                <h3 class="mb-0" style="color: #8b5cf6;"><?= number_format($stats['total_mitra'] ?? 0) ?></h3>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Filter & Search -->
                            <div class="row mb-3">
                                <div class="col-12">
                                    <div class="card">
                                        <div class="card-header d-flex justify-content-between align-items-center">
                                            <div class="btn-group no-print">
                                                <a href="user_create.php" class="btn btn-success btn-sm">
                                                    <i class="bi bi-person-plus"></i> Tambah User
                                                </a>
                                            </div>
                                        </div>
                                        <div class="card-body">
                                            <form method="get" class="row g-3">
                                                <div class="col-md-4">
                                                    <input type="text" name="search" class="form-control form-control-sm" placeholder="Cari username / nama / email / no telp..." value="<?= htmlspecialchars($search) ?>">
                                                </div>
                                                <div class="col-md-3">
                                                    <select name="role" class="form-select form-select-sm">
                                                        <option value="">Semua Role</option>
                                                        <option value="superadmin" <?= $role_filter == 'superadmin' ? 'selected' : '' ?>>Superadmin</option>
                                                        <option value="supervisor" <?= $role_filter == 'supervisor' ? 'selected' : '' ?>>Supervisor</option>
                                                        <option value="mitra" <?= $role_filter == 'mitra' ? 'selected' : '' ?>>Mitra / Reseller</option>
                                                        <option value="support" <?= $role_filter == 'support' ? 'selected' : '' ?>>Support (Teknisi)</option>
                                                        <option value="support_admin" <?= $role_filter == 'support_admin' ? 'selected' : '' ?>>Support Admin</option>
                                                        <option value="sales" <?= $role_filter == 'sales' ? 'selected' : '' ?>>Sales & Marketing</option>
                                                        <option value="finance" <?= $role_filter == 'finance' ? 'selected' : '' ?>>Finance</option>
                                                    </select>
                                                </div>
                                                <div class="col-md-2">
                                                    <select name="per_page" class="form-select form-select-sm" onchange="this.form.submit()">
                                                        <option value="30" <?= $perPage == 30 ? 'selected' : '' ?>>30 / halaman</option>
                                                        <option value="50" <?= $perPage == 50 ? 'selected' : '' ?>>50 / halaman</option>
                                                        <option value="100" <?= $perPage == 100 ? 'selected' : '' ?>>100 / halaman</option>
                                                    </select>
                                                </div>
                                                <div class="col-md-2">
                                                    <button type="submit" class="btn btn-primary btn-sm w-100">
                                                        <i class="bi bi-funnel"></i> Filter
                                                    </button>
                                                </div>
                                                <div class="col-md-1">
                                                    <a href="user_list.php" class="btn btn-outline-secondary btn-sm w-100" title="Reset">
                                                        <i class="bi bi-arrow-counterclockwise"></i>
                                                    </a>
                                                </div>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Tabel User -->
                            <div class="row">
                                <div class="col-12">
                                    <div class="card">
                                        <div class="card-header">
                                            <h6 class="mb-0">Daftar User</h6>
                                        </div>
                                        <div class="card-body">
                                            <div class="table-responsive">
                                                <table class="table table-sm table-hover">
                                                    <thead class="table-light">
                                                        <tr>
                                                            <th>#</th>
                                                            <th>Username</th>
                                                            <th>Nama Lengkap</th>
                                                            <th>No Telepon</th>
                                                            <th>Role</th>
                                                            <th>BTS / Area</th>
                                                            <th>Status</th>
                                                            <th>Terdaftar</th>
                                                            <th width="120">Aksi</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                        <?php if (empty($users)): ?>
                                                            <tr><td colspan="9" class="text-center py-4">Tidak ada data user</td></tr>
                                                        <?php else: ?>
                                                            <?php foreach ($users as $index => $user): ?>
                                                                <?php 
                                                                    $roleVal = $user['role'];
                                                                    $isSuperadminUser = ($roleVal == 'superadmin');
                                                                    $isMitra = ($roleVal == 'mitra');
                                                                    
                                                                    // Tentukan badge class dan teks berdasarkan 7 role
                                                                    $roleBadgeClass = 'badge-secondary';
                                                                    $roleText = ucfirst($roleVal);

                                                                    if ($roleVal == 'superadmin') {
                                                                        $roleBadgeClass = 'badge-superadmin';
                                                                        $roleText = 'Superadmin';
                                                                    } elseif ($roleVal == 'supervisor') {
                                                                        $roleBadgeClass = 'badge-supervisor';
                                                                        $roleText = 'Supervisor';
                                                                    } elseif ($roleVal == 'mitra') {
                                                                        $roleBadgeClass = 'badge-mitra';
                                                                        $roleText = 'Mitra';
                                                                    } elseif ($roleVal == 'support') {
                                                                        $roleBadgeClass = 'badge-support';
                                                                        $roleText = 'Support';
                                                                    } elseif ($roleVal == 'support_admin') {
                                                                        $roleBadgeClass = 'badge-support_admin';
                                                                        $roleText = 'Support Admin';
                                                                    } elseif ($roleVal == 'sales') {
                                                                        $roleBadgeClass = 'badge-sales';
                                                                        $roleText = 'Sales';
                                                                    } elseif ($roleVal == 'finance') {
                                                                        $roleBadgeClass = 'badge-finance';
                                                                        $roleText = 'Finance';
                                                                    }
                                                                ?>
                                                                <tr>
                                                                    <td><?= $offset + $index + 1 ?></td>
                                                                    <td><code><?= htmlspecialchars($user['username']) ?></code></td>
                                                                    <td><?= htmlspecialchars($user['nama_lengkap'] ?? '-') ?></td>
                                                                    <td><?= htmlspecialchars($user['no_telp'] ?? '-') ?></td>
                                                                    <td>
                                                                        <span class="badge <?= $roleBadgeClass ?>">
                                                                            <?= $roleText ?>
                                                                        </span>
                                                                    </td>
                                                                    <td>
                                                                        <?php if ($isMitra && !empty($user['bts'])): ?>
                                                                            <span class="badge bg-info text-dark"><?= htmlspecialchars($user['bts']) ?></span>
                                                                        <?php else: ?>
                                                                            <span class="text-muted">-</span>
                                                                        <?php endif; ?>
                                                                    </td>
                                                                    <td>
                                                                        <span class="badge <?= $user['status'] == 'aktif' ? 'badge-aktif' : 'badge-nonaktif' ?>">
                                                                            <?= $user['status'] == 'aktif' ? 'Aktif' : 'Nonaktif' ?>
                                                                        </span>
                                                                    </td>
                                                                    <td><?= date('d/m/Y', strtotime($user['created_at'])) ?></td>
                                                                    <td>
                                                                        <div class="btn-group btn-group-sm">
                                                                            <a href="user_edit.php?id=<?= $user['id'] ?>" class="btn btn-outline-warning" title="Edit">
                                                                                <i class="bi bi-pencil"></i>
                                                                            </a>
                                                                            
                                                                            <?php if ($user['id'] != $currentUserId): ?>
                                                                                <?php if ($isSuperadminUser): ?>
                                                                                    <a href="?status=<?= $user['status'] == 'aktif' ? 'nonaktif' : 'aktif' ?>&id=<?= $user['id'] ?>" 
                                                                                       class="btn btn-outline-info" title="<?= $user['status'] == 'aktif' ? 'Nonaktifkan' : 'Aktifkan' ?>"
                                                                                       onclick="return confirm('Yakin ingin mengubah status Superadmin ini?')">
                                                                                        <i class="bi bi-<?= $user['status'] == 'aktif' ? 'x-circle' : 'check-circle' ?>"></i>
                                                                                    </a>
                                                                                    <span class="btn btn-outline-secondary disabled" title="Superadmin tidak dapat dihapus">
                                                                                        <i class="bi bi-trash"></i>
                                                                                    </span>
                                                                                <?php else: ?>
                                                                                    <a href="?status=<?= $user['status'] == 'aktif' ? 'nonaktif' : 'aktif' ?>&id=<?= $user['id'] ?>" 
                                                                                       class="btn btn-outline-info" title="<?= $user['status'] == 'aktif' ? 'Nonaktifkan' : 'Aktifkan' ?>"
                                                                                       onclick="return confirm('Yakin ingin mengubah status user ini?')">
                                                                                        <i class="bi bi-<?= $user['status'] == 'aktif' ? 'x-circle' : 'check-circle' ?>"></i>
                                                                                    </a>
                                                                                    <a href="?delete=<?= $user['id'] ?>" class="btn btn-outline-danger" title="Hapus" 
                                                                                       onclick="return confirm('Yakin hapus user <?= htmlspecialchars($user['username']) ?>?')">
                                                                                        <i class="bi bi-trash"></i>
                                                                                    </a>
                                                                                <?php endif; ?>
                                                                            <?php else: ?>
                                                                                <span class="btn btn-outline-secondary disabled" title="Tidak dapat mengubah diri sendiri">
                                                                                    <i class="bi bi-x-circle"></i>
                                                                                </span>
                                                                            <?php endif; ?>
                                                                        </div>
                                                                    </td>
                                                                </tr>
                                                            <?php endforeach; ?>
                                                        <?php endif; ?>
                                                    </tbody>
                                                </table>
                                            </div>

                                            <!-- Pagination -->
                                            <?php if ($totalPages > 1): ?>
                                            <div class="d-flex justify-content-between align-items-center mt-3">
                                                <div class="small text-muted">Total <?= number_format($totalData) ?> user</div>
                                                <nav>
                                                    <ul class="pagination pagination-sm">
                                                        <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                                                            <a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => 1])) ?>">«</a>
                                                        </li>
                                                        <?php for ($i = max(1, $page - 2); $i <= min($page + 2, $totalPages); $i++): ?>
                                                            <li class="page-item <?= $i == $page ? 'active' : '' ?>">
                                                                <a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => $i])) ?>"><?= $i ?></a>
                                                            </li>
                                                        <?php endfor; ?>
                                                        <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">
                                                            <a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => $totalPages])) ?>">»</a>
                                                        </li>
                                                    </ul>
                                                </nav>
                                            </div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            </div>

                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        setTimeout(() => {
            document.querySelectorAll('.alert').forEach(alert => {
                let bsAlert = new bootstrap.Alert(alert);
                bsAlert.close();
            });
        }, 5000);
    </script>

</body>
</html>

<?php 
define('APP_ROOT', __DIR__);
include APP_ROOT . '/application/views/templates/footer.php';
ob_end_flush();
?>
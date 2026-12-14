<?php
// vendor_list.php - Daftar Vendor
session_start();
ob_start();

ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/application/config/Database.php';

try {
    $pdo = connect_db();
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die("Koneksi database gagal: " . $e->getMessage());
}

// Cek Hak Akses Hapus (Superadmin & Supervisor)
$user_role = $_SESSION['user']['role'] ?? '';
$can_delete = in_array($user_role, ['superadmin', 'supervisor']);

// =====================================================
// PROSES HAPUS VENDOR
// =====================================================
if (isset($_GET['hapus']) && $can_delete) {
    $id_hapus = (int)$_GET['hapus'];
    try {
        $stmt = $pdo->prepare("DELETE FROM table_vendor WHERE id = ?");
        $stmt->execute([$id_hapus]);
        $_SESSION['success'] = "✅ Vendor berhasil dihapus.";
    } catch (PDOException $e) {
        $_SESSION['error'] = "❌ Gagal menghapus Vendor: " . $e->getMessage();
    }
    header("Location: vendor_list.php");
    exit;
}

include './application/views/templates/sidebar.php';

// =====================================================
// PENCARIAN & AMBIL DATA
// =====================================================
$keyword = isset($_GET['q']) ? trim($_GET['q']) : '';

try {
    if ($keyword !== '') {
        $stmt = $pdo->prepare("SELECT * FROM table_vendor WHERE nama_vendor LIKE ? OR nama_kontak LIKE ? OR no_telp LIKE ? ORDER BY nama_vendor ASC");
        $stmt->execute(["%$keyword%", "%$keyword%", "%$keyword%"]);
    } else {
        $stmt = $pdo->query("SELECT * FROM table_vendor ORDER BY nama_vendor ASC");
    }
    $vendor_list = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $vendor_list = [];
    $error_msg = "Gagal mengambil data: " . $e->getMessage();
}

$success = $_SESSION['success'] ?? null;
$error   = $_SESSION['error'] ?? null;
unset($_SESSION['success'], $_SESSION['error']);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Daftar Vendor</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { background-color: #f8f9fc; font-family: 'Segoe UI', sans-serif; padding-top: 20px; }
        .card { border: none; border-radius: 0.35rem; box-shadow: 0 0.15rem 1.75rem 0 rgba(58, 59, 69, 0.15); }
        .card-header { background-color: #f8f9fc; border-bottom: 1px solid #e3e6f0; padding: 1rem 1.25rem; }
        .table th { background-color: #f8f9fc; border-bottom: 2px solid #e3e6f0; font-weight: 700; text-transform: uppercase; font-size: 0.75rem; white-space: nowrap; }
        .table td { vertical-align: middle; font-size: 0.85rem; }
        .btn-action { padding: 0.25rem 0.5rem; font-size: 0.75rem; }
    </style>
</head>
<body>

<div class="main-content">
    <div class="container-fluid py-3">
        
        <?php if (isset($error_msg)): ?>
            <div class="alert alert-danger"><?= $error_msg ?></div>
        <?php endif; ?>

        <?php if ($success): ?>
            <div class="alert alert-success alert-dismissible fade show">
                <?= $success ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="alert alert-danger alert-dismissible fade show">
                <?= $error ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <div class="card">
            <div class="card-header">
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <h4 class="mb-0">
                        <i class="fas fa-truck me-2"></i>Daftar Vendor
                    </h4>
                    <div>
                        <a href="vendor_create.php" class="btn btn-sm btn-primary">
                            <i class="fas fa-plus me-1"></i> Tambah Vendor
                        </a>
                    </div>
                </div>
            </div>
            <div class="card-body">
                
                <!-- Form Pencarian -->
                <form method="GET" class="row g-2 mb-3">
                    <div class="col-md-5">
                        <div class="input-group input-group-sm">
                            <input type="text" name="q" class="form-control" placeholder="Cari nama vendor, kontak, atau telp..." value="<?= htmlspecialchars($keyword) ?>">
                            <button class="btn btn-primary" type="submit"><i class="fas fa-search"></i> Cari</button>
                            <?php if($keyword): ?>
                                <a href="vendor_list.php" class="btn btn-outline-secondary">Reset</a>
                            <?php endif; ?>
                        </div>
                    </div>
                </form>

                <div class="table-responsive">
                    <table class="table table-bordered table-hover">
                        <thead>
                            <tr>
                                <th width="5%">#</th>
                                <th>Nama Vendor</th>
                                <th>Kontak Person</th>
                                <th>No. Telp</th>
                                <th>Email</th>
                                <th>Alamat</th>
                                <th width="10%" class="text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($vendor_list)): ?>
                                <tr>
                                    <td colspan="7" class="text-center py-4 text-muted">
                                        <i class="fas fa-box-open fa-2x mb-2 d-block"></i>
                                        Belum ada data vendor.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php $no = 1; foreach ($vendor_list as $v): ?>
                                    <tr>
                                        <td class="text-center"><?= $no++ ?></td>
                                        <td><strong><?= htmlspecialchars($v['nama_vendor']) ?></strong></td>
                                        <td><?= htmlspecialchars($v['nama_kontak'] ?? '-') ?></td>
                                        <td><?= htmlspecialchars($v['no_telp'] ?? '-') ?></td>
                                        <td><?= htmlspecialchars($v['email'] ?? '-') ?></td>
                                        <td><small><?= nl2br(htmlspecialchars($v['alamat'] ?? '-')) ?></small></td>
                                        <td class="text-center">
                                            <div class="d-flex justify-content-center gap-1">
                                                <a href="vendor_edit.php?id=<?= $v['id'] ?>" class="btn btn-action btn-outline-info" title="Edit">
                                                    <i class="fas fa-edit"></i>
                                                </a>
                                                
                                                <!-- Tombol Hapus (Khusus Superadmin & Supervisor) -->
                                                <?php if ($can_delete): ?>
                                                    <a href="vendor_list.php?hapus=<?= $v['id'] ?>" 
                                                       class="btn btn-action btn-outline-danger" 
                                                       title="Hapus"
                                                       onclick="return confirm('Yakin ingin menghapus vendor <?= htmlspecialchars($v['nama_vendor']) ?> ini?');">
                                                        <i class="fas fa-trash"></i>
                                                    </a>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>

<?php
include './application/views/templates/footer.php';
$pdo = null;
ob_end_flush();
?>
<?php
// purchase_list.php - Daftar Purchase Order
session_start();
ob_start();

ini_set('display_errors', 1);
error_reporting(E_ALL);

// Load database connection
require_once __DIR__ . '/application/config/Database.php';

try {
    $pdo = connect_db();
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die("Koneksi database gagal: " . $e->getMessage());
}

// Cek Role User
$user_role = $_SESSION['user']['role'] ?? '';
$is_superadmin = ($user_role === 'superadmin');

// =====================================================
// PROSES HAPUS PO (Hanya Superadmin)
// =====================================================
$message = '';
if (isset($_GET['hapus']) && $is_superadmin) {
    $id_hapus = (int)$_GET['hapus'];
    try {
        $pdo->beginTransaction();
        
        // Hapus detail PO dulu (jika tidak menggunakan ON DELETE CASCADE di DB)
        $stmtDetail = $pdo->prepare("DELETE FROM table_purchase_order_detail WHERE po_id = ?");
        $stmtDetail->execute([$id_hapus]);

        // Hapus Header PO
        $stmt = $pdo->prepare("DELETE FROM table_purchase_order WHERE id = ?");
        $stmt->execute([$id_hapus]);

        $pdo->commit();
        
        $_SESSION['success'] = "✅ Purchase Order berhasil dihapus.";
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $_SESSION['error'] = "❌ Gagal menghapus PO: " . $e->getMessage();
    }
    header("Location: purchase_list.php");
    exit;
}

// Load Sidebar
include './application/views/templates/sidebar.php';

// =====================================================
// AMBIL DATA PO
// =====================================================
try {
    $stmt = $pdo->query("SELECT * FROM table_purchase_order ORDER BY tanggal DESC, id DESC");
    $po_list = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $po_list = [];
    $error_msg = "Gagal mengambil data: " . $e->getMessage();
}

$success = $_SESSION['success'] ?? null;
$error   = $_SESSION['error'] ?? null;
unset($_SESSION['success'], $_SESSION['error']);

function rupiah($a) { return "Rp " . number_format($a ?? 0, 0, ',', '.'); }
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Purchase Order</title>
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
                        <i class="fas fa-shopping-cart me-2"></i>Purchase Order (PO)
                    </h4>
                    <div>
                        <a href="purchase_create.php" class="btn btn-sm btn-primary">
                            <i class="fas fa-plus me-1"></i> Buat PO Baru
                        </a>
                        <button onclick="location.reload()" class="btn btn-sm btn-outline-secondary ms-1">
                            <i class="fas fa-sync me-1"></i> Refresh
                        </button>
                    </div>
                </div>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-bordered table-hover">
                        <thead>
                            <tr>
                                <th width="5%">#</th>
                                <th>No. PO</th>
                                <th>Tanggal</th>
                                <th>Vendor</th>
                                <th>Hal</th>
                                <th class="text-end">Total Akhir</th>
                                <th>Status</th>
                                <th class="text-center" width="20%">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($po_list)): ?>
                                <tr>
                                    <td colspan="8" class="text-center py-4 text-muted">
                                        <i class="fas fa-inbox fa-2x mb-2 d-block"></i>
                                        Belum ada data Purchase Order.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php $no = 1; foreach ($po_list as $po): ?>
                                    <tr>
                                        <td class="text-center"><?= $no++ ?></td>
                                        <td><strong><?= htmlspecialchars($po['no_po']) ?></strong></td>
                                        <td><?= date('d/m/Y', strtotime($po['tanggal'])) ?></td>
                                        <td><?= htmlspecialchars($po['vendor_nama']) ?></td>
                                        <td><?= htmlspecialchars($po['hal'] ?? '-') ?></td>
                                        <td class="text-end fw-bold"><?= rupiah($po['total_akhir']) ?></td>
                                        <td>
                                            <?php
                                            $badge = 'secondary';
                                            if ($po['status'] == 'Terkirim') $badge = 'primary';
                                            if ($po['status'] == 'Selesai') $badge = 'success';
                                            if ($po['status'] == 'Batal') $badge = 'danger';
                                            ?>
                                            <span class="badge bg-<?= $badge ?>"><?= $po['status'] ?></span>
                                        </td>
                                        <td class="text-center">
                                            <div class="d-flex justify-content-center gap-1">
                                                <a href="purchase_create.php?id=<?= $po['id'] ?>" class="btn btn-action btn-outline-info" title="Detail">
                                                    <i class="fas fa-eye"></i>
                                                </a>
                                                <a href="purchase_create.php?print=<?= $po['id'] ?>" target="_blank" class="btn btn-action btn-outline-primary" title="Cetak PDF">
                                                    <i class="fas fa-print"></i>
                                                </a>

                                                <!-- TOMBOL HAPUS (KHUSUS SUPERADMIN) -->
                                                <?php if ($is_superadmin): ?>
                                                    <a href="purchase_list.php?hapus=<?= $po['id'] ?>" 
                                                       class="btn btn-action btn-outline-danger" 
                                                       title="Hapus"
                                                       onclick="return confirm('Apakah Anda yakin ingin menghapus PO <?= htmlspecialchars($po['no_po']) ?> ini?\nData detail barang juga akan terhapus permanen.');">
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

<!-- Load JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>

<?php
// Load Footer
include './application/views/templates/footer.php';
$pdo = null;
ob_end_flush();
?>
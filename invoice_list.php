<?php
// invoice_list.php - Daftar Invoice Mitra
session_start();
ob_start();

ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/application/config/Database.php';
require_once __DIR__ . '/application/views/templates/sidebar.php';
require_once __DIR__ . '/invoice_log_helper.php';
require_once __DIR__ . '/invoice_helper.php'; // Panggil helper auto-renew

$pdo_connection = connect_db();

$currentUserRole = $_SESSION['user']['role'] ?? $_SESSION['user_role'] ?? '';
$isSuperadmin = (strtolower(trim($currentUserRole)) === 'superadmin');
$isSupervisor = (strtolower(trim($currentUserRole)) === 'supervisor');
$isMitra      = (strtolower(trim($currentUserRole)) === 'mitra');
$userId       = $_SESSION['user']['id'] ?? 0;

// =================================================================
// === AUTO RENEW INVOICE (TANGGAL 25) ===
// =================================================================
if ($isMitra && $userId > 0) {
    // Jika Mitra login, generate khusus untuk dia
    auto_generate_mitra_invoice($pdo_connection, $userId);
} elseif ($isSuperadmin) {
    // Jika Superadmin login, generate untuk semua mitra
    $allMitra = $pdo_connection->query("SELECT id FROM users WHERE role = 'mitra'")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($allMitra as $mid) {
        auto_generate_mitra_invoice($pdo_connection, $mid);
    }
}
// =================================================================

// ==== PROSES KONFIRMASI DARI MITRA ====
if ($isMitra && isset($_POST['action']) && $_POST['action'] === 'konfirmasi_bayar') {
    $inv_id = (int)$_POST['invoice_id'];
    $catatan = trim($_POST['catatan'] ?? '');

    $checkStmt = $pdo_connection->prepare("SELECT id FROM table_invoice_mitra WHERE id = ? AND mitra_id = ?");
    $checkStmt->execute([$inv_id, $userId]);
    if ($checkStmt->fetch()) {
        $stmt = $pdo_connection->prepare("
            UPDATE table_invoice_mitra 
            SET status_pembayaran = 'Menunggu Verifikasi', 
                tanggal_konfirmasi = NOW(), 
                catatan_mitra = ? 
            WHERE id = ?
        ");
        $stmt->execute([$catatan, $inv_id]);
        
        log_invoice_action($pdo_connection, $inv_id, 'Konfirmasi Pembayaran', 
            'Mitra mengirim konfirmasi: ' . ($catatan ?: '-'));
        
        $_SESSION['success_message'] = "Konfirmasi pembayaran berhasil dikirim. Menunggu verifikasi Superadmin.";
    }
    header("Location: invoice_list.php");
    exit();
}

// ==== PROSES AKSI DARI SUPERADMIN ====
if ($isSuperadmin && isset($_POST['action'])) {
    $inv_id = (int)$_POST['invoice_id'];
    $action = $_POST['action'];
    $new_status = 'Belum Bayar';
    $msg = '';
    $log_action = '';
    $log_keterangan = '';

    if ($action === 'verifikasi') {
        $new_status = 'Sudah Bayar';
        $msg = "Pembayaran diverifikasi. Status invoice sekarang <strong>Sudah Bayar</strong>.";
        $log_action = 'Verifikasi Pembayaran';
        $log_keterangan = 'Superadmin memverifikasi konfirmasi pembayaran Mitra.';
    } elseif ($action === 'tolak') {
        $new_status = 'Belum Bayar';
        $msg = "Pembayaran ditolak. Status invoice kembali ke <strong>Belum Bayar</strong>.";
        $log_action = 'Pembayaran Ditolak';
        $log_keterangan = 'Superadmin menolak konfirmasi pembayaran Mitra.';
    } elseif ($action === 'tandai_bayar') {
        $new_status = 'Sudah Bayar';
        $msg = "Invoice berhasil ditandai <strong>Sudah Bayar</strong> (bypass konfirmasi Mitra).";
        $log_action = 'Tandai Sudah Bayar';
        $log_keterangan = 'Superadmin menandai invoice lunas tanpa menunggu konfirmasi Mitra.';
    }

    if (!empty($msg)) {
        $stmt = $pdo_connection->prepare("
            UPDATE table_invoice_mitra 
            SET status_pembayaran = ?, tanggal_verifikasi = NOW() 
            WHERE id = ?
        ");
        $stmt->execute([$new_status, $inv_id]);
        
        log_invoice_action($pdo_connection, $inv_id, $log_action, $log_keterangan);
        
        $_SESSION['success_message'] = $msg;
    }
    header("Location: invoice_list.php");
    exit();
}

// Pagination
$perPage = isset($_GET['per_page']) ? (int)$_GET['per_page'] : 30;
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$status_filter = isset($_GET['status_filter']) ? trim($_GET['status_filter']) : '';

if ($page < 1) $page = 1;
$offset = ($page - 1) * $perPage;

$allowedPerPage = [30, 100, 500];
if (!in_array($perPage, $allowedPerPage)) $perPage = 30;

// Query
$query = "SELECT i.*, u.username, u.nama_lengkap as nama_mitra 
          FROM table_invoice_mitra i 
          JOIN users u ON i.mitra_id = u.id 
          WHERE 1=1";
$params = [];

if ($isMitra) {
    $query .= " AND i.mitra_id = ?";
    $params[] = $userId;
}

if (!empty($search)) {
    $query .= " AND (u.nama_lengkap LIKE ? OR u.username LIKE ? OR i.layanan_detail LIKE ? OR i.bts LIKE ?)";
    $s = "%$search%";
    $params[] = $s; $params[] = $s; $params[] = $s; $params[] = $s;
}

if (!empty($status_filter)) {
    $query .= " AND i.status_pembayaran = ?";
    $params[] = $status_filter;
}

$query .= " ORDER BY i.created_at DESC LIMIT $perPage OFFSET $offset";
$stmt = $pdo_connection->prepare($query);
$stmt->execute($params);
$invoices = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Count
$countQuery = "SELECT COUNT(*) as total FROM table_invoice_mitra i JOIN users u ON i.mitra_id = u.id WHERE 1=1";
$countParams = [];
if ($isMitra) { $countQuery .= " AND i.mitra_id = ?"; $countParams[] = $userId; }
if (!empty($search)) {
    $countQuery .= " AND (u.nama_lengkap LIKE ? OR u.username LIKE ? OR i.layanan_detail LIKE ? OR i.bts LIKE ?)";
    $countParams[] = $s; $countParams[] = $s; $countParams[] = $s; $countParams[] = $s;
}
if (!empty($status_filter)) { $countQuery .= " AND i.status_pembayaran = ?"; $countParams[] = $status_filter; }
$countStmt = $pdo_connection->prepare($countQuery);
$countStmt->execute($countParams);
$totalData = $countStmt->fetch(PDO::FETCH_ASSOC)['total'];
$totalPages = ceil($totalData / $perPage);

$success = $_SESSION['success_message'] ?? null;
unset($_SESSION['success_message']);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Daftar Invoice Mitra</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="./assets/css/style.css">
    <style>
        :root {
            --primary-blue: #4e73df; --primary-light: #eef2fb; --primary-soft: #dbe4f9;
            --success-green: #1cc88a; --danger-red: #e74a3b; --warning-yellow: #f6c23e;
            --info-cyan: #36b9cc; --light-gray: #f7f9fc; --medium-gray: #e8ecf3;
            --text-color: #2d3748; --text-muted: #718096; --white: #ffffff;
        }
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; font-size: 13px; background-color: var(--light-gray); color: var(--text-color); }
        .card { border: 1px solid var(--medium-gray); border-radius: 0; box-shadow: 0 1px 3px rgba(0,0,0,0.04); background-color: var(--white); }
        .card-header { background: var(--white); border-bottom: 1px solid var(--medium-gray); padding: 14px 18px; }
        .card-header h5 { font-size: 14px; font-weight: 600; margin: 0; }
        .card-body { padding: 18px; }
        .form-control, .form-select { font-size: 13px; border: 1px solid var(--medium-gray); border-radius: 0 !important; padding: 0.4rem 0.65rem; }
        .form-control:focus, .form-select:focus { border-color: var(--primary-blue); box-shadow: 0 0 0 2px rgba(78, 115, 223, 0.15); }
        .btn { border-radius: 0 !important; font-size: 12.5px; font-weight: 500; padding: 0.4rem 0.85rem; }
        .btn-primary { background: var(--primary-blue); border-color: var(--primary-blue); color: #fff; }
        .btn-primary:hover { background: #3b5fc7; border-color: #3b5fc7; }
        .btn-outline-primary { color: var(--primary-blue); border-color: var(--primary-blue); }
        .btn-outline-primary:hover { background: var(--primary-blue); color: #fff; }
        .btn-sm { font-size: 12px; padding: 0.32rem 0.7rem; }
        
        .table-responsive { border: 1px solid var(--medium-gray); border-radius: 0; }
        .table { font-size: 12.5px; margin-bottom: 0; }
        .table thead th { background: var(--light-gray); font-size: 11.5px; text-transform: uppercase; letter-spacing: 0.3px; padding: 10px 12px; border-bottom: 1px solid var(--medium-gray); }
        .table tbody td { padding: 10px 12px; vertical-align: middle; border-bottom: 1px solid var(--medium-gray); }
        .table tbody tr:hover td { background: var(--primary-light); }
        
        .badge { border-radius: 0 !important; font-weight: 500; font-size: 11px; padding: 0.35em 0.6em; }
        .badge-belum   { background: rgba(231,74,59,.12) !important; color: var(--danger-red) !important; border: 1px solid rgba(231,74,59,.3); }
        .badge-pending { background: rgba(246,194,62,.15) !important; color: #b45309 !important; border: 1px solid rgba(246,194,62,.4); }
        .badge-lunas   { background: rgba(28,200,138,.12) !important; color: var(--success-green) !important; border: 1px solid rgba(28,200,138,.3); }
        .badge.bg-info { background: rgba(54, 185, 204, 0.12) !important; color: var(--info-cyan) !important; border: 1px solid rgba(54, 185, 204, 0.25); }
        
        .alert { border-radius: 0; font-size: 13px; border-width: 1px; }
        .alert-success { background: rgba(28,200,138,.08); border-color: rgba(28,200,138,.25); color: #16a34a; }
        
        .pagination { margin-bottom: 0; }
        .pagination .page-link { border-radius: 0 !important; color: var(--primary-blue); border: 1px solid var(--medium-gray); margin: 0 2px; font-size: 12.5px; padding: 0.35rem 0.65rem; }
        .pagination .page-item.active .page-link { background: var(--primary-blue); border-color: var(--primary-blue); color: #fff; }
        .pagination .page-item.disabled .page-link { color: var(--text-muted); background: var(--light-gray); }

        .layanan-list { list-style: none; padding: 0; margin: 0; font-size: 12px; }
        .layanan-list li { padding: 1px 0; color: var(--text-color); }
        .layanan-list li::before { content: "• "; color: var(--primary-blue); font-weight: bold; }
    </style>
</head>
<body>
    <div class="main-content">
        <div class="container-fluid">
            
            <div class="d-flex justify-content-between align-items-center mb-3 mt-2">
                <div>
                    <h1 class="h4 mb-0" style="font-size: 1.15rem; font-weight: 600;">Daftar Invoice Mitra</h1>
                    <nav aria-label="breadcrumb">
                        <ol class="breadcrumb mb-0 mt-1" style="font-size: 12px; background: transparent; padding: 0;">
                            <?php if (!$isMitra): ?>
                            <li class="breadcrumb-item"><a href="index.php" style="color: var(--primary-blue); text-decoration: none;">Dashboard</a></li>
                            <?php endif; ?>
                            <li class="breadcrumb-item active" aria-current="page" style="color: var(--text-muted);">Invoice Mitra</li>
                        </ol>
                    </nav>
                </div>
                <?php if ($isSuperadmin): ?>
                <div>
                    <a href="invoice_add.php" class="btn btn-primary btn-sm"><i class="fas fa-plus"></i> Buat Invoice Baru</a>
                </div>
                <?php endif; ?>
            </div>

            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5><i class="fas fa-file-invoice-dollar me-2"></i> Riwayat Tagihan</h5>
                </div>
                <div class="card-body">
                    
                    <?php if ($success): ?>
                        <div class="alert alert-success alert-dismissible fade show">
                            <?= $success ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>

                    <!-- Filter -->
                    <div class="row mb-3">
                        <div class="col-12">
                            <form method="get" class="row g-2">
                                <div class="col-md-4">
                                    <input type="text" name="search" class="form-control form-control-sm" placeholder="Cari nama mitra / layanan / BTS..." value="<?= htmlspecialchars($search) ?>">
                                </div>
                                <div class="col-md-3">
                                    <select name="status_filter" class="form-select form-select-sm">
                                        <option value="">Semua Status</option>
                                        <option value="Belum Bayar" <?= $status_filter === 'Belum Bayar' ? 'selected' : '' ?>>Belum Bayar</option>
                                        <option value="Menunggu Verifikasi" <?= $status_filter === 'Menunggu Verifikasi' ? 'selected' : '' ?>>Menunggu Verifikasi</option>
                                        <option value="Sudah Bayar" <?= $status_filter === 'Sudah Bayar' ? 'selected' : '' ?>>Sudah Bayar</option>
                                    </select>
                                </div>
                                <div class="col-md-2">
                                    <button type="submit" class="btn btn-primary btn-sm w-100"><i class="fas fa-search"></i> Filter</button>
                                </div>
                                <div class="col-md-2">
                                    <a href="invoice_list.php" class="btn btn-outline-secondary btn-sm w-100"><i class="fas fa-sync"></i> Reset</a>
                                </div>
                            </form>
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th width="4%">#</th>
                                    <th width="12%">Tgl Terbit / Expired</th>
                                    <?php if (!$isMitra): ?>
                                    <th width="12%">Nama Mitra</th>
                                    <?php endif; ?>
                                    <th width="10%">BTS / POP</th>
                                    <th width="18%">Rincian Layanan</th>
                                    <th width="10%">Grand Total</th>
                                    <th width="12%">Status</th>
                                    <th width="22%">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($invoices)): ?>
                                    <tr><td colspan="<?= $isMitra ? '7' : '8' ?>" class="text-center py-4">Tidak ada data invoice.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($invoices as $index => $inv): ?>
                                        <?php
                                            $items = json_decode($inv['layanan_detail'], true);
                                            if (!is_array($items)) $items = [];

                                            $status = $inv['status_pembayaran'] ?? 'Belum Bayar';
                                            $badgeClass = 'badge-belum';
                                            if ($status === 'Sudah Bayar') $badgeClass = 'badge-lunas';
                                            elseif ($status === 'Menunggu Verifikasi') $badgeClass = 'badge-pending';

                                            // Hitung Expired Tanggal 5 bulan depan
                                            $expired_date = date('Y-m-05', strtotime($inv['created_at'] . ' +1 month'));
                                        ?>
                                        <tr>
                                            <td><?= $offset + $index + 1 ?></td>
                                            <td>
                                                <strong><?= date('d/m/Y', strtotime($inv['created_at'])) ?></strong>
                                                <br>
                                                <small class="text-danger" style="font-size: 10.5px;">
                                                    Exp: <?= date('d/m/Y', strtotime($expired_date)) ?>
                                                </small>
                                            </td>
                                            <?php if (!$isMitra): ?>
                                            <td><strong><?= htmlspecialchars($inv['nama_mitra'] ?: $inv['username']) ?></strong></td>
                                            <?php endif; ?>
                                            <td><span class="badge bg-info"><?= htmlspecialchars($inv['bts']) ?></span></td>
                                            <td>
                                                <ul class="layanan-list">
                                                    <?php foreach ($items as $item): ?>
                                                        <li><?= htmlspecialchars($item['nama']) ?> <span class="text-muted">(Rp <?= number_format($item['harga'], 0, ',', '.') ?>)</span></li>
                                                    <?php endforeach; ?>
                                                </ul>
                                            </td>
                                            <td><strong>Rp <?= number_format($inv['grand_total'], 0, ',', '.') ?></strong></td>
                                            <td>
                                                <span class="badge <?= $badgeClass ?>"><?= $status ?></span>
                                                <?php if (!empty($inv['tanggal_konfirmasi'])): ?>
                                                    <br><small class="text-muted"><?= date('d/m/Y H:i', strtotime($inv['tanggal_konfirmasi'])) ?></small>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <div class="btn-group btn-group-sm">
                                                    <a href="invoice_detail.php?id=<?= $inv['id'] ?>" class="btn btn-outline-primary" title="Detail">
                                                        <i class="fas fa-eye"></i>
                                                    </a>
                                                    
                                                    <?php if ($isMitra && $status === 'Belum Bayar'): ?>
                                                        <button type="button" class="btn btn-outline-success" 
                                                                onclick="konfirmasiBayar(<?= $inv['id'] ?>, <?= $inv['grand_total'] ?>)"
                                                                title="Konfirmasi Bayar">
                                                            <i class="fas fa-check-circle"></i>
                                                        </button>
                                                    <?php endif; ?>

                                                    <?php if ($isSuperadmin): ?>
                                                        <?php if ($status === 'Belum Bayar'): ?>
                                                            <form method="POST" style="display:inline;" onsubmit="return confirm('Tandai invoice ini sebagai SUDAH BAYAR? (Bypass konfirmasi Mitra)')">
                                                                <input type="hidden" name="invoice_id" value="<?= $inv['id'] ?>">
                                                                <button type="submit" name="action" value="tandai_bayar" class="btn btn-outline-success" title="Tandai Sudah Bayar">
                                                                    <i class="fas fa-money-check-alt"></i> Lunas
                                                                </button>
                                                            </form>
                                                        <?php endif; ?>
                                                        
                                                        <?php if ($status === 'Menunggu Verifikasi'): ?>
                                                            <form method="POST" style="display:inline;" onsubmit="return confirm('Verifikasi pembayaran ini?')">
                                                                <input type="hidden" name="invoice_id" value="<?= $inv['id'] ?>">
                                                                <button type="submit" name="action" value="verifikasi" class="btn btn-outline-success" title="Verifikasi Pembayaran">
                                                                    <i class="fas fa-check-double"></i>
                                                                </button>
                                                            </form>
                                                            <form method="POST" style="display:inline;" onsubmit="return confirm('Tolak pembayaran ini?')">
                                                                <input type="hidden" name="invoice_id" value="<?= $inv['id'] ?>">
                                                                <button type="submit" name="action" value="tolak" class="btn btn-outline-danger" title="Tolak Pembayaran">
                                                                    <i class="fas fa-times-circle"></i>
                                                                </button>
                                                            </form>
                                                        <?php endif; ?>

                                                        <?php if ($status === 'Sudah Bayar'): ?>
                                                            <a href="invoice_edit.php?id=<?= $inv['id'] ?>" class="btn btn-outline-warning" title="Edit Invoice (Persiapan Bulan Depan)">
                                                                <i class="fas fa-edit"></i>
                                                            </a>
                                                        <?php endif; ?>

                                                        <a href="invoice_delete.php?id=<?= $inv['id'] ?>" 
                                                           class="btn btn-outline-danger" 
                                                           title="Hapus Invoice"
                                                           onclick="return confirm('Yakin ingin menghapus invoice ini? Tindakan ini tidak dapat dibatalkan.')">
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

                    <?php if ($totalPages > 1): ?>
                    <div class="d-flex justify-content-between align-items-center mt-3">
                        <div class="small text-muted">Total <?= number_format($totalData) ?> invoice</div>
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

    <!-- MODAL KONFIRMASI BAYAR (Mitra) -->
    <div class="modal fade" id="modalKonfirmasi" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="POST" action="">
                    <input type="hidden" name="action" value="konfirmasi_bayar">
                    <input type="hidden" name="invoice_id" id="konfirmasi_invoice_id">
                    <div class="modal-header">
                        <h5 class="modal-title">Konfirmasi Pembayaran</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <p>Anda akan mengkonfirmasi pembayaran invoice sebesar <strong id="konfirmasi_amount"></strong>.</p>
                        <div class="mb-2">
                            <label class="form-label">Catatan (opsional):</label>
                            <textarea name="catatan" class="form-control" rows="2" placeholder="Contoh: Transfer via BRI a.n. Donie, tgl 5 Des"></textarea>
                        </div>
                        <small class="text-muted">Superadmin akan memverifikasi pembayaran Anda. Status akan berubah menjadi "Sudah Bayar" setelah diverifikasi.</small>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-success">Kirim Konfirmasi</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
    function konfirmasiBayar(id, amount) {
        document.getElementById('konfirmasi_invoice_id').value = id;
        document.getElementById('konfirmasi_amount').innerText = 'Rp ' + new Intl.NumberFormat('id-ID').format(amount);
        new bootstrap.Modal(document.getElementById('modalKonfirmasi')).show();
    }
    </script>
</body>
</html>
<?php
define('APP_ROOT', __DIR__);
include APP_ROOT . '/application/views/templates/footer.php';
ob_end_flush();
?>
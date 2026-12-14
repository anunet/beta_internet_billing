<?php
// invoice_log.php - Log / Audit Trail Pembayaran Invoice (Superadmin & Mitra)

session_start();
ob_start();

ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/application/config/Database.php';
require_once __DIR__ . '/application/views/templates/sidebar.php';

$pdo_connection = connect_db();

// =================================================================
// === SETUP ROLE ===
// =================================================================
$currentUserRole = $_SESSION['user']['role'] ?? $_SESSION['user_role'] ?? '';
$isSuperadmin = (strtolower(trim($currentUserRole)) === 'superadmin');
$isSupervisor = (strtolower(trim($currentUserRole)) === 'supervisor');
$isMitra      = (strtolower(trim($currentUserRole)) === 'mitra');
$userId       = $_SESSION['user']['id'] ?? 0;

if (!$isSuperadmin && !$isMitra) {
    $_SESSION['error_message'] = "Akses ditolak!";
    header("Location: index.php");
    exit();
}

// =================================================================
// === FILTER & PAGINATION ===
// =================================================================
$perPage = isset($_GET['per_page']) ? (int)$_GET['per_page'] : 30;
$page    = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$search  = isset($_GET['search']) ? trim($_GET['search']) : '';
$aksi_filter = isset($_GET['aksi']) ? trim($_GET['aksi']) : '';

if ($page < 1) $page = 1;
$offset = ($page - 1) * $perPage;
$allowedPerPage = [30, 100, 500];
if (!in_array($perPage, $allowedPerPage)) $perPage = 30;

// =================================================================
// === QUERY LOG ===
// =================================================================
$query = "SELECT l.*, 
                 u.nama_lengkap as nama_user, u.username as username_user,
                 i.id as invoice_id_ref, i.bts, i.grand_total, i.status_pembayaran,
                 m.nama_lengkap as nama_mitra
          FROM table_invoice_log l
          LEFT JOIN users u ON l.user_id = u.id
          LEFT JOIN table_invoice_mitra i ON l.invoice_id = i.id
          LEFT JOIN users m ON i.mitra_id = m.id
          WHERE 1=1";
$params = [];

// Jika yang login adalah Mitra, kunci ke ID-nya sendiri
if ($isMitra) {
    $query .= " AND i.mitra_id = ?";
    $params[] = $userId;
    
    // Sembunyikan aksi internal Superadmin dari Mitra (Edit/Hapus)
    $query .= " AND l.aksi NOT IN ('Invoice Diedit', 'Invoice Dihapus')";
}

if (!empty($search)) {
    $query .= " AND (m.nama_lengkap LIKE ? OR m.username LIKE ? OR i.bts LIKE ? OR u.nama_lengkap LIKE ?)";
    $s = "%$search%";
    $params[] = $s; $params[] = $s; $params[] = $s; $params[] = $s;
}

if (!empty($aksi_filter)) {
    $query .= " AND l.aksi = ?";
    $params[] = $aksi_filter;
}

$query .= " ORDER BY l.created_at DESC LIMIT $perPage OFFSET $offset";
$stmt = $pdo_connection->prepare($query);
$stmt->execute($params);
$logs = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Count (Logika filter yang sama)
$countQuery = "SELECT COUNT(*) as total 
               FROM table_invoice_log l
               LEFT JOIN users u ON l.user_id = u.id
               LEFT JOIN table_invoice_mitra i ON l.invoice_id = i.id
               LEFT JOIN users m ON i.mitra_id = m.id
               WHERE 1=1";
$countParams = [];

if ($isMitra) {
    $countQuery .= " AND i.mitra_id = ?";
    $countParams[] = $userId;
    $countQuery .= " AND l.aksi NOT IN ('Invoice Diedit', 'Invoice Dihapus')";
}

if (!empty($search)) {
    $countQuery .= " AND (m.nama_lengkap LIKE ? OR m.username LIKE ? OR i.bts LIKE ? OR u.nama_lengkap LIKE ?)";
    $countParams[] = $s; $countParams[] = $s; $countParams[] = $s; $countParams[] = $s;
}
if (!empty($aksi_filter)) { $countQuery .= " AND l.aksi = ?"; $countParams[] = $aksi_filter; }
$countStmt = $pdo_connection->prepare($countQuery);
$countStmt->execute($countParams);
$totalData = $countStmt->fetch(PDO::FETCH_ASSOC)['total'];
$totalPages = ceil($totalData / $perPage);

// Ambil list aksi untuk filter dropdown
// Jika Mitra, hanya tampilkan aksi yang berkaitan dengan pembayaran
if ($isMitra) {
    $aksiList = ['Invoice Terbit Otomatis', 'Konfirmasi Pembayaran', 'Verifikasi Pembayaran', 'Pembayaran Ditolak', 'Tandai Sudah Bayar'];
} else {
    $aksiList = $pdo_connection->query("SELECT DISTINCT aksi FROM table_invoice_log ORDER BY aksi")->fetchAll(PDO::FETCH_COLUMN);
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Log Pembayaran Invoice</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="./assets/css/style.css">
    <style>
        :root {
            --primary-blue: #4e73df; --primary-light: #eef2fb;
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
        .btn-sm { font-size: 12px; padding: 0.32rem 0.7rem; }
        
        .table-responsive { border: 1px solid var(--medium-gray); border-radius: 0; }
        .table { font-size: 12.5px; margin-bottom: 0; }
        .table thead th { background: var(--light-gray); font-size: 11.5px; text-transform: uppercase; letter-spacing: 0.3px; padding: 10px 12px; border-bottom: 1px solid var(--medium-gray); }
        .table tbody td { padding: 10px 12px; vertical-align: middle; border-bottom: 1px solid var(--medium-gray); }
        .table tbody tr:hover td { background: var(--primary-light); }
        
        .badge { border-radius: 0 !important; font-weight: 500; font-size: 11px; padding: 0.35em 0.6em; }
        .badge-aksi {
            background: rgba(78, 115, 223, 0.1); color: var(--primary-blue);
            border: 1px solid rgba(78, 115, 223, 0.3);
        }
        .badge.bg-info { background: rgba(54, 185, 204, 0.12) !important; color: var(--info-cyan) !important; border: 1px solid rgba(54, 185, 204, 0.25); }

        .pagination { margin-bottom: 0; }
        .pagination .page-link { border-radius: 0 !important; color: var(--primary-blue); border: 1px solid var(--medium-gray); margin: 0 2px; font-size: 12.5px; padding: 0.35rem 0.65rem; }
        .pagination .page-item.active .page-link { background: var(--primary-blue); border-color: var(--primary-blue); color: #fff; }
        .pagination .page-item.disabled .page-link { color: var(--text-muted); background: var(--light-gray); }

        .log-ket {
            font-size: 11.5px;
            color: var(--text-muted);
            margin-top: 3px;
            padding-left: 8px;
            border-left: 2px solid var(--medium-gray);
        }
    </style>
</head>
<body>
    <div class="main-content">
        <div class="container-fluid">
            
            <div class="d-flex justify-content-between align-items-center mb-3 mt-2">
                <div>
                    <h1 class="h4 mb-0" style="font-size: 1.15rem; font-weight: 600;">
                        <?= $isMitra ? 'Riwayat Pembayaran Saya' : 'Log & Audit Pembayaran Invoice' ?>
                    </h1>
                    <nav aria-label="breadcrumb">
                        <ol class="breadcrumb mb-0 mt-1" style="font-size: 12px; background: transparent; padding: 0;">
                            <?php if (!$isMitra): ?>
                            <li class="breadcrumb-item"><a href="index.php" style="color: var(--primary-blue); text-decoration: none;">Dashboard</a></li>
                            <?php endif; ?>
                            <li class="breadcrumb-item"><a href="invoice_list.php" style="color: var(--primary-blue); text-decoration: none;">Invoice</a></li>
                            <li class="breadcrumb-item active" aria-current="page" style="color: var(--text-muted);">
                                <?= $isMitra ? 'Riwayat Bayar' : 'Log Pembayaran' ?>
                            </li>
                        </ol>
                    </nav>
                </div>
            </div>

            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5><i class="fas fa-history me-2"></i> Riwayat Aktivitas</h5>
                </div>
                <div class="card-body">
                    
                    <!-- Filter -->
                    <div class="row mb-3">
                        <div class="col-12">
                            <form method="get" class="row g-2">
                                <div class="col-md-4">
                                    <input type="text" name="search" class="form-control form-control-sm" placeholder="Cari nomor invoice / BTS / nama..." value="<?= htmlspecialchars($search) ?>">
                                </div>
                                <div class="col-md-3">
                                    <select name="aksi" class="form-select form-select-sm">
                                        <option value="">Semua Aksi</option>
                                        <?php foreach ($aksiList as $aksi): ?>
                                            <option value="<?= htmlspecialchars($aksi) ?>" <?= $aksi_filter === $aksi ? 'selected' : '' ?>><?= htmlspecialchars($aksi) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-2">
                                    <button type="submit" class="btn btn-primary btn-sm w-100"><i class="fas fa-search"></i> Filter</button>
                                </div>
                                <div class="col-md-2">
                                    <a href="invoice_log.php" class="btn btn-outline-secondary btn-sm w-100"><i class="fas fa-sync"></i> Reset</a>
                                </div>
                            </form>
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th width="4%">#</th>
                                    <th width="12%">Waktu</th>
                                    <th width="10%">No. Invoice</th>
                                    <?php if (!$isMitra): ?>
                                    <th width="14%">Mitra / BTS</th>
                                    <?php endif; ?>
                                    <th width="14%">Aksi</th>
                                    <th width="14%">Oleh</th>
                                    <th width="<?= $isMitra ? '36%' : '28%' ?>">Keterangan</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($logs)): ?>
                                    <tr><td colspan="<?= $isMitra ? '6' : '7' ?>" class="text-center py-4">Belum ada riwayat aktivitas.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($logs as $index => $log): ?>
                                        <?php
                                            $role_label = $log['role'] ? ucfirst($log['role']) : '-';
                                            $nama_user = $log['nama_user'] ?: $log['username_user'] ?: 'System';
                                        ?>
                                        <tr>
                                            <td><?= $offset + $index + 1 ?></td>
                                            <td><?= date('d/m/Y H:i', strtotime($log['created_at'])) ?></td>
                                            <td>
                                                <?php if (!empty($log['invoice_id_ref'])): ?>
                                                    <a href="invoice_detail.php?id=<?= $log['invoice_id_ref'] ?>" style="color: var(--primary-blue); text-decoration: none;">
                                                        #INV-<?= str_pad($log['invoice_id_ref'], 5, '0', STR_PAD_LEFT) ?>
                                                    </a>
                                                <?php else: ?>
                                                    <span class="text-muted">#INV-<?= str_pad($log['invoice_id'], 5, '0', STR_PAD_LEFT) ?> (terhapus)</span>
                                                <?php endif; ?>
                                            </td>
                                            <?php if (!$isMitra): ?>
                                            <td>
                                                <?php if (!empty($log['nama_mitra'])): ?>
                                                    <strong><?= htmlspecialchars($log['nama_mitra']) ?></strong>
                                                    <?php if (!empty($log['bts'])): ?>
                                                        <br><span class="badge bg-info"><?= htmlspecialchars($log['bts']) ?></span>
                                                    <?php endif; ?>
                                                <?php else: ?>
                                                    <span class="text-muted">-</span>
                                                <?php endif; ?>
                                            </td>
                                            <?php endif; ?>
                                            <td>
                                                <span class="badge badge-aksi"><?= htmlspecialchars($log['aksi']) ?></span>
                                            </td>
                                            <td>
                                                <strong><?= htmlspecialchars($nama_user) ?></strong>
                                                <br><small class="text-muted" style="font-size: 10.5px;"><?= $role_label ?></small>
                                            </td>
                                            <td>
                                                <?php if (!empty($log['keterangan'])): ?>
                                                    <div class="log-ket"><?= htmlspecialchars($log['keterangan']) ?></div>
                                                <?php else: ?>
                                                    <span class="text-muted">-</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <?php if ($totalPages > 1): ?>
                    <div class="d-flex justify-content-between align-items-center mt-3">
                        <div class="small text-muted">Total <?= number_format($totalData) ?> log</div>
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

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
<?php
define('APP_ROOT', __DIR__);
include APP_ROOT . '/application/views/templates/footer.php';
ob_end_flush();
?>
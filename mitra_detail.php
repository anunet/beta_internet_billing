<?php
// mitra_detail.php - Detail Mitra / POP / Reseller
session_start();
ob_start();

ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/application/config/Database.php';
require_once __DIR__ . '/application/views/templates/sidebar.php';
require_once __DIR__ . '/mitra_helper.php';

$pdo_connection = connect_db();

$currentUserRole = $_SESSION['user']['role'] ?? $_SESSION['user_role'] ?? '';
$isSuperadmin = (strtolower(trim($currentUserRole)) === 'superadmin');
$isSupervisor = (strtolower(trim($currentUserRole)) === 'supervisor');

if (!$isSuperadmin && !$isSupervisor) {
    $_SESSION['message'] = "<div class='alert alert-danger'>Akses ditolak.</div>";
    header('Location: index.php');
    exit();
}

$mitra_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($mitra_id <= 0) {
    $_SESSION['message'] = "<div class='alert alert-danger'>ID Mitra tidak valid.</div>";
    header('Location: mitra_list.php');
    exit();
}

ensure_mitra_records($pdo_connection);

$stmt = $pdo_connection->prepare("
    SELECT m.*, u.id AS user_id, u.username, u.nama_lengkap, u.role,
           u.bts, u.router_host, u.router_port, u.status AS user_status,
           u.no_telp AS user_no_telp, u.email AS user_email, u.alamat AS user_alamat
    FROM table_mitra m
    JOIN users u ON u.id = m.user_id
    WHERE m.id = ? LIMIT 1
");
$stmt->execute([$mitra_id]);
$mitra = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$mitra) {
    $_SESSION['message'] = "<div class='alert alert-danger'>Data mitra tidak ditemukan.</div>";
    header('Location: mitra_list.php');
    exit();
}

$stmtInv = $pdo_connection->prepare("
    SELECT status_pembayaran, COUNT(*) AS jumlah, COALESCE(SUM(grand_total),0) AS total
    FROM table_invoice_mitra
    WHERE mitra_id = ?
    GROUP BY status_pembayaran
");
$stmtInv->execute([$mitra['user_id']]);
$invoiceSummary = [
    'Belum Bayar' => ['jumlah' => 0, 'total' => 0],
    'Menunggu Verifikasi' => ['jumlah' => 0, 'total' => 0],
    'Sudah Bayar' => ['jumlah' => 0, 'total' => 0]
];
foreach ($stmtInv->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $invoiceSummary[$row['status_pembayaran']] = [
        'jumlah' => (int)$row['jumlah'],
        'total'  => (float)$row['total'],
    ];
}

$stmtList = $pdo_connection->prepare("
    SELECT id, created_at, grand_total, status_pembayaran, bts
    FROM table_invoice_mitra
    WHERE mitra_id = ?
    ORDER BY created_at DESC
    LIMIT 10
");
$stmtList->execute([$mitra['user_id']]);
$invoiceList = $stmtList->fetchAll(PDO::FETCH_ASSOC);

$totalLunas = $invoiceSummary['Sudah Bayar']['total'];
$totalBelum = $invoiceSummary['Belum Bayar']['total'] + $invoiceSummary['Menunggu Verifikasi']['total'];

$status = $mitra['status_kemitraan'] ?? 'Aktif';
$badge  = 'badge-aktif';
if ($status === 'Nonaktif') $badge = 'badge-nonaktif';
elseif ($status === 'Suspend') $badge = 'badge-suspend';

$nama_mitra_tampil = $mitra['nama_lengkap'] ?: $mitra['username'];
$success = $_SESSION['success_message'] ?? null;
unset($_SESSION['success_message']);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Detail Mitra - <?= htmlspecialchars($nama_mitra_tampil) ?></title>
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
        .info-row { display: flex; padding: 6px 0; border-bottom: 1px dashed var(--medium-gray); font-size: 13px; }
        .info-row:last-child { border-bottom: none; }
        .info-label { width: 38%; color: var(--text-muted); font-weight: 600; }
        .info-value { width: 62%; color: var(--text-color); }
        .stat-box { border: 1px solid var(--medium-gray); padding: 14px; text-align: center; background: var(--white); }
        .stat-box .label { font-size: 11.5px; text-transform: uppercase; color: var(--text-muted); letter-spacing: 0.3px; }
        .stat-box .value { font-size: 1.3rem; font-weight: 700; margin-top: 4px; }
        .badge { border-radius: 0 !important; font-weight: 500; font-size: 11px; padding: 0.35em 0.6em; }
        .badge-aktif    { background: rgba(28,200,138,.12) !important; color: var(--success-green) !important; border: 1px solid rgba(28,200,138,.3); }
        .badge-nonaktif { background: rgba(231,74,59,.12) !important; color: var(--danger-red) !important; border: 1px solid rgba(231,74,59,.3); }
        .badge-suspend  { background: rgba(246,194,62,.15) !important; color: #b45309 !important; border: 1px solid rgba(246,194,62,.4); }
        .badge-info     { background: rgba(54,185,204,.12) !important; color: var(--info-cyan) !important; border: 1px solid rgba(54,185,204,.25); }
        .badge-belum    { background: rgba(231,74,59,.12) !important; color: var(--danger-red) !important; border: 1px solid rgba(231,74,59,.3); }
        .badge-pending  { background: rgba(246,194,62,.15) !important; color: #b45309 !important; border: 1px solid rgba(246,194,62,.4); }
        .badge-lunas    { background: rgba(28,200,138,.12) !important; color: var(--success-green) !important; border: 1px solid rgba(28,200,138,.3); }
        .table { font-size: 12.5px; margin-bottom: 0; }
        .table thead th { background: var(--light-gray); font-size: 11.5px; text-transform: uppercase; letter-spacing: 0.3px; padding: 10px 12px; border-bottom: 1px solid var(--medium-gray); }
        .table tbody td { padding: 10px 12px; vertical-align: middle; border-bottom: 1px solid var(--medium-gray); }
        .btn { border-radius: 0 !important; font-size: 12.5px; font-weight: 500; padding: 0.4rem 0.85rem; }
        .btn-sm { font-size: 12px; padding: 0.32rem 0.7rem; }
        .alert { border-radius: 0; font-size: 13px; }
        .alert-success { background: rgba(28,200,138,.08); border-color: rgba(28,200,138,.25); color: #16a34a; }
        .text-muted { color: var(--text-muted) !important; }
        .small, small { font-size: 11.5px; }
    </style>
</head>
<body>
    <div class="main-content">
        <div class="container-fluid">
            <div class="d-flex justify-content-between align-items-center mb-3 mt-2">
                <div>
                    <h1 class="h4 mb-0" style="font-size: 1.15rem; font-weight: 600;">Detail Mitra</h1>
                    <nav aria-label="breadcrumb">
                        <ol class="breadcrumb mb-0 mt-1" style="font-size: 12px; background: transparent; padding: 0;">
                            <li class="breadcrumb-item"><a href="index.php" style="color: var(--primary-blue); text-decoration: none;">Dashboard</a></li>
                            <li class="breadcrumb-item"><a href="mitra_list.php" style="color: var(--primary-blue); text-decoration: none;">Mitra</a></li>
                            <li class="breadcrumb-item active" aria-current="page" style="color: var(--text-muted);">Detail</li>
                        </ol>
                    </nav>
                </div>
                <div>
                    <a href="mitra_list.php" class="btn btn-outline-secondary btn-sm">
                        <i class="fas fa-arrow-left"></i> Kembali
                    </a>
                    <?php if ($isSuperadmin): ?>
                        <a href="user_edit.php?id=<?= (int)$mitra['user_id'] ?>" class="btn btn-outline-warning btn-sm">
                            <i class="fas fa-edit"></i> Edit User
                        </a>
<a href="mitra_delete.php?id=<?= (int)$mitra['id'] ?>"
   class="btn btn-outline-danger btn-sm"
   data-nama="<?= htmlspecialchars($nama_mitra_tampil ?? '', ENT_QUOTES, 'UTF-8') ?>"
   onclick="return confirm('Yakin ingin menghapus mitra ' + this.dataset.nama + '? Semua data kemitraan dan akun user akan dihapus permanen.');">
    <i class="fas fa-trash"></i> Hapus
</a>
                    <?php endif; ?>
                </div>
            </div>

            <?php if ($success): ?>
                <div class="alert alert-success alert-dismissible fade show">
                    <?= $success ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <div class="row mb-3">
                <div class="col-6 col-md-3 mb-2">
                    <div class="stat-box">
                        <div class="label">Total Invoice</div>
                        <div class="value"><?= array_sum(array_column($invoiceSummary, 'jumlah')) ?></div>
                    </div>
                </div>
                <div class="col-6 col-md-3 mb-2">
                    <div class="stat-box">
                        <div class="label">Lunas</div>
                        <div class="value text-success">Rp <?= number_format($totalLunas, 0, ',', '.') ?></div>
                    </div>
                </div>
                <div class="col-6 col-md-3 mb-2">
                    <div class="stat-box">
                        <div class="label">Belum Bayar</div>
                        <div class="value text-danger">Rp <?= number_format($totalBelum, 0, ',', '.') ?></div>
                    </div>
                </div>
                <div class="col-6 col-md-3 mb-2">
                    <div class="stat-box">
                        <div class="label">Status Kemitraan</div>
                        <div class="value"><span class="badge <?= $badge ?>"><?= htmlspecialchars($status) ?></span></div>
                    </div>
                </div>
            </div>

            <div class="row">
                <div class="col-md-6 mb-3">
                    <div class="card">
                        <div class="card-header"><h5><i class="fas fa-user-circle me-2"></i> Data Akun</h5></div>
                        <div class="card-body">
                            <div class="info-row"><div class="info-label">Username</div><div class="info-value"><?= htmlspecialchars($mitra['username']) ?></div></div>
                            <div class="info-row"><div class="info-label">Nama Lengkap</div><div class="info-value"><?= htmlspecialchars($mitra['nama_lengkap'] ?: '-') ?></div></div>
                            <div class="info-row"><div class="info-label">Role</div><div class="info-value"><span class="badge bg-secondary"><?= htmlspecialchars($mitra['role']) ?></span></div></div>
                            <div class="info-row"><div class="info-label">Status User</div><div class="info-value"><?= htmlspecialchars($mitra['user_status'] ?? '-') ?></div></div>
                            <div class="info-row"><div class="info-label">No. Telepon</div><div class="info-value"><?= htmlspecialchars($mitra['no_telp'] ?: $mitra['user_no_telp'] ?: '-') ?></div></div>
                            <div class="info-row"><div class="info-label">Email</div><div class="info-value"><?= htmlspecialchars($mitra['email'] ?: $mitra['user_email'] ?: '-') ?></div></div>
                            <div class="info-row"><div class="info-label">Alamat</div><div class="info-value"><?= htmlspecialchars($mitra['alamat'] ?: $mitra['user_alamat'] ?: '-') ?></div></div>
                        </div>
                    </div>
                </div>

                <div class="col-md-6 mb-3">
                    <div class="card">
                        <div class="card-header"><h5><i class="fas fa-handshake me-2"></i> Data Kemitraan</h5></div>
                        <div class="card-body">
                            <div class="info-row"><div class="info-label">Kode Mitra</div><div class="info-value"><strong><?= htmlspecialchars($mitra['kode_mitra'] ?: '-') ?></strong></div></div>
                            <div class="info-row"><div class="info-label">Nama POP</div><div class="info-value"><?= htmlspecialchars($mitra['nama_pop'] ?: $mitra['bts'] ?: '-') ?></div></div>
                            <div class="info-row"><div class="info-label">BTS Utama</div><div class="info-value"><?= htmlspecialchars($mitra['bts_utama'] ?: $mitra['bts'] ?: '-') ?></div></div>
                            <div class="info-row"><div class="info-label">Router Host</div><div class="info-value"><code><?= htmlspecialchars($mitra['router_host'] ?: '-') ?>:<?= (int)($mitra['router_port'] ?: 8728) ?></code></div></div>
                            <div class="info-row"><div class="info-label">Kontak Person</div><div class="info-value"><?= htmlspecialchars($mitra['kontak_person'] ?: '-') ?></div></div>
                            <div class="info-row"><div class="info-label">Komisi</div><div class="info-value"><?= number_format((float)$mitra['komisi_persen'], 2, ',', '.') ?> %</div></div>
                            <div class="info-row"><div class="info-label">Terdaftar</div><div class="info-value"><?= date('d/m/Y H:i', strtotime($mitra['created_at'])) ?></div></div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5><i class="fas fa-file-invoice-dollar me-2"></i> Riwayat Invoice Terakhir</h5>
                    <a href="invoice_list.php?search=<?= urlencode($mitra['username']) ?>" class="btn btn-outline-primary btn-sm">
                        Lihat Semua <i class="fas fa-arrow-right ms-1"></i>
                    </a>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>Tanggal</th>
                                    <th>BTS</th>
                                    <th>Grand Total</th>
                                    <th>Status</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($invoiceList)): ?>
                                    <tr><td colspan="6" class="text-center py-4">Belum ada invoice untuk mitra ini.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($invoiceList as $i => $inv): ?>
                                        <?php
                                            $st = $inv['status_pembayaran'] ?? 'Belum Bayar';
                                            $b  = 'badge-belum';
                                            if ($st === 'Sudah Bayar') $b = 'badge-lunas';
                                            elseif ($st === 'Menunggu Verifikasi') $b = 'badge-pending';
                                        ?>
                                        <tr>
                                            <td><?= $i + 1 ?></td>
                                            <td><?= date('d/m/Y', strtotime($inv['created_at'])) ?></td>
                                            <td><span class="badge badge-info"><?= htmlspecialchars($inv['bts']) ?></span></td>
                                            <td><strong>Rp <?= number_format((float)$inv['grand_total'], 0, ',', '.') ?></strong></td>
                                            <td><span class="badge <?= $b ?>"><?= htmlspecialchars($st) ?></span></td>
                                            <td>
                                                <a href="invoice_detail.php?id=<?= (int)$inv['id'] ?>" class="btn btn-outline-primary btn-sm">
                                                    <i class="fas fa-eye"></i>
                                                </a>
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
</body>
</html>
<?php
define('APP_ROOT', __DIR__);
include APP_ROOT . '/application/views/templates/footer.php';
ob_end_flush();
?>
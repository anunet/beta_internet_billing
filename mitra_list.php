<?php
// mitra_list.php - Daftar Mitra / POP / Reseller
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

// Hanya superadmin & supervisor yang boleh lihat
if (!$isSuperadmin && !$isSupervisor) {
    $_SESSION['message'] = "<div class='alert alert-danger'>Akses ditolak. Halaman ini hanya untuk Superadmin/Supervisor.</div>";
    header('Location: index.php');
    exit();
}

// Auto-sync user mitra → table_mitra
$created = ensure_mitra_records($pdo_connection);
if ($created > 0) {
    $_SESSION['success_message'] = "{$created} record mitra baru berhasil disinkronkan ke tabel kemitraan.";
}

// Proses ubah status kemitraan
if ($isSuperadmin && isset($_POST['action']) && $_POST['action'] === 'ubah_status') {
    $mitra_id = (int)$_POST['mitra_id'];
    $new_status = $_POST['status_kemitraan'] ?? 'Aktif';
    $allowed = ['Aktif', 'Nonaktif', 'Suspend'];
    if (in_array($new_status, $allowed, true) && $mitra_id > 0) {
        $stmt = $pdo_connection->prepare("UPDATE table_mitra SET status_kemitraan = ? WHERE id = ?");
        $stmt->execute([$new_status, $mitra_id]);
        $_SESSION['success_message'] = "Status kemitraan berhasil diubah menjadi <strong>{$new_status}</strong>.";
    }
    header('Location: mitra_list.php');
    exit();
}

// Filter
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$status_filter = isset($_GET['status']) ? trim($_GET['status']) : '';

$mitraList = get_mitra_list($pdo_connection, [
    'search' => $search,
    'status' => $status_filter,
]);

$success = $_SESSION['success_message'] ?? null;
unset($_SESSION['success_message']);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Daftar Mitra / POP / Reseller</title>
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
        .form-control:focus, .form-select:focus { border-color: var(--primary-blue); box-shadow: 0 0 0 2px rgba(78,115,223,.15); }
        .btn { border-radius: 0 !important; font-size: 12.5px; font-weight: 500; padding: 0.4rem 0.85rem; }
        .btn-primary { background: var(--primary-blue); border-color: var(--primary-blue); color: #fff; }
        .btn-primary:hover { background: #3b5fc7; border-color: #3b5fc7; }
        .btn-sm { font-size: 12px; padding: 0.32rem 0.7rem; }
        .table-responsive { border: 1px solid var(--medium-gray); }
        .table { font-size: 12.5px; margin-bottom: 0; }
        .table thead th { background: var(--light-gray); font-size: 11.5px; text-transform: uppercase; letter-spacing: 0.3px; padding: 10px 12px; border-bottom: 1px solid var(--medium-gray); }
        .table tbody td { padding: 10px 12px; vertical-align: middle; border-bottom: 1px solid var(--medium-gray); }
        .table tbody tr:hover td { background: var(--primary-light); }
        .badge { border-radius: 0 !important; font-weight: 500; font-size: 11px; padding: 0.35em 0.6em; }
        .badge-aktif    { background: rgba(28,200,138,.12) !important; color: var(--success-green) !important; border: 1px solid rgba(28,200,138,.3); }
        .badge-nonaktif { background: rgba(231,74,59,.12) !important; color: var(--danger-red) !important; border: 1px solid rgba(231,74,59,.3); }
        .badge-suspend  { background: rgba(246,194,62,.15) !important; color: #b45309 !important; border: 1px solid rgba(246,194,62,.4); }
        .badge-info     { background: rgba(54,185,204,.12) !important; color: var(--info-cyan) !important; border: 1px solid rgba(54,185,204,.25); }
        .alert { border-radius: 0; font-size: 13px; }
        .alert-success { background: rgba(28,200,138,.08); border-color: rgba(28,200,138,.25); color: #16a34a; }
        .alert-danger  { background: rgba(231,74,59,.08); border-color: rgba(231,74,59,.25); color: var(--danger-red); }
        .text-muted { color: var(--text-muted) !important; }
        .small, small { font-size: 11.5px; }
        .action-buttons { display: inline-flex; flex-wrap: wrap; gap: 3px; align-items: center; }
        .action-buttons .btn { padding: 0.28rem 0.55rem; font-size: 11.5px; }
    </style>
</head>
<body>
    <div class="main-content">
        <div class="container-fluid">
            <div class="d-flex justify-content-between align-items-center mb-3 mt-2">
                <div>
                    <h1 class="h4 mb-0" style="font-size: 1.15rem; font-weight: 600;">Daftar Mitra / POP / Reseller</h1>
                    <nav aria-label="breadcrumb">
                        <ol class="breadcrumb mb-0 mt-1" style="font-size: 12px; background: transparent; padding: 0;">
                            <li class="breadcrumb-item"><a href="index.php" style="color: var(--primary-blue); text-decoration: none;">Dashboard</a></li>
                            <li class="breadcrumb-item active" aria-current="page" style="color: var(--text-muted);">Mitra</li>
                        </ol>
                    </nav>
                </div>
                <?php if ($isSuperadmin): ?>
                <div>
                    <a href="user_create.php" class="btn btn-primary btn-sm">
                        <i class="fas fa-user-plus"></i> Tambah Mitra (via User)
                    </a>
                </div>
                <?php endif; ?>
            </div>

            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5><i class="fas fa-handshake me-2"></i> Data Kemitraan</h5>
                </div>
                <div class="card-body">
                    <?php if ($success): ?>
                        <div class="alert alert-success alert-dismissible fade show">
                            <?= $success ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>

                    <div class="row mb-3">
                        <div class="col-12">
                            <form method="get" class="row g-2">
                                <div class="col-md-5">
                                    <input type="text" name="search" class="form-control form-control-sm"
                                           placeholder="Cari nama / kode mitra / POP / BTS..."
                                           value="<?= htmlspecialchars($search) ?>">
                                </div>
                                <div class="col-md-3">
                                    <select name="status" class="form-select form-select-sm">
                                        <option value="">Semua Status</option>
                                        <option value="Aktif"    <?= $status_filter === 'Aktif'    ? 'selected' : '' ?>>Aktif</option>
                                        <option value="Nonaktif" <?= $status_filter === 'Nonaktif' ? 'selected' : '' ?>>Nonaktif</option>
                                        <option value="Suspend"  <?= $status_filter === 'Suspend'  ? 'selected' : '' ?>>Suspend</option>
                                    </select>
                                </div>
                                <div class="col-md-2">
                                    <button type="submit" class="btn btn-primary btn-sm w-100"><i class="fas fa-search"></i> Filter</button>
                                </div>
                                <div class="col-md-2">
                                    <a href="mitra_list.php" class="btn btn-outline-secondary btn-sm w-100"><i class="fas fa-sync"></i> Reset</a>
                                </div>
                            </form>
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th width="4%">#</th>
                                    <th width="14%">Kode / Nama</th>
                                    <th width="16%">POP / BTS Utama</th>
                                    <th width="15%">Kontak</th>
                                    <th width="10%">Status</th>
                                    <th width="14%">Invoice</th>
                                    <th width="10%">Total Lunas</th>
                                    <th width="17%">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($mitraList)): ?>
                                    <tr><td colspan="8" class="text-center py-4">Belum ada data mitra.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($mitraList as $i => $m): ?>
                                        <?php
                                            $status = $m['status_kemitraan'] ?? 'Aktif';
                                            $badge  = 'badge-aktif';
                                            if ($status === 'Nonaktif') $badge = 'badge-nonaktif';
                                            elseif ($status === 'Suspend') $badge = 'badge-suspend';

                                            // fallback: kalau table_mitra belum punya nama_pop, pakai users.bts
                                            $nama_pop  = $m['nama_pop'] ?: $m['bts'];
                                            $bts_utama = $m['bts_utama'] ?: $m['bts'];
                                            $nama_tampil = $m['nama_lengkap'] ?: $m['username'];
                                        ?>
                                        <tr>
                                            <td><?= $i + 1 ?></td>
                                            <td>
                                                <strong><?= htmlspecialchars($nama_tampil) ?></strong>
                                                <br>
                                                <small class="text-muted">
                                                    <?= htmlspecialchars($m['kode_mitra'] ?: '-') ?>
                                                </small>
                                            </td>
                                            <td>
                                                <?php if (!empty($nama_pop)): ?>
                                                    <div><i class="fas fa-broadcast-tower text-muted me-1"></i> <?= htmlspecialchars($nama_pop) ?></div>
                                                <?php endif; ?>
                                                <?php if (!empty($bts_utama)): ?>
                                                    <span class="badge badge-info"><?= htmlspecialchars($bts_utama) ?></span>
                                                <?php endif; ?>
                                                <?php if (!empty($m['router_host'])): ?>
                                                    <br><small class="text-muted"><?= htmlspecialchars($m['router_host']) ?>:<?= (int)$m['router_port'] ?></small>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if (!empty($m['kontak_person'])): ?>
                                                    <div><?= htmlspecialchars($m['kontak_person']) ?></div>
                                                <?php endif; ?>
                                                <?php if (!empty($m['no_telp'])): ?>
                                                    <small class="text-muted"><i class="fas fa-phone"></i> <?= htmlspecialchars($m['no_telp']) ?></small>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <span class="badge <?= $badge ?>"><?= $status ?></span>
                                                <br>
                                                <small class="text-muted">User: <?= htmlspecialchars($m['user_status'] ?? '-') ?></small>
                                            </td>
                                            <td>
                                                <div><span class="badge badge-info"><?= (int)$m['total_invoice'] ?> invoice</span></div>
                                                <small class="text-muted">Belum: Rp <?= number_format((float)$m['total_belum'], 0, ',', '.') ?></small>
                                            </td>
                                            <td>
                                                <strong>Rp <?= number_format((float)$m['total_lunas'], 0, ',', '.') ?></strong>
                                            </td>
                                            <td>
                                                <div class="action-buttons">
                                                    <?php if ($isSuperadmin): ?>
                                                        <form method="POST" style="display:inline;">
                                                            <input type="hidden" name="action" value="ubah_status">
                                                            <input type="hidden" name="mitra_id" value="<?= $m['mitra_id'] ?>">
                                                            <select name="status_kemitraan" class="form-select form-select-sm"
                                                                    style="width:auto; display:inline-block; font-size:11.5px; padding:2px 6px;"
                                                                    onchange="this.form.submit()"
                                                                    title="Ubah Status Kemitraan">
                                                                <option value="Aktif"    <?= $status === 'Aktif'    ? 'selected' : '' ?>>Aktif</option>
                                                                <option value="Nonaktif" <?= $status === 'Nonaktif' ? 'selected' : '' ?>>Nonaktif</option>
                                                                <option value="Suspend"  <?= $status === 'Suspend'  ? 'selected' : '' ?>>Suspend</option>
                                                            </select>
                                                        </form>
                                                    <?php endif; ?>

                                                    <!-- DETAIL -->
                                                    <a href="mitra_detail.php?id=<?= (int)$m['mitra_id'] ?>"
                                                       class="btn btn-outline-info btn-sm" title="Detail Mitra">
                                                        <i class="fas fa-eye"></i>
                                                    </a>

                                                    <!-- INVOICE -->
                                                    <a href="invoice_list.php?search=<?= urlencode($m['username']) ?>"
                                                       class="btn btn-outline-primary btn-sm" title="Lihat Invoice Mitra">
                                                        <i class="fas fa-file-invoice"></i>
                                                    </a>

                                                    <!-- EDIT USER -->
                                                    <a href="user_edit.php?id=<?= (int)$m['user_id'] ?>"
                                                       class="btn btn-outline-warning btn-sm" title="Edit User Mitra">
                                                        <i class="fas fa-edit"></i>
                                                    </a>

                                                    <!-- HAPUS (superadmin saja) -->
                                                    <?php if ($isSuperadmin): ?>
                                                        <a href="mitra_delete.php?id=<?= (int)$m['mitra_id'] ?>"
                                                           class="btn btn-outline-danger btn-sm"
                                                           title="Hapus Mitra"
                                                           onclick="return confirm('Yakin ingin menghapus mitra <?= htmlspecialchars(addslashes($nama_tampil)) ?>?\n\nSemua data kemitraan dan akun user mitra ini akan dihapus permanen.')">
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
</body>
</html>
<?php
define('APP_ROOT', __DIR__);
include APP_ROOT . '/application/views/templates/footer.php';
ob_end_flush();
?>
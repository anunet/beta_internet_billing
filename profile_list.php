<?php
// profile_list.php - Daftar Paket Internet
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
$userBts      = $_SESSION['user']['bts'] ?? null;

// Ambil pesan session jika ada
$success_message = $_SESSION['message'] ?? null;
unset($_SESSION['message']);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Daftar Paket Internet</title>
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
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; font-size: 13px; background-color: var(--light-gray); color: var(--text-color); -webkit-font-smoothing: antialiased; }
        .card { border: 1px solid var(--medium-gray); border-radius: 0; box-shadow: 0 1px 3px rgba(0,0,0,0.04); background-color: var(--white); }
        .card-header { background-color: var(--white); border-bottom: 1px solid var(--medium-gray); padding: 14px 18px; }
        .card-header h5 { font-size: 14px; font-weight: 600; color: var(--text-color); margin: 0; letter-spacing: 0.2px; }
        .card-body { padding: 18px; }
        
        /* Tabel */
        .table-responsive { border: 1px solid var(--medium-gray); border-radius: 0; }
        .table { font-size: 12.5px; color: var(--text-color); margin-bottom: 0; border-collapse: separate; border-spacing: 0; }
        .table thead th { background-color: var(--light-gray) !important; color: var(--text-color); font-weight: 600; font-size: 11.5px; text-transform: uppercase; letter-spacing: 0.3px; padding: 10px 12px; border-bottom: 1px solid var(--medium-gray) !important; border: none; white-space: nowrap; }
        .table tbody td { padding: 10px 12px; vertical-align: middle; border-bottom: 1px solid var(--medium-gray) !important; border-left: none; border-right: none; transition: background-color 0.15s ease; }
        .table tbody tr:hover td { background-color: var(--primary-light); }
        .table tbody tr:last-child td { border-bottom: none !important; }

        /* Tombol */
        .btn { border-radius: 0 !important; font-size: 12.5px; font-weight: 500; letter-spacing: 0.2px; padding: 0.4rem 0.85rem; }
        .btn-sm { font-size: 12px; padding: 0.32rem 0.7rem; }
        .btn-primary { background-color: var(--primary-blue); border-color: var(--primary-blue); color: #fff; }
        .btn-primary:hover { background-color: #3b5fc7; border-color: #3b5fc7; }
        .btn-success { background-color: var(--success-green); border-color: var(--success-green); color: #fff; }
        .btn-success:hover { background-color: #17a673; border-color: #17a673; }
        .btn-warning { background-color: var(--warning-yellow); border-color: var(--warning-yellow); color: #fff; }
        .btn-warning:hover { background-color: #dda20a; border-color: #dda20a; color: #fff; }
        .btn-danger { background-color: var(--danger-red); border-color: var(--danger-red); color: #fff; }
        .btn-danger:hover { background-color: #c53030; border-color: #c53030; }
        .btn-secondary { background-color: #ffffff; border: 1px solid var(--medium-gray); color: var(--text-color); }
        .btn-secondary:hover { background: var(--primary-light); color: var(--primary-blue); border-color: var(--primary-blue); }

        /* Alert */
        .alert { border-radius: 0; font-size: 13px; border-width: 1px; }
        .alert-success { background: rgba(28, 200, 138, 0.08); border-color: rgba(28, 200, 138, 0.25); color: #16a34a; }
        .alert-danger { background: rgba(231, 74, 59, 0.08); border-color: rgba(231, 74, 59, 0.25); color: var(--danger-red); }

        .text-muted { color: var(--text-muted) !important; }
        .small, small { font-size: 11.5px; }

        @media print {
            .no-print, .btn { display: none !important; }
        }
    </style>
</head>
<body>

<div class="main-content">
    <div class="container-fluid">
        
        <!-- HEADER (JUDUL & BREADCRUMB) -->
        <div class="d-flex justify-content-between align-items-center mb-3 mt-2">
            <div>
                <h1 class="h4 mb-0" style="font-size: 1.15rem; font-weight: 600; color: var(--text-color);">Daftar Paket Internet</h1>
                <nav aria-label="breadcrumb">
                    <ol class="breadcrumb mb-0 mt-1" style="font-size: 12px; background: transparent; padding: 0;">
                        <?php if (!$isMitra): ?>
                        <li class="breadcrumb-item"><a href="index.php" style="color: var(--primary-blue); text-decoration: none;">Dashboard</a></li>
                        <?php endif; ?>
                        <li class="breadcrumb-item"><a href="customer_list.php" style="color: var(--primary-blue); text-decoration: none;">Pelanggan</a></li>
                        <li class="breadcrumb-item active" aria-current="page" style="color: var(--text-muted);">Paket Internet</li>
                    </ol>
                </nav>
            </div>
        </div>

        <!-- KOTAK TABEL UTAMA -->
        <div class="card mb-4">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="m-0">
                    <i class="fas fa-box me-1"></i> Tabel Paket
                </h5>
                <!-- Tombol Tambah selalu muncul untuk semua role -->
                <a href="profile_add.php" class="btn btn-success btn-sm">
                    <i class="fas fa-plus"></i> Tambah Paket
                </a>
            </div>
            <div class="card-body">

                <?php if ($success_message): ?>
                    <?= $success_message ?>
                <?php endif; ?>

                <div class="table-responsive">
                    <table class="table table-hover" width="100%" cellspacing="0">
                        <thead>
                            <tr>
                                <th width="5%">No</th>
                                <th>Nama Paket</th>
                                <th>Download (Mbps)</th>
                                <th>Upload (Mbps)</th>
                                <th>Harga (Rp)</th>
                                <th>Profile PPPoE</th>
                                <?php if ($isSuperadmin || $isSupervisor): ?>
                                    <th>BTS / Asal Router</th>
                                <?php endif; ?>
                                <th width="15%" class="text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $packages = [];
                            try {
                                $stmt = $pdo_connection->query("SELECT * FROM table_paket ORDER BY id DESC");
                                $packages = $stmt->fetchAll(PDO::FETCH_ASSOC);
                            } catch (PDOException $e) {
                                error_log("Error fetching internet packages: " . $e->getMessage());
                                echo '<tr><td colspan="8" class="text-center text-danger">Gagal memuat data paket: ' . htmlspecialchars($e->getMessage()) . '</td></tr>';
                            }

                            if (!empty($packages)) {
                                $no = 1;
                                foreach ($packages as $row) {
                                    echo "<tr>";
                                    echo "<td>" . $no++ . "</td>";
                                    echo "<td><strong>" . htmlspecialchars($row['nama_paket']) . "</strong></td>";
                                    echo "<td>" . htmlspecialchars($row['download_speed']) . "</td>";
                                    echo "<td>" . htmlspecialchars($row['upload_speed']) . "</td>";
                                    echo "<td class='text-end'>Rp " . number_format($row['harga'], 0, ',', '.') . "</td>";
                                    echo "<td>" . htmlspecialchars($row['profile_pppoe']) . "</td>";
                                    
                                    // Tampilkan BTS hanya untuk Superadmin/Supervisor
                                    if ($isSuperadmin || $isSupervisor) {
                                        echo "<td>";
                                        if (!empty($row['bts'])) {
                                            echo "<span class='badge bg-info'>" . htmlspecialchars($row['bts']) . "</span>";
                                        } else {
                                            echo "<span class='text-muted'>-</span>";
                                        }
                                        echo "</td>";
                                    }
                                    
                                    echo "<td class='text-center'>";
                                    echo "<div class='btn-group btn-group-sm'>";
                                    echo "<a href='profile_edit.php?id=" . urlencode($row['id']) . "' class='btn btn-outline-warning' title='Edit'>";
                                    echo "<i class='fas fa-edit'></i>";
                                    echo "</a>";
                                    echo "<a href='profile_delete.php?id=" . urlencode($row['id']) . "' class='btn btn-outline-danger' title='Hapus' onclick=\"return confirm('Yakin mau hapus paket ini?');\">";
                                    echo "<i class='fas fa-trash'></i>";
                                    echo "</a>";
                                    echo "</div>";
                                    echo "</td>";
                                    
                                    echo "</tr>";
                                }
                            } else {
                                $colspan = ($isSuperadmin || $isSupervisor) ? '8' : '7';
                                echo '<tr><td colspan="'.$colspan.'" class="text-center py-4">Belum ada data paket</td></tr>';
                            }
                            ?>
                        </tbody>
                    </table>
                </div>

            </div>
        </div>
    </div>
</div>

<?php
define('APP_ROOT', __DIR__);
include APP_ROOT . '/application/views/templates/footer.php';
ob_end_flush();
?>
</body>
</html>
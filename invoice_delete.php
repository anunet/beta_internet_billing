<?php
// invoice_delete.php - Hapus Invoice Mitra (KHUSUS SUPERADMIN)

session_start();
ob_start();

ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/application/config/Database.php';
require_once __DIR__ . '/application/views/templates/sidebar.php';
require_once __DIR__ . '/invoice_log_helper.php';

$pdo_connection = connect_db();

// =================================================================
// === PROTEKSI MUTLAK: HANYA SUPERADMIN ===
// =================================================================
$currentUserRole = $_SESSION['user']['role'] ?? $_SESSION['user_role'] ?? '';
$isSuperadmin = (strtolower(trim($currentUserRole)) === 'superadmin');

if (!$isSuperadmin) {
    $_SESSION['error_message'] = "Akses ditolak! Hanya Superadmin yang dapat menghapus invoice.";
    header("Location: invoice_list.php");
    exit();
}

// =================================================================
// === AMBIL ID INVOICE ===
// =================================================================
$invoice_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($invoice_id <= 0) {
    header("Location: invoice_list.php");
    exit();
}

// =================================================================
// === AMBIL DATA INVOICE SEBELUM DIHAPUS ===
// =================================================================
$query = "SELECT i.*, u.username, u.nama_lengkap as nama_mitra 
          FROM table_invoice_mitra i 
          JOIN users u ON i.mitra_id = u.id 
          WHERE i.id = ?";
$stmt = $pdo_connection->prepare($query);
$stmt->execute([$invoice_id]);
$invoice = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$invoice) {
    $_SESSION['error_message'] = "Invoice tidak ditemukan atau sudah dihapus.";
    header("Location: invoice_list.php");
    exit();
}

// =================================================================
// === PROSES HAPUS (setelah konfirmasi POST) ===
// Tidak ada blokir status. Superadmin bebas hapus kapan saja.
// =================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['confirm_delete'])) {
    try {
        // Log penghapusan SEBELUM data dihapus
        $log_keterangan = 'Superadmin menghapus invoice. '
            . 'Mitra: ' . $invoice['nama_mitra']
            . ' | BTS: ' . $invoice['bts']
            . ' | Total: Rp ' . number_format($invoice['grand_total'], 0, ',', '.')
            . ' | Status terakhir: ' . $invoice['status_pembayaran'];
        
        log_invoice_action($pdo_connection, $invoice_id, 'Invoice Dihapus', $log_keterangan);

        // Hapus dari tabel utama
        $stmtDel = $pdo_connection->prepare("DELETE FROM table_invoice_mitra WHERE id = ?");
        $stmtDel->execute([$invoice_id]);

        $_SESSION['success_message'] = "Invoice #INV-" . str_pad($invoice_id, 5, '0', STR_PAD_LEFT) 
            . " berhasil dihapus.";
    } catch (PDOException $e) {
        $_SESSION['error_message'] = "Gagal menghapus invoice: " . $e->getMessage();
    }
    header("Location: invoice_list.php");
    exit();
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hapus Invoice - <?= htmlspecialchars($invoice['nama_mitra']) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="./assets/css/style.css">
    <style>
        :root {
            --primary-blue: #4e73df; --primary-light: #eef2fb;
            --success-green: #1cc88a; --danger-red: #e74a3b; --warning-yellow: #f6c23e;
            --light-gray: #f7f9fc; --medium-gray: #e8ecf3;
            --text-color: #2d3748; --text-muted: #718096; --white: #ffffff;
        }
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; font-size: 13px; background-color: var(--light-gray); color: var(--text-color); }
        .card { border: 1px solid var(--medium-gray); border-radius: 0; box-shadow: 0 1px 3px rgba(0,0,0,0.04); background-color: var(--white); }
        .card-header { background: var(--white); border-bottom: 1px solid var(--medium-gray); padding: 14px 18px; }
        .card-header h5 { font-size: 14px; font-weight: 600; margin: 0; }
        .card-body { padding: 24px; }
        .btn { border-radius: 0 !important; font-size: 12.5px; font-weight: 500; padding: 0.45rem 0.9rem; }
        .btn-primary { background: var(--primary-blue); border-color: var(--primary-blue); color: #fff; }
        .btn-primary:hover { background: #3b5fc7; border-color: #3b5fc7; }
        .btn-danger { background: var(--danger-red); border-color: var(--danger-red); color: #fff; }
        .btn-danger:hover { background: #c53030; border-color: #c53030; }
        .btn-secondary { background: var(--white); border: 1px solid var(--medium-gray); color: var(--text-color); }
        .btn-secondary:hover { background: var(--primary-light); color: var(--primary-blue); }
        .alert { border-radius: 0; font-size: 13px; border-width: 1px; }
        .alert-warning { background: rgba(246,194,62,.1); border-color: rgba(246,194,62,.3); color: #b45309; }
        .alert-danger { background: rgba(231,74,59,.08); border-color: rgba(231,74,59,.25); color: var(--danger-red); }
        .info-row { padding: 8px 0; border-bottom: 1px solid var(--medium-gray); }
        .info-row:last-child { border-bottom: none; }
        .info-label { font-size: 11.5px; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 2px; }
        .info-value { font-size: 13px; font-weight: 600; color: var(--text-color); }
    </style>
</head>
<body>
    <div class="main-content">
        <div class="container-fluid">
            
            <!-- HEADER -->
            <div class="d-flex justify-content-between align-items-center mb-3 mt-2">
                <div>
                    <h1 class="h4 mb-0" style="font-size: 1.15rem; font-weight: 600;">Hapus Invoice</h1>
                    <nav aria-label="breadcrumb">
                        <ol class="breadcrumb mb-0 mt-1" style="font-size: 12px; background: transparent; padding: 0;">
                            <li class="breadcrumb-item"><a href="index.php" style="color: var(--primary-blue); text-decoration: none;">Dashboard</a></li>
                            <li class="breadcrumb-item"><a href="invoice_list.php" style="color: var(--primary-blue); text-decoration: none;">Invoice</a></li>
                            <li class="breadcrumb-item active" aria-current="page" style="color: var(--text-muted);">Hapus Invoice</li>
                        </ol>
                    </nav>
                </div>
            </div>

            <div class="row justify-content-center">
                <div class="col-md-8">
                    <div class="card">
                        <div class="card-header">
                            <h5><i class="fas fa-trash-alt me-2 text-danger"></i> Konfirmasi Hapus Invoice</h5>
                        </div>
                        <div class="card-body">

                            <div class="alert alert-warning mb-4">
                                <i class="fas fa-exclamation-triangle me-2"></i>
                                <strong>Perhatian!</strong> Tindakan ini akan menghapus invoice secara permanen dari database. Data yang sudah dihapus <strong>tidak dapat dikembalikan</strong>. Log penghapusan tetap tersimpan untuk audit.
                            </div>

                            <div class="mb-4">
                                <h6 class="text-muted border-bottom pb-2 mb-3">Detail Invoice yang Akan Dihapus:</h6>
                                
                                <div class="info-row d-flex justify-content-between">
                                    <div class="info-label">No. Invoice</div>
                                    <div class="info-value">#INV-<?= str_pad($invoice['id'], 5, '0', STR_PAD_LEFT) ?></div>
                                </div>
                                <div class="info-row d-flex justify-content-between">
                                    <div class="info-label">Mitra</div>
                                    <div class="info-value"><?= htmlspecialchars($invoice['nama_mitra'] ?: $invoice['username']) ?></div>
                                </div>
                                <div class="info-row d-flex justify-content-between">
                                    <div class="info-label">BTS / POP</div>
                                    <div class="info-value"><?= htmlspecialchars($invoice['bts']) ?></div>
                                </div>
                                <div class="info-row d-flex justify-content-between">
                                    <div class="info-label">Tanggal Terbit</div>
                                    <div class="info-value"><?= date('d F Y', strtotime($invoice['created_at'])) ?></div>
                                </div>
                                <div class="info-row d-flex justify-content-between">
                                    <div class="info-label">Status Terakhir</div>
                                    <div class="info-value"><?= htmlspecialchars($invoice['status_pembayaran']) ?></div>
                                </div>
                                <div class="info-row d-flex justify-content-between">
                                    <div class="info-label">Grand Total</div>
                                    <div class="info-value text-danger" style="font-size: 15px;">
                                        Rp <?= number_format($invoice['grand_total'], 0, ',', '.') ?>
                                    </div>
                                </div>
                            </div>

                            <form method="POST" action="">
                                <input type="hidden" name="confirm_delete" value="1">
                                <div class="d-flex justify-content-between">
                                    <a href="invoice_detail.php?id=<?= $invoice_id ?>" class="btn btn-secondary">
                                        <i class="fas fa-arrow-left"></i> Batal, Kembali ke Detail
                                    </a>
                                    <button type="submit" class="btn btn-danger" 
                                            onclick="return confirm('Yakin ingin menghapus invoice ini secara permanen?')">
                                        <i class="fas fa-trash-alt"></i> Ya, Hapus Invoice
                                    </button>
                                </div>
                            </form>

                        </div>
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
<?php
// invoice_edit.php - Edit Invoice Mitra (KHUSUS SUPERADMIN / SETELAH LUNAS)

session_start();
ob_start();

ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/application/config/Database.php';
require_once __DIR__ . '/application/views/templates/sidebar.php';
require_once __DIR__ . '/invoice_log_helper.php'; // Log helper

$pdo_connection = connect_db();

// =================================================================
// === PROTEKSI: HANYA SUPERADMIN ===
// =================================================================
$currentUserRole = $_SESSION['user']['role'] ?? $_SESSION['user_role'] ?? '';
$isSuperadmin = (strtolower(trim($currentUserRole)) === 'superadmin');

if (!$isSuperadmin) {
    $_SESSION['error_message'] = "Akses ditolak! Hanya Superadmin yang dapat mengedit invoice.";
    header("Location: invoice_list.php");
    exit();
}

$invoice_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($invoice_id <= 0) {
    header("Location: invoice_list.php");
    exit();
}

// =================================================================
// === AMBIL DATA INVOICE ===
// =================================================================
$query = "SELECT i.*, u.username, u.nama_lengkap as nama_mitra, u.bts as mitra_bts
          FROM table_invoice_mitra i 
          JOIN users u ON i.mitra_id = u.id 
          WHERE i.id = ?";
$stmt = $pdo_connection->prepare($query);
$stmt->execute([$invoice_id]);
$invoice = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$invoice) {
    die("Error: Invoice tidak ditemukan.");
}

// =================================================================
// === PROTEKSI STATUS: HANYA BISA EDIT JIKA SUDAH BAYAR ===
// =================================================================
if ($invoice['status_pembayaran'] !== 'Sudah Bayar') {
    $_SESSION['error_message'] = "Invoice tidak dapat diedit karena statusnya masih <strong>{$invoice['status_pembayaran']}</strong>. Mitra harus melunasi tagihan ini terlebih dahulu.";
    header("Location: invoice_list.php");
    exit();
}

$message = '';
$items = json_decode($invoice['layanan_detail'], true);
if (!is_array($items)) $items = [];

// =================================================================
// === PROSES FORM SUBMIT ===
// =================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $layanan_nama = $_POST['layanan_nama'] ?? [];
    $layanan_harga = $_POST['layanan_harga'] ?? [];
    
    if (empty($layanan_nama[0]) || empty($layanan_harga[0]) || (float)$layanan_harga[0] <= 0) {
        $message = "<div class='alert alert-danger'>Error: Layanan baris pertama wajib diisi (nama & harga).</div>";
    } else {
        $new_items = [];
        $total_harga_layanan = 0;
        
        for ($i = 0; $i < 3; $i++) {
            $nama = trim($layanan_nama[$i] ?? '');
            $harga = (float)($layanan_harga[$i] ?? 0);
            if (!empty($nama) && $harga > 0) {
                $new_items[] = ['nama' => $nama, 'harga' => $harga];
                $total_harga_layanan += $harga;
            }
        }
        $new_items_json = json_encode($new_items);
        
        // Hitung ulang pajak
        $bts_mitra = $invoice['mitra_bts'];
        $stmtPendapatan = $pdo_connection->prepare("SELECT SUM(harga) as total FROM table_pelanggan WHERE bts = ?");
        $stmtPendapatan->execute([$bts_mitra]);
        $pendapatan_data = $stmtPendapatan->fetch(PDO::FETCH_ASSOC);
        $total_pendapatan_pelanggan = (float)($pendapatan_data['total'] ?? 0);
        
        $pajak_layanan = $total_harga_layanan * 0.11;
        $pajak_client  = $total_pendapatan_pelanggan * 0.11;
        $pajak_dipakai = max($pajak_layanan, $pajak_client);
        $biaya_bhp_uso = $total_harga_layanan * 0.0175;
        $fee_isp       = $total_harga_layanan * 0.03;
        $grand_total   = $total_harga_layanan + $pajak_dipakai + $biaya_bhp_uso + $fee_isp;
        
        try {
            $stmtUpdate = $pdo_connection->prepare("
                UPDATE table_invoice_mitra 
                SET layanan_detail = ?, harga_layanan = ?, total_pendapatan_pelanggan = ?,
                    pajak_layanan = ?, pajak_client = ?, pajak_dipakai = ?, 
                    biaya_bhp_uso = ?, fee_isp = ?, grand_total = ?
                WHERE id = ?
            ");
            $stmtUpdate->execute([
                $new_items_json, $total_harga_layanan, $total_pendapatan_pelanggan,
                $pajak_layanan, $pajak_client, $pajak_dipakai, $biaya_bhp_uso, $fee_isp, $grand_total,
                $invoice_id
            ]);
            
            // ==== LOG AKTIVITAS EDIT ====
            $old_total = (float)$invoice['grand_total'];
            $log_ket = 'Superadmin mengubah rincian layanan. ';
            $log_ket .= 'Total lama: Rp ' . number_format($old_total, 0, ',', '.');
            $log_ket .= ' | Total baru: Rp ' . number_format($grand_total, 0, ',', '.');
            
            log_invoice_action($pdo_connection, $invoice_id, 'Invoice Diedit', $log_ket);
            
            $_SESSION['success_message'] = "Invoice berhasil diperbarui! Total baru: <strong>Rp " . number_format($grand_total, 0, ',', '.') . "</strong>";
            header("Location: invoice_detail.php?id=" . $invoice_id);
            exit();
        } catch (PDOException $e) {
            $message = "<div class='alert alert-danger'>Error Update: " . $e->getMessage() . "</div>";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Invoice - <?= htmlspecialchars($invoice['nama_mitra']) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="./assets/css/style.css">
    <style>
        :root { --primary-blue: #4e73df; --primary-light: #eef2fb; --primary-soft: #dbe4f9; --success-green: #1cc88a; --danger-red: #e74a3b; --warning-yellow: #f6c23e; --info-cyan: #36b9cc; --light-gray: #f7f9fc; --medium-gray: #e8ecf3; --text-color: #2d3748; --text-muted: #718096; --white: #ffffff; }
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; font-size: 13px; background-color: var(--light-gray); color: var(--text-color); }
        .card { border: 1px solid var(--medium-gray); border-radius: 0; box-shadow: 0 1px 3px rgba(0,0,0,0.04); background-color: var(--white); }
        .card-header { background: var(--white); border-bottom: 1px solid var(--medium-gray); padding: 14px 18px; }
        .card-header h5 { font-size: 14px; font-weight: 600; margin: 0; }
        .card-body { padding: 18px; }
        .form-label { font-size: 12.5px; font-weight: 600; margin-bottom: 6px; }
        .form-control, .form-select { font-size: 13px; border: 1px solid var(--medium-gray); border-radius: 0 !important; padding: 0.5rem 0.75rem; }
        .form-control:focus, .form-select:focus { border-color: var(--primary-blue); box-shadow: 0 0 0 2px rgba(78, 115, 223, 0.15); }
        .btn { border-radius: 0 !important; font-size: 12.5px; font-weight: 500; padding: 0.45rem 0.9rem; }
        .btn-primary { background: var(--primary-blue); border-color: var(--primary-blue); color: #fff; }
        .btn-primary:hover { background: #3b5fc7; border-color: #3b5fc7; }
        .btn-secondary { background: var(--white); border: 1px solid var(--medium-gray); color: var(--text-color); }
        .btn-secondary:hover { background: var(--primary-light); color: var(--primary-blue); }
        .alert { border-radius: 0; font-size: 13px; border-width: 1px; }
        .alert-danger { background: rgba(231,74,59,.08); border-color: rgba(231,74,59,.25); color: var(--danger-red); }
        .alert-info { background: rgba(78,115,223,.08); border-color: rgba(78,115,223,.25); color: var(--primary-blue); }
    </style>
</head>
<body>
    <div class="main-content">
        <div class="container-fluid">
            <div class="d-flex justify-content-between align-items-center mb-3 mt-2">
                <div>
                    <h1 class="h4 mb-0" style="font-size: 1.15rem; font-weight: 600;">Edit Invoice</h1>
                    <nav aria-label="breadcrumb">
                        <ol class="breadcrumb mb-0 mt-1" style="font-size: 12px; background: transparent; padding: 0;">
                            <li class="breadcrumb-item"><a href="index.php" style="color: var(--primary-blue); text-decoration: none;">Dashboard</a></li>
                            <li class="breadcrumb-item"><a href="invoice_list.php" style="color: var(--primary-blue); text-decoration: none;">Invoice</a></li>
                            <li class="breadcrumb-item"><a href="invoice_detail.php?id=<?= $invoice_id ?>" style="color: var(--primary-blue); text-decoration: none;">Detail</a></li>
                            <li class="breadcrumb-item active" aria-current="page" style="color: var(--text-muted);">Edit</li>
                        </ol>
                    </nav>
                </div>
            </div>

            <div class="row">
                <div class="col-md-10 mx-auto">
                    <div class="card">
                        <div class="card-header">
                            <h5><i class="fas fa-edit me-2"></i> Edit Invoice #INV-<?= str_pad($invoice['id'], 5, '0', STR_PAD_LEFT) ?></h5>
                        </div>
                        <div class="card-body">
                            <?= $message ?>
                            
                            <div class="alert alert-info mb-4">
                                <i class="fas fa-info-circle me-1"></i>
                                <strong>Info:</strong> Mengedit invoice untuk Mitra <strong><?= htmlspecialchars($invoice['nama_mitra']) ?></strong> (BTS: <?= htmlspecialchars($invoice['mitra_bts']) ?>). 
                                Status sudah <strong>Sudah Bayar</strong>, jadi perubahan ini untuk persiapan tagihan berikutnya.
                            </div>

                            <form method="POST" action="">
                                <h6 class="mb-3 text-muted border-bottom pb-2">Rincian Layanan</h6>
                                
                                <div class="row mb-2 align-items-end">
                                    <div class="col-md-7">
                                        <label class="form-label">Nama Layanan 1 <span class="text-danger">*</span></label>
                                        <input type="text" class="form-control" name="layanan_nama[]" value="<?= htmlspecialchars($items[0]['nama'] ?? '') ?>" required>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label">Harga <span class="text-danger">*</span></label>
                                        <div class="input-group">
                                            <span class="input-group-text">Rp</span>
                                            <input type="number" class="form-control" name="layanan_harga[]" value="<?= htmlspecialchars($items[0]['harga'] ?? '') ?>" required>
                                        </div>
                                    </div>
                                </div>

                                <div class="row mb-2 align-items-end">
                                    <div class="col-md-7">
                                        <label class="form-label">Nama Layanan 2 (Opsional)</label>
                                        <input type="text" class="form-control" name="layanan_nama[]" value="<?= htmlspecialchars($items[1]['nama'] ?? '') ?>">
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label">Harga</label>
                                        <div class="input-group">
                                            <span class="input-group-text">Rp</span>
                                            <input type="number" class="form-control" name="layanan_harga[]" value="<?= htmlspecialchars($items[1]['harga'] ?? '') ?>">
                                        </div>
                                    </div>
                                </div>

                                <div class="row mb-3 align-items-end">
                                    <div class="col-md-7">
                                        <label class="form-label">Nama Layanan 3 (Opsional)</label>
                                        <input type="text" class="form-control" name="layanan_nama[]" value="<?= htmlspecialchars($items[2]['nama'] ?? '') ?>">
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label">Harga</label>
                                        <div class="input-group">
                                            <span class="input-group-text">Rp</span>
                                            <input type="number" class="form-control" name="layanan_harga[]" value="<?= htmlspecialchars($items[2]['harga'] ?? '') ?>">
                                        </div>
                                    </div>
                                </div>

                                <div class="alert alert-warning mt-4" style="font-size: 12px;">
                                    <i class="fas fa-exclamation-triangle me-1"></i>
                                    <strong>Perhatian:</strong> Jika Anda mengosongkan baris 2 atau 3, layanan tersebut akan dihapus dari invoice.
                                </div>

                                <div class="d-flex justify-content-end mt-4">
                                    <a href="invoice_detail.php?id=<?= $invoice_id ?>" class="btn btn-secondary me-2">Batal</a>
                                    <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Simpan Perubahan</button>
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
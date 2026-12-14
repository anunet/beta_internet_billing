<?php
// invoice_add.php - Tambah Tagihan Anunet Pusat ke Mitra

session_start();
ob_start();

ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/application/config/Database.php';
require_once __DIR__ . '/application/views/templates/sidebar.php';
require_once __DIR__ . '/invoice_log_helper.php'; // <-- TAMBAHKAN INI

$pdo_connection = connect_db();

$currentUserRole = $_SESSION['user']['role'] ?? $_SESSION['user_role'] ?? '';
$isSuperadmin = (strtolower(trim($currentUserRole)) === 'superadmin');

if (!$isSuperadmin) {
    $_SESSION['error_message'] = "Akses ditolak! Hanya Superadmin yang dapat membuat invoice Mitra.";
    header("Location: index.php");
    exit();
}

$message = '';

// Ambil daftar Mitra (Role = mitra)
$stmtMitra = $pdo_connection->query("SELECT id, username, nama_lengkap, bts FROM users WHERE role = 'mitra' ORDER BY nama_lengkap ASC");
$mitras = $stmtMitra->fetchAll(PDO::FETCH_ASSOC);

// Proses Form Submit
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $mitra_id = (int)$_POST['mitra_id'];

    $layanan_nama = $_POST['layanan_nama'] ?? [];
    $layanan_harga = $_POST['layanan_harga'] ?? [];

    if (empty($layanan_nama[0]) || empty($layanan_harga[0])) {
        $message = "<div class='alert alert-danger'>Error: Layanan baris pertama wajib diisi (nama & harga).</div>";
    } else {
        $items = [];
        $total_harga_layanan = 0;

        for ($i = 0; $i < 3; $i++) {
            $nama = trim($layanan_nama[$i] ?? '');
            $harga = (float)($layanan_harga[$i] ?? 0);

            if (!empty($nama) && $harga > 0) {
                $items[] = ['nama' => $nama, 'harga' => $harga];
                $total_harga_layanan += $harga;
            }
        }

        $items_json = json_encode($items);

        $stmt = $pdo_connection->prepare("SELECT bts FROM users WHERE id = ? AND role = 'mitra'");
        $stmt->execute([$mitra_id]);
        $mitra_data = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$mitra_data) {
            $message = "<div class='alert alert-danger'>Error: Mitra tidak valid.</div>";
        } else {
            $bts_mitra = $mitra_data['bts'];

            $stmtPendapatan = $pdo_connection->prepare("SELECT SUM(harga) as total FROM table_pelanggan WHERE bts = ?");
            $stmtPendapatan->execute([$bts_mitra]);
            $pendapatan_data = $stmtPendapatan->fetch(PDO::FETCH_ASSOC);
            $total_pendapatan_pelanggan = (float)($pendapatan_data['total'] ?? 0);

            // ==== LOGIKA PERHITUNGAN PAJAK (AMBIL YANG TERBESAR) ====
            $pajak_layanan = $total_harga_layanan * 0.11;
            $pajak_client  = $total_pendapatan_pelanggan * 0.11;
            $pajak_dipakai = max($pajak_layanan, $pajak_client);
            $biaya_bhp_uso = $total_harga_layanan * 0.0175;
            $fee_isp       = $total_harga_layanan * 0.03;
            $grand_total   = $total_harga_layanan + $pajak_dipakai + $biaya_bhp_uso + $fee_isp;

            try {
                $stmtInsert = $pdo_connection->prepare("
                    INSERT INTO table_invoice_mitra 
                    (mitra_id, bts, layanan_detail, harga_layanan, total_pendapatan_pelanggan, 
                     pajak_layanan, pajak_client, pajak_dipakai, biaya_bhp_uso, fee_isp, grand_total) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmtInsert->execute([
                    $mitra_id, $bts_mitra, $items_json, $total_harga_layanan, $total_pendapatan_pelanggan,
                    $pajak_layanan, $pajak_client, $pajak_dipakai, $biaya_bhp_uso, $fee_isp, $grand_total
                ]);
                
                // ==== LOG AKTIVITAS INVOICE DIBUAT ====
                $new_invoice_id = $pdo_connection->lastInsertId();
                log_invoice_action($pdo_connection, $new_invoice_id, 'Invoice Dibuat', 
                    'Dibuat oleh Superadmin untuk BTS: ' . $bts_mitra . 
                    '. Total: Rp ' . number_format($grand_total, 0, ',', '.'));

                $_SESSION['success_message'] = "Invoice untuk Mitra BTS <strong>$bts_mitra</strong> berhasil dibuat!";
                header("Location: invoice_list.php");
                exit();
            } catch (PDOException $e) {
                $message = "<div class='alert alert-danger'>Error: " . $e->getMessage() . "</div>";
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Buat Invoice Mitra</title>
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
            
            <!-- HEADER -->
            <div class="d-flex justify-content-between align-items-center mb-3 mt-2">
                <div>
                    <h1 class="h4 mb-0" style="font-size: 1.15rem; font-weight: 600;">Buat Invoice Mitra</h1>
                    <nav aria-label="breadcrumb">
                        <ol class="breadcrumb mb-0 mt-1" style="font-size: 12px; background: transparent; padding: 0;">
                            <li class="breadcrumb-item"><a href="index.php" style="color: var(--primary-blue); text-decoration: none;">Dashboard</a></li>
                            <li class="breadcrumb-item"><a href="invoice_list.php" style="color: var(--primary-blue); text-decoration: none;">Invoice</a></li>
                            <li class="breadcrumb-item active" aria-current="page" style="color: var(--text-muted);">Buat Invoice</li>
                        </ol>
                    </nav>
                </div>
            </div>

            <div class="row">
                <div class="col-md-10 mx-auto">
                    <div class="card">
                        <div class="card-header">
                            <h5><i class="fas fa-file-invoice-dollar me-2"></i> Form Tagihan Anunet Pusat</h5>
                        </div>
                        <div class="card-body">
                            <?= $message ?>
                            
                            <form method="POST" action="">
                                <div class="row mb-4">
                                    <div class="col-md-12">
                                        <label class="form-label">Pilih Mitra <span class="text-danger">*</span></label>
                                        <select class="form-select" name="mitra_id" required>
                                            <option value="" selected disabled>-- Pilih Mitra --</option>
                                            <?php foreach ($mitras as $m): ?>
                                                <option value="<?= $m['id'] ?>" <?= (isset($_POST['mitra_id']) && $_POST['mitra_id'] == $m['id']) ? 'selected' : '' ?>>
                                                    <?= htmlspecialchars($m['nama_lengkap'] ?: $m['username']) ?> (BTS: <?= htmlspecialchars($m['bts']) ?>)
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>

                                <h6 class="mb-3 text-muted border-bottom pb-2">Rincian Layanan</h6>
                                
                                <!-- Baris 1 (WAJIB) -->
                                <div class="row mb-2 align-items-end">
                                    <div class="col-md-7">
                                        <label class="form-label">Nama Layanan 1 <span class="text-danger">*</span></label>
                                        <input type="text" class="form-control" name="layanan_nama[]" placeholder="Contoh: Bandwidth 1 Gbps" value="<?= htmlspecialchars($_POST['layanan_nama'][0] ?? '') ?>" required>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label">Harga <span class="text-danger">*</span></label>
                                        <div class="input-group">
                                            <span class="input-group-text">Rp</span>
                                            <input type="number" class="form-control" name="layanan_harga[]" value="<?= htmlspecialchars($_POST['layanan_harga'][0] ?? '') ?>" required>
                                        </div>
                                    </div>
                                </div>

                                <!-- Baris 2 (Opsional) -->
                                <div class="row mb-2 align-items-end">
                                    <div class="col-md-7">
                                        <label class="form-label">Nama Layanan 2 (Opsional)</label>
                                        <input type="text" class="form-control" name="layanan_nama[]" placeholder="Contoh: Biaya Maintenance" value="<?= htmlspecialchars($_POST['layanan_nama'][1] ?? '') ?>">
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label">Harga</label>
                                        <div class="input-group">
                                            <span class="input-group-text">Rp</span>
                                            <input type="number" class="form-control" name="layanan_harga[]" value="<?= htmlspecialchars($_POST['layanan_harga'][1] ?? '') ?>">
                                        </div>
                                    </div>
                                </div>

                                <!-- Baris 3 (Opsional) -->
                                <div class="row mb-3 align-items-end">
                                    <div class="col-md-7">
                                        <label class="form-label">Nama Layanan 3 (Opsional)</label>
                                        <input type="text" class="form-control" name="layanan_nama[]" placeholder="Contoh: Sewa Perangkat" value="<?= htmlspecialchars($_POST['layanan_nama'][2] ?? '') ?>">
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label">Harga</label>
                                        <div class="input-group">
                                            <span class="input-group-text">Rp</span>
                                            <input type="number" class="form-control" name="layanan_harga[]" value="<?= htmlspecialchars($_POST['layanan_harga'][2] ?? '') ?>">
                                        </div>
                                    </div>
                                </div>

                                <div class="alert alert-info mb-0 mt-4">
                                    <i class="fas fa-info-circle me-1"></i>
                                    <strong>Catatan Perhitungan Pajak:</strong>
                                    <ul class="mb-0 mt-1" style="font-size:12px;">
                                        <li>Sistem akan membandingkan <strong>Pajak Layanan (11%)</strong> dan <strong>Pajak Client (11%)</strong>.</li>
                                        <li>Yang dipakai adalah <strong>nilai pajak terbesar</strong> dari keduanya.</li>
                                        <li>Nilai final dihitung otomatis saat Anda menekan tombol Generate.</li>
                                    </ul>
                                </div>

                                <div class="d-flex justify-content-end mt-4">
                                    <a href="invoice_list.php" class="btn btn-secondary me-2">Kembali</a>
                                    <button type="submit" class="btn btn-primary"><i class="fas fa-paper-plane"></i> Generate Invoice</button>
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
<?php
// invoice_detail.php - Detail / Cetak Invoice Mitra

session_start();
ob_start();

ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/application/config/Database.php';
require_once __DIR__ . '/application/views/templates/sidebar.php';
require_once __DIR__ . '/invoice_log_helper.php';
require_once __DIR__ . '/invoice_helper.php'; // Panggil helper auto-renew

$pdo_connection = connect_db();

// =================================================================
// === SETUP ROLE DAN ID USER ===
// =================================================================
$currentUserRole = $_SESSION['user']['role'] ?? $_SESSION['user_role'] ?? '';
$isSuperadmin = (strtolower(trim($currentUserRole)) === 'superadmin');
$isSupervisor = (strtolower(trim($currentUserRole)) === 'supervisor');
$isMitra      = (strtolower(trim($currentUserRole)) === 'mitra');
$userId       = $_SESSION['user']['id'] ?? 0;

// Ambil ID Invoice dari URL
$invoice_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($invoice_id <= 0) {
    header("Location: invoice_list.php");
    exit();
}

// =================================================================
// === PROSES AKSI DARI MITRA (KONFIRMASI BAYAR) ===
// =================================================================
if ($isMitra && isset($_POST['action']) && $_POST['action'] === 'konfirmasi_bayar') {
    $catatan = trim($_POST['catatan'] ?? '');
    $checkStmt = $pdo_connection->prepare("SELECT id FROM table_invoice_mitra WHERE id = ? AND mitra_id = ?");
    $checkStmt->execute([$invoice_id, $userId]);
    if ($checkStmt->fetch()) {
        $stmt = $pdo_connection->prepare("
            UPDATE table_invoice_mitra 
            SET status_pembayaran = 'Menunggu Verifikasi', 
                tanggal_konfirmasi = NOW(), 
                catatan_mitra = ? 
            WHERE id = ?
        ");
        $stmt->execute([$catatan, $invoice_id]);
        
        log_invoice_action($pdo_connection, $invoice_id, 'Konfirmasi Pembayaran', 
            'Mitra mengirim konfirmasi: ' . ($catatan ?: '-'));
        
        $_SESSION['success_message'] = "Konfirmasi pembayaran berhasil dikirim. Menunggu verifikasi Superadmin.";
    }
    header("Location: invoice_detail.php?id=" . $invoice_id);
    exit();
}

// =================================================================
// === PROSES AKSI DARI SUPERADMIN (LANGSUNG DI DETAIL) ===
// =================================================================
if ($isSuperadmin && isset($_POST['action'])) {
    $action = $_POST['action'];
    $new_status = null;
    $msg = '';
    $log_action = '';
    $log_keterangan = '';

    if ($action === 'tandai_bayar') {
        $new_status = 'Sudah Bayar';
        $msg = "Invoice berhasil ditandai <strong>Sudah Bayar</strong>.";
        $log_action = 'Tandai Sudah Bayar';
        $log_keterangan = 'Superadmin menandai invoice lunas tanpa menunggu konfirmasi Mitra.';
    } elseif ($action === 'verifikasi') {
        $new_status = 'Sudah Bayar';
        $msg = "Pembayaran berhasil diverifikasi.";
        $log_action = 'Verifikasi Pembayaran';
        $log_keterangan = 'Superadmin memverifikasi konfirmasi pembayaran Mitra.';
    } elseif ($action === 'tolak') {
        $new_status = 'Belum Bayar';
        $msg = "Pembayaran ditolak. Status kembali ke <strong>Belum Bayar</strong>.";
        $log_action = 'Pembayaran Ditolak';
        $log_keterangan = 'Superadmin menolak konfirmasi pembayaran Mitra.';
    }

    if ($new_status !== null) {
        $stmt = $pdo_connection->prepare("
            UPDATE table_invoice_mitra 
            SET status_pembayaran = ?, tanggal_verifikasi = NOW() 
            WHERE id = ?
        ");
        $stmt->execute([$new_status, $invoice_id]);
        
        log_invoice_action($pdo_connection, $invoice_id, $log_action, $log_keterangan);
        
        $_SESSION['success_message'] = $msg;
    }
    header("Location: invoice_detail.php?id=" . $invoice_id);
    exit();
}

// =================================================================
// === AMBIL DATA INVOICE ===
// =================================================================
$query = "SELECT i.*, u.username, u.nama_lengkap as nama_mitra, u.no_telp, u.email 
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
// === PROTEKSI: MITRA HANYA BOLEH LIHAT INVOICE MILIKNYA ===
// =================================================================
if ($isMitra && $invoice['mitra_id'] != $userId) {
    $_SESSION['error_message'] = "Akses ditolak! Anda tidak berhak melihat invoice ini.";
    header("Location: invoice_list.php");
    exit();
}

// Decode JSON Layanan
$items = json_decode($invoice['layanan_detail'], true);
if (!is_array($items)) $items = [];

function formatRupiah($angka) {
    return 'Rp ' . number_format($angka, 0, ',', '.');
}
function formatTanggal($tanggal) {
    return date('d F Y', strtotime($tanggal));
}

// ==== HITUNG TANGGAL EXPIRED OTOMATIS (TANGGAL 5) ====
$expired_date = date('Y-m-05', strtotime($invoice['created_at'] . ' +1 month'));

$success = $_SESSION['success_message'] ?? null;
unset($_SESSION['success_message']);
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Detail Invoice - <?= htmlspecialchars($invoice['nama_mitra']) ?></title>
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
        .card-body { padding: 24px; }
        
        .btn { border-radius: 0 !important; font-size: 12.5px; font-weight: 500; padding: 0.45rem 0.9rem; }
        .btn-primary { background: var(--primary-blue); border-color: var(--primary-blue); color: #fff; }
        .btn-primary:hover { background: #3b5fc7; border-color: #3b5fc7; }
        .btn-secondary { background: var(--white); border: 1px solid var(--medium-gray); color: var(--text-color); }
        .btn-secondary:hover { background: var(--primary-light); color: var(--primary-blue); }
        
        .invoice-title { font-size: 24px; font-weight: 700; color: var(--primary-blue); margin-bottom: 4px; letter-spacing: 1px; }
        .invoice-number { font-size: 14px; color: var(--text-muted); margin-bottom: 0; }
        .company-logo { max-height: 60px; margin-bottom: 10px; }
        
        .table-invoice th { background: var(--light-gray); font-size: 11.5px; text-transform: uppercase; padding: 10px; border-bottom: 2px solid var(--medium-gray); }
        .table-invoice td { padding: 10px; font-size: 13px; vertical-align: middle; border-bottom: 1px solid var(--medium-gray); }
        .table-invoice tfoot th, .table-invoice tfoot td { padding: 10px; font-size: 13px; border-top: 2px solid var(--medium-gray); border-bottom: none; }
        
        .info-label { font-size: 11.5px; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 2px; }
        .info-value { font-size: 13px; font-weight: 600; color: var(--text-color); }
        
        .badge { border-radius: 0 !important; font-weight: 500; font-size: 11px; padding: 0.35em 0.6em; }
        .badge.bg-info { background: rgba(54, 185, 204, 0.12) !important; color: var(--info-cyan) !important; border: 1px solid rgba(54, 185, 204, 0.25); }
        .badge-belum   { background: rgba(231,74,59,.12) !important; color: var(--danger-red) !important; border: 1px solid rgba(231,74,59,.3); }
        .badge-pending { background: rgba(246,194,62,.15) !important; color: #b45309 !important; border: 1px solid rgba(246,194,62,.4); }
        .badge-lunas   { background: rgba(28,200,138,.12) !important; color: var(--success-green) !important; border: 1px solid rgba(28,200,138,.3); }

        .rekening-box {
            background: var(--light-gray);
            border: 1px dashed var(--primary-blue);
            padding: 14px 18px;
            margin-top: 20px;
        }
        .rekening-box h6 { font-size: 12.5px; font-weight: 700; color: var(--primary-blue); text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 8px; }
        .rekening-box .bank-name { font-size: 14px; font-weight: 700; color: var(--text-color); margin-bottom: 2px; }
        .rekening-box .rek-number { font-size: 16px; font-weight: 700; color: var(--primary-blue); letter-spacing: 1px; margin-bottom: 2px; font-family: 'Courier New', monospace; }
        .rekening-box .rek-name { font-size: 12.5px; color: var(--text-muted); }

        @media print {
            body { background: white; font-size: 12px; }
            .no-print { display: none !important; }
            .card { border: none !important; box-shadow: none !important; }
            .card-body { padding: 0 !important; }
            .main-content { margin: 0 !important; padding: 0 !important; }
            .sidebar, .top-navbar { display: none !important; }
            .table-invoice th { background: #f0f0f0 !important; -webkit-print-color-adjust: exact; }
            .rekening-box { background: #f5f5f5 !important; -webkit-print-color-adjust: exact; }
            .alert { display: none !important; }
        }
    </style>
</head>
<body>
    <div class="main-content">
        <div class="container-fluid">
            
            <div class="d-flex justify-content-between align-items-center mb-3 mt-2 no-print">
                <div>
                    <h1 class="h4 mb-0" style="font-size: 1.15rem; font-weight: 600;">Detail Invoice</h1>
                    <nav aria-label="breadcrumb">
                        <ol class="breadcrumb mb-0 mt-1" style="font-size: 12px; background: transparent; padding: 0;">
                            <?php if (!$isMitra): ?>
                            <li class="breadcrumb-item"><a href="index.php" style="color: var(--primary-blue); text-decoration: none;">Dashboard</a></li>
                            <?php endif; ?>
                            <li class="breadcrumb-item"><a href="invoice_list.php" style="color: var(--primary-blue); text-decoration: none;">Invoice</a></li>
                            <li class="breadcrumb-item active" aria-current="page" style="color: var(--text-muted);">Detail Invoice</li>
                        </ol>
                    </nav>
                </div>
                <div>
                    <a href="invoice_list.php" class="btn btn-secondary me-2"><i class="fas fa-arrow-left"></i> Kembali</a>
                    <button onclick="window.print()" class="btn btn-primary"><i class="fas fa-print"></i> Cetak PDF</button>
                </div>
            </div>

            <?php if ($success): ?>
                <div class="alert alert-success alert-dismissible fade show no-print">
                    <i class="fas fa-check-circle me-1"></i> <?= $success ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <div class="row justify-content-center">
                <div class="col-md-10">
                    <div class="card">
                        <div class="card-body">
                            
                            <!-- KOP INVOICE -->
                            <div class="row mb-4 align-items-center">
                                <div class="col-md-6">
                                    <img src="logo_anunet_new.png" alt="Logo" class="company-logo">
                                    <h4 class="fw-bold mb-0">PT. AKSESINDO NUSA TEKNOLOGI</h4>
                                    <p class="text-muted mb-0" style="font-size: 12px;">Solusi Jaringan Internet Terpercaya</p>
                                    <p class="text-muted mb-0" style="font-size: 12px;">info@aksesindo.co.id | www.aksesindo.co.id</p>
                                </div>
                                <div class="col-md-6 text-md-end mt-3 mt-md-0">
                                    <div class="invoice-title">INVOICE</div>
                                    <p class="invoice-number">#INV-<?= str_pad($invoice['id'], 5, '0', STR_PAD_LEFT) ?></p>
                                    <p class="mb-0"><span class="info-label">Tanggal Terbit:</span> <span class="info-value"><?= formatTanggal($invoice['created_at']) ?></span></p>
                                    
                                    <!-- TAMBAHAN INFO EXPIRED -->
                                    <p class="mb-0 mt-1">
                                        <span class="info-label">Masa Aktif:</span> 
                                        <span class="info-value text-danger">
                                            s/d <?= date('d F Y', strtotime($expired_date)) ?>
                                        </span>
                                    </p>
                                </div>
                            </div>

                            <hr class="mb-4">

                            <!-- INFORMASI MITRA & TAGIHAN -->
                            <div class="row mb-4">
                                <div class="col-md-6">
                                    <div class="info-label">Ditagihkan Kepada:</div>
                                    <div class="info-value fs-5"><?= htmlspecialchars($invoice['nama_mitra'] ?: $invoice['username']) ?></div>
                                    <div class="text-muted mt-1" style="font-size: 12px;">
                                        BTS / POP: <strong><?= htmlspecialchars($invoice['bts']) ?></strong><br>
                                        <?php if (!empty($invoice['no_telp'])): ?>Telp: <?= htmlspecialchars($invoice['no_telp']) ?><br><?php endif; ?>
                                        <?php if (!empty($invoice['email'])): ?>Email: <?= htmlspecialchars($invoice['email']) ?><br><?php endif; ?>
                                    </div>
                                </div>
                                <div class="col-md-6 text-md-end">
                                    <div class="info-label">Status Pembayaran:</div>
                                    <?php
                                        $status = $invoice['status_pembayaran'] ?? 'Belum Bayar';
                                        if ($status === 'Sudah Bayar') {
                                            echo '<span class="badge badge-lunas fs-6 mb-2">✓ Sudah Bayar</span>';
                                            if (!empty($invoice['tanggal_verifikasi'])) {
                                                echo '<p class="mb-0 text-muted" style="font-size:12px;">Diverifikasi: ' . date('d M Y H:i', strtotime($invoice['tanggal_verifikasi'])) . '</p>';
                                            }
                                        } elseif ($status === 'Menunggu Verifikasi') {
                                            echo '<span class="badge badge-pending fs-6 mb-2">⏳ Menunggu Verifikasi</span>';
                                            if (!empty($invoice['tanggal_konfirmasi'])) {
                                                echo '<p class="mb-0 text-muted" style="font-size:12px;">Dikonfirmasi: ' . date('d M Y H:i', strtotime($invoice['tanggal_konfirmasi'])) . '</p>';
                                            }
                                        } else {
                                            echo '<span class="badge badge-belum fs-6 mb-2">Belum Bayar</span>';
                                            echo '<p class="mb-0 text-muted" style="font-size:12px;">Silakan lakukan pembayaran ke rekening di bawah.</p>';
                                        }
                                    ?>
                                </div>
                            </div>

                            <!-- TABEL RINCIAN LAYANAN -->
                            <div class="table-responsive mb-4">
                                <table class="table table-invoice">
                                    <thead>
                                        <tr>
                                            <th width="50%">Deskripsi Layanan</th>
                                            <th width="50%" class="text-end">Harga</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($items as $item): ?>
                                        <tr>
                                            <td><?= htmlspecialchars($item['nama']) ?></td>
                                            <td class="text-end"><?= formatRupiah($item['harga']) ?></td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                    <tfoot>
                                        <tr>
                                            <th class="text-end">Subtotal Layanan</th>
                                            <td class="text-end fw-bold"><?= formatRupiah($invoice['harga_layanan']) ?></td>
                                        </tr>
                                        <tr>
                                            <td class="text-end text-muted" style="font-size: 12px;">
                                                Pajak (11%)
                                                <br><small style="font-size: 10.5px; font-style: italic;">*berlaku pajak tertinggi</small>
                                            </td>
                                            <td class="text-end text-muted" style="font-size: 12px;">
                                                <?= formatRupiah($invoice['pajak_dipakai']) ?>
                                            </td>
                                        </tr>
                                        <tr>
                                            <td class="text-end text-muted" style="font-size: 12px;">Biaya BHP & USO (1,75%)</td>
                                            <td class="text-end text-muted" style="font-size: 12px;"><?= formatRupiah($invoice['biaya_bhp_uso']) ?></td>
                                        </tr>
                                        <tr>
                                            <td class="text-end text-muted" style="font-size: 12px;">Fee ISP / Admin (3%)</td>
                                            <td class="text-end text-muted" style="font-size: 12px;"><?= formatRupiah($invoice['fee_isp']) ?></td>
                                        </tr>
                                        <tr class="table-primary">
                                            <th class="text-end fs-6">GRAND TOTAL</th>
                                            <td class="text-end fs-6 fw-bold"><?= formatRupiah($invoice['grand_total']) ?></td>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>

                            <!-- KOTAK INFORMASI REKENING PEMBAYARAN -->
                            <div class="rekening-box">
                                <h6 class="mb-3"><i class="fas fa-university me-1"></i> Pembayaran ke Rekening Berikut:</h6>
                                
                                <table style="font-size: 13.5px; line-height: 1.8; border-collapse: collapse;">
                                    <tr>
                                        <td style="font-weight: 700; color: var(--text-color); width: 140px; padding: 2px 0;">Nama Bank</td>
                                        <td style="font-weight: 700; padding: 2px 10px;">:</td>
                                        <td style="color: var(--text-color); padding: 2px 0;"><strong>Bank Rakyat Indonesia</strong></td>
                                    </tr>
                                    <tr>
                                        <td style="font-weight: 700; color: var(--text-color); padding: 2px 0;">No. Rekening</td>
                                        <td style="font-weight: 700; padding: 2px 10px;">:</td>
                                        <td style="color: var(--text-color); padding: 2px 0;"><strong>4098-01-000051-56-7</strong></td>
                                    </tr>
                                    <tr>
                                        <td style="font-weight: 700; color: var(--text-color); padding: 2px 0;">Atas Nama</td>
                                        <td style="font-weight: 700; padding: 2px 10px;">:</td>
                                        <td style="color: var(--text-color); padding: 2px 0;"><strong>PT AKSESINDO NUSA TEKNOLOGI</strong></td>
                                    </tr>
                                </table>
                            </div>

                            <!-- AKSI PEMBAYARAN -->
                            <div class="mt-3 no-print">

                                <?php if ($isMitra && $status === 'Belum Bayar'): ?>
                                    <button type="button" class="btn btn-success" data-bs-toggle="modal" data-bs-target="#modalKonfirmasi">
                                        <i class="fas fa-check-circle me-1"></i> Konfirmasi Pembayaran
                                    </button>
                                    <small class="text-muted d-block mt-1" style="font-size: 11.5px;">Klik setelah Anda melakukan transfer.</small>

                                <?php elseif ($isMitra && $status === 'Menunggu Verifikasi'): ?>
                                    <div class="alert alert-warning mb-0" style="font-size: 12.5px;">
                                        <i class="fas fa-hourglass-half me-1"></i> Konfirmasi pembayaran Anda sedang menunggu verifikasi dari Superadmin.
                                        <?php if (!empty($invoice['catatan_mitra'])): ?>
                                            <br><small><strong>Catatan Anda:</strong> <?= htmlspecialchars($invoice['catatan_mitra']) ?></small>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>

                                <?php if ($isSuperadmin): ?>
                                    <?php if ($status === 'Belum Bayar'): ?>
                                        <form method="POST" class="d-inline" onsubmit="return confirm('Tandai invoice ini sebagai SUDAH BAYAR?')">
                                            <input type="hidden" name="action" value="tandai_bayar">
                                            <button type="submit" class="btn btn-success">
                                                <i class="fas fa-money-check-alt me-1"></i> Tandai Sudah Bayar
                                            </button>
                                        </form>
                                        <small class="text-muted d-block mt-1" style="font-size: 11.5px;">
                                            Gunakan jika Mitra sudah transfer tapi lupa konfirmasi.
                                        </small>
                                    <?php elseif ($status === 'Menunggu Verifikasi'): ?>
                                        <form method="POST" class="d-inline me-2" onsubmit="return confirm('Verifikasi pembayaran ini?')">
                                            <input type="hidden" name="action" value="verifikasi">
                                            <button type="submit" class="btn btn-success">
                                                <i class="fas fa-check-double me-1"></i> Verifikasi Pembayaran
                                            </button>
                                        </form>
                                        <form method="POST" class="d-inline" onsubmit="return confirm('Tolak pembayaran ini?')">
                                            <input type="hidden" name="action" value="tolak">
                                            <button type="submit" class="btn btn-danger">
                                                <i class="fas fa-times-circle me-1"></i> Tolak
                                            </button>
                                        </form>
                                        <?php if (!empty($invoice['catatan_mitra'])): ?>
                                            <div class="alert alert-info mt-2 mb-0" style="font-size: 12px;">
                                                <i class="fas fa-info-circle me-1"></i>
                                                <strong>Catatan Mitra:</strong> <?= htmlspecialchars($invoice['catatan_mitra']) ?>
                                            </div>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                <?php endif; ?>

                            </div>

                            <!-- FOOTER INVOICE -->
                            <div class="row mt-5">
                                <div class="col-md-8">
                                    <div class="p-3" style="background: var(--light-gray); border-left: 3px solid var(--primary-blue);">
                                        <strong style="font-size: 12px;">Catatan:</strong>
                                        <ul class="mb-0 mt-1 ps-3" style="font-size: 11.5px; color: var(--text-muted);">
                                            <li>Pajak Client dihitung berdasarkan pendapatan pelanggan (jika lebih besar dari harga layanan).</li>
                                            <li>Pajak yang dikenakan adalah nilai pajak terbesar antara Pajak Layanan dan Pajak Client.</li>
                                            <li>Invoice ini sah dan diterbitkan secara otomatis oleh sistem.</li>
                                        </ul>
                                    </div>
                                </div>
                                <div class="col-md-4 text-center mt-4 mt-md-0">
                                    <p class="mb-5" style="font-size: 12px;">Hormat Kami,</p>
                                    <p class="fw-bold mb-0 mt-4" style="font-size: 13px;">PT. AKSESINDO NUSA TEKNOLOGI</p>
                                    <p class="text-muted" style="font-size: 11px;">Finance & Billing Division</p>
                                </div>
                            </div>

                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- MODAL KONFIRMASI BAYAR (MITRA) -->
    <?php if ($isMitra && ($invoice['status_pembayaran'] ?? 'Belum Bayar') === 'Belum Bayar'): ?>
    <div class="modal fade" id="modalKonfirmasi" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="POST" action="">
                    <input type="hidden" name="action" value="konfirmasi_bayar">
                    <div class="modal-header">
                        <h5 class="modal-title">Konfirmasi Pembayaran</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <p>Anda akan mengkonfirmasi pembayaran invoice sebesar <strong><?= formatRupiah($invoice['grand_total']) ?></strong>.</p>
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
    <?php endif; ?>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

<?php
define('APP_ROOT', __DIR__);
include APP_ROOT . '/application/views/templates/footer.php';
ob_end_flush();
?>
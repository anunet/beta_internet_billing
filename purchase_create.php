<?php
// purchase_create.php - Form & Cetak PO
session_start();
ob_start();

ini_set('display_errors', 1);
error_reporting(E_ALL);

// Koneksi Database
require_once __DIR__ . '/application/config/Database.php';
date_default_timezone_set('Asia/Jakarta');

try {
    $pdo = connect_db();
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die("Koneksi database gagal: " . $e->getMessage());
}

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$print_id = isset($_GET['print']) ? (int)$_GET['print'] : 0;
$mode_print = ($print_id > 0);

// =====================================================
// JIKA MODE CETAK (PRINT)
// =====================================================
if ($mode_print) {
    $id = $print_id;
    
    $stmt = $pdo->prepare("SELECT * FROM table_purchase_order WHERE id = ?");
    $stmt->execute([$id]);
    $po = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$po) die("Data PO tidak ditemukan.");

    $stmtD = $pdo->prepare("SELECT * FROM table_purchase_order_detail WHERE po_id = ?");
    $stmtD->execute([$id]);
    $items = $stmtD->fetchAll(PDO::FETCH_ASSOC);

    function rupiah($a) { return "Rp " . number_format($a ?? 0, 0, ',', '.'); }
    ?>
    <!DOCTYPE html>
    <html lang="id">
    <head>
        <meta charset="UTF-8">
        <title>PO - <?= $po['no_po'] ?></title>
        <style>
            @page { size: A4; margin: 0; }
            body { 
                font-family: 'Helvetica Neue', Helvetica, Arial, sans-serif; 
                font-size: 13px; color: #333; margin: 0; padding: 0;
                background: #fff;
            }
            .page-container {
                width: 210mm; min-height: 297mm; margin: 0 auto; position: relative;
                padding: 20mm 20mm 40mm 20mm; box-sizing: border-box;
                background: url('assets/img/kop_anunet.jpg') no-repeat top center; background-size: 100% auto;
            }
            .header-custom { display: flex; justify-content: space-between; margin-bottom: 20px; }
            .header-custom .logo-area img { max-height: 60px; }
            .header-custom .company-info { text-align: right; font-size: 11px; line-height: 1.4; color: #555; }
            
            .po-title-bar {
                background: #0d2c5e; color: #fff; padding: 10px 20px; display: flex; justify-content: space-between; align-items: center;
                margin-bottom: 20px;
            }
            .po-title-bar h2 { margin: 0; font-size: 18px; font-weight: 700; letter-spacing: 1px; }
            .po-title-bar h4 { margin: 0; font-size: 12px; font-weight: 400; opacity: 0.9; }
            .po-meta { text-align: right; font-size: 11px; line-height: 1.6; }
            .po-meta table { border-collapse: collapse; }
            .po-meta td { padding: 0 5px; }
            
            .vendor-info { margin-bottom: 20px; }
            .vendor-info h4 { margin: 0 0 5px 0; font-size: 14px; }
            .vendor-info p { margin: 0; font-size: 12px; color: #666; white-space: pre-wrap; }
            
            .content-text { margin-bottom: 20px; font-size: 13px; line-height: 1.6; }
            
            /* REVISI 1: Tabel item agar nominal tidak terpotong */
            .table-items { width: 100%; border-collapse: collapse; margin-bottom: 20px; font-size: 12px; table-layout: fixed; }
            .table-items th { background: #0d2c5e; color: #fff; padding: 10px; text-align: left; font-weight: 600; }
            .table-items td { padding: 10px; border-bottom: 1px solid #e0e0e0; word-wrap: break-word; }
            .table-items .text-end { text-align: right; white-space: nowrap; }
            .table-items .text-center { text-align: center; }
            
            .footer-summary { width: 100%; display: flex; justify-content: space-between; align-items: flex-start; margin-top: 20px; }
            .terms { width: 55%; font-size: 11px; color: #555; }
            .terms h5 { margin: 0 0 5px 0; font-size: 12px; text-decoration: underline; }
            .terms ol { margin: 0; padding-left: 15px; }
            .terms li { margin-bottom: 3px; }
            
            /* REVISI 1: Memperlebar summary table dari 35% jadi 40% & nowrap */
            .summary-table { width: 40%; border-collapse: collapse; font-size: 12px; }
            .summary-table td { padding: 8px 10px; border: 1px solid #ddd; }
            .summary-table .bg-light { background: #f8f9fa; font-weight: 600; }
            .summary-table .text-end { text-align: right; white-space: nowrap; }
            .summary-table .total-row { background: #0d2c5e; color: #fff; font-weight: 700; font-size: 13px; }
            
            .signature-area { margin-top: 40px; display: flex; justify-content: space-between; }
            .signature-box { text-align: center; width: 200px; }
            .signature-box p { margin-bottom: 60px; font-size: 12px; }
            .signature-box .name { font-weight: 700; text-decoration: underline; }
            
            .footer-bg {
                position: fixed; bottom: 0; left: 0; width: 100%; height: 50px;
                background: #0d2c5e; 
                border-top-left-radius: 50% 20px; border-top-right-radius: 50% 20px;
            }
            
            @media print {
                .no-print { display: none; }
                .page-container { background: none; padding: 15mm; }
            }
        </style>
    </head>
    <body onload="window.print()">
        
        <div class="no-print" style="text-align: center; padding: 20px; background: #f1f5f9;">
            <button onclick="window.print()" style="padding: 10px 20px; background: #4e73df; color: #fff; border: none; border-radius: 4px; cursor: pointer;">
                Cetak / Save PDF
            </button>
            <button onclick="window.close()" style="padding: 10px 20px; background: #fff; color: #333; border: 1px solid #ccc; border-radius: 4px; cursor: pointer;">
                Tutup
            </button>
        </div>

        <div class="page-container">
            <div class="header-custom">
                <div class="logo-area">
                    <img src="logo_anunet_new.png" alt="ANUNET" style="max-height: 60px;">
                </div>
                <div class="company-info">
                    Jl. Tirta Atmaja, Gg. Abah Kosim.<br>
                    Kp. Tangkolo RT. 03 RW. 01, Desa Tugubandung<br>
                    Kec. Kabandungan - Kab. Sukabumi<br>
                    43368<br>
                    www.anunet.my.id
                </div>
            </div>

            <div class="po-title-bar">
                <div>
                    <h2>PURCHASE ORDER (PO)</h2>
                    <h4>SURAT PESANAN PEMBELIAN</h4>
                </div>
                <div class="po-meta">
                    <table>
                        <tr><td>No. PO</td><td>:</td><td><strong><?= $po['no_po'] ?></strong></td></tr>
                        <tr><td>Tanggal</td><td>:</td><td><?= date('d F Y', strtotime($po['tanggal'])) ?></td></tr>
                        <tr><td>Hal</td><td>:</td><td><?= htmlspecialchars($po['hal']) ?></td></tr>
                    </table>
                </div>
            </div>

            <div class="vendor-info">
                <p style="margin-bottom: 5px;">Kepada Yth.</p>
                <h4><?= htmlspecialchars($po['vendor_nama']) ?></h4>
                <p><?= htmlspecialchars($po['vendor_kontak'] ?? '') ?></p>
            </div>

            <div class="content-text">
                Dengan Hormat,<br>
                Bersama ini kami dari PT. AKSESINDO NUSA TEKNOLOGI (ANUNET) bermaksud melakukan pesanan layanan dengan rincian sebagai berikut:
            </div>

            <table class="table-items">
                <thead>
                    <tr>
                        <th class="text-center" width="5%">No.</th>
                        <th width="42%">Nama Barang / Layanan</th>
                        <th class="text-center" width="8%">Qty</th>
                        <th class="text-center" width="12%">Satuan</th>
                        <th class="text-end" width="16%">Harga Satuan (Rp)</th>
                        <th class="text-end" width="17%">Total (Rp)</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $no=1; foreach($items as $item): ?>
                    <tr>
                        <td class="text-center"><?= $no++ ?></td>
                        <td><?= htmlspecialchars($item['nama_barang']) ?></td>
                        <td class="text-center"><?= $item['qty'] ?></td>
                        <td class="text-center"><?= htmlspecialchars($item['satuan']) ?></td>
                        <td class="text-end"><?= rupiah($item['harga_satuan']) ?></td>
                        <td class="text-end"><?= rupiah($item['total']) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <div class="footer-summary">
                <div class="terms">
                    <h5>KETENTUAN PESANAN</h5>
                    <ol>
                        <li>Harga di atas sudah termasuk biaya pengiriman.</li>
                        <li>Pembayaran dilakukan setelah barang diterima dengan baik.</li>
                        <li>Barang harus sesuai dengan spesifikasi yang diminta.</li>
                        <li>Mohon konfirmasi penerimaan PO ini kepada kami.</li>
                    </ol>
                </div>
                <table class="summary-table">
                    <tr>
                        <td class="bg-light">Subtotal</td>
                        <td class="text-end"><?= rupiah($po['subtotal']) ?></td>
                    </tr>
                    <tr>
                        <td class="bg-light">PPN <?= (float)$po['ppn_persen'] ?>%</td>
                        <td class="text-end"><?= rupiah($po['ppn_nominal']) ?></td>
                    </tr>
                    <tr class="total-row">
                        <td>TOTAL PEMBELIAN</td>
                        <td class="text-end"><?= rupiah($po['total_akhir']) ?></td>
                    </tr>
                </table>
            </div>

            <div class="content-text" style="margin-top: 20px;">
                Demikian Purchase Order ini kami buat. Atas perhatian dan kerja samanya, kami ucapkan terima kasih.
            </div>

            <div class="signature-area">
                <div class="signature-box">
                    <p>Hormat kami,<br>PT. AKSESINDO NUSA TEKNOLOGI (ANUNET)</p>
                    <!-- REVISI 2: Nama dan Jabatan Penandatangan -->
                    <div class="name">Elda</div>
                    <div>Finance Officer</div>
                </div>
                <div class="signature-box">
                    <p>Diterima oleh,<br><?= htmlspecialchars($po['vendor_nama']) ?></p>
                    <div class="name">&nbsp;</div>
                    <div>&nbsp;</div>
                </div>
            </div>

            <div class="footer-bg"></div>
        </div>
    </body>
    </html>
    <?php
    exit;
}

// =====================================================
// MODE FORM / DETAIL
// =====================================================
$message = '';

// PROSES SIMPAN PO BARU
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] == 'simpan') {
    try {
        $pdo->beginTransaction();

        // Generate No PO Unik per bulan (Contoh: PO/ANUNET/2026/12-0001)
        $tahun = date('Y');
        $bulan = date('m');
        $stmtCount = $pdo->prepare("SELECT COUNT(*) FROM table_purchase_order WHERE YEAR(created_at) = ? AND MONTH(created_at) = ?");
        $stmtCount->execute([$tahun, $bulan]);
        $count = $stmtCount->fetchColumn() + 1;
        $no_po = "PO/ANUNET/$tahun/$bulan-" . str_pad($count, 4, '0', STR_PAD_LEFT);

        $vendor_nama = trim($_POST['vendor_nama']);
        
        // Cek jika input manual
        if ($vendor_nama === 'manual' && !empty($_POST['vendor_nama_manual'])) {
            $vendor_nama = trim($_POST['vendor_nama_manual']);
        }

        $vendor_kontak = trim($_POST['vendor_kontak']);
        $tanggal = $_POST['tanggal'];
        $hal = trim($_POST['hal']);
        $ppn_persen = (float)$_POST['ppn_persen'];

        // Hitung Total
        $subtotal = 0;
        $items = [];
        foreach ($_POST['items'] as $item) {
            $qty = (int)$item['qty'];
            $harga = (float)str_replace(['.', ','], ['', '.'], $item['harga_satuan']);
            $total = $qty * $harga;
            $subtotal += $total;

            if (!empty($item['nama_barang'])) {
                $items[] = [
                    'nama_barang' => $item['nama_barang'],
                    'qty' => $qty,
                    'satuan' => $item['satuan'],
                    'harga_satuan' => $harga,
                    'total' => $total
                ];
            }
        }

        $ppn_nominal = $subtotal * ($ppn_persen / 100);
        $total_akhir = $subtotal + $ppn_nominal;

        // Insert Header
        $stmt = $pdo->prepare("
            INSERT INTO table_purchase_order 
            (no_po, tanggal, vendor_nama, vendor_kontak, hal, subtotal, ppn_persen, ppn_nominal, total_akhir, status) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'Terkirim')
        ");
        $stmt->execute([$no_po, $tanggal, $vendor_nama, $vendor_kontak, $hal, $subtotal, $ppn_persen, $ppn_nominal, $total_akhir]);
        $po_id = $pdo->lastInsertId();

        // Insert Detail
        $stmtD = $pdo->prepare("
            INSERT INTO table_purchase_order_detail 
            (po_id, nama_barang, qty, satuan, harga_satuan, total) 
            VALUES (?, ?, ?, ?, ?, ?)
        ");
        foreach ($items as $it) {
            $stmtD->execute([$po_id, $it['nama_barang'], $it['qty'], $it['satuan'], $it['harga_satuan'], $it['total']]);
        }

        $pdo->commit();
        $_SESSION['success'] = "✅ Purchase Order berhasil dibuat.";
        header("Location: purchase_create.php?id=$po_id");
        exit;

    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $message = "<div class='alert alert-danger'>Error: " . $e->getMessage() . "</div>";
    }
}

// JIKA MODE LIHAT DETAIL
$po = null;
$items = [];
if ($id > 0) {
    $stmt = $pdo->prepare("SELECT * FROM table_purchase_order WHERE id = ?");
    $stmt->execute([$id]);
    $po = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$po) die("Data tidak ditemukan.");

    $stmtD = $pdo->prepare("SELECT * FROM table_purchase_order_detail WHERE po_id = ?");
    $stmtD->execute([$id]);
    $items = $stmtD->fetchAll(PDO::FETCH_ASSOC);
} else {
    // Ambil List Vendor dari Database untuk Dropdown (Hanya saat Buat Baru)
    try {
        $stmtV = $pdo->query("SELECT nama_vendor, nama_kontak, no_telp, alamat FROM table_vendor ORDER BY nama_vendor ASC");
        $vendors = $stmtV->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        $vendors = [];
    }
}

$success = $_SESSION['success'] ?? null;
unset($_SESSION['success']);

// LOAD SIDEBAR
include './application/views/templates/sidebar.php';
?>

<!-- ================= KONTEN UTAMA (DALAM MAIN-CONTENT) ================= -->
<div class="main-content">
    <div class="container-fluid py-3">
        
        <?php if ($success): ?>
            <div class="alert alert-success"><?= $success ?></div>
        <?php endif; ?>
        <?= $message ?>

        <?php if ($id > 0): ?>
            <!-- ================= MODE DETAIL / VIEW ================= -->
            <div class="d-flex justify-content-between align-items-center mb-4 mt-2">
                <div>
                    <h4 class="mb-0 fw-bold">Detail <?= htmlspecialchars($po['no_po']) ?></h4>
                    <span class="text-muted small">Dibuat pada <?= date('d/m/Y H:i', strtotime($po['created_at'])) ?></span>
                </div>
                <div class="d-flex gap-2">
                    <a href="purchase_list.php" class="btn btn-secondary"><i class="fas fa-arrow-left"></i> Kembali</a>
                    <a href="purchase_create.php?print=<?= $id ?>" target="_blank" class="btn btn-primary">
                        <i class="fas fa-print"></i> Cetak PDF
                    </a>
                </div>
            </div>

            <div class="card mb-4">
                <div class="card-body">
                    <div class="row mb-3">
                        <div class="col-md-6">
                            <table class="table table-sm table-borderless">
                                <tr><td width="120" class="fw-bold">Vendor</td><td><?= htmlspecialchars($po['vendor_nama']) ?></td></tr>
                                <tr><td class="fw-bold">Kontak</td><td><?= nl2br(htmlspecialchars($po['vendor_kontak'] ?? '-')) ?></td></tr>
                                <tr><td class="fw-bold">Hal</td><td><?= htmlspecialchars($po['hal']) ?></td></tr>
                                <tr><td class="fw-bold">Tanggal PO</td><td><?= date('d F Y', strtotime($po['tanggal'])) ?></td></tr>
                            </table>
                        </div>
                        <div class="col-md-6 text-end">
                            <h4 class="text-primary fw-bold mb-1"><?= $po['no_po'] ?></h4>
                            <span class="badge bg-success"><?= $po['status'] ?></span>
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-bordered table-striped">
                            <thead class="table-dark">
                                <tr>
                                    <th width="5%" class="text-center">No</th>
                                    <th>Nama Barang / Layanan</th>
                                    <th width="10%" class="text-center">Qty</th>
                                    <th width="15%" class="text-center">Satuan</th>
                                    <th width="15%" class="text-end">Harga Satuan</th>
                                    <th width="15%" class="text-end">Total</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php $no=1; foreach($items as $it): ?>
                                    <tr>
                                        <td class="text-center"><?= $no++ ?></td>
                                        <td><?= htmlspecialchars($it['nama_barang']) ?></td>
                                        <td class="text-center"><?= $it['qty'] ?></td>
                                        <td class="text-center"><?= htmlspecialchars($it['satuan']) ?></td>
                                        <td class="text-end">Rp <?= number_format($it['harga_satuan'], 0, ',', '.') ?></td>
                                        <td class="text-end">Rp <?= number_format($it['total'], 0, ',', '.') ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <div class="row justify-content-end">
                        <div class="col-md-5">
                            <table class="table table-sm table-bordered">
                                <tr><td class="bg-light fw-bold">Subtotal</td><td class="text-end">Rp <?= number_format($po['subtotal'], 0, ',', '.') ?></td></tr>
                                <tr><td class="bg-light fw-bold">PPN (<?= (float)$po['ppn_persen'] ?>%)</td><td class="text-end">Rp <?= number_format($po['ppn_nominal'], 0, ',', '.') ?></td></tr>
                                <tr class="table-dark"><td class="fw-bold">TOTAL</td><td class="text-end fw-bold">Rp <?= number_format($po['total_akhir'], 0, ',', '.') ?></td></tr>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

        <?php else: ?>
            <!-- ================= MODE FORM BUAT BARU ================= -->
            <div class="d-flex justify-content-between align-items-center mb-4 mt-2">
                <h4 class="mb-0 fw-bold">Buat Purchase Order Baru</h4>
                <a href="purchase_list.php" class="btn btn-secondary"><i class="fas fa-arrow-left"></i> Kembali</a>
            </div>

            <form method="POST">
                <input type="hidden" name="action" value="simpan">
                
                <div class="card mb-4">
                    <div class="card-body">
                        <div class="form-section-title" style="font-size:14px; font-weight:700; color:#4e73df; margin-bottom:16px; padding-bottom:8px; border-bottom:2px solid #eef2fb;"><i class="fas fa-info-circle"></i> Informasi PO</div>
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label">Nama Vendor *</label>
                                <select name="vendor_nama" id="vendor_nama" class="form-select" required onchange="updateVendorData()">
                                    <option value="">-- Pilih Vendor --</option>
                                    <?php foreach($vendors as $v): ?>
                                        <option value="<?= htmlspecialchars($v['nama_vendor']) ?>" 
                                                data-kontak="<?= htmlspecialchars($v['nama_kontak'] ? $v['nama_kontak'] . ' | ' . $v['no_telp'] . "\n" . $v['alamat'] : $v['no_telp'] . "\n" . $v['alamat']) ?>">
                                            <?= htmlspecialchars($v['nama_vendor']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                    <option value="manual" style="font-weight:bold; color:#e74a3b;">+ Input Vendor Baru (Manual)</option>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Kontak / Alamat Vendor</label>
                                <textarea name="vendor_kontak" id="vendor_kontak" class="form-control" rows="2" placeholder="Alamat atau kontak vendor (otomatis terisi jika memilih vendor)"></textarea>
                            </div>
                            
                            <!-- Input Manual (Muncul jika pilih manual) -->
                            <div class="col-md-6 d-none" id="manual_vendor_wrap">
                                <label class="form-label">Ketik Nama Vendor Baru *</label>
                                <input type="text" name="vendor_nama_manual" id="vendor_nama_manual" class="form-control" placeholder="Nama Vendor...">
                                <small class="text-danger">*Wajib diisi jika memilih Input Manual</small>
                            </div>

                            <div class="col-md-4">
                                <label class="form-label">Tanggal PO *</label>
                                <input type="date" name="tanggal" class="form-control" value="<?= date('Y-m-d') ?>" required>
                            </div>
                            <div class="col-md-8">
                                <label class="form-label">Hal (Perihal Pesanan) *</label>
                                <input type="text" name="hal" class="form-control" placeholder="Contoh: Pemesanan Layanan Lokal Loop 1 Gbps" required>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card mb-4">
                    <div class="card-body">
                        <div class="form-section-title d-flex justify-content-between align-items-center" style="font-size:14px; font-weight:700; color:#4e73df; margin-bottom:16px; padding-bottom:8px; border-bottom:2px solid #eef2fb;">
                            <span><i class="fas fa-list"></i> Rincian Barang / Layanan</span>
                            <button type="button" class="btn btn-sm btn-primary" onclick="tambahBaris()"><i class="fas fa-plus"></i> Tambah Baris</button>
                        </div>
                        
                        <div class="table-responsive">
                            <table class="table table-bordered" id="tabelItems">
                                <thead class="table-light">
                                    <tr>
                                        <th width="40%" class="text-center">Nama Barang / Layanan</th>
                                        <th width="10%" class="text-center">Qty</th>
                                        <th width="15%" class="text-center">Satuan</th>
                                        <th width="15%" class="text-center">Harga Satuan (Rp)</th>
                                        <th width="15%" class="text-center">Total</th>
                                        <th width="5%"></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <!-- Baris Pertama Default -->
                                    <tr>
                                        <td><input type="text" name="items[0][nama_barang]" class="form-control" placeholder="Nama barang..." required></td>
                                        <td><input type="number" name="items[0][qty]" class="form-control text-center qty" value="1" min="1" required oninput="hitungTotal()"></td>
                                        <td><input type="text" name="items[0][satuan]" class="form-control text-center" value="Unit" required></td>
                                        <td><input type="number" name="items[0][harga_satuan]" class="form-control text-end harga" placeholder="0" min="0" required oninput="hitungTotal()"></td>
                                        <td><input type="text" class="form-control text-end total-row" value="0" readonly style="background:#f8f9fa;"></td>
                                        <td class="text-center"><button type="button" class="btn btn-sm btn-danger" onclick="hapusBaris(this)"><i class="fas fa-times"></i></button></td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        <!-- Footer Hitung -->
                        <div class="row justify-content-end mt-3">
                            <div class="col-md-5">
                                <table class="table table-sm table-bordered">
                                    <tr>
                                        <td class="bg-light fw-bold w-50">Subtotal</td>
                                        <td class="text-end"><input type="text" id="subtotal" class="form-control text-end fw-bold" value="0" readonly style="background:#f8f9fa; border:none;"></td>
                                    </tr>
                                    <tr>
                                        <td class="bg-light fw-bold">
                                            PPN (%) 
                                            <input type="number" name="ppn_persen" id="ppn_persen" class="form-control form-control-sm d-inline-block mt-1" value="11" style="width: 70px;" oninput="hitungTotal()">
                                        </td>
                                        <td class="text-end"><input type="text" id="ppn_nominal" class="form-control text-end" value="0" readonly style="background:#f8f9fa; border:none;"></td>
                                    </tr>
                                    <tr class="table-dark">
                                        <td class="fw-bold">TOTAL AKHIR</td>
                                        <td class="text-end"><input type="text" id="total_akhir" class="form-control text-end fw-bold text-white" value="0" readonly style="background:transparent; border:none; font-size:1.1em;"></td>
                                    </tr>
                                </table>
                            </div>
                        </div>

                    </div>
                </div>

                <div class="d-flex justify-content-end gap-2 mb-4">
                    <button type="submit" class="btn btn-primary px-4"><i class="fas fa-save"></i> Simpan & Terbitkan PO</button>
                </div>
            </form>
        <?php endif; ?>
        
    </div>
</div>

<script>
    // =====================================================
    // LOGIKA DROPDOWN VENDOR
    // =====================================================
    function updateVendorData() {
        const select = document.getElementById('vendor_nama');
        const selectedValue = select.value;
        const kontakField = document.getElementById('vendor_kontak');
        const manualWrap = document.getElementById('manual_vendor_wrap');
        const manualInput = document.getElementById('vendor_nama_manual');

        if (selectedValue === 'manual') {
            // Tampilkan input manual & kosongkan textarea
            manualWrap.classList.remove('d-none');
            manualInput.setAttribute('required', 'required');
            kontakField.value = '';
            kontakField.setAttribute('readonly', false);
        } else if (selectedValue !== '') {
            // Ambil data dari atribut data-kontak
            const selectedOption = select.options[select.selectedIndex];
            const dataKontak = selectedOption.getAttribute('data-kontak');
            
            manualWrap.classList.add('d-none');
            manualInput.removeAttribute('required');
            kontakField.value = dataKontak || '';
            kontakField.setAttribute('readonly', true);
        } else {
            // Reset
            manualWrap.classList.add('d-none');
            manualInput.removeAttribute('required');
            kontakField.value = '';
            kontakField.setAttribute('readonly', false);
        }
    }

    // =====================================================
    // LOGIKA TABEL BARANG & TOTAL
    // =====================================================
    let rowCount = 1;

    function tambahBaris() {
        const tbody = document.querySelector('#tabelItems tbody');
        const tr = document.createElement('tr');
        tr.innerHTML = `
            <td><input type="text" name="items[${rowCount}][nama_barang]" class="form-control" placeholder="Nama barang..." required></td>
            <td><input type="number" name="items[${rowCount}][qty]" class="form-control text-center qty" value="1" min="1" required oninput="hitungTotal()"></td>
            <td><input type="text" name="items[${rowCount}][satuan]" class="form-control text-center" value="Unit" required></td>
            <td><input type="number" name="items[${rowCount}][harga_satuan]" class="form-control text-end harga" placeholder="0" min="0" required oninput="hitungTotal()"></td>
            <td><input type="text" class="form-control text-end total-row" value="0" readonly style="background:#f8f9fa;"></td>
            <td class="text-center"><button type="button" class="btn btn-sm btn-danger" onclick="hapusBaris(this)"><i class="fas fa-times"></i></button></td>
        `;
        tbody.appendChild(tr);
        rowCount++;
    }

    function hapusBaris(btn) {
        const tr = btn.closest('tr');
        const tbody = tr.parentElement;
        if (tbody.children.length > 1) {
            tr.remove();
            hitungTotal();
        } else {
            alert('Minimal harus ada 1 baris.');
        }
    }

    function hitungTotal() {
        let subtotal = 0;
        const rows = document.querySelectorAll('#tabelItems tbody tr');
        
        rows.forEach(tr => {
            const qty = parseFloat(tr.querySelector('.qty').value) || 0;
            const harga = parseFloat(tr.querySelector('.harga').value) || 0;
            const total = qty * harga;
            
            tr.querySelector('.total-row').value = new Intl.NumberFormat('id-ID').format(total);
            subtotal += total;
        });

        const ppnPersen = parseFloat(document.getElementById('ppn_persen').value) || 0;
        const ppnNominal = subtotal * (ppnPersen / 100);
        const totalAkhir = subtotal + ppnNominal;

        document.getElementById('subtotal').value = new Intl.NumberFormat('id-ID').format(subtotal);
        document.getElementById('ppn_nominal').value = new Intl.NumberFormat('id-ID').format(ppnNominal);
        document.getElementById('total_akhir').value = new Intl.NumberFormat('id-ID').format(totalAkhir);
    }
</script>

<?php
// LOAD FOOTER
include './application/views/templates/footer.php';
$pdo = null;
ob_end_flush();
?>
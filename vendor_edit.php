<?php
// vendor_edit.php - Edit Data Vendor
session_start();
ob_start();

ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/application/config/Database.php';

try {
    $pdo = connect_db();
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die("Koneksi database gagal: " . $e->getMessage());
}

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) {
    header("Location: vendor_list.php");
    exit;
}

// Ambil data vendor
$stmt = $pdo->prepare("SELECT * FROM table_vendor WHERE id = ?");
$stmt->execute([$id]);
$vendor = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$vendor) {
    $_SESSION['error'] = "Vendor tidak ditemukan.";
    header("Location: vendor_list.php");
    exit;
}

$message = '';

// =====================================================
// PROSES UPDATE
// =====================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nama_vendor = trim($_POST['nama_vendor']);
    $nama_kontak = trim($_POST['nama_kontak']);
    $no_telp     = trim($_POST['no_telp']);
    $email       = trim($_POST['email']);
    $alamat      = trim($_POST['alamat']);
    $keterangan  = trim($_POST['keterangan']);

    if (empty($nama_vendor)) {
        $message = "<div class='alert alert-danger'>Nama Vendor wajib diisi!</div>";
    } else {
        try {
            $stmt = $pdo->prepare("
                UPDATE table_vendor SET 
                    nama_vendor = ?, nama_kontak = ?, no_telp = ?, 
                    email = ?, alamat = ?, keterangan = ?
                WHERE id = ?
            ");
            $stmt->execute([$nama_vendor, $nama_kontak, $no_telp, $email, $alamat, $keterangan, $id]);
            
            $_SESSION['success'] = "✅ Data vendor <strong>" . htmlspecialchars($nama_vendor) . "</strong> berhasil diperbarui.";
            header("Location: vendor_list.php");
            exit;
        } catch (PDOException $e) {
            $message = "<div class='alert alert-danger'>Error: " . $e->getMessage() . "</div>";
        }
    }
}

include './application/views/templates/sidebar.php';
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Vendor</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { background-color: #f8f9fc; font-family: 'Segoe UI', sans-serif; padding-top: 20px; }
        .card { border: none; border-radius: 0.35rem; box-shadow: 0 0.15rem 1.75rem 0 rgba(58, 59, 69, 0.15); }
        .card-header { background-color: #f8f9fc; border-bottom: 1px solid #e3e6f0; padding: 1rem 1.25rem; }
    </style>
</head>
<body>

<div class="main-content">
    <div class="container-fluid py-3">
        
        <?= $message ?>

        <div class="card mb-4">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h4 class="mb-0"><i class="fas fa-edit me-2"></i>Edit Vendor: <?= htmlspecialchars($vendor['nama_vendor']) ?></h4>
                <a href="vendor_list.php" class="btn btn-sm btn-secondary">
                    <i class="fas fa-arrow-left me-1"></i> Kembali
                </a>
            </div>
            <div class="card-body">
                <form method="POST">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label fw-bold">Nama Vendor <span class="text-danger">*</span></label>
                            <input type="text" name="nama_vendor" class="form-control" value="<?= htmlspecialchars($vendor['nama_vendor']) ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-bold">Nama Kontak Person (PIC)</label>
                            <input type="text" name="nama_kontak" class="form-control" value="<?= htmlspecialchars($vendor['nama_kontak'] ?? '') ?>">
                        </div>
                        
                        <div class="col-md-6">
                            <label class="form-label fw-bold">No. Telepon / WhatsApp</label>
                            <input type="text" name="no_telp" class="form-control" value="<?= htmlspecialchars($vendor['no_telp'] ?? '') ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-bold">Email</label>
                            <input type="email" name="email" class="form-control" value="<?= htmlspecialchars($vendor['email'] ?? '') ?>">
                        </div>

                        <div class="col-12">
                            <label class="form-label fw-bold">Alamat Lengkap</label>
                            <textarea name="alamat" class="form-control" rows="2"><?= htmlspecialchars($vendor['alamat'] ?? '') ?></textarea>
                        </div>

                        <div class="col-12">
                            <label class="form-label fw-bold">Keterangan Tambahan</label>
                            <textarea name="keterangan" class="form-control" rows="2"><?= htmlspecialchars($vendor['keterangan'] ?? '') ?></textarea>
                        </div>
                    </div>

                    <div class="mt-4 pt-3 border-top">
                        <button type="submit" class="btn btn-primary px-4">
                            <i class="fas fa-save me-1"></i> Simpan Perubahan
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>

<?php
include './application/views/templates/footer.php';
$pdo = null;
ob_end_flush();
?>
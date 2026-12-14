<?php
// mitra_delete.php - Hapus Mitra (user + data kemitraan)
session_start();
ob_start();

ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/application/config/Database.php';

$pdo_connection = connect_db();

$currentUserRole = $_SESSION['user']['role'] ?? $_SESSION['user_role'] ?? '';
$isSuperadmin = (strtolower(trim($currentUserRole)) === 'superadmin');

if (!$isSuperadmin) {
    $_SESSION['message'] = "<div class='alert alert-danger'>Akses ditolak. Hanya Superadmin yang dapat menghapus mitra.</div>";
    header('Location: mitra_list.php');
    exit();
}

$mitra_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($mitra_id <= 0) {
    $_SESSION['message'] = "<div class='alert alert-danger'>ID Mitra tidak valid.</div>";
    header('Location: mitra_list.php');
    exit();
}

try {
    if ($pdo_connection === null) {
        throw new Exception("Database connection is not established.");
    }

    // Ambil data mitra + user
    $stmt = $pdo_connection->prepare("
        SELECT m.id AS mitra_id, m.user_id, m.kode_mitra,
               u.username, u.nama_lengkap, u.role
        FROM table_mitra m
        JOIN users u ON u.id = m.user_id
        WHERE m.id = ? LIMIT 1
    ");
    $stmt->execute([$mitra_id]);
    $mitra = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$mitra) {
        throw new Exception("Data mitra tidak ditemukan.");
    }

    // Safety: jangan sampai menghapus superadmin (kalau role mitra berubah)
    if (strtolower(trim($mitra['role'])) !== 'mitra') {
        throw new Exception("User ini bukan role 'mitra' (role saat ini: {$mitra['role']}). Penghapusan dibatalkan.");
    }

    // Cek apakah mitra punya invoice
    $stmtCek = $pdo_connection->prepare("SELECT COUNT(*) FROM table_invoice_mitra WHERE mitra_id = ?");
    $stmtCek->execute([$mitra['user_id']]);
    $jumlah_invoice = (int)$stmtCek->fetchColumn();

    // (Opsional) Bisa ditolak kalau punya invoice, atau tetap lanjut dengan catatan
    // Di sini kita izinkan, tapi invoice akan otomatis terhapus kalau FK ON DELETE CASCADE
    // Kalau FK tidak ada, kita hapus manual di bawah.

    $pdo_connection->beginTransaction();

    try {
        // Hapus invoice mitra (kalau ada) — supaya tidak jadi orphan
        $delInv = $pdo_connection->prepare("DELETE FROM table_invoice_mitra WHERE mitra_id = ?");
        $delInv->execute([$mitra['user_id']]);
        $deleted_invoice = $delInv->rowCount();

        // Hapus record kemitraan
        $delMitra = $pdo_connection->prepare("DELETE FROM table_mitra WHERE id = ?");
        $delMitra->execute([$mitra_id]);

        // Hapus user
        $delUser = $pdo_connection->prepare("DELETE FROM users WHERE id = ?");
        $delUser->execute([$mitra['user_id']]);

        if ($delUser->rowCount() === 0) {
            throw new Exception("Gagal menghapus user mitra dari database.");
        }

        $pdo_connection->commit();

        $nama = $mitra['nama_lengkap'] ?: $mitra['username'];
        $msg  = "<div class='alert alert-success'>";
        $msg .= "✅ Mitra <strong>" . htmlspecialchars($nama) . "</strong> berhasil dihapus.";
        if ($deleted_invoice > 0) {
            $msg .= " <br><small>Termasuk <strong>{$deleted_invoice}</strong> invoice terkait.</small>";
        }
        $msg .= "</div>";
        $_SESSION['success_message'] = $msg;

    } catch (Exception $e) {
        if ($pdo_connection->inTransaction()) {
            $pdo_connection->rollBack();
        }
        throw $e;
    }

} catch (Exception $e) {
    $_SESSION['message'] = "<div class='alert alert-danger'>❌ Gagal menghapus: " . htmlspecialchars($e->getMessage()) . "</div>";
    error_log("mitra_delete error: " . $e->getMessage());
}

header('Location: mitra_list.php');
exit();

ob_end_flush();
?>
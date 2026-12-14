<?php
// invoice_log_helper.php
function log_invoice_action($pdo, $invoice_id, $aksi, $keterangan = '') {
    $user_id = $_SESSION['user']['id'] ?? null;
    $role    = $_SESSION['user']['role'] ?? null;
    try {
        $stmt = $pdo->prepare("
            INSERT INTO table_invoice_log (invoice_id, user_id, role, aksi, keterangan)
            VALUES (?, ?, ?, ?, ?)
        ");
        $stmt->execute([$invoice_id, $user_id, $role, $aksi, $keterangan]);
    } catch (PDOException $e) {
        error_log("Gagal simpan log invoice: " . $e->getMessage());
    }
}
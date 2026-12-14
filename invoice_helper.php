<?php
// invoice_helper.php

/**
 * Cek dan buat invoice otomatis untuk Mitra jika sudah waktunya (tanggal 25+)
 */
function auto_generate_mitra_invoice($pdo_connection, $mitra_id) {
    // 1. Dapatkan info Mitra
    $stmtMitra = $pdo_connection->prepare("SELECT username, nama_lengkap, bts FROM users WHERE id = ? AND role = 'mitra'");
    $stmtMitra->execute([$mitra_id]);
    $mitra = $stmtMitra->fetch(PDO::FETCH_ASSOC);
    if (!$mitra) return false;

    $bts_mitra = $mitra['bts'];

    // 2. Tentukan target periode
    // Jika hari ini >= 25, target invoice adalah bulan depan.
    // Jika hari ini < 25, target invoice adalah bulan ini.
    $today = (int)date('d');
    $targetDate = new DateTime();
    if ($today >= 25) {
        $targetDate->modify('+1 month');
    }
    
    // Periode string untuk pengecekan (contoh: "2025-01")
    $target_period = $targetDate->format('Y-m');

    // 3. Cek apakah invoice untuk periode target sudah ada
    $stmtCek = $pdo_connection->prepare("
        SELECT id FROM table_invoice_mitra 
        WHERE mitra_id = ? 
          AND DATE_FORMAT(created_at, '%Y-%m') = ?
    ");
    $stmtCek->execute([$mitra_id, $target_period]);
    if ($stmtCek->fetch()) {
        return false; // Invoice untuk periode ini sudah ada
    }

    // 4. Jika belum ada, ambil data dari invoice terakhir (untuk copy layanan)
    $stmtLast = $pdo_connection->prepare("
        SELECT layanan_detail, harga_layanan 
        FROM table_invoice_mitra 
        WHERE mitra_id = ? 
        ORDER BY created_at DESC LIMIT 1
    ");
    $stmtLast->execute([$mitra_id]);
    $last_invoice = $stmtLast->fetch(PDO::FETCH_ASSOC);

    if (!$last_invoice) {
        return false; // Belum ada invoice sebelumnya, tidak bisa clone
    }

    $layanan_detail = $last_invoice['layanan_detail'];
    $harga_layanan  = (float)$last_invoice['harga_layanan'];

    // 5. Hitung Pendapatan Pelanggan Mitra bulan ini
    $stmtPendapatan = $pdo_connection->prepare("SELECT SUM(harga) as total FROM table_pelanggan WHERE bts = ?");
    $stmtPendapatan->execute([$bts_mitra]);
    $pendapatan_data = $stmtPendapatan->fetch(PDO::FETCH_ASSOC);
    $total_pendapatan_pelanggan = (float)($pendapatan_data['total'] ?? 0);

    // 6. Hitung Pajak & Grand Total (sesuai aturan terbesar)
    $pajak_layanan = $harga_layanan * 0.11;
    $pajak_client  = $total_pendapatan_pelanggan * 0.11;
    $pajak_dipakai = max($pajak_layanan, $pajak_client);
    
    $biaya_bhp_uso = $harga_layanan * 0.0175;
    $fee_isp       = $harga_layanan * 0.03;
    $grand_total   = $harga_layanan + $pajak_dipakai + $biaya_bhp_uso + $fee_isp;

    // 7. Insert Invoice Baru
    try {
        $stmtInsert = $pdo_connection->prepare("
            INSERT INTO table_invoice_mitra 
            (mitra_id, bts, layanan_detail, harga_layanan, total_pendapatan_pelanggan, 
             pajak_layanan, pajak_client, pajak_dipakai, biaya_bhp_uso, fee_isp, grand_total, status_pembayaran) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Belum Bayar')
        ");
        $stmtInsert->execute([
            $mitra_id, $bts_mitra, $layanan_detail, $harga_layanan, $total_pendapatan_pelanggan,
            $pajak_layanan, $pajak_client, $pajak_dipakai, $biaya_bhp_uso, $fee_isp, $grand_total
        ]);
        
        $new_id = $pdo_connection->lastInsertId();

        // 8. Catat Log System
        try {
            $pdo_connection->prepare("
                INSERT INTO table_invoice_log (invoice_id, user_id, role, aksi, keterangan)
                VALUES (?, NULL, 'system', 'Invoice Terbit Otomatis', ?)
            ")->execute([$new_id, "Auto-renew untuk periode $target_period"]);
        } catch (Exception $e) {}

        return true;
    } catch (PDOException $e) {
        error_log("Auto generate gagal: " . $e->getMessage());
        return false;
    }
}
?>
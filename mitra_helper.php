<?php
// mitra_helper.php

/**
 * Pastikan setiap user role 'mitra' punya record di table_mitra.
 * Return jumlah record yang dibuat.
 */
function ensure_mitra_records(PDO $pdo): int
{
    try {
        $stmt = $pdo->query("
            SELECT u.id, u.nama_lengkap, u.username, u.bts, u.alamat, u.no_telp, u.email
            FROM users u
            LEFT JOIN table_mitra m ON m.user_id = u.id
            WHERE u.role = 'mitra' AND m.user_id IS NULL
        ");
        $missing = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $insert = $pdo->prepare("
            INSERT INTO table_mitra
                (user_id, kode_mitra, nama_pop, bts_utama, alamat, kontak_person, no_telp, email, status_kemitraan)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'Aktif')
        ");
        $created = 0;
        foreach ($missing as $u) {
            $kode = 'MTR-' . str_pad((string)$u['id'], 4, '0', STR_PAD_LEFT);
            $insert->execute([
                $u['id'],
                $kode,
                $u['bts'] ?: ($u['nama_lengkap'] ?: $u['username']),
                $u['bts'] ?: null,
                $u['alamat'] ?: null,
                $u['nama_lengkap'] ?: null,
                $u['no_telp'] ?: null,
                $u['email'] ?: null,
            ]);
            $created++;
        }
        return $created;
    } catch (PDOException $e) {
        error_log("ensure_mitra_records error: " . $e->getMessage());
        return 0;
    }
}

/**
 * Ambil daftar mitra + ringkasan invoice.
 */
function get_mitra_list(PDO $pdo, array $filters = []): array
{
    $sql = "SELECT u.id AS user_id, u.username, u.nama_lengkap, u.role,
                   u.bts, u.router_host, u.router_port, u.status AS user_status,
                   m.id AS mitra_id, m.kode_mitra, m.nama_pop, m.bts_utama,
                   m.alamat, m.desa, m.kontak_person, m.no_telp, m.email,
                   m.status_kemitraan, m.komisi_persen, m.keterangan, m.created_at,
                   (SELECT COUNT(*) FROM table_invoice_mitra i
                    WHERE i.mitra_id = u.id) AS total_invoice,
                   (SELECT COALESCE(SUM(i2.grand_total),0) FROM table_invoice_mitra i2
                    WHERE i2.mitra_id = u.id AND i2.status_pembayaran = 'Sudah Bayar') AS total_lunas,
                   (SELECT COALESCE(SUM(i3.grand_total),0) FROM table_invoice_mitra i3
                    WHERE i3.mitra_id = u.id AND i3.status_pembayaran != 'Sudah Bayar') AS total_belum
            FROM users u
            LEFT JOIN table_mitra m ON m.user_id = u.id
            WHERE u.role = 'mitra'";

    $params = [];

    if (!empty($filters['search'])) {
        $sql .= " AND (u.username LIKE ? OR u.nama_lengkap LIKE ?
                       OR m.nama_pop LIKE ? OR m.kode_mitra LIKE ?
                       OR m.bts_utama LIKE ? OR u.bts LIKE ?)";
        $s = '%' . $filters['search'] . '%';
        for ($i = 0; $i < 6; $i++) $params[] = $s;
    }

    if (!empty($filters['status'])) {
        $sql .= " AND m.status_kemitraan = ?";
        $params[] = $filters['status'];
    }

    $sql .= " ORDER BY u.nama_lengkap ASC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}
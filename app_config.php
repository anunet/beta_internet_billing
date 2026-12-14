<?php
// app_config.php

/**
 * Cek apakah user yang login boleh mengakses folder tertentu
 * @param string $role Role user yang login
 * @param string $folder Nama folder tujuan (misal: 'hrd', 'inventaris', 'root')
 * @return bool
 */
function is_allowed_in_folder($role, $folder) {
    // Superadmin bisa masuk ke folder mana pun
    if ($role === 'superadmin') return true;

    // Aturan akses folder
    $access_map = [
        'hrd'        => ['superadmin', 'supervisor', 'hrd'],
        'inventaris' => ['superadmin', 'supervisor', 'stockkeeper'],
        'support'    => ['superadmin', 'supervisor', 'support', 'support_admin'],
        // Default root (billing)
        'root'       => ['superadmin', 'supervisor', 'mitra', 'sales', 'finance']
    ];

    // Keamanan: Jika folder tidak terdaftar, TOLAK akses (kecuali superadmin).
    if (!isset($access_map[$folder])) {
        return false; 
    }

    return in_array($role, $access_map[$folder]);
}

/**
 * Redirect otomatis setelah login berdasarkan role
 */
function get_redirect_url($role) {
    if ($role === 'hrd')         return 'hrd/dashboard.php';
    if ($role === 'stockkeeper') return 'inventaris/dashboard.php';
    if ($role === 'support' || $role === 'support_admin') return 'support/dashboard.php';
    if ($role === 'mitra')       return 'customer_list.php';
    return 'index.php'; // Default Superadmin, Supervisor, Sales, Finance
}

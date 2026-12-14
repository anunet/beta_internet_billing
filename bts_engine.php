<?php
// bts_engine.php

/**
 * Menghasilkan string SQL filter dan parameter berdasarkan BTS user
 */
function get_bts_filter($columnName = 'bts') {
    $userRole = strtolower($_SESSION['user']['role'] ?? '');
    $userBts = $_SESSION['user']['bts'] ?? null;
    
    // Superadmin & Supervisor melihat semua
    if ($userRole === 'superadmin' || $userRole === 'supervisor' || empty($userBts)) {
        return ['', []];
    }
    
    // Mitra / Reseller dibatasi BTS-nya
    return [" AND $columnName = :engine_bts", [':engine_bts' => $userBts]];
}

/**
 * Memaksa parameter BTS pada form POST agar user Mitra tidak bisa 
 * memalsukan data dengan mengganti nilai input BTS di form.
 */
function enforce_bts_for_mitra($inputBts) {
    $userRole = strtolower($_SESSION['user']['role'] ?? '');
    $userBts = $_SESSION['user']['bts'] ?? null;
    
    if ($userRole === 'mitra' && !empty($userBts)) {
        return $userBts; // Paksa gunakan BTS miliknya
    }
    
    return $inputBts; // Superadmin/Supervisor bebas memilih
}
?>
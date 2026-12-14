<?php
// customer_list.php	List Pelanggan
session_start();
ob_start();

ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/application/config/Database.php';
require_once __DIR__ . '/application/views/templates/sidebar.php';

$pdo_connection = connect_db();

// =================================================================
// === FILTER BTS: SETUP ROLE DAN BTS USER ===
// =================================================================
$currentUserRole = $_SESSION['user']['role'] ?? $_SESSION['user_role'] ?? '';
$isSuperadmin = (strtolower(trim($currentUserRole)) === 'superadmin');
$isSupervisor = (strtolower(trim($currentUserRole)) === 'supervisor');
$isMitra      = (strtolower(trim($currentUserRole)) === 'mitra');
$userBts      = $_SESSION['user']['bts'] ?? null;

// Blokir Mitra jika BTS kosong
if ($isMitra && empty($userBts)) {
    die("Error: BTS Anda belum diatur. Hubungi Superadmin.");
}

// Tambahkan kolom desa jika belum ada
$add_desa_column = "
    ALTER TABLE table_pelanggan 
    ADD COLUMN IF NOT EXISTS desa VARCHAR(100) NULL AFTER alamat
";
try {
    $pdo_connection->exec($add_desa_column);
} catch (PDOException $e) {
    error_log("Gagal menambahkan kolom desa: " . $e->getMessage());
}

// Tambahkan kolom status_isolir jika belum ada
$add_column_query = "
    ALTER TABLE table_pelanggan 
    ADD COLUMN IF NOT EXISTS status_isolir TINYINT(1) DEFAULT 0 
    COMMENT '0: Tidak isolir, 1: Isolir'
";
try {
    $pdo_connection->exec($add_column_query);
} catch (PDOException $e) {
    error_log("Gagal menambahkan kolom status_isolir: " . $e->getMessage());
}


// MODEL PERIODE
class PeriodeModel {
    private $pdo_conn;

    public function __construct(PDO $pdo_connection) {
        $this->pdo_conn = $pdo_connection;
        $this->initializePeriodsTable();
    }

    private function initializePeriodsTable() {
        $query = "CREATE TABLE IF NOT EXISTS table_periode_pembayaran (
                    id VARCHAR(6) PRIMARY KEY,
                    tanggal_mulai DATE NOT NULL,
                    tanggal_akhir DATE NOT NULL,
                    total_pemasukan DECIMAL(15,2) DEFAULT 0,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    UNIQUE KEY (tanggal_mulai, tanggal_akhir)
                )";
        $this->pdo_conn->exec($query);
    }

    public function getCurrentPeriod() {
        $query = "SELECT * FROM table_periode_pembayaran
                    WHERE CURDATE() BETWEEN tanggal_mulai AND tanggal_akhir
                    LIMIT 1";
        $stmt = $this->pdo_conn->query($query);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function createPeriod($year, $month) {
        $periodId = $year . str_pad($month, 2, '0', STR_PAD_LEFT);
        $startDate = "$year-$month-20";
        $endDate = date('Y-m-19', strtotime("+1 month", strtotime($startDate)));

        try {
            $stmt = $this->pdo_conn->prepare(
                "INSERT IGNORE INTO table_periode_pembayaran (id, tanggal_mulai, tanggal_akhir)
                 VALUES (?, ?, ?)"
            );
            $stmt->execute([$periodId, $startDate, $endDate]);
            
            if ($stmt->rowCount() > 0) {
                error_log("Periode baru berhasil dibuat: $periodId");
            } else {
                error_log("Periode $periodId sudah ada, tidak ada yang diinsert.");
            }
            
            return true;
        } catch (PDOException $e) {
            error_log("Error in createPeriod: " . $e->getMessage());
            return false;
        }
    }

    public function isNewPeriodStarted() {
        $today = new DateTime();
        $day = (int)$today->format('d');
        return ($day == 20);
    }

    public function checkAndCreateNewPeriod() {
        $current = $this->getCurrentPeriod();
        $today = new DateTime();

        if (!$current || $today > new DateTime($current['tanggal_akhir'])) {
            $year = $today->format('Y');
            $month = $today->format('m');

            if ($today->format('d') < 20) {
                $date = $today->modify('-1 month');
                $year = $date->format('Y');
                $month = $date->format('m');
            }

            $this->createPeriod($year, $month);

            $this->pdo_conn->exec(
                "UPDATE table_pelanggan SET status_pembayaran = 'Bayar '"
            );
            
            $_SESSION['new_period_started'] = true;
            $_SESSION['new_period_date'] = date('Y-m-d');

            return $this->getCurrentPeriod();
        }
        
        if ($this->isNewPeriodStarted()) {
            $_SESSION['new_period_started'] = true;
            $_SESSION['new_period_date'] = date('Y-m-d');
        }
        
        return $current;
    }

    public function getAllPeriods() {
        $query = "SELECT * FROM table_periode_pembayaran ORDER BY tanggal_mulai DESC";
        $stmt = $this->pdo_conn->query($query);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}

// INISIALISASI
$periodeModel = new PeriodeModel($pdo_connection);
$activePeriod = $periodeModel->checkAndCreateNewPeriod();
$allPeriods = $periodeModel->getAllPeriods();

// FUNGSI PERHITUNGAN TAGIHAN
function calculateInvoiceAmount($customer, $activePeriod) {
    $regDate = new DateTime($customer['aktif_tanggal']);
    $expiredDate = new DateTime($customer['expired_tanggal']);
    $monthlyFee = $customer['harga'];
    
    $interval = $regDate->diff($expiredDate);
    $totalDays = $interval->days + 1;
    
    if ($totalDays < 28) {
        $daysInMonth = (int)$regDate->format('t');
        $prorataAmount = round(($monthlyFee / $daysInMonth) * $totalDays);
        
        return [
            'amount' => $prorataAmount,
            'description' => 'Prorata (' . $totalDays . ' hari)',
            'is_prorata' => true,
            'prorata_days' => $totalDays
        ];
    }
    
    return [
        'amount' => $monthlyFee,
        'description' => 'Biaya Bulanan',
        'is_prorata' => false,
        'prorata_days' => 0
    ];
}
function calculateProrata($regDate, $monthlyFee) {
    $daysInMonth = (int)$regDate->format('t');
    $dayOfMonth = (int)$regDate->format('j');
    $remainingDays = $daysInMonth - $dayOfMonth + 1;
    $dailyRate = $monthlyFee / $daysInMonth;
    return round($dailyRate * $remainingDays);
}

// HANDLE ACTION
if (isset($_GET['action'])) {
    switch ($_GET['action']) {
        case 'export_excel':
            exportToExcel($pdo_connection, $activePeriod, $userBts, $isMitra);
            break;
        case 'anulir_pembayaran':
            // Kunci akses anulir hanya untuk Superadmin
            if (!$isSuperadmin) {
                $_SESSION['error_message'] = "Akses ditolak! Anda tidak berhak menganulir pembayaran.";
                header("Location: customer_list.php");
                exit();
            }
            anulirPembayaran($pdo_connection, $_GET['id']);
            break;
    }
}

function exportToExcel(PDO $pdo_connection_param, $activePeriod, $userBts = null, $isMitra = false) {
    if (ob_get_contents()) {
        ob_end_clean();
    }
    
    header("Content-Type: application/vnd.ms-excel");
    header("Content-Disposition: attachment; filename=\"report_pembayaran_".date('Y-m-d').".xls\"");
    header("Pragma: no-cache");
    header("Expires: 0");

    // Terapkan filter BTS ke fungsi export
    $filters = ['limit' => PHP_INT_MAX, 'offset' => 0, 'status' => ''];
    if ($isMitra && !empty($userBts)) {
        $filters['bts'] = $userBts;
    }
    $customers = getCustomersForPeriod($pdo_connection_param, $filters);

    echo "<html xmlns:o=\"urn:schemas-microsoft-com:office:office\" xmlns:x=\"urn:schemas-microsoft-com:office:excel\" xmlns=\"http://www.w3.org/TR/REC-html40\">";
    echo "<head>";
    echo "<!--[if gte mso 9]>";
    echo "<xml>";
    echo "<x:ExcelWorkbook>";
    echo "<x:ExcelWorksheets>";
    echo "<x:ExcelWorksheet>";
    echo "<x:Name>Report Pembayaran</x:Name>";
    echo "<x:WorksheetOptions>";
    echo "<x:DisplayGridlines/>";
    echo "</x:WorksheetOptions>";
    echo "</x:ExcelWorksheet>";
    echo "</x:ExcelWorksheets>";
    echo "</x:ExcelWorkbook>";
    echo "</xml>";
    echo "<![endif]-->";
    echo "<meta http-equiv=\"content-type\" content=\"text/plain; charset=UTF-8\"/>";
    echo "</head>";
    echo "<body>";

    echo "<table border='1'>";
    echo "<tr>
            <th>No</th>
            <th>Nama</th>
            <th>Alamat</th>
            <th>Desa</th>
            <th>Paket</th>
            <th>BTS</th>
            <th>Harga</th>
            <th>Tanggal Aktif</th>
            <th>Periode Tagihan</th>
            <th>Jumlah Tagihan</th>
            <th>Keterangan</th>
            <th>Status</th>
            <th>Status Isolir</th>
        <tr>";

    foreach ($customers as $index => $cust) {
        $invoice = calculateInvoiceAmount($cust, $activePeriod);
        $isolirStatus = ($cust['status_isolir'] == 1) ? 'Isolir' : 'Aktif';
        $desa = !empty($cust['desa']) ? $cust['desa'] : '-';

        echo "<tr>
                <td>".($index+1)."</td>
                <td>".htmlspecialchars($cust['nama'])."</td>
                <td>".htmlspecialchars($cust['alamat'] ?? '-')."</td>
                <td>".htmlspecialchars($desa)."</td>
                <td>".htmlspecialchars($cust['paket_internet'])."</td>
                <td>".htmlspecialchars($cust['bts'] ?? '-')."</td>
                <td>Rp ".number_format($cust['harga'], 0, ',', '.')."</td>
                <td>".date('d/m/Y', strtotime($cust['aktif_tanggal']))."</td>
                <td>".date('d/m/Y', strtotime($activePeriod['tanggal_mulai']))." - ".date('d/m/Y', strtotime($activePeriod['tanggal_akhir']))."</td>
                <td>Rp ".number_format($invoice['amount'], 0, ',', '.')."</td>
                <td>".$invoice['description']."</td>
                <td>".$cust['status_pembayaran']."</td>
                <td>".$isolirStatus."</td>
            </tr>";
    }

    echo "</table>";
    echo "</body></html>";
    exit();
}

function anulirPembayaran(PDO $pdo_connection_param, $id) {
    $stmt = $pdo_connection_param->prepare(
        "UPDATE table_pelanggan SET
         status_pembayaran = 'Bayar ',
         tanggal_bayar = NULL,
         metode_pembayaran = NULL
         WHERE id = ?");
    $stmt->bindParam(1, $id, PDO::PARAM_INT);

    if ($stmt->execute()) {
        $_SESSION['success_message'] = "Pembayaran berhasil dianulir";
    } else {
        $_SESSION['error_message'] = "Gagal menganulir pembayaran: " . implode(" ", $stmt->errorInfo());
    }

    header("Location: ".$_SERVER['PHP_SELF']);
    exit();
}

// =================================================================
// === FILTER BTS: TERAPKAN KE FUNGSI QUERY ===
// =================================================================
function getCustomersForPeriod(PDO $pdo_connection_param, $filters = []) {
    $query = "SELECT * FROM table_pelanggan WHERE 1=1";
    $params = [];
    $param_placeholder_count = 0;

    if (!empty($filters['search'])) {
        $query .= " AND (nama LIKE ? OR paket_internet LIKE ? OR desa LIKE ?)";
        $params[] = "%{$filters['search']}%";
        $params[] = "%{$filters['search']}%";
        $params[] = "%{$filters['search']}%";
        $param_placeholder_count += 3;
    }

    // === FILTER BTS DARI FILTER ARRAY ===
    if (!empty($filters['bts'])) {
        $query .= " AND bts = ?";
        $params[] = $filters['bts'];
        $param_placeholder_count += 1;
    }

    if (!empty($filters['desa'])) {
        $query .= " AND desa = ?";
        $params[] = $filters['desa'];
        $param_placeholder_count += 1;
    }

    if (!empty($filters['status'])) {
        if (trim($filters['status']) == 'paid') {
            $query .= " AND LOWER(TRIM(status_pembayaran)) = LOWER('Sudah Bayar')";
        } elseif (trim($filters['status']) == 'unpaid') {
            $query .= " AND LOWER(TRIM(status_pembayaran)) = LOWER('Bayar')";
        }
    }

    $query .= " ORDER BY id DESC";

    $has_limit = false;
    if (isset($filters['limit'])) {
        $query .= " LIMIT ?, ?";
        $params[] = (int)$filters['offset'];
        $params[] = (int)$filters['limit'];
        $has_limit = true;
    }

    $stmt = $pdo_connection_param->prepare($query);
    if (!$stmt) {
        error_log("Prepare failed in getCustomersForPeriod: " . implode(" ", $pdo_connection_param->errorInfo()));
        return [];
    }

    if (!empty($params)) {
        $current_param_idx = 1;
        foreach ($params as $value) {
            if ($has_limit && ($current_param_idx == (count($params) - 1) || $current_param_idx == count($params))) {
                $stmt->bindValue($current_param_idx, $value, PDO::PARAM_INT);
            } else {
                $stmt->bindValue($current_param_idx, $value, PDO::PARAM_STR);
            }
            $current_param_idx++;
        }
    }

    $stmt->execute();
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function countCustomersForPeriod(PDO $pdo_connection_param, $filters = []) {
    $query = "SELECT COUNT(*) as total FROM table_pelanggan WHERE 1=1";
    $params = [];

    if (!empty($filters['search'])) {
        $query .= " AND (nama LIKE ? OR paket_internet LIKE ? OR desa LIKE ?)";
        $params[] = "%{$filters['search']}%";
        $params[] = "%{$filters['search']}%";
        $params[] = "%{$filters['search']}%";
    }

    // === FILTER BTS DARI FILTER ARRAY ===
    if (!empty($filters['bts'])) {
        $query .= " AND bts = ?";
        $params[] = $filters['bts'];
    }

    if (!empty($filters['desa'])) {
        $query .= " AND desa = ?";
        $params[] = $filters['desa'];
    }

    if (!empty($filters['status'])) {
        if (trim($filters['status']) == 'paid') {
            $query .= " AND LOWER(TRIM(status_pembayaran)) = LOWER('Sudah Bayar')";
        } elseif (trim($filters['status']) == 'unpaid') {
            $query .= " AND LOWER(TRIM(status_pembayaran)) = LOWER('Bayar')";
        }
    }

    $stmt = $pdo_connection_param->prepare($query);
    if (!$stmt) {
        error_log("Prepare failed in countCustomersForPeriod: " . implode(" ", $pdo_connection_param->errorInfo()));
        return 0;
    }

    if (!empty($params)) {
        $stmt->execute($params);
    } else {
        $stmt->execute();
    }

    return $stmt->fetch(PDO::FETCH_ASSOC)['total'];
}

// =================================================================
// === FILTER BTS: DROPDOWN BTS & DESA ===
// =================================================================
$bts_list = [];
// Jika Mitra, hanya tampilkan BTS-nya sendiri di dropdown
if ($isMitra && !empty($userBts)) {
    $bts_list[] = $userBts;
} else {
    // Jika Superadmin/Supervisor, tampilkan semua BTS
    $bts_result = $pdo_connection->query(
        "SELECT DISTINCT bts FROM table_pelanggan
         WHERE bts IS NOT NULL AND bts != ''
         ORDER BY bts ASC"
    );
    if ($bts_result) {
        while ($row = $bts_result->fetch(PDO::FETCH_ASSOC)) {
            $bts_list[] = $row['bts'];
        }
    }
}

$desa_list_filter = [];
// Dropdown desa (bisa disesuaikan berdasarkan BTS Mitra jika perlu)
$desa_result = $pdo_connection->query(
    "SELECT DISTINCT desa FROM table_pelanggan
     WHERE desa IS NOT NULL AND desa != ''
     ORDER BY desa ASC"
);
if ($desa_result) {
    while ($row = $desa_result->fetch(PDO::FETCH_ASSOC)) {
        $desa_list_filter[] = $row['desa'];
    }
}

// KONFIGURASI PAGINATION
$perPage = isset($_GET['per_page']) ? (int)$_GET['per_page'] : 30;
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$search_term = isset($_GET['search']) ? trim($_GET['search']) : '';
$selected_bts = isset($_GET['bts']) ? trim($_GET['bts']) : '';
$selected_desa = isset($_GET['desa']) ? trim($_GET['desa']) : '';
$selected_status = isset($_GET['status']) ? trim($_GET['status']) : '';

if ($page < 1) $page = 1;
$offset = ($page - 1) * $perPage;

$allowedPerPage = [30, 100, 500, 1000, 2000];
if (!in_array($perPage, $allowedPerPage)) {
    $perPage = 30;
}

// =================================================================
// === FILTER BTS: PAKSA BTS UNTUK MITRA ===
// =================================================================
// Apapun yang ada di URL (?bts=...), jika Mitra, kita timpa dengan BTS-nya
if ($isMitra && !empty($userBts)) {
    $selected_bts = $userBts;
}

// DAPATKAN DATA PELANGGAN UNTUK TABEL
$filtersForTable = [
    'search' => $search_term,
    'bts' => $selected_bts,
    'desa' => $selected_desa,
    'status' => $selected_status,
    'limit' => $perPage,
    'offset' => $offset
];

$customers = getCustomersForPeriod($pdo_connection, $filtersForTable);
$totalData = countCustomersForPeriod($pdo_connection, $filtersForTable);
$totalPages = ceil($totalData / $perPage);

// PERBAIKAN UTAMA UNTUK RINGKASAN FINANSIAL
$showResetView = false;
$resetMessage = '';

if (isset($_SESSION['new_period_started']) && $_SESSION['new_period_started']) {
    if (date('d') == '20') {
        $showResetView = true;
        $resetMessage = 'Periode baru dimulai hari ini. Ringkasan finansial telah direset.';
    } elseif (isset($_SESSION['new_period_date']) && $_SESSION['new_period_date'] == date('Y-m-d')) {
        $showResetView = true;
        $resetMessage = 'Periode baru dimulai. Ringkasan finansial telah direset.';
    }
}

$filtersForSummary = [
    'search' => $search_term,
    'bts' => $selected_bts, // Ini sudah otomatis berisi BTS Mitra jika login sebagai Mitra
    'desa' => $selected_desa,
    'status' => $selected_status,
    'limit' => PHP_INT_MAX,
    'offset' => 0
];

$allCustomersForFinancialSummary = getCustomersForPeriod($pdo_connection, $filtersForSummary);

// HITUNG RINGKASAN KEUANGAN
$financialSummary = [
    'paid_count' => 0,
    'paid_total' => 0,
    'unpaid_count' => 0,
    'unpaid_pending' => 0,
    'total_revenue_potential' => 0
];

foreach ($allCustomersForFinancialSummary as $cust) {
    $invoice = calculateInvoiceAmount($cust, $activePeriod);

    if ($invoice['amount'] > 0) {
        if (trim($cust['status_pembayaran']) == 'Sudah Bayar') {
            $financialSummary['paid_count']++;
            $financialSummary['paid_total'] += $invoice['amount'];
        } else if (trim($cust['status_pembayaran']) == 'Bayar') {
            $financialSummary['unpaid_count']++;
            $financialSummary['unpaid_pending'] += $invoice['amount'];
        }
        $financialSummary['total_revenue_potential'] += $invoice['amount'];
    }
}

$resetFinancialSummary = [
    'paid_count' => 0,
    'paid_total' => 0,
    'unpaid_count' => 0,
    'unpaid_pending' => 0,
    'total_revenue_potential' => 0
];

$displayFinancialSummary = $showResetView ? $resetFinancialSummary : $financialSummary;

// TAMPILKAN HTML
$success = $_SESSION['success_message'] ?? null;
$error = $_SESSION['error_message'] ?? null;
unset($_SESSION['success_message'], $_SESSION['error_message']);

?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sistem Pembayaran ISP</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="./assets/css/style.css">
    <style>
        :root {
            --primary-blue: #4e73df;
            --primary-light: #eef2fb;
            --primary-soft: #dbe4f9;
            --success-green: #1cc88a;
            --danger-red: #e74a3b;
            --warning-yellow: #f6c23e;
            --info-cyan: #36b9cc;
            --light-gray: #f7f9fc;
            --medium-gray: #e8ecf3;
            --text-color: #2d3748;
            --text-muted: #718096;
            --white: #ffffff;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            font-size: 13px;
            background-color: var(--light-gray);
            color: var(--text-color);
            -webkit-font-smoothing: antialiased;
        }

        .card {
            border: 1px solid var(--medium-gray);
            border-radius: 0;
            box-shadow: 0 1px 3px rgba(0,0,0,0.04);
            background-color: var(--white);
        }
        .card-header {
            background-color: var(--white);
            border-bottom: 1px solid var(--medium-gray);
            padding: 14px 18px;
        }
        .card-header h5,
        .card-header h6 {
            font-size: 14px;
            font-weight: 600;
            color: var(--text-color);
            margin: 0;
            letter-spacing: 0.2px;
        }
        .card-body {
            padding: 18px;
        }

        .summary-card {
            border-radius: 0 !important;
            border: 1px solid var(--medium-gray) !important;
            box-shadow: none !important;
            padding: 0;
            margin-bottom: 1rem;
        }
        .summary-card:hover {
            transform: none !important;
            box-shadow: none !important;
        }
        .summary-card .p-3 { padding: 16px !important; }
        .summary-card h6 {
            font-size: 11px !important;
            font-weight: 600;
            letter-spacing: 0.4px;
            color: var(--text-muted) !important;
            text-transform: uppercase;
        }
        .summary-card h3 {
            font-size: 1.4rem !important;
            font-weight: 700;
            color: var(--text-color) !important;
        }

        .stat-card {
            border-radius: 0 !important;
            border: 1px solid var(--medium-gray) !important;
            box-shadow: none !important;
            background: var(--white) !important;
        }
        .stat-card:hover {
            transform: none !important;
            box-shadow: 0 2px 8px rgba(0,0,0,0.05) !important;
        }
        .stat-card .stat-icon {
            border-radius: 0 !important;
            width: 42px !important;
            height: 42px !important;
        }
        .stat-card h6 {
            font-size: 11px !important;
            font-weight: 600;
            color: var(--text-muted) !important;
            letter-spacing: 0.4px;
        }
        .stat-card h3 {
            font-size: 1.4rem !important;
            font-weight: 700;
            color: var(--text-color) !important;
        }

        .btn {
            border-radius: 0 !important;
            font-size: 12.5px;
            font-weight: 500;
            letter-spacing: 0.2px;
            padding: 0.4rem 0.85rem;
        }
        .btn-sm {
            font-size: 12px;
            padding: 0.32rem 0.7rem;
        }
        .btn-primary {
            background-color: var(--primary-blue);
            border-color: var(--primary-blue);
            color: #fff;
        }
        .btn-primary:hover {
            background-color: #3b5fc7;
            border-color: #3b5fc7;
        }
        .btn-success {
            background-color: var(--success-green);
            border-color: var(--success-green);
            color: #fff;
        }
        .btn-success:hover {
            background-color: #17a673;
            border-color: #17a673;
        }
        .btn-info {
            background-color: var(--info-cyan);
            border-color: var(--info-cyan);
            color: #fff;
        }
        .btn-info:hover {
            background-color: #2c9faf;
            border-color: #2c9faf;
        }
        .btn-outline-primary {
            color: var(--primary-blue);
            border-color: var(--primary-blue);
            background: transparent;
        }
        .btn-outline-primary:hover {
            background: var(--primary-blue);
            color: #fff;
        }
        .btn-outline-success {
            color: var(--success-green);
            border-color: var(--success-green);
            background: transparent;
        }
        .btn-outline-success:hover {
            background: var(--success-green);
            color: #fff;
        }
        .btn-outline-warning {
            color: #b45309;
            border-color: var(--warning-yellow);
            background: transparent;
        }
        .btn-outline-warning:hover {
            background: var(--warning-yellow);
            color: #fff;
        }
        .btn-outline-danger {
            color: var(--danger-red);
            border-color: var(--danger-red);
            background: transparent;
        }
        .btn-outline-danger:hover {
            background: var(--danger-red);
            color: #fff;
        }
        .btn-outline-secondary {
            color: var(--text-color);
            border-color: var(--medium-gray);
            background: transparent;
        }
        .btn-outline-secondary:hover {
            background: var(--primary-light);
            color: var(--primary-blue);
            border-color: var(--primary-blue);
        }
        .btn-group .btn { border-radius: 0 !important; }

        .form-control,
        .form-select {
            border-radius: 0 !important;
            border: 1px solid var(--medium-gray);
            font-size: 13px;
            color: var(--text-color);
            background-color: #fff;
            padding: 0.4rem 0.65rem;
            transition: border-color 0.2s ease, box-shadow 0.2s ease;
        }
        .form-control:focus,
        .form-select:focus {
            border-color: var(--primary-blue);
            box-shadow: 0 0 0 2px rgba(78, 115, 223, 0.15);
            outline: 0;
        }

        .table-responsive {
            border: 1px solid var(--medium-gray);
            border-radius: 0;
        }
        .table {
            font-size: 12.5px;
            color: var(--text-color);
            margin-bottom: 0;
            border-collapse: separate;
            border-spacing: 0;
        }
        .table thead th {
            background-color: var(--light-gray) !important;
            color: var(--text-color);
            font-weight: 600;
            font-size: 11.5px;
            text-transform: uppercase;
            letter-spacing: 0.3px;
            padding: 10px 12px;
            border-bottom: 1px solid var(--medium-gray);
            white-space: nowrap;
        }
        .table tbody td {
            padding: 10px 12px;
            vertical-align: middle;
            border-bottom: 1px solid var(--medium-gray);
            transition: background-color 0.15s ease;
        }
		
		.table tbody td strong {
    font-size: 12px;
}
.table tbody td small,
.table tbody td .text-muted {
    font-size: 10.5px !important;
}
        .table tbody tr:hover td {
            background-color: var(--primary-light);
        }
        .table tbody tr:last-child td {
            border-bottom: none;
        }

        .badge {
            border-radius: 0 !important;
            font-weight: 500;
            font-size: 11px;
            padding: 0.3em 0.55em;
            letter-spacing: 0.3px;
        }
        .badge-paid,
        .badge.bg-success {
            background-color: rgba(28, 200, 138, 0.12) !important;
            color: var(--success-green) !important;
            border: 1px solid rgba(28, 200, 138, 0.25);
        }
        .badge-unpaid,
        .badge.bg-danger {
            background-color: rgba(231, 74, 59, 0.12) !important;
            color: var(--danger-red) !important;
            border: 1px solid rgba(231, 74, 59, 0.25);
        }
        .badge-isolir {
            background-color: rgba(246, 194, 62, 0.15) !important;
            color: #b45309 !important;
            border: 1px solid rgba(246, 194, 62, 0.35);
        }
        .badge.bg-primary {
            background-color: var(--primary-light) !important;
            color: var(--primary-blue) !important;
            border: 1px solid var(--primary-soft);
        }

        .alert {
            border-radius: 0;
            font-size: 13px;
            border-width: 1px;
        }
        .alert-success {
            background-color: rgba(28, 200, 138, 0.08);
            border-color: rgba(28, 200, 138, 0.25);
            color: #16a34a;
        }
        .alert-danger {
            background-color: rgba(231, 74, 59, 0.08);
            border-color: rgba(231, 74, 59, 0.25);
            color: var(--danger-red);
        }

        .pagination {
            margin-bottom: 0;
        }
        .pagination .page-link {
            border-radius: 0 !important;
            color: var(--primary-blue);
            border: 1px solid var(--medium-gray);
            margin: 0 2px;
            font-size: 12.5px;
            padding: 0.35rem 0.65rem;
            background-color: #fff;
            transition: all 0.15s ease;
        }
        .pagination .page-link:hover {
            background-color: var(--primary-light);
            color: var(--primary-blue);
            border-color: var(--primary-blue);
        }
        .pagination .page-item.active .page-link {
            background-color: var(--primary-blue);
            border-color: var(--primary-blue);
            color: #fff;
        }
        .pagination .page-item.disabled .page-link {
            color: var(--text-muted);
            background-color: var(--light-gray);
            border-color: var(--medium-gray);
        }

        .text-muted { color: var(--text-muted) !important; }
        .small, small { font-size: 11.5px; }
        .table-container { border: none; }

        @media print {
            .no-print { display: none !important; }
        }
    </style>
</head>
<body>
    <div class="main-content">
        <div class="container-fluid">
            
            <!-- HEADER (JUDUL & BREADCRUMB) -->
            <div class="d-flex justify-content-between align-items-center mb-3 mt-2">
                <div>
                    <h1 class="h4 mb-0" style="font-size: 1.15rem; font-weight: 600; color: var(--text-color);">Daftar Pelanggan <?= $isMitra ? '- ' . htmlspecialchars($userBts) : '' ?></h1>
                    <nav aria-label="breadcrumb">
                        <ol class="breadcrumb mb-0 mt-1" style="font-size: 12px; background: transparent; padding: 0;">
                            <?php if(!$isMitra): ?>
                            <li class="breadcrumb-item"><a href="index.php" style="color: var(--primary-blue); text-decoration: none;">Dashboard</a></li>
                            <?php endif; ?>
                            <li class="breadcrumb-item active" aria-current="page" style="color: var(--text-muted);">Data Pelanggan</li>
                        </ol>
                    </nav>
                </div>
            </div>

            <div class="row mb-4">
                <div class="col-12">
                    <div class="card">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <h5 class="mb-0">
                                <i class="bi bi-credit-card me-1"></i> Daftar Pelanggan PT. Area Near Urban Netsindo (ANUNET)
                            </h5>
                            <div>
                                <span class="badge bg-primary">
                                    Periode: <?= date('d M Y', strtotime($activePeriod['tanggal_mulai'] ?? 'now')) ?> - <?= date('d M Y', strtotime($activePeriod['tanggal_akhir'] ?? 'now')) ?>
                                </span>
                            </div>
                        </div>
                        <div class="card-body">
                            <?php if (isset($success)): ?>
                                <div class="alert alert-success alert-dismissible fade show">
                                    <?= $success ?>
                                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                                </div>
                            <?php endif; ?>
                            
                            <?php if (isset($error)): ?>
                                <div class="alert alert-danger alert-dismissible fade show">
                                    <?= $error ?>
                                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                                </div>
                            <?php endif; ?>

<!-- ================================================================= -->
<!-- === FILTER BTS: SEMBUNYIKAN STATISTIK FINANSIAL UNTUK MITRA === -->
<!-- ================================================================= -->
<?php if ($isSuperadmin): ?>
<div class="row mb-4">
    <div class="col-md-4">
        <div class="summary-card" style="background: linear-gradient(135deg, #f0f9ff 0%, #e0f2fe 100%);">
            <div class="d-flex justify-content-between p-3">
                <div>
                    <h6 class="text-uppercase text-muted mb-1">Sudah Bayar</h6>
                    <h3 class="mb-0">Rp <?= (date('d') == '19') ? number_format(0, 0, ',', '.') : number_format($financialSummary['paid_total'] ?? 0, 0, ',', '.') ?></h3>
                </div>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="summary-card" style="background: linear-gradient(135deg, #fef2f2 0%, #fee2e2 100%);">
            <div class="d-flex justify-content-between p-3">
                <div>
                    <h6 class="text-uppercase text-muted mb-1">Belum Bayar</h6>
                    <h3 class="mb-0">Rp <?= (date('d') == '19') ? number_format(0, 0, ',', '.') : number_format($financialSummary['unpaid_pending'] ?? 0, 0, ',', '.') ?></h3>
                </div>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="summary-card" style="background: linear-gradient(135deg, #f0fdf4 0%, #dcfce7 100%);">
            <div class="d-flex justify-content-between p-3">
                <div>
                    <h6 class="text-uppercase text-muted mb-1">Potensi Pendapatan</h6>
                    <h3 class="mb-0">
  Rp <?= (date('d') == '19') ? number_format(0, 0, ',', '.') : number_format($financialSummary['total_revenue_potential'], 0, ',', '.') ?>
</h3>
                </div>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<div class="row mb-4">
    <div class="col-md-4">
        <div class="card stat-card">
            <div class="card-body p-4">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h6 class="text-uppercase text-muted mb-1">Total Pelanggan</h6>
                        <h3 class="mb-0"><?= $totalData ?? 0 ?></h3>
                    </div>
                    <div class="stat-icon" style="background: rgba(78, 115, 223, 0.1);">
                        <i class="bi bi-people-fill" style="color: var(--primary-blue); font-size: 1.3rem;"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card stat-card">
            <div class="card-body p-4">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h6 class="text-uppercase text-muted mb-1">Pelanggan Sudah Bayar</h6>
                        <h3 class="mb-0"><?= (date('d') == '19') ? 0 : ($financialSummary['paid_count'] ?? 0) ?></h3>
                    </div>
                    <div class="stat-icon" style="background: rgba(28, 200, 138, 0.1);">
                        <i class="bi bi-cash-coin" style="color: var(--success-green); font-size: 1.3rem;"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card stat-card">
            <div class="card-body p-4">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h6 class="text-uppercase text-muted mb-1">Pelanggan Belum Bayar</h6>
                        <h3 class="mb-0"><?= (date('d') == '19') ? 0 : ($financialSummary['unpaid_count'] ?? 0) ?></h3>
                    </div>
                    <div class="stat-icon" style="background: rgba(231, 74, 59, 0.1);">
                        <i class="bi bi-hourglass-split" style="color: var(--danger-red); font-size: 1.3rem;"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>     

                        <div class="row mb-3">
                            <div class="col-12">
                                <div class="card">
<div class="card-header d-flex justify-content-between align-items-center">
    <div class="btn-group no-print">
        <a href="?action=export_excel&<?= http_build_query(array_merge($_GET, ['page' => 1, 'per_page' => $perPage])) ?>" class="btn btn-success btn-sm">
            <i class="bi bi-file-excel"></i> Export Excel
        </a>
        <a href="print_unpaid_invoices.php" class="btn btn-info btn-sm" id="" target="_blank">
            <i class="bi bi-printer"></i> Print Unpaid Invoice
        </a>
    </div>
    <a href="customer_add.php" class="btn btn-outline-success btn-sm">
        <i class="bi bi-person-plus"></i> Tambah Pelanggan
    </a>
</div>
                                    <div class="card-body">
                                        <form method="get" class="row g-3">
                                            <div class="col-md-2">
                                                <input type="text" name="search" class="form-control form-control-sm" placeholder="Cari nama/paket/desa..." value="<?= htmlspecialchars($search_term ?? '') ?>">
                                            </div>
                                            <div class="col-md-2">
                                                <select name="bts" class="form-select form-select-sm" <?= $isMitra ? 'disabled' : '' ?>>
                                                    <option value="">Semua BTS</option>
                                                    <?php foreach (($bts_list ?? []) as $bts): ?>
                                                        <option value="<?= htmlspecialchars($bts) ?>" <?= ($selected_bts ?? '') == $bts ? 'selected' : '' ?>>
                                                            <?= htmlspecialchars($bts) ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                                <?php if($isMitra): ?>
                                                    <input type="hidden" name="bts" value="<?= htmlspecialchars($userBts) ?>">
                                                <?php endif; ?>
                                            </div>
                                            <div class="col-md-2">
                                                <select name="desa" class="form-select form-select-sm">
                                                    <option value="">Semua Desa</option>
                                                    <?php foreach (($desa_list_filter ?? []) as $desa): ?>
                                                        <option value="<?= htmlspecialchars($desa) ?>" <?= ($selected_desa ?? '') == $desa ? 'selected' : '' ?>>
                                                            <?= htmlspecialchars($desa) ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </div>
                                            <div class="col-md-2">
                                                <select name="status" class="form-select form-select-sm">
                                                    <option value="">Semua Status</option>
                                                    <option value="paid" <?= ($selected_status ?? '') == 'paid' ? 'selected' : '' ?>>Sudah Bayar</option>
                                                    <option value="unpaid" <?= ($selected_status ?? '') == 'unpaid' ? 'selected' : '' ?>>Belum Bayar</option>
                                                </select>
                                            </div>
                                            <div class="col-md-2">
                                                <select name="per_page" class="form-select form-select-sm" onchange="this.form.submit()">
                                                    <?php foreach (($allowedPerPage ?? [10, 25, 50, 100]) as $value): ?>
                                                        <option value="<?= $value ?>" <?= ($perPage ?? 10) == $value ? 'selected' : '' ?>>
                                                            <?= $value ?> / halaman
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </div>
                                            <div class="col-md-1">
                                                <button type="submit" class="btn btn-primary btn-sm w-100">
                                                    <i class="bi bi-funnel"></i> Filter
                                                </button>
                                            </div>
                                            <div class="col-md-1">
                                                <a href="?" class="btn btn-outline-secondary btn-sm w-100">
                                                    <i class="bi bi-arrow-counterclockwise"></i> Reset
                                                </a>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-12">
                                <div class="card">
                                    <div class="card-header">
                                        <h6 class="mb-0">Daftar Pelanggan</h6>
                                    </div>
                                    <div class="card-body">
                                        <div class="table-responsive">
                                            <table class="table table-sm table-hover resizable-table">
                                                <thead class="table-light">
                                                    <tr>
                                                        <th width="30" class="no-print">
                                                            <input type="checkbox" id="selectAllCheckboxes">
                                                        </th>
                                                        <th width="3%">#</th>
                                                        <th width="25%">Nama Pelanggan</th>
                                                        <th width="15%">Paket</th>
                                                        <th width="10%">Desa</th>
                                                        <th width="10%">BTS</th>
                                                        <th width="12%">Tanggal Aktif</th>
                                                        <th width="10%" class="text-end">Tagihan</th>
                                                        <th width="10%">Status</th>
                                                        <th width="15%" class="no-print">Aksi</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <?php if (empty($customers)): ?>
                                                        <tr>
                                                            <td colspan="10" class="text-center py-4">Tidak ada data pelanggan</td>
                                                        </tr>
                                                    <?php else: ?>
                                                        <?php foreach ($customers as $index => $cust): ?>
                                                            <?php  
                                                                $rowNum = ($offset ?? 0) + $index + 1;
                                                                $invoice = calculateInvoiceAmount($cust, $activePeriod ?? []);
                                                                $desa_display = !empty($cust['desa']) ? htmlspecialchars($cust['desa']) : '-';
                                                            ?>
                                                            <tr>
                                                                <td class="no-print">
                                                                    <input type="checkbox" name="selected_customers[]" value="<?= $cust['id'] ?>" class="customer-checkbox">
                                                                </td>
                                                                <td><?= $rowNum ?></td>
                                                                <td>
                                                                    <strong><?= htmlspecialchars($cust['nama']) ?></strong>
                                                                    <?php if (!empty($cust['alamat'])): ?>
                                                                        <br>
                                                                        <small class="text-muted"><?= htmlspecialchars($cust['alamat']) ?></small>
                                                                    <?php endif; ?>
                                                                    <?php if (!empty($cust['no_telp'])): ?>
                                                                        <br>
                                                                        <small class="text-muted">📞 <?= htmlspecialchars($cust['no_telp']) ?></small>
                                                                    <?php endif; ?>
                                                                    <?php if ($cust['status_isolir'] == 1): ?>
                                                                        <br>
                                                                        <span class="badge badge-isolir">ISOLIR</span>
                                                                    <?php endif; ?>
                                                                </td>
                                                                <td>
                                                                    <?= htmlspecialchars($cust['paket_internet']) ?>
                                                                    <br>
                                                                    <small class="text-muted">Rp <?= number_format($cust['harga'] ?? 0, 0, ',', '.') ?></small>
                                                                </td>
                                                                <td><?= $desa_display ?></td>
                                                                <td><?= htmlspecialchars($cust['bts'] ?? '-') ?></td>
                                                                <td>
                                                                    <?= date('d/m/Y', strtotime($cust['aktif_tanggal'] ?? 'now')) ?>
                                                                    <br><small class="text-muted">Expired: <?= date('d/m/Y', strtotime($cust['expired_tanggal'] ?? 'now')) ?></small>
                                                                </td>
                                                                <td class="text-end">
                                                                    <strong>Rp <?= number_format($invoice['amount'] ?? 0, 0, ',', '.') ?></strong>
                                                                    <div class="text-muted"><?= $invoice['description'] ?? '' ?></div>
                                                                </td>
                                                                <td>
                                                                    <span class="badge <?= ($cust['status_pembayaran'] ?? '') == 'Sudah Bayar' ? 'badge-paid' : 'badge-unpaid' ?>">
                                                                        <?= $cust['status_pembayaran'] ?? 'Belum Ada Status' ?>
                                                                    </span>
                                                                    <?php if (($cust['status_pembayaran'] ?? '') == 'Sudah Bayar' && !empty($cust['tanggal_bayar'])): ?>
                                                                        <div class="text-muted"><?= date('d/m/Y', strtotime($cust['tanggal_bayar'])) ?></div>
                                                                    <?php endif; ?>
                                                                </td>
                                                                <td class="no-print">
                                                                    <div class="btn-group btn-group-sm">
                                                                        <a href="customer_detail.php?id=<?= $cust['id'] ?>" class="btn btn-outline-primary" title="Detail">
                                                                            <i class="bi bi-eye"></i>
                                                                        </a>
                                                                        <a href="customer_edit.php?id=<?= $cust['id'] ?>" class="btn btn-outline-warning" title="Edit Pelanggan">
                                                                            <i class="bi bi-pencil"></i>
                                                                        </a>
                                                                        <a href="print_invoice.php?id=<?= $cust['id'] ?>" class="btn btn-outline-secondary" title="Print Invoice" target="_blank">
                                                                            <i class="bi bi-printer"></i>
                                                                        </a>
                                                                        <?php if ($cust['status_pembayaran'] != 'Sudah Bayar') : ?>
                                                                            <a href="payment.php?customer_id=<?= $cust['id'] ?>" class="btn btn-outline-success" title="Bayar">
                                                                                <i class="bi bi-cash"></i>
                                                                            </a>
                                                                        <?php else: ?>
                                                                            <?php if ($isSuperadmin): ?>
                                                                                <a href="?action=anulir_pembayaran&id=<?= $cust['id'] ?>" class="btn btn-outline-danger" title="Anulir" onclick="return confirm('Yakin anulir pembayaran ini?')">
                                                                                    <i class="bi bi-x-circle"></i>
                                                                                </a>
                                                                            <?php else : ?>
                                                                                <span class="btn btn-outline-danger disabled" title="Anulir (Akses Dibatasi)">
                                                                                    <i class="bi bi-x-circle"></i>
                                                                                </span>
                                                                            <?php endif; ?>
                                                                        <?php endif; ?>
                                                                        <a href="customer_delete.php?id=<?= $cust['id'] ?>" class="btn btn-outline-danger" title="Hapus" onclick="return confirm('Yakin hapus pelanggan ini?')">
                                                                            <i class="bi bi-trash"></i>
                                                                        </a>
                                                                    </div>
                                                                </td>
                                                            </tr>
                                                        <?php endforeach; ?>
                                                    <?php endif; ?>
                                                </tbody>
                                            </table>
                                        </div>

                                        <div class="d-flex justify-content-between align-items-center mt-3">
                                            <div class="small text-muted">
                                                Menampilkan <?= ($offset ?? 0) + 1 ?> sampai <?= min(($offset ?? 0) + ($perPage ?? 0), ($totalData ?? 0)) ?> dari <?= $totalData ?? 0 ?> entri
                                            </div>
                                            
                                            <?php if (($totalPages ?? 0) > 1): ?>
                                                <nav aria-label="Page navigation">
                                                    <ul class="pagination pagination-sm">
                                                        <li class="page-item <?= ($page ?? 1) <= 1 ? 'disabled' : '' ?>">
                                                            <a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => 1])) ?>">
                                                                <i class="bi bi-chevron-double-left"></i>
                                                            </a>
                                                        </li>
                                                        <li class="page-item <?= ($page ?? 1) <= 1 ? 'disabled' : '' ?>">
                                                            <a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => ($page ?? 1) - 1])) ?>">
                                                                <i class="bi bi-chevron-left"></i>
                                                            </a>
                                                        </li>
                                                        
                                                        <?php for ($i = max(1, ($page ?? 1) - 2); $i <= min(($page ?? 1) + 2, $totalPages); $i++): ?>
                                                            <li class="page-item <?= $i == ($page ?? 1) ? 'active' : '' ?>">
                                                                <a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => $i])) ?>"><?= $i ?></a>
                                                            </li>
                                                        <?php endfor; ?>
                                                        
                                                        <li class="page-item <?= ($page ?? 1) >= ($totalPages ?? 0) ? 'disabled' : '' ?>">
                                                            <a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => ($page ?? 1) + 1])) ?>">
                                                                <i class="bi bi-chevron-right"></i>
                                                            </a>
                                                        </li>
                                                        <li class="page-item <?= ($page ?? 1) >= ($totalPages ?? 0) ? 'disabled' : '' ?>">
                                                            <a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => $totalPages ?? 0])) ?>">
                                                                <i class="bi bi-chevron-double-right"></i>
                                                            </a>
                                                        </li>
                                                    </ul>
                                                </nav>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Auto close alerts after 5 seconds
        setTimeout(() => {
            document.querySelectorAll('.alert').forEach(alert => {
                let bsAlert = new bootstrap.Alert(alert);
                bsAlert.close();
            });
        }, 5000);

        // Handle select all checkbox
        document.getElementById('selectAllCheckboxes').addEventListener('change', function() {
            document.querySelectorAll('.customer-checkbox').forEach(checkbox => {
                checkbox.checked = this.checked;
            });
        });
    </script>
</body>
</html>
<?php // Memuat footer dan membersihkan output buffer
define('APP_ROOT', __DIR__);
include APP_ROOT . '/application/views/templates/footer.php';
ob_end_flush();
?>
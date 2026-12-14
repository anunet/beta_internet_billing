<?php
session_start();
ob_start();
require_once 'auth_middleware.php';
require_login();

// =================================================================
// PERBAIKAN: Ambil role dari $_SESSION['user']['role'] (sesuai login.php)
// =================================================================
$currentUserRole = strtolower(trim($_SESSION['user']['role'] ?? $_SESSION['user_role'] ?? ''));
$isSuperadmin = ($currentUserRole === 'superadmin');
$isSupervisor = ($currentUserRole === 'supervisor');
$isMitra      = ($currentUserRole === 'mitra');

// Ambil data BTS user dari session
$userBts = $_SESSION['user']['bts'] ?? null;

// =================================================================
// PROTEKSI: Mitra dilarang keras masuk ke Dashboard
// =================================================================
if ($isMitra) {
    header("Location: customer_list.php");
    exit();
}

ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/application/config/Database.php';
require_once __DIR__ . '/application/views/templates/sidebar.php';

$pdo_connection = connect_db();

// ==== BASE URL otomatis ====
$scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
$baseUrl   = rtrim($scriptDir, '/');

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
        $periodId  = $year . str_pad($month, 2, '0', STR_PAD_LEFT);
        $startDate = "$year-$month-20";
        $endDate   = date('Y-m-19', strtotime("+1 month", strtotime($startDate)));

        $check = $this->pdo_conn->prepare("SELECT COUNT(*) FROM table_periode_pembayaran WHERE id = ?");
        $check->execute([$periodId]);

        if ($check->fetchColumn() > 0) return false;

        try {
            $stmt = $this->pdo_conn->prepare(
                "INSERT INTO table_periode_pembayaran (id, tanggal_mulai, tanggal_akhir)
                 VALUES (?, ?, ?)");
            $stmt->bindParam(1, $periodId);
            $stmt->bindParam(2, $startDate);
            $stmt->bindParam(3, $endDate);
            return $stmt->execute();
        } catch (PDOException $e) {
            error_log("Error creating period: " . $e->getMessage());
            return false;
        }
    }

    public function checkAndCreateNewPeriod() {
        $current = $this->getCurrentPeriod();
        $today   = new DateTime();

        if (!$current || $today > new DateTime($current['tanggal_akhir'])) {
            $year  = $today->format('Y');
            $month = $today->format('m');

            if ($today->format('d') < 20) {
                $date  = $today->modify('-1 month');
                $year  = $date->format('Y');
                $month = $date->format('m');
            }

            $created = $this->createPeriod($year, $month);
            if ($created) {
                $this->pdo_conn->exec("UPDATE table_pelanggan SET status_pembayaran = 'Bayar'");
            }
            return $this->getCurrentPeriod();
        }
        return $current;
    }
}

function getPaymentStatistics($pdo, $activePeriod) {
    $stats = [
        'unpaid'   => ['count' => 0, 'total' => 0, 'percentage' => 0],
        'cash'     => ['count' => 0, 'total' => 0, 'percentage' => 0],
        'transfer' => ['count' => 0, 'total' => 0, 'percentage' => 0],
        'counter'  => ['count' => 0, 'total' => 0, 'percentage' => 0],
    ];

    try {
        $stmtTotal  = $pdo->query("SELECT SUM(harga) as total FROM table_pelanggan");
        $totalAll   = $stmtTotal->fetch(PDO::FETCH_ASSOC);
        $grandTotal = floatval($totalAll['total']);

        $stmtUnpaid = $pdo->query("SELECT SUM(harga) as total, COUNT(*) as count 
                                   FROM table_pelanggan 
                                   WHERE status_pembayaran != 'Sudah Bayar' OR status_pembayaran IS NULL");
        $u = $stmtUnpaid->fetch(PDO::FETCH_ASSOC);
        $stats['unpaid']['total'] = floatval($u['total']);
        $stats['unpaid']['count'] = intval($u['count']);

        $stmtCash = $pdo->query("SELECT SUM(harga) as total, COUNT(*) as count 
                                 FROM table_pelanggan 
                                 WHERE status_pembayaran = 'Sudah Bayar' 
                                   AND (metode_pembayaran = 'cash' OR metode_pembayaran = 'tunai' OR metode_pembayaran = 'Cash' OR metode_pembayaran = 'Tunai')");
        $c = $stmtCash->fetch(PDO::FETCH_ASSOC);
        $stats['cash']['total'] = floatval($c['total']);
        $stats['cash']['count'] = intval($c['count']);

        $stmtTransfer = $pdo->query("SELECT SUM(harga) as total, COUNT(*) as count 
                                     FROM table_pelanggan 
                                     WHERE status_pembayaran = 'Sudah Bayar' 
                                       AND (metode_pembayaran = 'transfer' OR metode_pembayaran = 'tf' OR metode_pembayaran = 'Transfer')");
        $t = $stmtTransfer->fetch(PDO::FETCH_ASSOC);
        $stats['transfer']['total'] = floatval($t['total']);
        $stats['transfer']['count'] = intval($t['count']);

        $stmtCounter = $pdo->query("SELECT SUM(harga) as total, COUNT(*) as count 
                                    FROM table_pelanggan 
                                    WHERE status_pembayaran = 'Sudah Bayar' 
                                      AND (metode_pembayaran = 'counter' OR metode_pembayaran = 'bayar ke counter' OR metode_pembayaran = 'Counter')");
        $k = $stmtCounter->fetch(PDO::FETCH_ASSOC);
        $stats['counter']['total'] = floatval($k['total']);
        $stats['counter']['count'] = intval($k['count']);

        if ($grandTotal > 0) {
            $stats['unpaid']['percentage']   = round(($stats['unpaid']['total']   / $grandTotal) * 100, 1);
            $stats['cash']['percentage']     = round(($stats['cash']['total']     / $grandTotal) * 100, 1);
            $stats['transfer']['percentage'] = round(($stats['transfer']['total'] / $grandTotal) * 100, 1);
            $stats['counter']['percentage']  = round(($stats['counter']['total']  / $grandTotal) * 100, 1);
        }
    } catch (PDOException $e) {
        error_log("Error getting payment statistics: " . $e->getMessage());
    }
    return $stats;
}

$periodeModel = new PeriodeModel($pdo_connection);
$activePeriod = $periodeModel->checkAndCreateNewPeriod();
$paymentStats = getPaymentStatistics($pdo_connection, $activePeriod);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        .stat-card {
            transition: all 0.3s ease;
            border-radius: 12px;
            overflow: hidden;
            cursor: pointer;
        }
        .stat-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 25px rgba(0,0,0,0.1);
        }
        .stat-icon {
            width: 55px; height: 55px;
            display: flex; align-items: center; justify-content: center;
            border-radius: 12px;
        }
        .percentage-value { font-size: 2rem; font-weight: 700; }
        .progress { height: 10px; border-radius: 5px; }
        .progress-bar-unpaid   { background-color: #ef4444; }
        .progress-bar-cash     { background-color: #10b981; }
        .progress-bar-transfer { background-color: #3b82f6; }
        .progress-bar-counter  { background-color: #f59e0b; }
    </style>
</head>
<body>

<div class="main-content">
    <div class="container-fluid">

        <?php if ($isSuperadmin): ?>
        <div class="row mb-4">
            <div class="col-12">
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0">
                            <i class="bi bi-pie-chart-fill me-2"></i> Statistik Pembayaran
                        </h5>
                    </div>
                    <div class="card-body">
                        <div class="row align-items-stretch">

                            <div class="col-12 col-sm-6 col-md-3 mb-3">
                                <div class="stat-card p-3 h-100" style="background: linear-gradient(135deg, #fef2f2 0%, #fee2e2 100%);">
                                    <div class="d-flex justify-content-between align-items-start mb-2">
                                        <div>
                                            <h6 class="text-muted mb-1" style="font-size: 0.9rem;">BELUM BAYAR</h6>
                                            <span class="percentage-value" style="color: #ef4444;"><?= $paymentStats['unpaid']['percentage'] ?>%</span>
                                        </div>
                                        <div class="stat-icon" style="background: rgba(239, 68, 68, 0.2);">
                                            <i class="bi bi-hourglass-split" style="color: #ef4444; font-size: 1.8rem;"></i>
                                        </div>
                                    </div>
                                    <div class="progress mb-2">
                                        <div class="progress-bar progress-bar-unpaid" role="progressbar" style="width: <?= $paymentStats['unpaid']['percentage'] ?>%"></div>
                                    </div>
                                    <div class="d-flex justify-content-between">
                                        <small><i class="bi bi-person me-1"></i> <?= $paymentStats['unpaid']['count'] ?> Pelanggan</small>
                                        <small><i class="bi bi-cash me-1"></i> Rp <?= number_format($paymentStats['unpaid']['total'], 0, ',', '.') ?></small>
                                    </div>
                                </div>
                            </div>

                            <div class="col-12 col-sm-6 col-md-3 mb-3">
                                <div class="stat-card p-3 h-100" style="background: linear-gradient(135deg, #ecfdf5 0%, #d1fae5 100%);">
                                    <div class="d-flex justify-content-between align-items-start mb-2">
                                        <div>
                                            <h6 class="text-muted mb-1" style="font-size: 0.9rem;">TUNAI / CASH</h6>
                                            <span class="percentage-value" style="color: #10b981;"><?= $paymentStats['cash']['percentage'] ?>%</span>
                                        </div>
                                        <div class="stat-icon" style="background: rgba(16, 185, 129, 0.2);">
                                            <i class="bi bi-cash-stack" style="color: #10b981; font-size: 1.8rem;"></i>
                                        </div>
                                    </div>
                                    <div class="progress mb-2">
                                        <div class="progress-bar progress-bar-cash" role="progressbar" style="width: <?= $paymentStats['cash']['percentage'] ?>%"></div>
                                    </div>
                                    <div class="d-flex justify-content-between">
                                        <small><i class="bi bi-person me-1"></i> <?= $paymentStats['cash']['count'] ?> Pelanggan</small>
                                        <small><i class="bi bi-cash me-1"></i> Rp <?= number_format($paymentStats['cash']['total'], 0, ',', '.') ?></small>
                                    </div>
                                </div>
                            </div>

                            <div class="col-12 col-sm-6 col-md-3 mb-3">
                                <div class="stat-card p-3 h-100" style="background: linear-gradient(135deg, #eff6ff 0%, #dbeafe 100%);">
                                    <div class="d-flex justify-content-between align-items-start mb-2">
                                        <div>
                                            <h6 class="text-muted mb-1" style="font-size: 0.9rem;">TRANSFER</h6>
                                            <span class="percentage-value" style="color: #3b82f6;"><?= $paymentStats['transfer']['percentage'] ?>%</span>
                                        </div>
                                        <div class="stat-icon" style="background: rgba(59, 130, 246, 0.2);">
                                            <i class="bi bi-bank2" style="color: #3b82f6; font-size: 1.8rem;"></i>
                                        </div>
                                    </div>
                                    <div class="progress mb-2">
                                        <div class="progress-bar progress-bar-transfer" role="progressbar" style="width: <?= $paymentStats['transfer']['percentage'] ?>%"></div>
                                    </div>
                                    <div class="d-flex justify-content-between">
                                        <small><i class="bi bi-person me-1"></i> <?= $paymentStats['transfer']['count'] ?> Pelanggan</small>
                                        <small><i class="bi bi-cash me-1"></i> Rp <?= number_format($paymentStats['transfer']['total'], 0, ',', '.') ?></small>
                                    </div>
                                </div>
                            </div>

                            <div class="col-12 col-sm-6 col-md-3 mb-3">
                                <div class="stat-card p-3 h-100" style="background: linear-gradient(135deg, #fffbeb 0%, #fef3c7 100%);">
                                    <div class="d-flex justify-content-between align-items-start mb-2">
                                        <div>
                                            <h6 class="text-muted mb-1" style="font-size: 0.9rem;">BAYAR KE COUNTER</h6>
                                            <span class="percentage-value" style="color: #f59e0b;"><?= $paymentStats['counter']['percentage'] ?>%</span>
                                        </div>
                                        <div class="stat-icon" style="background: rgba(245, 158, 11, 0.2);">
                                            <i class="bi bi-shop" style="color: #f59e0b; font-size: 1.8rem;"></i>
                                        </div>
                                    </div>
                                    <div class="progress mb-2">
                                        <div class="progress-bar progress-bar-counter" role="progressbar" style="width: <?= $paymentStats['counter']['percentage'] ?>%"></div>
                                    </div>
                                    <div class="d-flex justify-content-between">
                                        <small><i class="bi bi-person me-1"></i> <?= $paymentStats['counter']['count'] ?> Pelanggan</small>
                                        <small><i class="bi bi-cash me-1"></i> Rp <?= number_format($paymentStats['counter']['total'], 0, ',', '.') ?></small>
                                    </div>
                                </div>
                            </div>

                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <div class="row mb-4">
            <div class="col-12">
                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h5 class="mb-0"><i class="bi bi-router me-2"></i> Status BTS</h5>
                        <div>
                            <span class="badge bg-secondary me-2" id="lastUpdate">-</span>
                            <button id="refreshRouter" class="btn btn-sm btn-outline-primary">
                                <i class="bi bi-arrow-clockwise"></i> Refresh
                            </button>
                        </div>
                    </div>
                    <div class="card-body">
                        <div id="routerStatus" class="row g-2">
                            <div class="col-12 text-center py-3">
                                <div class="spinner-border text-primary" role="status"></div>
                                <p class="mt-2">Memuat status BTS...</p>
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
const BASE_URL = <?= json_encode($baseUrl) ?>;

$(document).ready(function () {
    let btsLoading = false;

    function loadRouterStatus() {
        if (btsLoading) return;
        btsLoading = true;

        $('#routerStatus').html(`
            <div class="col-12 text-center py-3">
                <div class="spinner-border text-primary" role="status"></div>
                <p class="mt-2">Memuat status BTS...</p>
            </div>
        `);

        $.ajax({
            url: BASE_URL + '/MikrotikClient.php?t=' + Date.now(),
            type: 'GET',
            dataType: 'json',
            timeout: 8000,
            success: function (data) {
                let html = '';
                let online = 0;
                let total = Object.keys(data).length;

                for (let name in data) {
                    if (data[name].online) online++;
                    let status = data[name].online ? 'success' : 'danger';
                    let icon   = data[name].online ? 'check-circle-fill' : 'x-circle-fill';
                    let text   = data[name].online ? 'Online' : 'Offline';
                    let lat    = data[name].latency ? ` <small>(${data[name].latency}ms)</small>` : '';

                    html += `
                        <div class="col-6 col-md-3 col-xl-2">
                            <div class="card h-100 border-${status}">
                                <div class="card-body text-center py-2">
                                    <i class="bi bi-${icon} fs-3 text-${status}"></i>
                                    <h6 class="mt-1 mb-0">${name}</h6>
                                    <span class="badge bg-${status}">${text}${lat}</span>
                                    <small class="d-block text-muted mt-1">${data[name].ip}:${data[name].port}</small>
                                </div>
                            </div>
                        </div>
                    `;
                }

                let summary = `
                    <div class="col-12 mb-2">
                        <div class="alert alert-info py-1 px-3 mb-0">
                            <i class="bi bi-info-circle me-2"></i>
                            Total: ${total} BTS |
                            <span class="text-success">✅ Online: ${online}</span> |
                            <span class="text-danger">❌ Offline: ${total - online}</span>
                        </div>
                    </div>
                `;

                $('#routerStatus').html(summary + html);
                $('#lastUpdate').text('Last update: ' + new Date().toLocaleTimeString());
            },
            error: function (xhr, status, err) {
                $('#routerStatus').html(`
                    <div class="col-12 text-center py-3 text-danger">
                        <i class="bi bi-exclamation-triangle-fill fs-1"></i>
                        <p class="mt-2">Gagal memuat status BTS (${status})</p>
                        <small class="text-muted d-block mb-2">URL: ${BASE_URL}/MikrotikClient.php — HTTP ${xhr.status} ${xhr.statusText}</small>
                        <button class="btn btn-sm btn-outline-danger" onclick="loadRouterStatus()">
                            <i class="bi bi-arrow-clockwise"></i> Coba Lagi
                        </button>
                    </div>
                `);
            },
            complete: function () {
                btsLoading = false;
            }
        });
    }

    loadRouterStatus();

    $('#refreshRouter').click(function () {
        btsLoading = false;
        loadRouterStatus();
    });

    setInterval(loadRouterStatus, 60000);
});
</script>

</body>
</html>

<?php
define('APP_ROOT', __DIR__);
include APP_ROOT . '/application/views/templates/footer.php';
ob_end_flush();
?>
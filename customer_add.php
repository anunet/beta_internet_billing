<?php
// customer_add.php - Tambah Pelanggan Baru

session_start();
ob_start();

ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/application/libraries/RouterosAPI.php';
require_once __DIR__ . '/MikrotikClient.php';
require_once __DIR__ . '/application/config/Database.php';
require_once __DIR__ . '/application/views/templates/sidebar.php';

define('STATUS_AKTIF',    'Aktif');
define('STATUS_NONAKTIF', 'Nonaktif');

$currentUserRole = $_SESSION['user']['role'] ?? $_SESSION['user_role'] ?? '';
$isSuperadmin = (strtolower(trim($currentUserRole)) === 'superadmin');
$isSupervisor = (strtolower(trim($currentUserRole)) === 'supervisor');
$isMitra      = (strtolower(trim($currentUserRole)) === 'mitra');
$userBts      = $_SESSION['user']['bts'] ?? null;

if ($isMitra && empty($userBts)) {
    die("Error: BTS Anda belum diatur. Hubungi Superadmin.");
}

$pdo_connection = connect_db();
$message          = '';
$profiles         = [];
$paket_internets  = [];
$btsErrors        = [];
$odp_error        = '';

function getRouterList() {
    return function_exists('mikrotik_router_list') ? mikrotik_router_list() : [];
}

/**
 * Dapatkan daftar BTS (tanpa harus connect ke semua).
 * - Mitra: hanya BTS-nya sendiri
 * - Superadmin/Supervisor: semua BTS
 */
function getAvailableBTS() {
    global $isMitra, $userBts;
    $all = getRouterList();
    if (empty($all)) return [];
    if ($isMitra && !empty($userBts)) {
        return isset($all[$userBts]) ? [$userBts => $all[$userBts]] : [];
    }
    return $all;
}

/**
 * Connect ke SATU BTS saja (yang dipilih).
 * Mengembalikan ['api' => object|null, 'info' => array|null, 'error' => string|null]
 */
function connectToSingleBTS($label) {
    $routers = getRouterList();
    if (!isset($routers[$label])) {
        return ['api' => null, 'info' => null, 'error' => "BTS '$label' tidak ada di konfigurasi."];
    }
    if (!function_exists('mikrotik_connect')) {
        return ['api' => null, 'info' => null, 'error' => "Fungsi mikrotik_connect tidak tersedia."];
    }
    $cfg = $routers[$label];
    try {
        $api = mikrotik_connect($label);
        if (!$api || !$api->connected) {
            throw new Exception("Gagal terhubung ke router.");
        }
        $test = $api->comm('/system/identity/print');
        $identity = (!empty($test) && isset($test[0]['name'])) ? $test[0]['name'] : $label;
        return [
            'api'  => $api,
            'info' => [
                'host'     => $cfg['host'],
                'port'     => $cfg['port'],
                'identity' => $identity,
            ],
            'error' => null
        ];
    } catch (Exception $e) {
        return ['api' => null, 'info' => null, 'error' => $e->getMessage()];
    }
}

function getPPPoEProfilesFromBTS($api) {
    $profiles = [];
    if (!$api) return $profiles;
    try {
        $results = $api->comm('/ppp/profile/print');
        foreach ($results as $p) {
            if (isset($p['name'])) $profiles[] = $p;
        }
    } catch (Exception $e) {
        error_log("Get profiles error: " . $e->getMessage());
    }
    return $profiles;
}

function getInternetPackages($pdo) {
    try {
        $stmt = $pdo->query("SELECT * FROM table_paket");
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("Get packages error: " . $e->getMessage());
        return [];
    }
}

function getOdpOptions($pdo, &$odp_error) {
    $options = []; $odp_error = '';
    if (!$pdo) { $odp_error = "Database tidak tersedia."; return $options; }
    try {
        $sql = "SELECT o.id, o.nama_odp,
                       COALESCE(o.kapasitas_port, 0) AS kapasitas_port,
                       (SELECT COUNT(*) FROM table_pelanggan p
                        WHERE p.odp_id = o.id AND p.status_aktif = ?) AS terpakai
                FROM odp o ORDER BY o.nama_odp ASC";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([STATUS_AKTIF]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (empty($rows)) { $odp_error = "Tabel odp kosong."; return $options; }
        foreach ($rows as $row) {
            $id = $row['id']; $nama = $row['nama_odp'];
            $kapasitas = (int)$row['kapasitas_port'];
            $terpakai  = (int)$row['terpakai'];
            $sisa      = $kapasitas - $terpakai;
            $label = $sisa > 0 
                ? "$nama (Sisa: $sisa/$kapasitas)" 
                : "$nama (PENUH: $terpakai/$kapasitas)";
            $options[$id] = ['label' => $label, 'penuh' => ($sisa <= 0)];
        }
    } catch (PDOException $e) {
        $odp_error = "Query ODP gagal: " . $e->getMessage();
    }
    return $options;
}

function checkOdpAvailable($pdo, $odp_id) {
    try {
        $stmt = $pdo->prepare(
            "SELECT o.kapasitas_port,
                    (SELECT COUNT(*) FROM table_pelanggan p
                     WHERE p.odp_id = o.id AND p.status_aktif = ?) AS terpakai
             FROM odp o WHERE o.id = ?"
        );
        $stmt->execute([STATUS_AKTIF, $odp_id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) return ['ok' => false, 'msg' => "ODP tidak ditemukan."];
        $sisa = (int)$row['kapasitas_port'] - (int)$row['terpakai'];
        if ($sisa <= 0) return ['ok' => false, 'msg' => "ODP sudah PENUH."];
        return ['ok' => true];
    } catch (PDOException $e) {
        return ['ok' => false, 'msg' => "Error ODP: " . $e->getMessage()];
    }
}

/**
 * Tambah PPPoE ke SATU router tertentu saja.
 */
function addPPPoEUserToRouter($api, $username, $password, $profile) {
    if (!$api) return ['success' => false, 'message' => "Tidak terhubung ke router."];
    try {
        $existing = $api->comm('/ppp/secret/print', ['?name' => $username]);
        if (count($existing) > 0) {
            return ['success' => false, 'message' => "User '$username' sudah ada di router ini."];
        }
        $api->comm('/ppp/secret/add', [
            'name' => $username,
            'password' => $password,
            'service' => 'pppoe',
            'profile' => $profile,
        ]);
        return ['success' => true, 'message' => "User PPPoE berhasil dibuat di router BTS."];
    } catch (Exception $e) {
        return ['success' => false, 'message' => "Gagal membuat PPPoE: " . $e->getMessage()];
    }
}

// ==== Tentukan BTS yang akan dipakai ====
$availableBTS = getAvailableBTS();

if ($isMitra && !empty($userBts)) {
    $selectedBTS = $userBts;
} elseif (isset($_POST['bts']) && $_POST['bts'] !== '') {
    $selectedBTS = $_POST['bts'];
} elseif (isset($_GET['bts']) && $_GET['bts'] !== '') {
    $selectedBTS = $_GET['bts'];
} elseif (!empty($availableBTS)) {
    $selectedBTS = array_key_first($availableBTS);
} else {
    $selectedBTS = '';
}

// Validasi: BTS yang dipilih harus ada di availableBTS
if (!empty($selectedBTS) && !isset($availableBTS[$selectedBTS])) {
    $selectedBTS = '';
}

// ==== CONNECT KE SATU BTS SAJA ====
$conn = null;
$btsInfo = null;
$routerApi = null;
$connectedBTS = []; // Untuk kompatibilitas tampilan info

if (!empty($selectedBTS)) {
    $conn = connectToSingleBTS($selectedBTS);
    if ($conn['error']) {
        $btsErrors[$selectedBTS] = $conn['error'];
        $message = "<div class='alert alert-danger'>⚠️ Tidak dapat terhubung ke BTS <strong>"
                 . htmlspecialchars($selectedBTS) . "</strong>: "
                 . htmlspecialchars($conn['error']) . "</div>";
    } else {
        $routerApi = $conn['api'];
        $btsInfo   = $conn['info'];
        $connectedBTS[$selectedBTS] = $btsInfo;
        $profiles = getPPPoEProfilesFromBTS($routerApi);
    }
}

$paket_internets = getInternetPackages($pdo_connection);
$odp_options = getOdpOptions($pdo_connection, $odp_error);

$desa_list = [
    '' => '-- Pilih Desa --',
    'KABANDUNGAN' => 'KABANDUNGAN', 'TUGUBANDUNG' => 'TUGUBANDUNG',
    'CIANAGA' => 'CIANAGA', 'MEKARJAYA' => 'MEKARJAYA',
    'CIPEUTEUY' => 'CIPEUTEUY', 'CIHAMERANG' => 'CIHAMERANG',
    'CIBADAK' => 'CIBADAK', 'ONGKRAK' => 'ONGKRAK', 'LW-DATAR' => 'LW-DATAR',
];

// ==== Proses Submit ====
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $required = ['nama','no_telp','alamat','paket_internet','username','password','profile','aktif_tanggal','expired_tanggal','harga'];
    $validation_error = false;
    foreach ($required as $field) {
        if (empty($_POST[$field])) {
            $message = "<div class='alert alert-danger'>Field <strong>$field</strong> wajib diisi.</div>";
            $validation_error = true; break;
        }
    }
    if (!$validation_error) {
        // Paksa BTS
        if ($isMitra) {
            $bts = $userBts;
        } else {
            $bts = $_POST['bts'];
            if (!isset($availableBTS[$bts])) {
                $message = "<div class='alert alert-danger'>BTS tidak valid.</div>";
                $validation_error = true;
            }
        }

        if (!$validation_error && empty($routerApi)) {
            $message = "<div class='alert alert-danger'>Router BTS <strong>"
                     . htmlspecialchars($bts) . "</strong> tidak terhubung.</div>";
            $validation_error = true;
        }

        if (!$validation_error) {
            $nama            = $_POST['nama'];
            $no_telp         = $_POST['no_telp'];
            $alamat          = $_POST['alamat'];
            $desa            = !empty($_POST['desa']) ? $_POST['desa'] : null;
            $paket_internet  = $_POST['paket_internet'];
            $harga           = $_POST['harga'];
            $aktif_tanggal   = $_POST['aktif_tanggal'];
            $expired_tanggal = $_POST['expired_tanggal'];
            $username        = $_POST['username'];
            $password        = $_POST['password'];
            $profile         = $_POST['profile'];

            $odp_id = null;
            if (!$isMitra && !empty($_POST['odp_id']) && ctype_digit($_POST['odp_id'])) {
                $odp_id = (int)$_POST['odp_id'];
            }

            try {
                if ($odp_id !== null) {
                    $chk = checkOdpAvailable($pdo_connection, $odp_id);
                    if (!$chk['ok']) throw new Exception($chk['msg']);
                }

                $stmt_cek = $pdo_connection->prepare("SELECT COUNT(*) FROM table_pelanggan WHERE username_pppoe = ?");
                $stmt_cek->execute([$username]);
                if ((int)$stmt_cek->fetchColumn() > 0) {
                    throw new Exception("Username PPPoE '$username' sudah dipakai.");
                }

                $stmt = $pdo_connection->prepare(
                    "INSERT INTO table_pelanggan
                    (nama, no_telp, alamat, desa, paket_internet, harga, aktif_tanggal, expired_tanggal,
                     username_pppoe, password_pppoe, bts, profile_pppoe, odp_id, status_aktif)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
                );
                $stmt->execute([
                    $nama, $no_telp, $alamat, $desa, $paket_internet, $harga, $aktif_tanggal,
                    $expired_tanggal, $username, $password, $bts, $profile, $odp_id, STATUS_AKTIF
                ]);

                // ==== INI KUNCINYA: PPPoE hanya masuk ke BTS yang dipilih ====
                $addResult = addPPPoEUserToRouter($routerApi, $username, $password, $profile);

                $message = "<div class='alert alert-success'>✅ Data pelanggan disimpan.</div>";
                if ($addResult['success']) {
                    $message .= "<div class='alert alert-info'>✅ " . htmlspecialchars($addResult['message'])
                              . " (BTS: <strong>" . htmlspecialchars($bts) . "</strong>)</div>";
                } else {
                    $message .= "<div class='alert alert-warning'>⚠️ " . htmlspecialchars($addResult['message']) . "</div>";
                }

                $_SESSION['message'] = $message;
                header("Location: customer_list.php");
                exit();

            } catch (Exception $e) {
                $message = "<div class='alert alert-danger'>Error: " . htmlspecialchars($e->getMessage()) . "</div>";
            }
        }
    }
}

if (isset($_SESSION['message'])) {
    $message = $_SESSION['message'];
    unset($_SESSION['message']);
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tambah Pelanggan PPPoE</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="./assets/css/style.css">
    <style>
        :root { --primary-blue: #4e73df; --primary-light: #eef2fb; --primary-soft: #dbe4f9;
                --success-green: #1cc88a; --danger-red: #e74a3b; --warning-yellow: #f6c23e;
                --info-cyan: #36b9cc; --light-gray: #f7f9fc; --medium-gray: #e8ecf3;
                --text-color: #2d3748; --text-muted: #718096; --white: #ffffff; }
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; font-size: 13px; background-color: var(--light-gray); color: var(--text-color); -webkit-font-smoothing: antialiased; }
        .card { border: 1px solid var(--medium-gray); border-radius: 0; box-shadow: 0 1px 3px rgba(0,0,0,0.04); background-color: var(--white); }
        .card-header { background: var(--white); border-bottom: 1px solid var(--medium-gray); padding: 12px 16px; }
        .card-header h5 { font-size: 14px; font-weight: 600; color: var(--text-color); margin: 0; }
        .card-body { padding: 18px; }
        .form-label { font-size: 12.5px; font-weight: 600; color: var(--text-color); margin-bottom: 6px; }
        .form-control, .form-select { font-size: 13px; border: 1px solid var(--medium-gray); border-radius: 0 !important; padding: 0.5rem 0.75rem; color: var(--text-color); background-color: var(--white); }
        .form-control:focus, .form-select:focus { border-color: var(--primary-blue); box-shadow: 0 0 0 2px rgba(78, 115, 223, 0.15); }
        .form-control[readonly], .form-select[disabled] { background-color: var(--light-gray); cursor: not-allowed; }
        .input-group-text { background-color: var(--primary-light); border: 1px solid var(--medium-gray); border-right: none; color: var(--primary-blue); border-radius: 0 !important; }
        .input-group .form-control { border-left: none; }
        .input-group .btn { border-radius: 0 !important; border: 1px solid var(--medium-gray); border-left: none; background: var(--white); color: var(--text-color); }
        .input-group .btn:hover { background: var(--primary-light); color: var(--primary-blue); }
        .btn { border-radius: 0 !important; font-size: 12.5px; font-weight: 500; padding: 0.45rem 0.9rem; }
        .btn-primary { background: var(--primary-blue); border-color: var(--primary-blue); color: #fff; }
        .btn-primary:hover { background: #3b5fc7; border-color: #3b5fc7; }
        .btn-secondary { background: var(--white); border: 1px solid var(--medium-gray); color: var(--text-color); }
        .btn-secondary:hover { background: var(--primary-light); color: var(--primary-blue); }
        .btn-sm { font-size: 12px; padding: 0.32rem 0.7rem; }
        .alert { border-radius: 0; font-size: 13px; border-width: 1px; }
        .alert-success { background: rgba(28,200,138,.08); border-color: rgba(28,200,138,.25); color: #16a34a; }
        .alert-info    { background: rgba(78,115,223,.08); border-color: rgba(78,115,223,.25); color: var(--primary-blue); }
        .alert-warning { background: rgba(245,158,11,.08); border-color: rgba(245,158,11,.25); color: #b45309; }
        .alert-danger  { background: rgba(231,74,59,.08); border-color: rgba(231,74,59,.25); color: var(--danger-red); }
        .text-muted { color: var(--text-muted) !important; }
        .small, small { font-size: 11.5px; }
    </style>
</head>
<body>
    <div class="main-content">
        <div class="container-fluid">
            <div class="d-flex justify-content-between align-items-center mb-3 mt-2">
                <div>
                    <h1 class="h4 mb-0" style="font-size: 1.15rem; font-weight: 600; color: var(--text-color);">Tambah Pelanggan PPPoE</h1>
                    <nav aria-label="breadcrumb">
                        <ol class="breadcrumb mb-0 mt-1" style="font-size: 12px; background: transparent; padding: 0;">
                            <?php if (!$isMitra): ?>
                            <li class="breadcrumb-item"><a href="index.php" style="color: var(--primary-blue); text-decoration: none;">Dashboard</a></li>
                            <?php endif; ?>
                            <li class="breadcrumb-item"><a href="customer_list.php" style="color: var(--primary-blue); text-decoration: none;">Pelanggan</a></li>
                            <li class="breadcrumb-item active" aria-current="page" style="color: var(--text-muted);">Tambah Pelanggan</li>
                        </ol>
                    </nav>
                </div>
            </div>

            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5 class="m-0"><i class="fas fa-user-plus me-2"></i> Form Data Pelanggan</h5>
                    <a href="customer_list.php" class="btn btn-secondary btn-sm"><i class="fas fa-arrow-left"></i> Kembali</a>
                </div>
                <div class="card-body">
                    <?php echo $message; ?>

                    <?php if (!empty($selectedBTS) && !empty($btsInfo)): ?>
                        <div class="alert alert-success mb-3">
                            <i class="fas fa-check-circle me-1"></i>
                            Terhubung ke BTS: <strong><?= htmlspecialchars($selectedBTS) ?></strong>
                            (<?= htmlspecialchars($btsInfo['identity']) ?> — <?= htmlspecialchars($btsInfo['host']) ?>:<?= htmlspecialchars($btsInfo['port']) ?>)
                        </div>
                    <?php endif; ?>

                    <?php if ($isMitra): ?>
                        <div class="alert alert-info mb-3">
                            <i class="fas fa-info-circle me-1"></i>
                            Sebagai <strong>Mitra</strong>, pelanggan baru otomatis akan masuk ke BTS
                            <strong><?= htmlspecialchars($userBts) ?></strong> dan tanpa ODP.
                        </div>
                    <?php endif; ?>

                    <form method="POST" action="">
                        <div class="row mb-3">
                            <div class="col-md-6">
                                <label class="form-label">Nama Lengkap <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" name="nama" value="<?= htmlspecialchars($_POST['nama'] ?? '') ?>" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">No. Telepon <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" name="no_telp" value="<?= htmlspecialchars($_POST['no_telp'] ?? '') ?>" required>
                            </div>
                        </div>

                        <div class="row mb-3">
                            <div class="col-md-6">
                                <label class="form-label">Alamat <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" name="alamat" value="<?= htmlspecialchars($_POST['alamat'] ?? '') ?>" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Desa</label>
                                <select class="form-select" name="desa">
                                    <?php foreach ($desa_list as $value => $label): ?>
                                        <option value="<?= $value ?>" <?= ($_POST['desa'] ?? '') === $value ? 'selected' : '' ?>><?= htmlspecialchars($label) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>

                        <div class="row mb-3">
                            <div class="col-md-6">
                                <label class="form-label">Paket Internet <span class="text-danger">*</span></label>
                                <select class="form-select" id="paket_internet" name="paket_internet" required onchange="updatePackageDetails()">
                                    <option value="" selected disabled>Pilih Paket</option>
                                    <?php foreach ($paket_internets as $paket): ?>
                                        <option value="<?= htmlspecialchars($paket['nama_paket']) ?>"
                                            data-harga="<?= htmlspecialchars($paket['harga']) ?>"
                                            data-profile="<?= htmlspecialchars($paket['profile_pppoe']) ?>"
                                            <?= ($_POST['paket_internet'] ?? '') === $paket['nama_paket'] ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($paket['nama_paket']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Harga Paket <span class="text-danger">*</span></label>
                                <div class="input-group">
                                    <span class="input-group-text">Rp</span>
                                    <input type="number" class="form-control" id="harga" name="harga" value="<?= htmlspecialchars($_POST['harga'] ?? '') ?>" readonly required>
                                </div>
                            </div>
                        </div>

                        <div class="row mb-3">
                            <div class="col-md-6">
                                <label class="form-label">Tanggal Aktif <span class="text-danger">*</span></label>
                                <input type="date" class="form-control" name="aktif_tanggal" value="<?= htmlspecialchars($_POST['aktif_tanggal'] ?? date('Y-m-d')) ?>" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Tanggal Expired <span class="text-danger">*</span></label>
                                <input type="date" class="form-control" name="expired_tanggal" value="<?= htmlspecialchars($_POST['expired_tanggal'] ?? date('Y-m-d', strtotime('+30 days'))) ?>" required>
                            </div>
                        </div>

                        <div class="row mb-3">
                            <div class="col-md-6">
                                <label class="form-label">Username PPPoE <span class="text-danger">*</span></label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="fas fa-user"></i></span>
                                    <input type="text" class="form-control" name="username" value="<?= htmlspecialchars($_POST['username'] ?? '') ?>" required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Password PPPoE <span class="text-danger">*</span></label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="fas fa-lock"></i></span>
                                    <input type="password" class="form-control" id="password" name="password" value="<?= htmlspecialchars($_POST['password'] ?? '') ?>" required>
                                    <button class="btn" type="button" id="togglePassword"><i class="fas fa-eye"></i></button>
                                </div>
                            </div>
                        </div>

                        <div class="row mb-3">
                            <div class="col-md-<?= $isMitra ? '6' : '4' ?>">
                                <label class="form-label">Pilih BTS <span class="text-danger">*</span></label>
                                <select class="form-select" name="bts" required <?= $isMitra ? 'disabled' : '' ?>
                                        onchange="if(!<?= $isMitra ? 'true' : 'false' ?>) window.location.href='?bts='+this.value">
                                    <?php if (!empty($availableBTS)): ?>
                                        <?php foreach ($availableBTS as $label => $info): ?>
                                            <option value="<?= htmlspecialchars($label) ?>" <?= $selectedBTS === $label ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($label) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <option value="" disabled>⚠️ Tidak ada BTS</option>
                                    <?php endif; ?>
                                </select>
                                <?php if ($isMitra): ?>
                                    <input type="hidden" name="bts" value="<?= htmlspecialchars($userBts) ?>">
                                    <small class="text-muted">BTS terkunci ke area Anda.</small>
                                <?php endif; ?>
                            </div>

                            <?php if (!$isMitra): ?>
                            <div class="col-md-4">
                                <label class="form-label">ODP <span class="badge bg-secondary" style="font-size:9.5px;">OPSIONAL</span></label>
                                <select class="form-select" name="odp_id">
                                    <option value="">-- Tanpa ODP --</option>
                                    <?php foreach ($odp_options as $id => $info): ?>
                                        <option value="<?= htmlspecialchars($id) ?>"
                                            <?= $info['penuh'] ? 'disabled' : '' ?>
                                            <?= (!empty($_POST['odp_id']) && (string)$_POST['odp_id'] === (string)$id) ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($info['label']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <?php endif; ?>

                            <div class="col-md-<?= $isMitra ? '6' : '4' ?>">
                                <label class="form-label">Profile PPPoE <span class="text-danger">*</span></label>
                                <select class="form-select" name="profile" required>
                                    <option value="" disabled <?= empty($_POST['profile']) ? 'selected' : '' ?>>Pilih Profile</option>
                                    <?php if (!empty($profiles)): ?>
                                        <?php foreach ($profiles as $p): ?>
                                            <option value="<?= htmlspecialchars($p['name']) ?>"
                                                <?= (isset($_POST['profile']) && $_POST['profile'] === $p['name']) ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($p['name']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <option value="" disabled>⚠️ Tidak ada profile di BTS ini</option>
                                    <?php endif; ?>
                                </select>
                            </div>
                        </div>

                        <div class="d-flex justify-content-end mt-4">
                            <button type="reset" class="btn btn-secondary me-2"><i class="fas fa-undo"></i> Reset</button>
                            <button type="submit" class="btn btn-primary" <?= empty($routerApi) ? 'disabled' : '' ?>><i class="fas fa-save"></i> Simpan Data</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
    document.addEventListener('DOMContentLoaded', function() {
        updatePackageDetails();
        const toggle = document.getElementById('togglePassword');
        if (toggle) {
            toggle.addEventListener('click', function() {
                const p = document.getElementById('password');
                const i = this.querySelector('i');
                if (p.type === 'password') { p.type = 'text'; i.classList.replace('fa-eye','fa-eye-slash'); }
                else { p.type = 'password'; i.classList.replace('fa-eye-slash','fa-eye'); }
            });
        }
    });

    function updatePackageDetails() {
        const sel = document.getElementById('paket_internet');
        const opt = sel.options[sel.selectedIndex];
        if (opt && opt.value) {
            document.getElementById('harga').value = opt.getAttribute('data-harga') || '';
            const prof = opt.getAttribute('data-profile');
            if (prof) {
                const ps = document.querySelector('select[name="profile"]');
                if (ps) for (let i=0;i<ps.options.length;i++) if (ps.options[i].value===prof){ps.selectedIndex=i;break;}
            }
        } else {
            document.getElementById('harga').value = '';
        }
    }
    </script>

    <?php
    if (!empty($routerApi)) {
        try { $routerApi->disconnect(); } catch (Exception $e) {}
    }
    define('APP_ROOT', __DIR__);
    include APP_ROOT . '/application/views/templates/footer.php';
    ob_end_flush();
    ?>
</body>
</html>
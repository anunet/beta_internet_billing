<?php
// profile_add.php - Tambah Paket Internet

session_start();
ob_start();

ini_set('display_errors', 1);
error_reporting(E_ALL);

// Load required files
require_once './application/libraries/RouterosAPI.php';
require_once __DIR__ . '/MikrotikClient.php';
require_once __DIR__ . '/application/config/Database.php';
require_once __DIR__ . '/application/views/templates/sidebar.php';

$base_dir = __DIR__; 

// =================================================================
// === SETUP ROLE & BTS UNTUK FILTER ===
// =================================================================
$currentUserRole = $_SESSION['user']['role'] ?? $_SESSION['user_role'] ?? '';
$isSuperadmin = (strtolower(trim($currentUserRole)) === 'superadmin');
$isSupervisor = (strtolower(trim($currentUserRole)) === 'supervisor');
$isMitra      = (strtolower(trim($currentUserRole)) === 'mitra');
$userBts      = $_SESSION['user']['bts'] ?? null;

if ($isMitra && empty($userBts)) {
    die("Error: BTS Anda belum diatur. Hubungi Superadmin.");
}

$pdo_connection = connect_db();
$APIConnections = []; 
$profiles = [];       
$availableBTS = [];
$mikrotik_connection_error = ''; 
$form_message = ''; 

// =================================================================
// === FUNGSI UNTUK INTERAKSI MIKROTIK ===
// =================================================================
function connectToMikrotiks()
{
    global $APIConnections, $isMitra, $userBts, $availableBTS;

    if (!function_exists('mikrotik_router_list') || !function_exists('mikrotik_ping_all')) {
        error_log("ERROR: MikrotikClient.php tidak ter-load.");
        return false;
    }

    $routers = mikrotik_router_list();
    
    // ==== FILTER BTS UNTUK MITRA ====
    if ($isMitra && !empty($userBts)) {
        if (!isset($routers[$userBts])) {
            return false;
        }
        $routers = [$userBts => $routers[$userBts]];
    }

    if (empty($routers)) {
        return false;
    }

    $pingResult = mikrotik_ping_all(2);
    $APIConnections = []; 
    $success = false;

    foreach ($routers as $label => $cfg) {
        $online = isset($pingResult[$label]['online']) ? $pingResult[$label]['online'] : false;
        if ($online) {
            $availableBTS[] = $label; // Simpan daftar BTS yang online untuk dropdown Superadmin
        }
        
        if (!$online) {
            $APIConnections[$label] = null;
            continue;
        }

        try {
            $client = new MikrotikClient($label, $cfg['host'], MIKROTIK_API_USER, MIKROTIK_API_PASS, $cfg['port']);
            $api = $client->connect();
            $APIConnections[$label] = $api;
            $success = true;
        } catch (Exception $e) {
            error_log("Error koneksi ke MikroTik '$label': " . $e->getMessage());
            $APIConnections[$label] = null;
        }
    }
    return $success;
}

function getPPPoEProfiles()
{
    global $APIConnections;
    $profiles = [];

    if (!is_array($APIConnections) || empty($APIConnections)) {
        return [];
    }

    foreach ($APIConnections as $label => $api) {
        if ($api instanceof RouterosAPI && $api->connected) { 
            try {
                $results = $api->comm('/ppp/profile/print');
                foreach ($results as $profile_item) {
                    if (isset($profile_item['name'])) {
                        // Tambahkan label BTS di nama profile agar jelas asalnya
                        $profile_item['bts_origin'] = $label;
                        $profiles[$profile_item['name']] = $profile_item;
                    }
                }
            } catch (Exception $e) {
                error_log("Error mendapatkan profil dari MikroTik '$label': " . $e->getMessage());
            }
        }
    }
    return array_values($profiles); 
}

// =================================================================
// === PROSES FORM SUBMIT ===
// =================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nama_paket = htmlspecialchars($_POST['nama_paket']);
    $download = filter_var($_POST['download'], FILTER_VALIDATE_FLOAT);
    $upload = filter_var($_POST['upload'], FILTER_VALIDATE_FLOAT);
    $harga = filter_var($_POST['harga'], FILTER_VALIDATE_FLOAT);
    $profile_pppoe = htmlspecialchars($_POST['profile']);
    
    // Tentukan BTS asal
    if ($isMitra) {
        $bts_paket = $userBts;
    } else {
        $bts_paket = isset($_POST['bts']) ? trim($_POST['bts']) : null;
    }

    if (empty($nama_paket) || $download === false || $upload === false || $harga === false || empty($profile_pppoe) || (!$isMitra && empty($bts_paket))) {
        $form_message = '<div class="alert alert-danger">Semua field harus diisi dengan benar (termasuk BTS untuk Superadmin).</div>';
    } else {
        try {
            if ($pdo_connection === null) {
                throw new Exception("Koneksi database tidak tersedia.");
            }

            $sql = "INSERT INTO table_paket (nama_paket, download_speed, upload_speed, harga, profile_pppoe, bts)
                    VALUES (?, ?, ?, ?, ?, ?)";
            $stmt = $pdo_connection->prepare($sql);
            
            if (!$stmt) {
                throw new Exception("Gagal menyiapkan statement PDO: " . implode(" ", $pdo_connection->errorInfo()));
            }

            $stmt->execute([$nama_paket, $download, $upload, $harga, $profile_pppoe, $bts_paket]);

            $_SESSION['message'] = '<div class="alert alert-success">Paket <strong>' . htmlspecialchars($nama_paket) . '</strong> berhasil ditambahkan!</div>';
            header("Location: profile_list.php");
            exit();

        } catch (PDOException $e) {
            $form_message = '<div class="alert alert-danger">Error saat menyimpan paket: ' . htmlspecialchars($e->getMessage()) . '</div>';
            error_log("Error PDO: " . $e->getMessage());
        } catch (Exception $e) {
            $form_message = '<div class="alert alert-danger">Terjadi kesalahan: ' . htmlspecialchars($e->getMessage()) . '</div>';
            error_log("Error umum: " . $e->getMessage());
        }
    }
}

// =================================================================
// === AMBIL DATA UNTUK FORM (PPPoE Profiles) ===
// =================================================================
if (!connectToMikrotiks()) {
    if ($isMitra) {
        $mikrotik_connection_error = '<div class="alert alert-warning">Gagal terhubung ke router BTS <strong>' . htmlspecialchars($userBts) . '</strong>. Pastikan router menyala.</div>';
    } else {
        $mikrotik_connection_error = '<div class="alert alert-warning">Gagal terhubung ke beberapa/semua router MikroTik. Daftar profil mungkin tidak lengkap.</div>';
    }
}
$profiles = getPPPoEProfiles(); 

?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tambah Paket Internet</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="./assets/css/style.css">
    <style>
        :root {
            --primary-blue: #4e73df; --primary-light: #eef2fb; --primary-soft: #dbe4f9;
            --success-green: #1cc88a; --danger-red: #e74a3b; --warning-yellow: #f6c23e;
            --info-cyan: #36b9cc; --light-gray: #f7f9fc; --medium-gray: #e8ecf3;
            --text-color: #2d3748; --text-muted: #718096; --white: #ffffff;
        }
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; font-size: 13px; background-color: var(--light-gray); color: var(--text-color); -webkit-font-smoothing: antialiased; }
        .card { border: 1px solid var(--medium-gray); border-radius: 0; box-shadow: 0 1px 3px rgba(0,0,0,0.04); background-color: var(--white); }
        .card-header { background-color: var(--white); border-bottom: 1px solid var(--medium-gray); padding: 12px 16px; }
        .card-header h5 { font-size: 14px; font-weight: 600; color: var(--text-color); margin: 0; letter-spacing: 0.2px; }
        .card-body { padding: 18px; }
        .form-label { font-size: 12.5px; font-weight: 600; color: var(--text-color); margin-bottom: 6px; letter-spacing: 0.2px; }
        .form-control, .form-select { font-size: 13px; border: 1px solid var(--medium-gray); border-radius: 0 !important; padding: 0.5rem 0.75rem; color: var(--text-color); background-color: var(--white); }
        .form-control:focus, .form-select:focus { border-color: var(--primary-blue); box-shadow: 0 0 0 2px rgba(78, 115, 223, 0.15); outline: 0; }
        .input-group-text { background-color: var(--primary-light); border: 1px solid var(--medium-gray); border-right: none; color: var(--primary-blue); border-radius: 0 !important; }
        .input-group .form-control { border-left: none; }
        .btn { border-radius: 0 !important; font-size: 12.5px; font-weight: 500; padding: 0.4rem 0.9rem; }
        .btn-primary { background-color: var(--primary-blue); border-color: var(--primary-blue); color: #fff; }
        .btn-primary:hover { background-color: #3b5fc7; border-color: #3b5fc7; }
        .btn-secondary { background-color: #ffffff; border: 1px solid var(--medium-gray); color: var(--text-color); }
        .btn-secondary:hover { background: var(--primary-light); color: var(--primary-blue); border-color: var(--primary-blue); }
        .alert { border-radius: 0; font-size: 13px; border-width: 1px; }
        .alert-success { background: rgba(28, 200, 138, 0.08); border-color: rgba(28, 200, 138, 0.25); color: #16a34a; }
        .alert-warning { background: rgba(246, 194, 62, 0.08); border-color: rgba(246, 194, 62, 0.25); color: #b45309; }
        .alert-danger  { background: rgba(231, 74, 59, 0.08); border-color: rgba(231, 74, 59, 0.25); color: var(--danger-red); }
    </style>
</head>
<body>
<div class="main-content">
    <div class="container-fluid">
        
        <div class="d-flex justify-content-between align-items-center mb-3 mt-2">
            <div>
                <h1 class="h4 mb-0" style="font-size: 1.15rem; font-weight: 600; color: var(--text-color);">Tambah Paket Internet</h1>
                <nav aria-label="breadcrumb">
                    <ol class="breadcrumb mb-0 mt-1" style="font-size: 12px; background: transparent; padding: 0;">
                        <li class="breadcrumb-item"><a href="index.php" style="color: var(--primary-blue); text-decoration: none;">Dashboard</a></li>
                        <li class="breadcrumb-item"><a href="customer_list.php" style="color: var(--primary-blue); text-decoration: none;">Pelanggan</a></li>
                        <li class="breadcrumb-item"><a href="profile_list.php" style="color: var(--primary-blue); text-decoration: none;">Daftar Paket</a></li>
                        <li class="breadcrumb-item active" aria-current="page" style="color: var(--text-muted);">Tambah Paket</li>
                    </ol>
                </nav>
            </div>
        </div>

        <div class="card mb-4">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="m-0"><i class="fas fa-box me-1"></i> Form Tambah Paket</h5>
                <a href="profile_list.php" class="btn btn-secondary btn-sm"><i class="fas fa-arrow-left"></i> Kembali</a>
            </div>
            <div class="card-body">
                <?php echo $form_message; ?>
                <?php echo $mikrotik_connection_error; ?>

                <?php if ($isMitra): ?>
                    <div class="alert alert-info mb-3">
                        <i class="fas fa-info-circle me-1"></i>
                        Sebagai Mitra, Anda hanya dapat mengambil profile PPPoE dari router BTS <strong><?= htmlspecialchars($userBts) ?></strong>.
                    </div>
                <?php endif; ?>

                <form method="POST" action=""> 
                    <div class="row mb-3">
                        <div class="col-md-12">
                            <label for="nama_paket" class="form-label">Nama Paket <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="nama_paket" name="nama_paket" value="<?php echo isset($_POST['nama_paket']) ? htmlspecialchars($_POST['nama_paket']) : ''; ?>" placeholder="Contoh: HOME-10-MBPS" required>
                        </div>
                    </div>

                    <div class="row mb-3">
                        <div class="col-md-6">
                            <label for="download" class="form-label">Download (Mbps) <span class="text-danger">*</span></label>
                            <input type="number" class="form-control" id="download" name="download" step="0.01" value="<?php echo isset($_POST['download']) ? htmlspecialchars($_POST['download']) : ''; ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label for="upload" class="form-label">Upload (Mbps) <span class="text-danger">*</span></label>
                            <input type="number" class="form-control" id="upload" name="upload" step="0.01" value="<?php echo isset($_POST['upload']) ? htmlspecialchars($_POST['upload']) : ''; ?>" required>
                        </div>
                    </div>

                    <div class="row mb-3">
                        <div class="col-md-12">
                            <label for="harga" class="form-label">Harga <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <span class="input-group-text">Rp</span>
                                <input type="number" class="form-control" id="harga" name="harga" step="1000" value="<?php echo isset($_POST['harga']) ? htmlspecialchars($_POST['harga']) : ''; ?>" required>
                            </div>
                        </div>
                    </div>

                    <!-- KHUSUS SUPERADMIN/SUPERVISOR: Pilih BTS untuk Paket ini -->
                    <?php if (!$isMitra): ?>
                    <div class="row mb-3">
                        <div class="col-md-12">
                            <label for="bts" class="form-label">Pilih BTS / Router Asal <span class="text-danger">*</span></label>
                            <select class="form-select" id="bts" name="bts" required>
                                <option value="" selected disabled>Pilih BTS</option>
                                <?php foreach ($availableBTS as $bts_label): ?>
                                    <option value="<?= htmlspecialchars($bts_label) ?>" <?= (isset($_POST['bts']) && $_POST['bts'] === $bts_label) ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($bts_label) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <small class="text-muted">Pilih router mana paket ini akan didaftarkan.</small>
                        </div>
                    </div>
                    <?php endif; ?>

                    <div class="row mb-4">
                        <div class="col-md-12">
                            <label for="profile" class="form-label">Profile PPPoE <span class="text-danger">*</span></label>
                            <select class="form-select" id="profile" name="profile" required>
                                <option value="" selected disabled>Pilih Profile</option>
                                <?php
                                $selected_profile = isset($_POST['profile']) ? $_POST['profile'] : '';
                                if (!empty($profiles)) {
                                    foreach ($profiles as $profile_item) {
                                        // Tampilkan nama profile. Jika Superadmin, tambahkan info BTS asalnya.
                                        $label_opsi = $profile_item['name'];
                                        if (!$isMitra) {
                                            $label_opsi .= ' (BTS: ' . htmlspecialchars($profile_item['bts_origin']) . ')';
                                        }
                                        
                                        echo '<option value="' . htmlspecialchars($profile_item['name']) . '" ' . ($selected_profile == $profile_item['name'] ? 'selected' : '') . '>' . $label_opsi . '</option>';
                                    }
                                } else {
                                    echo '<option value="" disabled>Tidak ada profil ditemukan atau gagal terhubung ke MikroTik.</option>';
                                }
                                ?>
                            </select>
                        </div>
                    </div>

                    <div class="d-flex justify-content-end mt-4">
                        <button type="reset" class="btn btn-secondary me-2"><i class="fas fa-undo"></i> Reset</button>
                        <button type="submit" class="btn btn-primary"><i class="fas fa-plus-circle"></i> Tambah Paket</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<?php
// Disconnect all MikroTik API connections
global $APIConnections;
foreach ($APIConnections as $api) {
    if ($api instanceof RouterosAPI && $api->connected) {
        try {
            $api->disconnect();
        } catch (Exception $e) {
            error_log("Error disconnecting MikroTik API: " . $e->getMessage());
        }
    }
}

include $base_dir . '/application/views/templates/footer.php';
ob_end_flush();
?>
</body>
</html>
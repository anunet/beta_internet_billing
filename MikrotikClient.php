<?php
/**
 * MikrotikClient.php - Versi Hybrid (Hardcoded + Database)
 */

if (isset($_SERVER['SCRIPT_FILENAME']) && realpath($_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)) {
    ini_set('display_errors', '0');
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
}

class MikrotikClientException extends Exception {}

const MIKROTIK_API_USER = 'doniethaganteng';
const MIKROTIK_API_PASS = 'Thambas1980';

function mikrotik_router_list(): array
{
    // 1. Daftar Router Bawaan (Hardcoded)
    static $list = [
        'Cibadak'           => ['host' => '103.155.199.148', 'port' => 18728],
        'Tangkolo'          => 'idn36.tunnel.id:3185',
        'Mekarjaya'         => 'idn27.tunnel.id:3243',
        'Cianaga'           => 'idn26.tunnel.id:3233',
        'Lw. Datar'         => 'idn36.tunnel.id:3019',
        'Kabandungan'         => 'idn8.tunnel.id:3201',
    ];

    $out = [];
    
    // Parse data hardcoded
    foreach ($list as $label => $cfg) {
        if (is_string($cfg)) {
            if (strpos($cfg, ':') !== false) {
                [$h, $p] = explode(':', $cfg, 2);
                $out[$label] = ['host' => trim($h), 'port' => (int)trim($p)];
            } else {
                $out[$label] = ['host' => trim($cfg), 'port' => 8728];
            }
        } else {
            $out[$label] = ['host' => $cfg['host'], 'port' => (int)$cfg['port']];
        }
    }

    // 2. Ambil Router Baru dari Database (Tabel users)
    // Ini untuk menangkap BTS yang diinput manual oleh Superadmin
    try {
        $pdo = new PDO(
            'mysql:host=localhost;dbname=db_internet;charset=utf8mb4',
            'root',
            'Thambas19800',
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
        );
        
        $stmt = $pdo->query("SELECT bts, router_host, router_port FROM users WHERE role = 'mitra' AND bts IS NOT NULL AND router_host IS NOT NULL");
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $namaBts = $row['bts'];
            // Jika BTS belum ada di daftar hardcoded, tambahkan!
            if (!isset($out[$namaBts])) {
                $out[$namaBts] = [
                    'host' => $row['router_host'],
                    'port' => (int)$row['router_port']
                ];
            }
        }
    } catch (PDOException $e) {
        error_log("Gagal memuat router dari DB di MikrotikClient: " . $e->getMessage());
    }

    return $out;
}

function mikrotik_ping_all(int $timeoutSec = 2): array
{
    $routers = mikrotik_router_list();
    $sockets = [];

    foreach ($routers as $name => $cfg) {
        $errno = 0; $errstr = '';
        $sock = @stream_socket_client(
            "tcp://{$cfg['host']}:{$cfg['port']}",
            $errno, $errstr, 0,
            STREAM_CLIENT_CONNECT | STREAM_CLIENT_ASYNC_CONNECT
        );
        $sockets[$name] = [
            'sock'  => $sock,
            'ip'    => $cfg['host'],
            'port'  => $cfg['port'],
            'start' => microtime(true),
            'ok'    => false,
            'done'  => ($sock === false),
        ];
    }

    $deadline = microtime(true) + $timeoutSec;
    while (microtime(true) < $deadline) {
        $allDone = true;
        foreach ($sockets as &$s) {
            if ($s['done']) continue;
            $allDone = false;
            $r = null; $w = [$s['sock']]; $e = null;
            if (@stream_select($r, $w, $e, 0, 100000) > 0) {
                if (@stream_socket_get_name($s['sock'], true) !== false) {
                    $s['ok'] = true;
                }
                $s['done'] = true;
                @fclose($s['sock']);
            }
        }
        unset($s);
        if ($allDone) break;
    }

    foreach ($sockets as &$s) {
        if (!$s['done']) {
            if (is_resource($s['sock'])) @fclose($s['sock']);
            $s['done'] = true;
        }
    }
    unset($s);

    $result = [];
    foreach ($sockets as $name => $s) {
        $result[$name] = [
            'online'  => (bool)$s['ok'],
            'ip'      => $s['ip'],
            'port'    => $s['port'],
            'latency' => $s['ok'] ? round((microtime(true) - $s['start']) * 1000) : null,
        ];
    }
    return $result;
}

function mikrotik_require_routeros_api(): void
{
    if (class_exists('RouterosAPI', false)) return;
    $candidates = [
        __DIR__ . '/routeros_api.class.php',
        __DIR__ . '/lib/routeros_api.class.php',
        __DIR__ . '/application/libraries/routeros_api.class.php',
        __DIR__ . '/vendor/routeros_api.class.php',
    ];
    foreach ($candidates as $file) {
        if (is_file($file)) { require_once $file; return; }
    }
    throw new MikrotikClientException('routeros_api.class.php tidak ditemukan.');
}

class MikrotikClient
{
    private string $host;
    private string $user;
    private string $pass;
    private int $port;
    private string $label;
    private $api;

    public function __construct(string $label, string $host, string $user, string $pass, int $port)
    {
        mikrotik_require_routeros_api();
        $this->label = $label;
        $this->host  = $host;
        $this->user  = $user;
        $this->pass  = $pass;
        $this->port  = $port;
        $this->api   = new RouterosAPI();
        $this->api->debug    = false;
        $this->api->attempts = 2;
        $this->api->delay    = 1;
    }

    public function connect()
    {
        try {
            if (property_exists($this->api, 'timeout')) $this->api->timeout = 5;
            if (property_exists($this->api, 'port'))    $this->api->port    = $this->port;

            if ($this->api->connect($this->host, $this->user, $this->pass, $this->port)) {
                return $this->api;
            }
            throw new MikrotikClientException("Gagal terhubung ke {$this->label} ({$this->host}:{$this->port}).");
        } catch (Exception $e) {
            throw new MikrotikClientException(
                "Exception ke {$this->label} ({$this->host}:{$this->port}): " . $e->getMessage(), 0, $e
            );
        }
    }

    public function getLabel(): string { return $this->label; }
    public function getHost(): string  { return $this->host; }
    public function getPort(): int     { return $this->port; }
}

function mikrotik_connect(string $label)
{
    $routers = mikrotik_router_list();
    if (!isset($routers[$label])) {
        throw new MikrotikClientException("Router '$label' tidak ada di daftar.");
    }
    $cfg = $routers[$label];
    $c = new MikrotikClient($label, $cfg['host'], MIKROTIK_API_USER, MIKROTIK_API_PASS, $cfg['port']);
    return $c->connect();
}

function mikrotik_connect_all(): array
{
    $ok = []; $fail = [];
    foreach (mikrotik_router_list() as $label => $cfg) {
        try {
            $c = new MikrotikClient($label, $cfg['host'], MIKROTIK_API_USER, MIKROTIK_API_PASS, $cfg['port']);
            $ok[$label] = $c->connect();
        } catch (Exception $e) {
            error_log("MikrotikClient Failed for $label: " . $e->getMessage());
            $fail[$label] = "{$cfg['host']}:{$cfg['port']}";
        }
    }
    return ['ok' => $ok, 'fail' => $fail];
}

if (isset($_SERVER['SCRIPT_FILENAME']) && realpath($_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)) {
    try {
        echo json_encode(mikrotik_ping_all(2), JSON_UNESCAPED_SLASHES);
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode(['error' => $e->getMessage()]);
    }
    exit;
}
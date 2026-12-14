<?php
// mitra_kontrak.php - Generate Kontrak Kemitraan Otomatis
session_start();
ob_start();

ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/application/config/Database.php';

$pdo_connection = connect_db();

$currentUserRole = $_SESSION['user']['role'] ?? $_SESSION['user_role'] ?? '';
$isSuperadmin = (strtolower(trim($currentUserRole)) === 'superadmin');
$isSupervisor = (strtolower(trim($currentUserRole)) === 'supervisor');

if (!$isSuperadmin && !$isSupervisor) {
    $_SESSION['message'] = "<div class='alert alert-danger'>Akses ditolak.</div>";
    header('Location: index.php');
    exit();
}

// Ambil daftar mitra
$mitraList = $pdo_connection->query("
    SELECT u.id, u.username, u.nama_lengkap, u.no_telp, u.email, u.alamat, u.bts
    FROM users u
    WHERE u.role = 'mitra'
    ORDER BY u.nama_lengkap ASC
")->fetchAll(PDO::FETCH_ASSOC);

$selected_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$mitra = null;

if ($selected_id > 0) {
    $stmt = $pdo_connection->prepare("
        SELECT u.id, u.username, u.nama_lengkap, u.no_telp, u.email, u.alamat, u.bts
        FROM users u
        WHERE u.id = ? AND u.role = 'mitra'
        LIMIT 1
    ");
    $stmt->execute([$selected_id]);
    $mitra = $stmt->fetch(PDO::FETCH_ASSOC);
}

// Tanggal & nomor kontrak
$today = date('d F Y');
$nomor_kontrak = '.../.../ANUNET/' . date('m') . '/' . date('Y');
$nama_mitra = $mitra['nama_lengkap'] ?? $mitra['username'] ?? '____________________';
$alamat_mitra = $mitra['alamat'] ?? '____________________';
$bts_mitra = $mitra['bts'] ?? '____________________';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kontrak Kemitraan - AnuNet</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            font-size: 13px;
            background: #f4f6fa;
            color: #0f172a;
        }
        .page-wrapper {
            max-width: 900px;
            margin: 30px auto;
            background: #fff;
            padding: 50px 60px;
            box-shadow: 0 2px 20px rgba(0,0,0,0.08);
            border-radius: 4px;
        }
        .kontrak-header {
            text-align: center;
            border-bottom: 2px solid #0b1b33;
            padding-bottom: 20px;
            margin-bottom: 30px;
        }
        .kontrak-header h1 {
            font-size: 1.5rem;
            font-weight: 800;
            margin-bottom: 4px;
        }
        .kontrak-header h2 {
            font-size: 1rem;
            font-weight: 600;
            color: #5b6b82;
            margin: 0;
        }
        .nomor-kontrak {
            text-align: center;
            font-size: 0.85rem;
            color: #5b6b82;
            margin-bottom: 20px;
        }
        .kontrak-body {
            line-height: 1.7;
            text-align: justify;
        }
        .kontrak-body h3 {
            font-size: 1rem;
            font-weight: 700;
            text-align: center;
            margin-top: 30px;
            margin-bottom: 12px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .kontrak-body h4 {
            font-size: 0.95rem;
            font-weight: 700;
            margin-top: 20px;
            margin-bottom: 8px;
        }
        .kontrak-body p {
            margin-bottom: 10px;
        }
        .kontrak-body ol, .kontrak-body ul {
            padding-left: 24px;
            margin-bottom: 10px;
        }
        .kontrak-body li {
            margin-bottom: 4px;
        }
        .pihak-box {
            border: 1px solid #e2e8f0;
            padding: 12px 16px;
            margin-bottom: 16px;
            background: #f8fafc;
        }
        .ttd-area {
            margin-top: 50px;
            display: flex;
            justify-content: space-between;
            gap: 40px;
        }
        .ttd-col {
            flex: 1;
            text-align: center;
        }
        .ttd-col .nama-pihak {
            font-weight: 700;
            margin-bottom: 60px;
        }
        .ttd-col .garis-ttd {
            border-top: 1px solid #0f172a;
            padding-top: 4px;
            font-size: 0.85rem;
        }
        .materai {
            display: inline-block;
            border: 1px dashed #94a3b8;
            padding: 10px 20px;
            font-size: 0.75rem;
            color: #64748b;
            margin-bottom: 10px;
        }
        .toolbar {
            max-width: 900px;
            margin: 20px auto 0;
            display: flex;
            justify-content: space-between;
            gap: 10px;
        }
        .btn-print {
            background: #1d4ed8;
            color: #fff;
            border: none;
            padding: 10px 24px;
            font-weight: 600;
            border-radius: 4px;
            cursor: pointer;
        }
        .btn-print:hover { background: #12284a; }
        @media print {
            body { background: #fff; }
            .page-wrapper { box-shadow: none; margin: 0; padding: 20px; }
            .toolbar, .no-print { display: none !important; }
            .ttd-area { page-break-inside: avoid; }
        }
    </style>
</head>
<body>

<div class="toolbar no-print">
    <div>
        <a href="mitra_list.php" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-left"></i> Kembali</a>
    </div>
    <div>
        <form method="GET" class="d-inline-flex gap-2">
            <select name="id" class="form-select form-select-sm" onchange="this.form.submit()" style="width:auto; min-width:260px;">
                <option value="">-- Pilih Mitra --</option>
                <?php foreach ($mitraList as $m): ?>
                    <option value="<?= $m['id'] ?>" <?= $selected_id === (int)$m['id'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($m['nama_lengkap'] ?: $m['username']) ?><?= $m['bts'] ? ' — ' . htmlspecialchars($m['bts']) : '' ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </form>
        <?php if ($mitra): ?>
            <button onclick="window.print()" class="btn btn-print btn-sm"><i class="fas fa-print"></i> Cetak / PDF</button>
        <?php endif; ?>
    </div>
</div>

<?php if ($mitra): ?>
<div class="page-wrapper">

    <div class="kontrak-header">
        <h1>PERJANJIAN KERJA SAMA OPERASIONAL</h1>
        <h2>PENYEDIAAN LAYANAN INTERNET DAN PENGELOLAAN POINT OF PRESENCE (POP)</h2>
    </div>

    <div class="nomor-kontrak">
        Nomor: <?= $nomor_kontrak ?>
    </div>

    <div class="kontrak-body">

        <p>Pada hari ini, <strong><?= $today ?></strong>, bertempat di ____________________, telah dibuat dan disepakati Perjanjian Kerja Sama Operasional (KSO) oleh dan antara:</p>

        <div class="pihak-box">
            <strong>PIHAK PERTAMA</strong><br>
            PT AREA NEAR URBAN NETSINDO (ANUNET), berkedudukan di ____________________, dalam hal ini diwakili oleh:<br>
            Nama: ____________________<br>
            Jabatan: ____________________<br>
            Selanjutnya disebut sebagai <strong>PIHAK PERTAMA</strong>.
        </div>

        <div class="pihak-box">
            <strong>PIHAK KEDUA</strong><br>
            Nama Perusahaan/Perorangan: <strong><?= htmlspecialchars($nama_mitra) ?></strong><br>
            Alamat: <?= htmlspecialchars($alamat_mitra) ?><br>
            Nama Penanggung Jawab: <strong><?= htmlspecialchars($nama_mitra) ?></strong><br>
            Jabatan: ____________________<br>
            Selanjutnya disebut sebagai <strong>PIHAK KEDUA</strong>.
        </div>

        <p>PIHAK PERTAMA dan PIHAK KEDUA selanjutnya secara bersama-sama disebut sebagai PARA PIHAK.</p>
        <p>PARA PIHAK sepakat untuk mengadakan kerja sama operasional dalam penyelenggaraan dan pengelolaan layanan internet melalui jaringan Point of Presence (POP), dengan ketentuan sebagai berikut.</p>

        <h3>PASAL 1<br>MAKSUD DAN TUJUAN KERJA SAMA</h3>
        <ol>
            <li>Perjanjian ini dimaksudkan untuk mengatur hubungan kerja sama operasional antara PIHAK PERTAMA sebagai penyedia layanan internet dengan PIHAK KEDUA sebagai pengelola POP atau wilayah operasional.</li>
            <li>Kerja sama bertujuan untuk memperluas jangkauan layanan internet, meningkatkan kualitas pelayanan, serta menciptakan tata kelola operasional jaringan yang terintegrasi.</li>
            <li>PIHAK KEDUA bersedia menjalankan kegiatan operasional POP sesuai dengan standar teknis, kebijakan, dan ketentuan yang ditetapkan PIHAK PERTAMA.</li>
            <li>PARA PIHAK sepakat untuk menjalankan kerja sama dengan memperhatikan seluruh ketentuan peraturan perundang-undangan yang berlaku di Indonesia.</li>
        </ol>

        <h3>PASAL 2<br>PENYEDIAAN DAN PENGADAAN BANDWIDTH</h3>
        <ol>
            <li>PIHAK KEDUA wajib memenuhi seluruh kebutuhan bandwidth untuk kegiatan operasional POP melalui PIHAK PERTAMA sebesar 100% (seratus persen).</li>
            <li>PIHAK KEDUA dilarang mengambil, membeli, menggunakan, atau mendistribusikan bandwidth dari penyedia lain tanpa persetujuan tertulis dari PIHAK PERTAMA.</li>
            <li>PIHAK PERTAMA berkewajiban menyediakan bandwidth kepada PIHAK KEDUA sesuai kapasitas yang telah disepakati PARA PIHAK.</li>
            <li>PIHAK PERTAMA wajib menjaga ketersediaan dan kualitas layanan bandwidth sesuai spesifikasi teknis dan standar layanan yang disepakati.</li>
            <li>Penambahan atau pengurangan kapasitas bandwidth harus melalui persetujuan PARA PIHAK.</li>
            <li>Apabila terdapat gangguan pada jaringan utama atau layanan bandwidth, PIHAK PERTAMA berkewajiban melakukan penanganan sesuai prosedur operasional dan tingkat layanan yang disepakati.</li>
            <li>PIHAK KEDUA tidak diperkenankan melakukan tindakan yang dapat mengganggu, merugikan, atau memengaruhi kestabilan jaringan utama PIHAK PERTAMA.</li>
        </ol>

        <h3>PASAL 3<br>SERVICE LEVEL AGREEMENT (SLA) DAN JAMINAN KUALITAS LAYANAN</h3>
        <h4>Ayat 1 – Standar Ketersediaan Layanan</h4>
        <ol>
            <li>PIHAK PERTAMA menjamin ketersediaan layanan bandwidth (Network Availability) kepada PIHAK KEDUA dengan tingkat SLA minimal 99% (sembilan puluh sembilan persen) dalam setiap bulan kalender.</li>
            <li>Perhitungan SLA dilakukan berdasarkan total waktu dalam satu bulan kalender, dengan toleransi gangguan (downtime) maksimal sebesar 1% dari total waktu tersebut.</li>
            <li>SLA dihitung berdasarkan ketersediaan layanan pada titik serah jaringan (handover point) yang telah disepakati PARA PIHAK.</li>
        </ol>
        <h4>Ayat 2 – Perhitungan SLA</h4>
        <p>Perhitungan SLA menggunakan rumus:</p>
        <p><strong>SLA (%) = ((Total Waktu Bulanan - Total Downtime) / Total Waktu Bulanan) x 100%</strong></p>
        <p>Dengan ketentuan:</p>
        <ul>
            <li>Total Waktu Bulanan adalah jumlah keseluruhan waktu dalam satu bulan kalender.</li>
            <li>Total Downtime adalah akumulasi durasi gangguan layanan yang menjadi tanggung jawab PIHAK PERTAMA.</li>
            <li>Gangguan dihitung sejak layanan dinyatakan tidak tersedia pada titik serah jaringan sampai layanan kembali normal.</li>
        </ul>
        <p>Sebagai acuan perhitungan, batas toleransi downtime SLA 99% adalah:</p>
        <ol type="a">
            <li>Bulan 28 hari: maksimal 6 jam 43 menit.</li>
            <li>Bulan 29 hari: maksimal 6 jam 58 menit.</li>
            <li>Bulan 30 hari: maksimal 7 jam 12 menit.</li>
            <li>Bulan 31 hari: maksimal 7 jam 26 menit.</li>
        </ol>
        <h4>Ayat 3 – Ketentuan Gangguan</h4>
        <ol>
            <li>Apabila akumulasi downtime dalam satu bulan kalender tidak melebihi batas toleransi 1%, maka PIHAK PERTAMA dinyatakan memenuhi standar SLA 99%.</li>
            <li>Apabila akumulasi downtime melebihi batas toleransi 1%, maka PIHAK PERTAMA dinyatakan tidak memenuhi standar SLA 99% pada bulan yang bersangkutan.</li>
            <li>Setiap gangguan harus dapat dibuktikan melalui data monitoring jaringan, tiket gangguan, atau hasil pemeriksaan teknis PARA PIHAK.</li>
            <li>Perhitungan downtime hanya berlaku terhadap gangguan yang berada dalam tanggung jawab PIHAK PERTAMA.</li>
        </ol>
        <h4>Ayat 4 – Pengecualian Perhitungan Downtime</h4>
        <p>Waktu gangguan berikut tidak diperhitungkan sebagai downtime dalam penghitungan SLA:</p>
        <ol>
            <li>Pemeliharaan jaringan terjadwal yang telah diberitahukan kepada PIHAK KEDUA.</li>
            <li>Gangguan listrik pada perangkat atau lokasi POP PIHAK KEDUA.</li>
            <li>Kerusakan perangkat dan infrastruktur milik atau dalam pengelolaan PIHAK KEDUA.</li>
            <li>Gangguan akibat tindakan atau kelalaian PIHAK KEDUA.</li>
            <li>Gangguan akibat tindakan pihak ketiga yang berada di luar kendali wajar PIHAK PERTAMA.</li>
            <li>Keadaan kahar (force majeure).</li>
            <li>Gangguan pada jaringan distribusi setelah titik serah layanan PIHAK PERTAMA.</li>
        </ol>
        <h4>Ayat 5 – Evaluasi dan Kompensasi</h4>
        <ol>
            <li>Evaluasi pencapaian SLA dilakukan setiap bulan berdasarkan catatan monitoring dan laporan gangguan.</li>
            <li>Apabila pencapaian SLA berada di bawah 99%, PARA PIHAK akan melakukan evaluasi untuk mengetahui penyebab dan tanggung jawab atas gangguan tersebut.</li>
            <li>Apabila disepakati adanya kompensasi layanan (service credit), besaran dan mekanisme pemberiannya ditetapkan berdasarkan kesepakatan tertulis PARA PIHAK.</li>
            <li>Ketentuan kompensasi tidak menghapus kewajiban PIHAK PERTAMA untuk melakukan perbaikan dan menjaga kualitas layanan pada periode berikutnya.</li>
        </ol>

        <h3>PASAL 4<br>STANDAR PERANGKAT DAN INFRASTRUKTUR</h3>
        <ol>
            <li>Seluruh perangkat telekomunikasi, perangkat jaringan, dan infrastruktur yang digunakan oleh PIHAK KEDUA wajib memenuhi standar teknis, sertifikasi, dan persyaratan perangkat yang ditetapkan oleh Kementerian Komunikasi dan Digital (KOMDIGI) serta peraturan perundang-undangan yang berlaku.</li>
            <li>PIHAK KEDUA bertanggung jawab memastikan perangkat yang digunakan memiliki sertifikasi dan perizinan yang dipersyaratkan, termasuk ketentuan mengenai perangkat telekomunikasi dan penggunaan frekuensi radio apabila relevan.</li>
            <li>PIHAK KEDUA wajib melakukan pemeliharaan, pemeriksaan, dan penggantian perangkat apabila ditemukan kondisi yang tidak memenuhi standar teknis atau membahayakan keselamatan.</li>
            <li>PIHAK PERTAMA berhak melakukan pemeriksaan teknis terhadap perangkat dan infrastruktur yang terhubung dengan jaringan PIHAK PERTAMA.</li>
            <li>Apabila ditemukan perangkat yang tidak sesuai standar, PIHAK PERTAMA berhak meminta PIHAK KEDUA melakukan perbaikan atau penggantian dalam jangka waktu yang ditentukan.</li>
            <li>Seluruh aset dan perangkat yang dimiliki PIHAK KEDUA tetap menjadi hak milik PIHAK KEDUA, sepanjang tidak terdapat perjanjian lain yang secara khusus mengatur pengalihan kepemilikan aset.</li>
        </ol>

        <h3>PASAL 5<br>KESELAMATAN KERJA DAN KEPATUHAN OPERASIONAL</h3>
        <ol>
            <li>PIHAK KEDUA wajib memastikan seluruh kegiatan pembangunan, pemasangan, pemeliharaan, dan perbaikan jaringan dilakukan dengan memperhatikan ketentuan keselamatan dan kesehatan kerja (K3).</li>
            <li>PIHAK KEDUA wajib mematuhi seluruh peraturan pemerintah mengenai keselamatan kerja, ketenagakerjaan, penggunaan fasilitas umum, pemasangan jaringan telekomunikasi, serta ketentuan lain yang relevan.</li>
            <li>PIHAK KEDUA wajib menyediakan dan memastikan penggunaan alat pelindung diri (APD) yang sesuai bagi seluruh pekerja atau teknisi yang terlibat dalam kegiatan operasional.</li>
            <li>PIHAK KEDUA bertanggung jawab atas keselamatan pekerja, teknisi, kontraktor, maupun pihak lain yang berada di bawah pengawasan atau penugasan PIHAK KEDUA.</li>
            <li>PIHAK KEDUA wajib memastikan seluruh kegiatan operasional tidak membahayakan masyarakat, pengguna jalan, lingkungan, maupun fasilitas umum.</li>
            <li>Segala biaya, kerugian, tuntutan, dan konsekuensi yang timbul akibat kelalaian PIHAK KEDUA dalam memenuhi ketentuan keselamatan kerja menjadi tanggung jawab PIHAK KEDUA sepanjang dapat dibuktikan sebagai akibat tindakan atau kelalaian PIHAK KEDUA.</li>
        </ol>

        <h3>PASAL 6<br>PERIZINAN DAN KEPATUHAN TERHADAP PERATURAN PEMERINTAH</h3>
        <ol>
            <li>PIHAK KEDUA wajib memastikan bahwa seluruh kegiatan operasional POP yang menjadi tanggung jawabnya dilaksanakan sesuai dengan ketentuan hukum dan peraturan pemerintah yang berlaku.</li>
            <li>PIHAK KEDUA bertanggung jawab atas pemenuhan izin, persetujuan, dan persyaratan administratif maupun teknis yang menjadi kewajibannya sebagai pengelola infrastruktur dan kegiatan operasional di wilayahnya.</li>
            <li>PIHAK KEDUA dilarang melakukan kegiatan yang bertentangan dengan hukum, termasuk tetapi tidak terbatas pada penggunaan perangkat ilegal, pemanfaatan fasilitas tanpa izin, pelanggaran ketentuan ketenagakerjaan, dan pelanggaran keselamatan kerja.</li>
            <li>Segala kejadian, kecelakaan, pelanggaran hukum, tuntutan pihak ketiga, pemeriksaan instansi pemerintah, sanksi administratif, maupun perkara hukum yang timbul akibat tindakan, kelalaian, atau pelanggaran PIHAK KEDUA terhadap ketentuan peraturan perundang-undangan menjadi tanggung jawab PIHAK KEDUA.</li>
            <li>PIHAK PERTAMA tidak bertanggung jawab atas kerugian, tuntutan, sanksi, atau konsekuensi hukum yang timbul akibat tindakan atau kelalaian PIHAK KEDUA sebagaimana dimaksud pada ayat 4, sepanjang bukan merupakan akibat kesalahan, kelalaian, atau pelanggaran PIHAK PERTAMA sendiri.</li>
            <li>Apabila suatu kejadian melibatkan tanggung jawab kedua belah pihak, penyelesaiannya dilakukan berdasarkan porsi kesalahan, kewajiban, dan tanggung jawab masing-masing pihak sesuai ketentuan hukum yang berlaku.</li>
        </ol>

        <h3>PASAL 7<br>TANGGUNG JAWAB OPERASIONAL POP</h3>
        <ol>
            <li>PIHAK KEDUA bertanggung jawab terhadap kegiatan operasional jaringan lokal yang berada dalam pengelolaannya.</li>
            <li>PIHAK KEDUA wajib menjaga kondisi jaringan distribusi, perangkat, kabel, tiang, panel, dan infrastruktur pendukung lainnya yang berada di bawah penguasaannya.</li>
            <li>PIHAK KEDUA wajib menyediakan tenaga teknis yang memadai untuk mendukung kegiatan operasional dan pemeliharaan jaringan.</li>
            <li>PIHAK KEDUA wajib menindaklanjuti laporan gangguan pelanggan sesuai standar waktu penanganan yang ditetapkan.</li>
            <li>PIHAK KEDUA wajib memberikan laporan gangguan, pemeliharaan, perubahan topologi, dan kegiatan operasional lainnya kepada PIHAK PERTAMA apabila diminta.</li>
            <li>PIHAK KEDUA dilarang melakukan perubahan konfigurasi, topologi, atau koneksi yang berdampak terhadap jaringan utama tanpa persetujuan PIHAK PERTAMA.</li>
            <li>PIHAK PERTAMA berhak melakukan pengawasan dan evaluasi terhadap pelaksanaan operasional POP.</li>
        </ol>

        <h3>PASAL 8<br>ADMINISTRASI, PELANGGAN, DAN SISTEM LAYANAN</h3>
        <ol>
            <li>Pengelolaan administrasi pelanggan, penetapan tarif layanan, aktivasi, penonaktifan, penagihan, serta kebijakan layanan mengikuti sistem dan ketentuan yang ditetapkan PIHAK PERTAMA.</li>
            <li>PIHAK KEDUA wajib menggunakan sistem administrasi dan mekanisme pelaporan yang ditetapkan PIHAK PERTAMA.</li>
            <li>PIHAK KEDUA dilarang menetapkan tarif, memberikan promosi, atau membuat kebijakan layanan yang bertentangan dengan ketentuan PIHAK PERTAMA.</li>
            <li>PIHAK KEDUA wajib menjaga kerahasiaan data pelanggan dan tidak diperkenankan menggunakan atau menyebarluaskan data tersebut di luar kepentingan kerja sama.</li>
            <li>Hak dan kewajiban PIHAK KEDUA atas kompensasi, bagi hasil, atau bentuk imbalan operasional lainnya diatur dalam kesepakatan komersial tersendiri atau lampiran yang merupakan bagian tidak terpisahkan dari perjanjian ini.</li>
            <li>Perjanjian ini tidak secara otomatis mengalihkan kepemilikan infrastruktur, perangkat, maupun aset fisik milik PIHAK KEDUA kepada PIHAK PERTAMA.</li>
        </ol>

        <h3>PASAL 9<br>LARANGAN</h3>
        <p>PIHAK KEDUA dilarang:</p>
        <ol>
            <li>Mengambil bandwidth dari pihak lain tanpa persetujuan tertulis PIHAK PERTAMA.</li>
            <li>Menjual atau menyalurkan kembali bandwidth yang diperoleh dari PIHAK PERTAMA di luar wilayah dan ketentuan kerja sama.</li>
            <li>Menggunakan nama, identitas, logo, atau merek PIHAK PERTAMA untuk kepentingan di luar kerja sama tanpa persetujuan.</li>
            <li>Melakukan tindakan yang merusak, mengganggu, atau merugikan jaringan dan reputasi PIHAK PERTAMA.</li>
            <li>Mengalihkan kerja sama atau memberikan pengelolaan POP kepada pihak ketiga tanpa persetujuan tertulis PIHAK PERTAMA.</li>
            <li>Melakukan kegiatan yang melanggar ketentuan perizinan dan peraturan pemerintah.</li>
            <li>Menyampaikan informasi yang tidak benar mengenai layanan, tarif, atau kebijakan PIHAK PERTAMA kepada pelanggan maupun pihak lain.</li>
        </ol>

        <h3>PASAL 10<br>KERAHASIAAN DAN PERLINDUNGAN INFORMASI</h3>
        <ol>
            <li>PARA PIHAK wajib menjaga kerahasiaan seluruh informasi teknis, komersial, administrasi, data pelanggan, konfigurasi jaringan, dan informasi lainnya yang diperoleh selama berlangsungnya kerja sama.</li>
            <li>Informasi tersebut tidak boleh diberikan kepada pihak ketiga tanpa persetujuan tertulis dari pihak pemilik informasi, kecuali diwajibkan oleh ketentuan hukum.</li>
            <li>Kewajiban menjaga kerahasiaan tetap berlaku meskipun perjanjian telah berakhir.</li>
        </ol>

        <h3>PASAL 11<br>JANGKA WAKTU DAN PENGAKHIRAN KERJA SAMA</h3>
        <ol>
            <li>Perjanjian ini berlaku selama ______ tahun sejak tanggal ditandatangani dan dapat diperpanjang berdasarkan kesepakatan PARA PIHAK.</li>
            <li>Salah satu pihak dapat mengakhiri kerja sama dengan pemberitahuan tertulis paling lambat 30 (tiga puluh) hari kalender sebelumnya.</li>
            <li>PIHAK PERTAMA berhak mengakhiri kerja sama secara sepihak apabila PIHAK KEDUA:
                <ol type="a">
                    <li>Melanggar ketentuan penyediaan bandwidth sebagaimana dimaksud dalam Pasal 2.</li>
                    <li>Tidak memenuhi kewajiban pembayaran.</li>
                    <li>Melakukan pelanggaran hukum yang berdampak terhadap PIHAK PERTAMA.</li>
                    <li>Melakukan tindakan yang merugikan jaringan, pelanggan, atau reputasi PIHAK PERTAMA.</li>
                    <li>Tidak melakukan perbaikan atas pelanggaran setelah diberikan teguran tertulis.</li>
                </ol>
            </li>
            <li>Pengakhiran kerja sama tidak menghapus kewajiban pembayaran, penyelesaian hak dan kewajiban, serta tanggung jawab yang telah timbul sebelum tanggal pengakhiran.</li>
            <li>Setelah kerja sama berakhir, PARA PIHAK wajib menyelesaikan kewajiban administrasi dan komersial masing-masing.</li>
        </ol>

        <h3>PASAL 12<br>KEADAAN KAHAR (FORCE MAJEURE)</h3>
        <ol>
            <li>Keadaan kahar adalah keadaan di luar kemampuan dan kendali wajar PARA PIHAK yang mengakibatkan terhambatnya pelaksanaan kewajiban dalam perjanjian ini.</li>
            <li>Keadaan tersebut meliputi bencana alam, kebakaran besar, perang, kerusuhan, kebijakan pemerintah, gangguan infrastruktur umum berskala luas, dan kejadian lain yang memenuhi kriteria keadaan kahar menurut hukum.</li>
            <li>Pihak yang mengalami keadaan kahar wajib memberitahukan secara tertulis kepada pihak lainnya paling lambat 7 (tujuh) hari kalender sejak terjadinya keadaan tersebut.</li>
            <li>PARA PIHAK akan melakukan musyawarah untuk menentukan langkah penyelesaian dan kelanjutan kerja sama.</li>
        </ol>

        <h3>PASAL 13<br>PENYELESAIAN PERSELISIHAN</h3>
        <ol>
            <li>Setiap perselisihan yang timbul akibat pelaksanaan perjanjian ini akan diselesaikan terlebih dahulu melalui musyawarah untuk mencapai mufakat.</li>
            <li>Apabila musyawarah tidak mencapai kesepakatan dalam waktu 30 (tiga puluh) hari kalender, PARA PIHAK sepakat menyelesaikan perselisihan melalui jalur hukum sesuai ketentuan peraturan perundang-undangan yang berlaku di Indonesia.</li>
            <li>Perjanjian ini tunduk pada hukum Republik Indonesia.</li>
        </ol>

        <h3>PASAL 14<br>KETENTUAN PENUTUP</h3>
        <ol>
            <li>Hal-hal yang belum diatur dalam perjanjian ini akan diatur kemudian melalui addendum atau kesepakatan tertulis yang disetujui PARA PIHAK.</li>
            <li>Setiap perubahan terhadap perjanjian ini hanya berlaku apabila disepakati secara tertulis oleh PARA PIHAK.</li>
            <li>Lampiran, ketentuan teknis, daftar harga bandwidth, standar operasional, dan kesepakatan komersial merupakan bagian yang tidak terpisahkan dari perjanjian ini.</li>
            <li>Perjanjian ini dibuat dalam 2 (dua) rangkap asli, masing-masing mempunyai kekuatan hukum yang sama.</li>
            <li>PARA PIHAK menyatakan telah membaca, memahami, dan menyetujui seluruh ketentuan dalam perjanjian ini tanpa adanya paksaan dari pihak mana pun.</li>
        </ol>

        <p style="margin-top:20px;">Demikian perjanjian ini dibuat dan ditandatangani oleh PARA PIHAK dalam keadaan sadar dan tanpa tekanan dari pihak mana pun.</p>

        <div class="ttd-area">
            <div class="ttd-col">
                <div class="nama-pihak">PIHAK PERTAMA<br>PT AREA NEAR URBAN NETSINDO</div>
                <div class="materai">Materai Rp10.000</div>
                <div class="garis-ttd">
                    Nama: ____________________<br>
                    Jabatan: ____________________
                </div>
            </div>
            <div class="ttd-col">
                <div class="nama-pihak">PIHAK KEDUA<br>PENGELOLA POP / MITRA</div>
                <div class="materai">Materai Rp10.000</div>
                <div class="garis-ttd">
                    Nama: <?= htmlspecialchars($nama_mitra) ?><br>
                    Jabatan: ____________________
                </div>
            </div>
        </div>

    </div>
</div>
<?php else: ?>
<div class="page-wrapper" style="text-align:center; padding:80px 40px;">
    <i class="fas fa-file-contract" style="font-size:3rem; color:#cbd5e1; margin-bottom:20px;"></i>
    <h4 style="color:#5b6b82;">Pilih Mitra Terlebih Dahulu</h4>
    <p style="color:#94a3b8;">Gunakan dropdown di atas untuk memilih mitra, lalu kontrak akan otomatis ter-generate.</p>
</div>
<?php endif; ?>

</body>
</html>
<?php
ob_end_flush();
?>
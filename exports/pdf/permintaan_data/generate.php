<?php
/**
 * generate.php — PDF Generator untuk E-Ticket Permintaan Data.
 *
 * Tugas:
 *   1. Mengambil data permintaan dari database berdasarkan nomor tiket.
 *   2. Membaca template HTML dan CSS dari folder terpisah.
 *   3. Menjalankan Dompdf untuk menghasilkan file PDF.
 *   4. Output stream PDF langsung ke browser (download).
 *
 * Endpoint ini dipanggil melalui route /exports/pdf/permintaan-data
 * dengan parameter GET: ?tiket=BMKG-JMB-DDMMYY-<4-20 karakter alfanumerik>
 *
 * JANGAN akses file ini secara langsung. Gunakan melalui router (public/index.php).
 */

// ===== 1. Bootstrap: Autoload Composer & Koneksi DB =====
$projectRoot = dirname(__DIR__, 3); // dari exports/pdf/permintaan_data → root project
require_once $projectRoot . '/includes/runtime-errors.php';
require_once $projectRoot . '/includes/session.php';

// Load Composer autoload (untuk Dompdf)
$autoloadPath = $projectRoot . '/vendor/autoload.php';
if (!file_exists($autoloadPath)) {
    http_response_code(500);
    die('Composer autoload tidak ditemukan. Jalankan "composer install" terlebih dahulu.');
}
require_once $autoloadPath;

// Load koneksi database
require_once $projectRoot . '/config/koneksi.php';
require_once $projectRoot . '/includes/permintaan-data-ticket-security.php';

use Dompdf\Dompdf;
use Dompdf\Options;

// ===== 2. Validasi Parameter =====
$nomorTiket = normalizePermintaanTicketNumber((string) ($_GET['tiket'] ?? ''));

if ($nomorTiket === null) {
    recordPermintaanTicketFailure($koneksi);
    http_response_code(400);
    die('Parameter tiket tidak valid.');
}

$retryAfter = getPermintaanTicketRetryAfter($koneksi);
if ($retryAfter > 0) {
    http_response_code(429);
    header('Retry-After: ' . $retryAfter);
    die('Batas percobaan tiket tercapai. Silakan coba lagi setelah beberapa saat.');
}

// ===== 3. Ambil Data dari Database =====
$stmt = $koneksi->prepare("SELECT * FROM permintaan_data WHERE nomor_tiket = ? LIMIT 1");
if (!$stmt) {
    http_response_code(500);
    die('Gagal mempersiapkan query database.');
}

$stmt->bind_param("s", $nomorTiket);
$stmt->execute();
$result = $stmt->get_result();
$data = ($result instanceof mysqli_result) ? $result->fetch_assoc() : null;

if ($result instanceof mysqli_result) {
    $result->free();
}
$stmt->close();

if ($data === null) {
    recordPermintaanTicketFailure($koneksi);
    http_response_code(404);
    die('Data permintaan tidak ditemukan untuk tiket: ' . htmlspecialchars($nomorTiket, ENT_QUOTES, 'UTF-8'));
}

if (!$koneksi->query(
    "CREATE TABLE IF NOT EXISTS permintaan_data_pengaturan (
        id TINYINT UNSIGNED PRIMARY KEY,
        nomor_contact_person VARCHAR(30) NOT NULL DEFAULT ''
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
)) {
    http_response_code(500);
    die('Gagal menyiapkan pengaturan contact person.');
}
if (!$koneksi->query("INSERT IGNORE INTO permintaan_data_pengaturan (id, nomor_contact_person) VALUES (1, '')")) {
    http_response_code(500);
    die('Gagal memuat pengaturan contact person.');
}

$contactPersonNumber = '';
$stmtContact = $koneksi->prepare("SELECT nomor_contact_person FROM permintaan_data_pengaturan WHERE id = 1 LIMIT 1");
if (!$stmtContact) {
    http_response_code(500);
    die('Gagal mempersiapkan query contact person.');
}
$stmtContact->execute();
$contactResult = $stmtContact->get_result();
if ($contactResult instanceof mysqli_result) {
    $contactRow = $contactResult->fetch_assoc();
    $contactPersonNumber = trim((string) ($contactRow['nomor_contact_person'] ?? ''));
    $contactResult->free();
}
$stmtContact->close();

$contactPersonWhatsapp = preg_replace('/\D/', '', $contactPersonNumber);
if (is_string($contactPersonWhatsapp) && str_starts_with($contactPersonWhatsapp, '0')) {
    $contactPersonWhatsapp = '62' . substr($contactPersonWhatsapp, 1);
}

// ===== 4. Siapkan Aset: CSS & Logo =====

// Baca CSS dari file terpisah
$cssPath = __DIR__ . '/css/eticket.css';
$css = file_exists($cssPath) ? (string) file_get_contents($cssPath) : '';

// Encode logo BMKG ke base64 (Dompdf butuh inline data URI untuk gambar)
$logoPath = $projectRoot . '/public/assets/Logo_BMKG_(2010).png';
$logoBase64 = '';
if (file_exists($logoPath)) {
    $logoData = file_get_contents($logoPath);
    if ($logoData !== false) {
        $logoBase64 = 'data:image/png;base64,' . base64_encode($logoData);
    }
}

// ===== 5. Render Template HTML =====
// Menggunakan output buffering agar template bisa pakai PHP syntax biasa
ob_start();
require __DIR__ . '/templates/eticket.php';
$html = (string) ob_get_clean();

// ===== 6. Generate PDF dengan Dompdf =====
$options = new Options();
$options->set('isRemoteEnabled', false);      // Tidak perlu load remote resources
$options->set('isPhpEnabled', false);          // Keamanan: nonaktifkan PHP di template
$options->set('defaultFont', 'Helvetica');     // Font default
$options->set('defaultMediaType', 'print');    // Media type print
$options->set('isFontSubsettingEnabled', true);// Optimalkan ukuran file

$dompdf = new Dompdf($options);
$dompdf->loadHtml($html, 'UTF-8');
// Set ukuran kertas A4 dengan margin 18mm di semua sisi (1mm = 2.835 pt)
// Format: [top, right, bottom, left] dalam satuan pt
$dompdf->setPaper('A4', 'portrait');
$dompdf->render();

// ===== 7. Output PDF ke Browser (Download) =====
// Buat nama file yang aman dari nomor tiket
$safeFileName = 'e-ticket-' . preg_replace('/[^A-Za-z0-9\-]/', '', $nomorTiket) . '.pdf';

// Stream PDF — parameter kedua: true = download, false = inline view
$dompdf->stream($safeFileName, [
    'Attachment' => true,  // Force download
    'compress'   => true,  // Compress output
]);

exit;

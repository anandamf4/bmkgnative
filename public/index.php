<?php
/**
 * Front Controller & Router terpusat untuk project bmkgnative.
 */

require_once __DIR__ . '/../includes/runtime-errors.php';
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/request-validation.php';

// Hubungkan koneksi database secara global
require_once __DIR__ . '/../config/koneksi.php';

// Ambil path request
$requestUri = $_SERVER['REQUEST_URI'];
$scriptName = $_SERVER['SCRIPT_NAME'];

// Hitung base path untuk mendukung akses subfolder (misal: http://localhost/bmkgnative/)
$basePath = str_replace('/index.php', '', $scriptName);
$basePath = preg_replace('/\/public$/', '', $basePath); // Hilangkan /public agar transparan di URL
define('BASE_PATH', $basePath);

$route = parse_url($requestUri, PHP_URL_PATH);

if ($basePath !== '' && strpos($route, $basePath) === 0) {
    $route = substr($route, strlen($basePath));
}

$route = '/' . trim($route, '/');

// Jika ada public/ eksplisit di URL, bersihkan agar tetap ter-route dengan benar
if ($route === '/public') {
    $route = '/';
} elseif (strpos($route, '/public/') === 0) {
    $route = '/' . ltrim(substr($route, 8), '/');
}

if (!hasValidRequestParameterShapes($route, $_GET, $_POST)) {
    http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Parameter request tidak valid.');
}

// Routing Map
$routes = [
    // --- Public Routes ---
    '/' => 'views/public/home.php',
    '/index.php' => 'views/public/home.php',
    '/profil' => 'views/public/profil.php',
    '/daftar-pegawai' => 'views/public/daftar-pegawai.php',
    '/internship' => 'views/public/internship.php',
    '/struktur-organisasi' => 'views/public/struktur-organisasi.php',
    '/tentang-kami' => 'views/public/tentang-kami.php',
    
    '/prakiraan' => 'views/public/prakiraan.php',
    '/prakiraan-cuaca-harian' => 'views/public/prakiraan-cuaca-harian.php',
    '/prakiraan-kecamatan' => 'views/public/prakiraan-kecamatan.php',
    '/warning-mews' => 'views/public/warning-mews.php',
    '/potensi-hujan-harian' => 'views/public/potensi-hujan-harian.php',
    '/peringatan-dini-cuaca-3-hari' => 'views/public/peringatan-dini-cuaca-3-hari.php',
    '/prakicu-perairan' => 'views/public/prakicu-perairan.php',
    '/prakicu-pelabuhan' => 'views/public/prakicu-pelabuhan.php',
    '/prakicu-mingguan' => 'views/public/prakicu-mingguan.php',
    '/prakiraan-iklim' => 'views/public/prakiraan-iklim.php',
    '/cuaca-bandara' => 'views/public/cuaca-bandara.php',
    
    '/hotspot' => 'views/public/hotspot.php',
    '/satelit' => 'views/public/satelit.php',
    '/ikhtisar-cuaca' => 'views/public/ikhtisar-cuaca.php',
    '/kualitas-udara' => 'views/public/kualitas-udara.php',
    
    '/publikasi' => 'views/public/publikasi.php',
    '/berita' => 'views/public/berita.php',
    '/berita-detail' => 'views/public/berita-detail.php',
    '/buletin' => 'views/public/buletin.php',
    '/buletin-detail' => 'views/public/buletin-detail.php',
    '/kegiatan-terkini' => 'views/public/kegiatan-terkini.php',
    '/kegiatan-terkini-detail' => 'views/public/kegiatan-terkini-detail.php',
    
    '/layanan-publik' => 'views/public/layanan-publik.php',
    '/indeks-kepuasan-masyarakat' => 'views/public/indeks-kepuasan-masyarakat.php',
    '/permintaan-data' => 'views/public/permintaan-data.php',
    '/permintaan-data/file' => 'views/public/permintaan-data-file.php',
    '/kritik-dan-saran' => 'views/public/kritik-dan-saran.php',
    '/contact-us' => 'views/public/contact-us.php',

    // --- PDF Export Routes ---
    '/exports/pdf/permintaan-data' => 'exports/pdf/permintaan_data/generate.php',

    // --- Dashboard / Admin Routes ---
    '/auth/login' => 'views/auth/login.php',
    '/dashboard' => 'views/dashboard/index.php',
    '/dashboard/index.php' => 'views/dashboard/index.php',
    '/auth/logout' => 'views/auth/logout.php',
    
    // CRUD dashboard
    '/dashboard/berita' => 'views/dashboard/berita.php',
    '/dashboard/buletin' => 'views/dashboard/buletin.php',
    '/dashboard/kegiatan-terkini' => 'views/dashboard/kegiatan-terkini.php',
    '/dashboard/daftar-pegawai' => 'views/dashboard/daftar-pegawai.php',
    '/dashboard/internship' => 'views/dashboard/internship.php',
    '/dashboard/struktur-organisasi' => 'views/dashboard/struktur-organisasi.php',
    '/dashboard/tentang-kami' => 'views/dashboard/tentang-kami.php',
    
    '/dashboard/prakiraan-cuaca-harian' => 'views/dashboard/prakiraan-cuaca-harian.php',
    '/dashboard/warning-mews' => 'views/dashboard/warning-mews.php',
    '/dashboard/potensi-hujan-harian' => 'views/dashboard/potensi-hujan-harian.php',
    '/dashboard/peringatan-dini-cuaca-3-hari' => 'views/dashboard/peringatan-dini-cuaca-3-hari.php',
    '/dashboard/prakicu-perairan' => 'views/dashboard/prakicu-perairan.php',
    '/dashboard/prakicu-pelabuhan' => 'views/dashboard/prakicu-pelabuhan.php',
    '/dashboard/prakicu-mingguan' => 'views/dashboard/prakicu-mingguan.php',
    '/dashboard/prakiraan-iklim' => 'views/dashboard/prakiraan-iklim.php',
    
    '/dashboard/hotspot' => 'views/dashboard/hotspot.php',
    '/dashboard/ikhtisar-cuaca' => 'views/dashboard/ikhtisar-cuaca.php',
    '/dashboard/indeks-kepuasan-masyarakat' => 'views/dashboard/indeks-kepuasan-masyarakat.php',
    '/dashboard/permintaan-data' => 'views/dashboard/permintaan-data.php',
    '/dashboard/kritik-dan-saran' => 'views/dashboard/kritik-dan-saran.php',
    '/dashboard/contact-us' => 'views/dashboard/contact-us.php',

    // --- API Endpoints (Dashboard) ---
    '/api/dashboard-chart' => 'public/api/dashboard-chart.php',
    '/api/dashboard-log'   => 'public/api/dashboard-log.php',
];

// Cek apakah route ada di map
if (array_key_exists($route, $routes)) {
    $viewFile = __DIR__ . '/../' . $routes[$route];
    if (file_exists($viewFile)) {
        // Daftarkan route path global agar views tahu base_path jika butuh
        $GLOBALS['current_route'] = $route;
        $GLOBALS['base_path'] = $basePath;
        require_once $viewFile;
        exit;
    }
}

// Halaman Tidak Ditemukan (404)
http_response_code(404);
$pageTitle = "404 - Halaman Tidak Ditemukan";
require_once __DIR__ . '/../includes/header.php';
?>
<section class="container" style="padding: 100px 20px; text-align: center;">
    <h2 style="font-size: 80px; color: #dc3545; margin-bottom: 20px;">404</h2>
    <h3>Halaman Tidak Ditemukan</h3>
    <p style="margin: 20px 0; color: #6c757d;">Maaf, halaman yang Anda cari tidak tersedia atau telah dipindahkan.</p>
    <a href="<?php echo htmlspecialchars($basePath); ?>/" class="btn btn-primary" style="display: inline-block; padding: 10px 20px; background: #0056b3; color: #fff; text-decoration: none; border-radius: 4px;">Kembali ke Beranda</a>
</section>
<?php
require_once __DIR__ . '/../includes/footer.php';
?>

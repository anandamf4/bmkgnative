<?php
require_once __DIR__ . '/../../includes/request-validation.php';

$adm2 = queryStringParam('adm2', '', 16);
// Nama diambil dari kode wilayah, bukan dari URL, sehingga ?nama= tidak berpengaruh apa pun
$daftarKabupaten = [
    '15.01' => 'Kerinci', '15.02' => 'Merangin', '15.03' => 'Sarolangun', '15.04' => 'Batang Hari',
    '15.05' => 'Muaro Jambi', '15.06' => 'Tanjung Jabung Barat', '15.07' => 'Tanjung Jabung Timur',
    '15.08' => 'Bungo', '15.09' => 'Tebo', '15.71' => 'Kota Jambi', '15.72' => 'Kota Sungai Penuh',
];
$dayInput = queryStringParam('day', '0', 2);
$selectedDay = $dayInput !== null && preg_match('/^[0-9]{1,2}$/', $dayInput) === 1
    ? (int) $dayInput
    : -1;

if (
    $adm2 === null
    || ($adm2 !== '' && !isset($daftarKabupaten[$adm2]))
    || $selectedDay < 0
    || $selectedDay > 10
) {
    http_response_code(400);
    exit('Parameter prakiraan tidak valid.');
}

$namaKabupaten = $daftarKabupaten[$adm2] ?? 'Kabupaten';

$pageTitle = "Prakiraan Kecamatan {$namaKabupaten} - Website Informasi BMKG";
include __DIR__ . '/../../includes/header.php';

$versiCSS    = assetVersion(__DIR__ . '/../../public/assets/css/prakiraan-cuaca.css');
$versimCSS   = assetVersion(__DIR__ . '/../../public/assets/css/prakiraan-cuaca-mobile.css');
$versiJS     = assetVersion(__DIR__ . '/../../public/assets/js/prakiraan-kecamatan.js');
?>

<link
    rel="stylesheet"
    href="<?php echo BASE_PATH; ?>/assets/css/prakiraan-cuaca.css?v=<?= $versiCSS ?>"
>

<link
    rel="stylesheet"
    href="<?php echo BASE_PATH; ?>/assets/css/prakiraan-cuaca-mobile.css?v=<?= $versimCSS ?>"
>

<main class="prakiraan-page">
    <section class="prakiraan-hero">
        <div class="container">
            <div class="hero-wrapper fade-in">
                <div class="hero-content">
                    <a href="<?php echo BASE_PATH; ?>/prakiraan-cuaca-harian" class="hero-back-btn" title="Kembali ke daftar kabupaten">← Kembali</a>
                    <div class="hero-badge" id="api-status-badge">
                        <span class="badge-dot" id="badge-dot"></span>
                        <span id="badge-text">Menghubungkan...</span>
                    </div>
                    <h1 class="hero-title">
                        Prakiraan Cuaca Harian
                        <span><?= htmlspecialchars($namaKabupaten, ENT_QUOTES, 'UTF-8') ?></span>
                    </h1>
                    <div class="hero-meta-wrapper">
                        <div class="hero-meta-card">
                            <div class="hero-meta-icon">🕒</div>
                            <div class="hero-meta-content">
                                <span class="hero-meta-label">Update Terakhir</span>
                                <div id="last-update" class="hero-meta-value">Memuat data terbaru...</div>
                            </div>
                        </div>
                        <div class="hero-meta-card">
                            <div class="hero-meta-icon">🏛️</div>
                            <div class="hero-meta-content">
                                <span class="hero-meta-label">Sumber Data</span>
                                <div class="hero-meta-text">BMKG</div>
                            </div>
                        </div>
                        <div class="hero-meta-card">
                            <div class="hero-meta-icon">📍</div>
                            <div class="hero-meta-content">
                                <span class="hero-meta-label">Wilayah</span>
                                <div class="hero-meta-text"><?= htmlspecialchars($namaKabupaten, ENT_QUOTES, 'UTF-8') ?>, Provinsi Jambi</div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="hero-decoration">
                    <div class="hero-circle hero-circle-1"></div>
                    <div class="hero-circle hero-circle-2"></div>
                    <div class="hero-circle hero-circle-3"></div>
                    <div class="hero-grid"></div>
                </div>
            </div>
        </div>
    </section>

    <section class="prakiraan-toolbar">
        <div class="container">
            <div class="toolbar-wrapper">
                <div class="search-box">
                    <label for="search-wilayah" class="toolbar-label">Cari Kecamatan</label>
                    <div class="input-wrapper">
                        <span class="input-icon">🔍</span>
                        <input type="text" id="search-wilayah" placeholder="Cari nama kecamatan lalu tekan Enter..." autocomplete="off">
                    </div>
                </div>
                <div class="filter-box">
                    <label for="filter-cuaca" class="toolbar-label">Filter Cuaca</label>
                    <div class="select-wrapper">
                        <select id="filter-cuaca">
                            <option value="all">Semua Kondisi</option>
                            <option value="Cerah">Cerah</option>
                            <option value="Cerah Berawan">Cerah Berawan</option>
                            <option value="Berawan">Berawan</option>
                            <option value="Hujan Ringan">Hujan Ringan</option>
                            <option value="Petir">Petir</option>
                        </select>
                        <span class="select-arrow"></span>
                    </div>
                </div>
            </div>
            <div id="day-filter" class="day-filter"></div>
        </div>
    </section>

    <section class="prakiraan-content">
        <div class="container">
            <div class="content-header">
                <div id="total-wilayah" class="total-wilayah">Memuat data kecamatan...</div>
            </div>
            <div id="loading-cuaca" class="loading-cuaca">
                <div class="spinner"></div>
                <p>Memuat data prakiraan cuaca kecamatan...</p>
            </div>
            <div id="error-cuaca" class="error-cuaca" style="display: none;">
                <div class="error-icon">⚠️</div>
                <div class="error-content">
                    <h3>Terjadi Kesalahan</h3>
                    <p>Gagal memuat data prakiraan cuaca kecamatan.</p>
                </div>
            </div>
            <div id="empty-result" class="empty-result" style="display: none;">
                <div class="empty-icon">🌦️</div>
                <h3>Data Tidak Ditemukan</h3>
                <p>Coba gunakan kata kunci lain atau ubah filter cuaca.</p>
            </div>
            <div id="kecamatan-container" class="kecamatan-container"></div>
        </div>
    </section>
</main>

<script>
    const BASE_PATH = <?= json_encode(BASE_PATH) ?>;
    const PAGE_ADM2        = <?= json_encode($adm2, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    const PAGE_NAMA        = <?= json_encode($namaKabupaten, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    const PAGE_INITIAL_DAY = <?= json_encode($selectedDay, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
</script>

<script src="<?php echo BASE_PATH; ?>/assets/js/prakiraan-kecamatan.js?v=<?= $versiJS ?>"></script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>

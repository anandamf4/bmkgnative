<?php
$pageTitle = "Cuaca Bandara - Website Informasi BMKG";
require_once __DIR__ . '/../../config/koneksi.php';
include __DIR__ . '/../../includes/header.php';

$versiCSS = (int) @filemtime(__DIR__ . "/../../public/assets/css/cuaca-bandara.css");
$versiJS  = (int) @filemtime(__DIR__ . "/../../public/assets/js/cuaca-bandara.js");

$defaultIcao = 'WIJJ';
?>

<link rel="stylesheet" href="<?php echo BASE_PATH; ?>/assets/css/cuaca-bandara.css?v=<?php echo $versiCSS; ?>">

<main class="cb-page">
    <div class="container">

        <!-- ============================================
             HERO — STATION PLACARD
        ============================================ -->
        <section class="cb-hero">

            <div class="cb-hero-top">

                <div class="cb-hero-badge">
                    <span class="cb-blip" id="cb-status-blip"></span>
                    <span id="cb-status-text">Menghubungkan...</span>
                </div>

                <div class="cb-hero-icao" id="cb-icao-tag"><?php echo htmlspecialchars($defaultIcao, ENT_QUOTES, 'UTF-8'); ?></div>

            </div>

            <h1 class="cb-hero-title" id="cb-station-name">Memuat data stasiun...</h1>
            <p class="cb-hero-sub">Bandar Udara &middot; Laporan Cuaca Penerbangan (Aviation Weather Report)</p>

            <div class="cb-hero-grid">

                <div class="cb-hero-stat">
                    <span class="cb-hero-stat-label">WMO ID</span>
                    <span class="cb-hero-stat-value" id="cb-wmo-id">–</span>
                </div>

                <div class="cb-hero-stat">
                    <span class="cb-hero-stat-label">Koordinat</span>
                    <span class="cb-hero-stat-value" id="cb-coord">–</span>
                </div>

                <div class="cb-hero-stat">
                    <span class="cb-hero-stat-label">Elevasi</span>
                    <span class="cb-hero-stat-value" id="cb-elevation">–</span>
                </div>

                <div class="cb-hero-stat">
                    <span class="cb-hero-stat-label">Update Terakhir</span>
                    <span class="cb-hero-stat-value" id="cb-updated-at">–</span>
                </div>

            </div>

        </section>

        <!-- ============================================
             INSTRUMENT PANEL — METAR/SPECI & TAF
        ============================================ -->
        <section class="cb-panels">

            <!-- METAR / SPECI -->
            <article class="cb-panel">

                <div class="cb-panel-head">
                    <div class="cb-panel-head-left">
                        <span class="cb-panel-kind" id="cb-metar-kind">METAR</span>
                        <h2>Observasi Terkini</h2>
                    </div>
                    <span class="cb-panel-time" id="cb-metar-time">–</span>
                </div>

                <div class="cb-raw-strip" id="cb-metar-raw">
                    <span class="cb-raw-loading">Memuat kode sandi...</span>
                </div>

                <div class="cb-decode-grid" id="cb-metar-decode">
                    <!-- diisi otomatis oleh JavaScript -->
                </div>

            </article>

            <!-- TAF -->
            <article class="cb-panel cb-panel--taf">

                <div class="cb-panel-head">
                    <div class="cb-panel-head-left">
                        <span class="cb-panel-kind cb-panel-kind--taf">TAF</span>
                        <h2>Prakiraan Terminal</h2>
                    </div>
                    <span class="cb-panel-time" id="cb-taf-time">–</span>
                </div>

                <div class="cb-raw-strip" id="cb-taf-raw">
                    <span class="cb-raw-loading">Memuat kode sandi...</span>
                </div>

                <p class="cb-taf-note">Prakiraan berlaku untuk beberapa periode ke depan &mdash; setiap baris kode mewakili satu perubahan kondisi (BECMG/TEMPO/PROB).</p>

            </article>

        </section>

        <!-- ============================================
             PENJELASAN ISTILAH
        ============================================ -->
        <section class="cb-glossary">

            <h2 class="cb-glossary-title">Mengenal Kode Cuaca Penerbangan</h2>

            <div class="cb-glossary-grid">

                <div class="cb-glossary-item">
                    <span class="cb-glossary-tag">METAR</span>
                    <p><strong>Meteorological Aerodrome Report</strong> &mdash; laporan cuaca rutin bandara yang diterbitkan setiap 30 menit hingga 1 jam. Berisi kondisi angin, jarak pandang, awan, suhu, titik embun, dan tekanan udara saat itu.</p>
                </div>

                <div class="cb-glossary-item">
                    <span class="cb-glossary-tag">SPECI</span>
                    <p><strong>Special Report</strong> &mdash; laporan khusus yang diterbitkan di luar jadwal rutin ketika terjadi perubahan cuaca signifikan secara tiba-tiba, seperti angin kencang mendadak atau penurunan jarak pandang drastis.</p>
                </div>

                <div class="cb-glossary-item">
                    <span class="cb-glossary-tag">TAF</span>
                    <p><strong>Terminal Aerodrome Forecast</strong> &mdash; prakiraan cuaca bandara untuk periode 24&ndash;30 jam ke depan, digunakan pilot dan maskapai untuk perencanaan penerbangan.</p>
                </div>

            </div>

            <a
                href="https://web-aviation.bmkg.go.id/"
                target="_blank"
                rel="noopener noreferrer"
                class="cb-glossary-link"
            >
                Selengkapnya di BMKG Aviation
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M7 17 17 7M8 7h9v9"/></svg>
            </a>

        </section>

    </div>
</main>

<script>
    const BASE_PATH = <?php echo json_encode(rtrim(BASE_PATH, '/')); ?>;
    const CB_DEFAULT_ICAO = <?php echo json_encode($defaultIcao); ?>;
</script>
<script src="<?php echo BASE_PATH; ?>/assets/js/cuaca-bandara.js?v=<?php echo $versiJS; ?>"></script>
<?php include __DIR__ . '/../../includes/footer.php'; ?>
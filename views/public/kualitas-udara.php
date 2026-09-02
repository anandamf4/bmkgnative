<?php
$pageTitle = "Kualitas Udara - Website Informasi BMKG";
require_once __DIR__ . '/../../config/koneksi.php';
include __DIR__ . '/../../includes/header.php';

$versiCSS = (int) @filemtime(__DIR__ . "/../../public/assets/css/kualitas-udara.css");
$versiJS  = (int) @filemtime(__DIR__ . "/../../public/assets/js/kualitas-udara.js");
?>

<link rel="stylesheet" href="<?php echo BASE_PATH; ?>/assets/css/kualitas-udara.css?v=<?php echo $versiCSS; ?>">

<main class="ku-page">
    <div class="container">

        <!-- ============================================
             HERO
        ============================================ -->
        <section class="ku-hero">

            <div class="ku-hero-copy">

                <div class="ku-hero-eyebrow">
                    <span class="ku-hero-dot" id="ku-live-dot"></span>
                    Data Real-time
                </div>

                <h1 class="ku-hero-title">Kualitas Udara</h1>

                <p class="ku-hero-subtitle">
                    Konsentrasi partikel halus PM2.5 per jam untuk Kota Jambi dan Muaro Jambi,
                    diperbarui otomatis mengikuti data terbaru BMKG.
                </p>

                <div class="ku-selector">
                    <label for="kualitas-city-select">Pilih Lokasi</label>
                    <div class="ku-select-wrap">
                        <select id="kualitas-city-select" aria-label="Pilih lokasi kualitas udara">
                            <option value="pm25_jm3.xml">Kota Jambi</option>
                            <option value="pm25_jm4.xml">Muaro Jambi</option>
                        </select>
                        <svg class="ku-select-arrow" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m6 9 6 6 6-6"/></svg>
                    </div>
                </div>

            </div>

            <div class="ku-hero-gauge">

                <div class="ku-gauge-ring" id="ku-gauge-ring">
                    <div class="ku-gauge-inner">
                        <span class="ku-gauge-value" id="kualitas-value">–</span>
                        <span class="ku-gauge-unit">µg/m³</span>
                    </div>
                </div>

                <div class="ku-gauge-meta">
                    <span class="ku-gauge-status" id="kualitas-status">Memuat data...</span>
                    <span class="ku-gauge-location" id="kualitas-location">–</span>
                </div>

            </div>

        </section>

        <!-- ============================================
             META STRIP
        ============================================ -->
        <section class="ku-meta-strip">

            <div class="ku-meta-item">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 8v4l3 3M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18z"/></svg>
                <div>
                    <span class="ku-meta-label">Update Terakhir</span>
                    <span class="ku-meta-value" id="kualitas-updated-at">Memuat data...</span>
                </div>
            </div>

            <div class="ku-meta-item">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="3"/></svg>
                <div>
                    <span class="ku-meta-label">Kategori</span>
                    <span class="ku-meta-value" id="kualitas-category">–</span>
                </div>
            </div>

            <div class="ku-meta-item">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 19h16M4 15l4-5 4 3 4-7 4 4"/></svg>
                <div>
                    <span class="ku-meta-label">Parameter</span>
                    <span class="ku-meta-value">Particulate Matter (PM2.5)</span>
                </div>
            </div>

        </section>

        <!-- ============================================
             CHART
        ============================================ -->
        <section class="ku-chart-card">

            <div class="ku-chart-head">
                <div>
                    <h2 class="ku-chart-title">Grafik Riwayat PM2.5</h2>
                    <p class="ku-chart-sub">Arahkan kursor ke batang untuk melihat nilai detail</p>
                </div>

                <div class="ku-chart-legend">
                    <span class="ku-legend-item ku-legend--baik">Baik</span>
                    <span class="ku-legend-item ku-legend--sedang">Sedang</span>
                    <span class="ku-legend-item ku-legend--tidak-sehat">Tidak Sehat</span>
                    <span class="ku-legend-item ku-legend--sangat-tidak-sehat">Sangat Tidak Sehat</span>
                    <span class="ku-legend-item ku-legend--berbahaya">Berbahaya</span>
                </div>
            </div>

            <div class="ku-chart-body">
                <canvas id="kualitas-chart-canvas" aria-label="Grafik PM2.5 per jam"></canvas>
                <div class="ku-chart-tooltip" id="ku-chart-tooltip" hidden></div>

                <!-- Axis labels -->
                <div class="ku-axis-left" id="ku-axis-left">PM2.5 (µg/m³)</div>
                <div class="ku-axis-bottom" id="ku-axis-bottom">Jam (WIB)</div>

                <p class="ku-chart-empty" id="ku-chart-empty" hidden>Belum ada data grafik untuk ditampilkan.</p>
            </div>

        </section>

        <!-- ============================================
             INFO
        ============================================ -->
        <section class="ku-info-card">
            <h3>Tentang Particulate Matter (PM2.5)</h3>
            <p>PM2.5 adalah partikel udara berukuran lebih kecil dari atau sama dengan 2,5 mikrometer (µm) — sekitar 30 kali lebih kecil dari diameter rambut manusia. Karena ukurannya yang sangat halus, partikel ini dapat terhirup jauh ke dalam saluran pernapasan. 
               Pengukuran konsentrasi PM2.5 pada halaman ini menggunakan metode penyinaran sinar beta (<em>Beta Attenuation Monitoring</em>) dengan satuan mikrogram per meter kubik (µg/m³), sesuai standar pemantauan BMKG.</p>
        </section>

    </div>
</main>

<script>
    const BASE_PATH = <?php echo json_encode(rtrim(BASE_PATH, '/')); ?>;
</script>
<script src="<?php echo BASE_PATH; ?>/assets/js/kualitas-udara.js?v=<?php echo $versiJS; ?>"></script>
<?php include __DIR__ . '/../../includes/footer.php'; ?>
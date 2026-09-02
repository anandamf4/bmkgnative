<?php
$pageTitle = "Peringatan Dini Cuaca - Website Informasi BMKG";
include __DIR__ . '/../../includes/header.php';

$versiCSS  = "1.0.0";
$versimCSS = "1.0.0";
$versiJS   = "1.0.0";
?>

<link
    rel="stylesheet"
    href="<?php echo BASE_PATH; ?>/assets/css/warning-mews.css?v=<?= $versiCSS ?>"
>

<link
    rel="stylesheet"
    href="<?php echo BASE_PATH; ?>/assets/css/warning-mews-mobile.css?v=<?= $versimCSS ?>"
>

<main class="warning-page">
    <section class="warning-hero">
        <div class="container">
            <div class="hero-wrapper fade-in">
                <div class="hero-content">
                    <div class="hero-badge" id="api-status-badge">
                        <span class="badge-dot" id="badge-dot"></span>
                        <span id="badge-text">Menghubungkan...</span>
                    </div>
                    <h1 class="hero-title">
                        Peringatan Dini Cuaca
                        <span>Provinsi Jambi</span>
                    </h1>
                    <div class="hero-meta-wrapper">
                        <div class="hero-meta-card">
                            <div class="hero-meta-icon">🕒</div>
                            <div class="hero-meta-content">
                                <span class="hero-meta-label">Peringatan Terakhir</span>
                                <div id="last-update" class="hero-meta-value">Memuat data...</div>
                            </div>
                        </div>
                        <div class="hero-meta-card">
                            <div class="hero-meta-icon">🏛️</div>
                            <div class="hero-meta-content">
                                <span class="hero-meta-label">Sumber Data</span>
                                <div class="hero-meta-text">BMKG Nowcasting</div>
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

    <section class="warning-content">
        <div class="container">
            <div id="loading-warning" class="loading-warning">
                <div class="spinner"></div>
                <p>Memuat data peringatan dini cuaca...</p>
            </div>
            <div id="error-warning" class="error-warning" style="display: none;">
                <div class="error-icon">⚠️</div>
                <div class="error-content">
                    <h3>Terjadi Kesalahan</h3>
                    <p>Gagal memuat data peringatan dini cuaca.</p>
                </div>
            </div>
            <div id="warning-card" style="display: none;"></div>
            <div id="aman-card" class="aman-card" style="display: none;">
                <div class="aman-icon">✅</div>
                <h3>Tidak Ada Peringatan</h3>
                <p>
                    Saat ini tidak terdapat peringatan dini cuaca ekstrem
                    untuk wilayah Provinsi Jambi.
                    Tetap pantau informasi cuaca secara berkala.
                </p>
                <div class="aman-meta">Data diperbarui tiap 5 menit dari BMKG Nowcasting</div>
            </div>
            <div id="info-nowcast" class="info-nowcast" style="display: none;">
                <div class="info-nowcast-inner">
                    <div class="info-nowcast-icon">🌩️</div>
                    <div class="info-nowcast-content">
                        <h4>Tentang Nowcasting BMKG</h4>
                        <p>
                            Nowcasting merupakan gambaran kondisi cuaca saat ini dan prakiraan
                            cuaca ekstrem jangka pendek untuk periode sangat singkat yaitu
                            <strong>0–6 jam ke depan</strong>.
                            Informasi Nowcasting yang dikeluarkan BMKG saat ini merupakan
                            kategori informasi peringatan dini cuaca ekstrem yang diperkirakan
                            akan terjadi dalam rentang waktu berlaku informasi nowcasting.
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </section>
</main>

<script>
    const BASE_PATH = <?= json_encode(BASE_PATH) ?>;
</script>

<script src="<?php echo BASE_PATH; ?>/assets/js/warning-mews.js?v=<?= $versiJS ?>"></script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>

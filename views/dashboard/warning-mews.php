<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Proteksi Halaman
if (!isset($_SESSION['user_id'])) {
    header("Location: " . BASE_PATH . "/auth/login");
    exit;
}

$allowedRoles = ['admin', 'forecaster'];
if (!in_array($_SESSION['role'], $allowedRoles)) {
    header("Location: " . BASE_PATH . "/dashboard?error=unauthorized");
    exit;
}

$pageTitle = "Warning MEWS - Dashboard BMKG";
include __DIR__ . '/../../includes/header.php';

$versiCSS  = "1.0.0";
$versimCSS = "1.0.0";
$versiJS   = "1.0.0";
?>

<section class="container" style="padding-top: 10px; padding-bottom: 24px;">
    <a href="<?php echo BASE_PATH; ?>/dashboard" style="display: inline-block; margin-bottom: 20px; text-decoration: none; color: #0056b3; font-weight: 600;">&larr; Kembali ke Dashboard</a>
</section>

<link
    rel="stylesheet"
    href="<?php echo BASE_PATH; ?>/assets/css/warning-mews.css?v=<?= $versiCSS ?>"
>

<link
    rel="stylesheet"
    href="<?php echo BASE_PATH; ?>/assets/css/warning-mews-mobile.css?v=<?= $versimCSS ?>"
>

<main class="warning-page">
    <section class="warning-hero" style="margin-top: 0;">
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
                            <div class="hero-meta-icon">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:20px;height:20px;"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                            </div>
                            <div class="hero-meta-content">
                                <span class="hero-meta-label">Peringatan Terakhir</span>
                                <div id="last-update" class="hero-meta-value">Memuat data...</div>
                            </div>
                        </div>
                        <div class="hero-meta-card">
                            <div class="hero-meta-icon">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:20px;height:20px;"><path d="M3 21h18M3 10h18M5 10v11M19 10v11M9 10v11M15 10v11M12 3l9 7H3z"/></svg>
                            </div>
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
                <div class="error-icon" style="color:#ef4444;">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:36px;height:36px;"><path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/><line x1="12" x2="12" y1="9" y2="13"/><line x1="12" x2="12.01" y1="17" y2="17"/></svg>
                </div>
                <div class="error-content">
                    <h3>Terjadi Kesalahan</h3>
                    <p>Gagal memuat data peringatan dini cuaca.</p>
                </div>
            </div>
            <div id="warning-card" style="display: none;"></div>
            <div id="aman-card" class="aman-card" style="display: none;">
                <div class="aman-icon" style="color:#22c55e;">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" style="width:36px;height:36px;"><circle cx="12" cy="12" r="10"/><polyline points="9 12 12 15 16 10"/></svg>
                </div>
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
                    <div class="info-nowcast-icon" style="color:#f59e0b;">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:32px;height:32px;"><path d="M19 16.9A5 5 0 0 0 18 7h-1.26a8 8 0 1 0-11.62 9"/><polyline points="13 11 9 17 15 17 11 23"/></svg>
                    </div>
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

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

$pageTitle = "Prakiraan Cuaca Harian - Dashboard BMKG";
include __DIR__ . '/../../includes/header.php';

$versiCSS    = time();
$versimCSS   = time();
$versiJS     = time();
?>

<section class="container" style="padding-top: 10px; padding-bottom: 24px;">
    <a href="<?php echo BASE_PATH; ?>/dashboard" style="display: inline-block; margin-bottom: 20px; text-decoration: none; color: #0056b3; font-weight: 600;">&larr; Kembali ke Dashboard</a>
</section>

<link
    rel="stylesheet"
    href="<?php echo BASE_PATH; ?>/assets/css/prakiraan-cuaca.css?v=<?= $versiCSS ?>"
>

<link
    rel="stylesheet"
    href="<?php echo BASE_PATH; ?>/assets/css/prakiraan-cuaca-mobile.css?v=<?= $versimCSS ?>"
>

<main class="prakiraan-page">
    <section class="prakiraan-hero" style="margin-top: 0;">
        <div class="container">
            <div class="hero-wrapper fade-in">
                <div class="hero-content">
                    <div class="hero-badge" id="api-status-badge">
                        <span class="badge-dot" id="badge-dot"></span>
                        <span id="badge-text">Menghubungkan...</span>
                    </div>
                    <h1 class="hero-title">
                        Prakiraan Cuaca Harian
                        <span>Provinsi Jambi</span>
                    </h1>
                    <div class="hero-meta-wrapper">
                        <div class="hero-meta-card">
                            <div class="hero-meta-icon">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:20px;height:20px;"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                            </div>
                            <div class="hero-meta-content">
                                <span class="hero-meta-label">Update Terakhir</span>
                                <div id="last-update" class="hero-meta-value">Memuat data terbaru...</div>
                            </div>
                        </div>
                        <div class="hero-meta-card">
                            <div class="hero-meta-icon">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:20px;height:20px;"><path d="M3 21h18M3 10h18M5 10v11M19 10v11M9 10v11M15 10v11M12 3l9 7H3z"/></svg>
                            </div>
                            <div class="hero-meta-content">
                                <span class="hero-meta-label">Sumber Data</span>
                                <div class="hero-meta-text">BMKG</div>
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
                    <label for="search-wilayah" class="toolbar-label">Cari Wilayah</label>
                    <div class="input-wrapper">
                        <span class="input-icon">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:16px;height:16px;"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.35-4.35"/></svg>
                        </span>
                        <input type="text" id="search-wilayah" placeholder="Cari kabupaten lalu tekan Enter..." autocomplete="off">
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
                <div id="total-wilayah" class="total-wilayah">Memuat data wilayah...</div>
            </div>
            <div id="loading-cuaca" class="loading-cuaca">
                <div class="spinner"></div>
                <p>Memuat data prakiraan cuaca...</p>
            </div>
            <div id="error-cuaca" class="error-cuaca" style="display: none;">
                <div class="error-icon" style="color:#ef4444;">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:36px;height:36px;"><path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/><line x1="12" x2="12" y1="9" y2="13"/><line x1="12" x2="12.01" y1="17" y2="17"/></svg>
                </div>
                <div class="error-content">
                    <h3>Terjadi Kesalahan</h3>
                    <p>Gagal memuat data prakiraan cuaca.</p>
                </div>
            </div>
            <div id="empty-result" class="empty-result" style="display: none;">
                <div class="empty-icon" style="color:#64748b;">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:36px;height:36px;"><path d="M17.5 19H9a7 7 0 1 1 6.71-9h1.79a4.5 4.5 0 1 1 0 9Z"/></svg>
                </div>
                <h3>Data Tidak Ditemukan</h3>
                <p>Coba gunakan kata kunci lain atau ubah filter cuaca.</p>
            </div>
            <div id="kabupaten-list" class="kabupaten-list"></div>
        </div>
    </section>
</main>

<?php
$wilayahJson = @file_get_contents(__DIR__ . '/../../data/wilayah-jambi.json');
$wilayahData = json_decode($wilayahJson ?: '[]', true) ?: [];
?>

<script>
    const BASE_PATH = <?= json_encode(BASE_PATH) ?>;
    const WILAYAH_JAMBI = <?= json_encode($wilayahData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
</script>

<script src="<?php echo BASE_PATH; ?>/assets/js/prakiraan-cuaca.js?v=<?= $versiJS ?>"></script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>

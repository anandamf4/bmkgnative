<?php
$versiCSS = time();
$versiJS = time();
$pageTitle = "Citra Satelit - Website Informasi BMKG";
include __DIR__ . '/../../includes/header.php';
?>

<link
    rel="stylesheet"
    href="<?= BASE_PATH ?>/assets/css/satelit.css?v=<?= $versiCSS ?>"
>

<main class="main-content">

    <div class="container">

        <!-- =======================================================
             PAGE HEADER
        ======================================================== -->
        <div class="sat-page-head">

            <div class="sat-page-icon">
                <svg viewBox="0 0 54 54" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <circle cx="27" cy="27" r="26" stroke="#2b5d9a" stroke-width="2"/>
                    <circle cx="27" cy="27" r="18" stroke="#2b5d9a" stroke-width="1.5" stroke-dasharray="4 3"/>
                    <circle cx="27" cy="27" r="7" fill="#2b5d9a" opacity="0.15"/>
                    <circle cx="27" cy="27" r="4" fill="#2b5d9a"/>
                    <line x1="27" y1="1" x2="27" y2="9" stroke="#2b5d9a" stroke-width="2" stroke-linecap="round"/>
                    <line x1="27" y1="45" x2="27" y2="53" stroke="#2b5d9a" stroke-width="2" stroke-linecap="round"/>
                    <line x1="1" y1="27" x2="9" y2="27" stroke="#2b5d9a" stroke-width="2" stroke-linecap="round"/>
                    <line x1="45" y1="27" x2="53" y2="27" stroke="#2b5d9a" stroke-width="2" stroke-linecap="round"/>
                </svg>
            </div>

            <div class="sat-page-title-wrap">
                <div class="sat-page-line"></div>
                <h1 class="sat-page-title">Citra Satelit</h1>
                <div class="sat-page-line"></div>
            </div>

            <p class="sat-page-subtitle">
                Produk citra satelit Himawari-9 dan sebaran asap wilayah Indonesia
            </p>

            <div class="sat-toolbar">
                <div class="sat-search-box">
                    <label for="sat-search-input">Cari Citra</label>
                    <input id="sat-search-input" type="search" placeholder="Cari berdasarkan nama produk atau label...">
                </div>
                <div class="sat-filter-box">
                    <label for="sat-category-select">Kategori</label>
                    <select id="sat-category-select">
                        <option value="all">Semua Kategori</option>
                    </select>
                </div>
            </div>

            <div class="sat-search-status" id="sat-search-status" aria-live="polite"></div>

        </div>

        <!-- =======================================================
             GRID CITRA
        ======================================================== -->
        <div class="sat-grid">

            <!-- CARD 1: Himawari-9 Enhanced IR -->
            <div class="sat-card">

                <div class="sat-card-head">
                    <div class="sat-card-label">Himawari-9</div>
                    <h2 class="sat-card-title">Himawari-9 Enhanced IR</h2>
                </div>

                <div
                    class="sat-card-image-wrap sat-zoomable"
                    title="Klik untuk memperbesar"
                    data-src="https://inderaja.bmkg.go.id/IMAGE/HIMA/H08_EH_Jambi.png"
                    data-caption="Himawari-9 Enhanced IR"
                >
                    <img
                        src="https://inderaja.bmkg.go.id/IMAGE/HIMA/H08_EH_Jambi.png"
                        alt="Citra Satelit Himawari-9 Enhanced IR Jambi"
                        class="sat-card-image"
                        loading="lazy"
                    >
                    <div class="sat-zoom-hint">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <circle cx="11" cy="11" r="8"/>
                            <line x1="21" y1="21" x2="16.65" y2="16.65"/>
                            <line x1="11" y1="8" x2="11" y2="14"/>
                            <line x1="8" y1="11" x2="14" y2="11"/>
                        </svg>
                        Perbesar
                    </div>
                </div>

                <div class="sat-card-desc">
                    <p>
                        Menampilkan suhu puncak awan dari radiasi 10.4 mikrometer.
                        Warna biru/hitam = cerah, warna jingga/merah = pertumbuhan
                        awan signifikan dan berpotensi Cumulonimbus.
                    </p>
                </div>

                <a href="https://www.bmkg.go.id/cuaca/satelit/himawari-ir-enhanced" class="sat-card-link" target="_blank" rel="noopener noreferrer">Selengkapnya</a>

            </div>

            <!-- CARD 2: Himawari-9 Natural Color -->
            <div class="sat-card">

                <div class="sat-card-head">
                    <div class="sat-card-label">Himawari-9</div>
                    <h2 class="sat-card-title">Himawari-9 Natural Color</h2>
                </div>

                <div
                    class="sat-card-image-wrap sat-zoomable"
                    title="Klik untuk memperbesar"
                    data-src="https://inderaja.bmkg.go.id/IMAGE/HIMA/H08_NC_Jambi.png"
                    data-caption="Himawari-9 Natural Color"
                >
                    <img
                        src="https://inderaja.bmkg.go.id/IMAGE/HIMA/H08_NC_Jambi.png"
                        alt="Citra Satelit Himawari-9 Natural Color Jambi"
                        class="sat-card-image"
                        loading="lazy"
                    >
                    <div class="sat-zoom-hint">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <circle cx="11" cy="11" r="8"/>
                            <line x1="21" y1="21" x2="16.65" y2="16.65"/>
                            <line x1="11" y1="8" x2="11" y2="14"/>
                            <line x1="8" y1="11" x2="14" y2="11"/>
                        </svg>
                        Perbesar
                    </div>
                </div>

                <div class="sat-card-desc">
                    <p>
                        Produk Himawari-9 NC menggabungkan beberapa band satelit menjadi 
                        citra RGB untuk mengamati konvektifitas, ketebalan, dan mikrofisik 
                        awan. Karena menggunakan band visible, produk ini hanya tersedia 
                        pada pagi hingga sore hari.
                    </p>
                </div>

                <a href="https://www.bmkg.go.id/cuaca/satelit/himawari-natural-color" class="sat-card-link" target="_blank" rel="noopener noreferrer">Selengkapnya</a>

            </div>

            <!-- CARD 3: Himawari-9 Potential Rainfall -->
            <div class="sat-card">

                <div class="sat-card-head">
                    <div class="sat-card-label">Himawari-9</div>
                    <h2 class="sat-card-title">Himawari-9 Potential Rainfall</h2>
                </div>

                <div
                    class="sat-card-image-wrap sat-zoomable"
                    title="Klik untuk memperbesar"
                    data-src="https://inderaja.bmkg.go.id/IMAGE/HIMA/H08_RP_Jambi.png"
                    data-caption="Himawari-9 Potential Rainfall"
                >
                    <img
                        src="https://inderaja.bmkg.go.id/IMAGE/HIMA/H08_RP_Jambi.png"
                        alt="Citra Satelit Himawari-9 Potential Rainfall Jambi"
                        class="sat-card-image"
                        loading="lazy"
                    >
                    <div class="sat-zoom-hint">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <circle cx="11" cy="11" r="8"/>
                            <line x1="21" y1="21" x2="16.65" y2="16.65"/>
                            <line x1="11" y1="8" x2="11" y2="14"/>
                            <line x1="8" y1="11" x2="14" y2="11"/>
                        </svg>
                        Perbesar
                    </div>
                </div>

                <div class="sat-card-desc">
                    <p>
                        Mengestimasi potensi curah hujan berdasarkan suhu puncak awan,
                        disajikan dalam kategori ringan, sedang, lebat, hingga sangat lebat.
                    </p>
                </div>

                <a href="https://www.bmkg.go.id/cuaca/satelit/himawari-rainfall-potential" class="sat-card-link" target="_blank" rel="noopener noreferrer">Selengkapnya</a>

            </div>

            <!-- CARD 4: Himawari-9 Geohotspot -->
            <div class="sat-card">

                <div class="sat-card-head">
                    <div class="sat-card-label">Himawari-9</div>
                    <h2 class="sat-card-title">Himawari-9 Geohotspot</h2>
                </div>

                <div
                    class="sat-card-image-wrap sat-zoomable"
                    title="Klik untuk memperbesar"
                    data-src="https://inderaja.bmkg.go.id/IMAGE/GEOHOTSPOT/H08_GH_Jambi.png"
                    data-caption="Himawari-9 Geohotspot"
                >
                    <img
                        src="https://inderaja.bmkg.go.id/IMAGE/GEOHOTSPOT/H08_GH_Jambi.png"
                        alt="Citra Satelit Himawari-9 Geohotspot Jambi"
                        class="sat-card-image"
                        loading="lazy"
                    >
                    <div class="sat-zoom-hint">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <circle cx="11" cy="11" r="8"/>
                            <line x1="21" y1="21" x2="16.65" y2="16.65"/>
                            <line x1="11" y1="8" x2="11" y2="14"/>
                            <line x1="8" y1="11" x2="14" y2="11"/>
                        </svg>
                        Perbesar
                    </div>
                </div>

                <div class="sat-card-desc">
                    <p>
                        Citra yang tampil adalah kanal infrared, digunakan untuk filtering awan 
                        dan deteksi anomali panas (titik merah) sebagai indikasi titik api. 
                        Selain itu, citra RGB dari kanal visibel dan near infrared digunakan 
                        untuk mendeteksi sebaran asap (warna coklat).
                    </p>
                </div>

                <a href="https://www.bmkg.go.id/cuaca/satelit/himawari-geohotspot" class="sat-card-link" target="_blank" rel="noopener noreferrer">Selengkapnya</a>

            </div>

            <!-- CARD 5: Polar Hotspot -->
            <div class="sat-card">

                <div class="sat-card-head">
                    <div class="sat-card-label">Hotspot</div>
                    <h2 class="sat-card-title">Polar Hotspot</h2>
                </div>

                <div
                    class="sat-card-image-wrap sat-zoomable"
                    title="Klik untuk memperbesar"
                    data-src="https://inderaja.bmkg.go.id/IMAGE/HOTSPOT/Hotspot_Jambi.png"
                    data-caption="Polar Hotspot"
                >
                    <img
                        src="https://inderaja.bmkg.go.id/IMAGE/HOTSPOT/Hotspot_Jambi.png"
                        alt="Citra Polar Hotspot Jambi"
                        class="sat-card-image"
                        loading="lazy"
                    >
                    <div class="sat-zoom-hint">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <circle cx="11" cy="11" r="8"/>
                            <line x1="21" y1="21" x2="16.65" y2="16.65"/>
                            <line x1="11" y1="8" x2="11" y2="14"/>
                            <line x1="8" y1="11" x2="14" y2="11"/>
                        </svg>
                        Perbesar
                    </div>
                </div>

                <div class="sat-card-desc">
                    <p>
                        Deteksi hotspot dengan sensor VIIRS dan MODIS (NOAA20, S-NPP, TERRA, AQUA) 
                        memberikan gambaran lokasi kebakaran hutan dengan deteksi anomali suhu panas.
                        Namun hotspot tidak dapat terdeteksi di wilayah yang tertutup awan (blank zone)
                    </p>
                </div>

                <a href="https://www.bmkg.go.id/cuaca/satelit/polar-hotspot" class="sat-card-link" target="_blank" rel="noopener noreferrer">Selengkapnya</a>

            </div>

            <!-- CARD 6: Sebaran Asap -->
            <div class="sat-card">

                <div class="sat-card-head">
                    <div class="sat-card-label">Asap</div>
                    <h2 class="sat-card-title">Sebaran Asap</h2>
                </div>

                <div
                    class="sat-card-image-wrap sat-zoomable"
                    title="Klik untuk memperbesar"
                    data-src="https://inderaja.bmkg.go.id/Trajektori/Asap.png"
                    data-caption="Sebaran Asap"
                >
                    <img
                        src="https://inderaja.bmkg.go.id/Trajektori/Asap.png"
                        alt="Citra Sebaran Asap Indonesia"
                        class="sat-card-image"
                        loading="lazy"
                    >
                    <div class="sat-zoom-hint">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <circle cx="11" cy="11" r="8"/>
                            <line x1="21" y1="21" x2="16.65" y2="16.65"/>
                            <line x1="11" y1="8" x2="11" y2="14"/>
                            <line x1="8" y1="11" x2="14" y2="11"/>
                        </svg>
                        Perbesar
                    </div>
                </div>

                <div class="sat-card-desc">
                    <p>
                        Analisis sebaran asap menggunakan metode RGB yang di-overlay
                        dengan arah angin 1000 mb dan titik panas Geohotspot. Wilayah
                        asap ditandai poligon merah. Hanya tersedia siang hingga sore hari.
                    </p>
                </div>

                <a href="https://www.bmkg.go.id/cuaca/satelit/citra-sebaran-asap" class="sat-card-link" target="_blank" rel="noopener noreferrer">Selengkapnya</a>

            </div>

            <!-- CARD 7: GSMaP Rainrate Daily -->
            <div class="sat-card">

                <div class="sat-card-head">
                    <div class="sat-card-label">GSMaP</div>
                    <h2 class="sat-card-title">GSMaP Rainrate Daily</h2>
                </div>

                <div
                    class="sat-card-image-wrap sat-zoomable"
                    title="Klik untuk memperbesar"
                    data-src="https://inderaja.bmkg.go.id/IMAGE/GSMAP/GSMaP_Precipitation_24hr.png"
                    data-caption="GSMaP Rainrate Daily"
                >
                    <img
                        src="https://inderaja.bmkg.go.id/IMAGE/GSMAP/GSMaP_Precipitation_24hr.png"
                        alt="Citra GSMaP Rainrate Daily Indonesia"
                        class="sat-card-image"
                        loading="lazy"
                    >
                    <div class="sat-zoom-hint">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <circle cx="11" cy="11" r="8"/>
                            <line x1="21" y1="21" x2="16.65" y2="16.65"/>
                            <line x1="11" y1="8" x2="11" y2="14"/>
                            <line x1="8" y1="11" x2="14" y2="11"/>
                        </svg>
                        Perbesar
                    </div>
                </div>

                <div class="sat-card-desc">
                    <p>
                        Estimasi curah hujan dapat diperoleh dengan memanfaatkan satelit
                        geostasioner (infrared) dan satelit polar (microwave). Produk ini
                        menunjukkan estimasi curah hujan (mm/jam) dalam 1 hari.
                    </p>
                </div>

                <a href="https://www.bmkg.go.id/cuaca/satelit/gsmap-rainrate-daily" class="sat-card-link" target="_blank" rel="noopener noreferrer">Selengkapnya</a>

            </div>

            <!-- CARD 8: GSMaP Rainrate Hourly -->
            <div class="sat-card">

                <div class="sat-card-head">
                    <div class="sat-card-label">GSMaP</div>
                    <h2 class="sat-card-title">GSMaP Rainrate Hourly</h2>
                </div>

                <div
                    class="sat-card-image-wrap sat-zoomable"
                    title="Klik untuk memperbesar"
                    data-src="https://inderaja.bmkg.go.id/IMAGE/GSMAP/Hourly_Prec.png"
                    data-caption="GSMaP Rainrate Hourly"
                >
                    <img
                        src="https://inderaja.bmkg.go.id/IMAGE/GSMAP/Hourly_Prec.png"
                        alt="Citra GSMaP Rainrate Hourly Indonesia"
                        class="sat-card-image"
                        loading="lazy"
                    >
                    <div class="sat-zoom-hint">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <circle cx="11" cy="11" r="8"/>
                            <line x1="21" y1="21" x2="16.65" y2="16.65"/>
                            <line x1="11" y1="8" x2="11" y2="14"/>
                            <line x1="8" y1="11" x2="14" y2="11"/>
                        </svg>
                        Perbesar
                    </div>
                </div>

                <div class="sat-card-desc">
                    <p>
                        Estimasi curah hujan dapat diperoleh dengan memanfaatkan satelit geostasioner (sensor Infrared) 
                        dan satelit polar (sensor microwave). Produk ini menunjukan estimasi curah hujan (mm/jam).
                    </p>
                </div>

                <a href="https://www.bmkg.go.id/cuaca/satelit/gsmap-rainrate-hourly" class="sat-card-link" target="_blank" rel="noopener noreferrer">Selengkapnya</a>

            </div>

            <!-- CARD 9: GSMaP Consecutive Dry Days -->
            <div class="sat-card">

                <div class="sat-card-head">
                    <div class="sat-card-label">GSMaP</div>
                    <h2 class="sat-card-title">GSMaP Consecutive Dry Days</h2>
                </div>

                <div
                    class="sat-card-image-wrap sat-zoomable"
                    title="Klik untuk memperbesar"
                    data-src="https://inderaja.bmkg.go.id/IMAGE/GSMAP/GSMaP_HTH.png"
                    data-caption="GSMaP Consecutive Dry Days"
                >
                    <img
                        src="https://inderaja.bmkg.go.id/IMAGE/GSMAP/GSMaP_HTH.png"
                        alt="Citra GSMaP Consecutive Dry Days Indonesia"
                        class="sat-card-image"
                        loading="lazy"
                    >
                    <div class="sat-zoom-hint">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <circle cx="11" cy="11" r="8"/>
                            <line x1="21" y1="21" x2="16.65" y2="16.65"/>
                            <line x1="11" y1="8" x2="11" y2="14"/>
                            <line x1="8" y1="11" x2="14" y2="11"/>
                        </svg>
                        Perbesar
                    </div>
                </div>

                <div class="sat-card-desc">
                    <p>
                        Perhitungan hari tanpa hujan (HTH) berdasarkan data GSMaP harian,
                        memberikan peta detail untuk menentukan wilayah potensi kekeringan.
                    </p>
                </div>

                <a href="https://www.bmkg.go.id/cuaca/satelit/gsmap-consecutive-dry-days" class="sat-card-link" target="_blank" rel="noopener noreferrer">Selengkapnya</a>

            </div>

        </div>

        <!-- =======================================================
             INFO BOX
        ======================================================== -->
        <div class="sat-info-box">

            <svg viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                <circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="2"/>
                <line x1="12" y1="8" x2="12" y2="8.5" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"/>
                <line x1="12" y1="11" x2="12" y2="16" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
            </svg>

            <p>
                Citra satelit diperbarui secara berkala oleh BMKG.
                Muat ulang halaman untuk mendapatkan citra terbaru.
            </p>

        </div>

    </div>

</main>

<!-- =======================================================
     LIGHTBOX
======================================================== -->
<div id="sat-lightbox" class="sat-lightbox" role="dialog" aria-modal="true">

    <div class="sat-lightbox-backdrop" id="sat-lightbox-backdrop"></div>

    <div class="sat-lightbox-inner">

        <button
            class="sat-lightbox-close"
            id="sat-lightbox-close"
            aria-label="Tutup"
        >
            ✕
        </button>

        <div class="sat-lightbox-img-wrap">
            <img
                id="sat-lightbox-img"
                src=""
                alt=""
                class="sat-lightbox-img"
            >
        </div>

        <div id="sat-lightbox-caption" class="sat-lightbox-caption"></div>

    </div>

</div>

<script src="<?= BASE_PATH ?>/assets/js/satelit.js?v=<?= $versiJS ?>"></script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
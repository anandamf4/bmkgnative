<?php
$pageTitle = "Home - Website Informasi BMKG";
$homePage = true;

require_once __DIR__ . '/../../config/koneksi.php';
include __DIR__ . '/../../includes/header.php';

$versiHomeCSS = (int) @filemtime(__DIR__ . "/../../public/assets/css/home.css");
$versiHomeJS  = (int) @filemtime(__DIR__ . "/../../public/assets/js/home.js");
$versiSat     = (int) @filemtime(__DIR__ . "/../../public/assets/css/satelit.css");

function homeExcerpt(string $text, int $limit = 100): string
{
    $plain = trim(preg_replace("/\\s+/", " ", $text));
    if (strlen($plain) <= $limit) {
        return $plain;
    }
    return rtrim(substr($plain, 0, $limit)) . "...";
}

function homeFormatDate(string $date): string
{
    $ts = strtotime($date);
    if ($ts === false) {
        return $date;
    }
    $months = [
        1 => "Januari", 2 => "Februari", 3 => "Maret", 4 => "April",
        5 => "Mei", 6 => "Juni", 7 => "Juli", 8 => "Agustus",
        9 => "September", 10 => "Oktober", 11 => "November", 12 => "Desember"
    ];
    $day   = (int) date("j", $ts);
    $month = $months[(int) date("n", $ts)] ?? date("F", $ts);
    $year  = date("Y", $ts);
    return "$day $month $year";
}

function getFirstImage(string $gambarStr): string
{
    if (empty($gambarStr)) {
        return "";
    }
    // Cek format JSON array
    $decoded = json_decode($gambarStr, true);
    if (is_array($decoded)) {
        foreach ($decoded as $path) {
            if (!empty($path)) {
                return $path;
            }
        }
    }
    // Cek format terpisah pipe (|)
    if (strpos($gambarStr, '|') !== false) {
        $parts = preg_split('/\s*\|\s*/', $gambarStr, -1, PREG_SPLIT_NO_EMPTY);
        if ($parts !== false && count($parts) > 0) {
            foreach ($parts as $part) {
                $part = trim($part);
                if (!empty($part)) {
                    return $part;
                }
            }
        }
    }
    // Cek format terpisah koma
    if (strpos($gambarStr, ',') !== false) {
        $parts = explode(',', $gambarStr);
        foreach ($parts as $part) {
            $part = trim($part);
            if (!empty($part)) {
                return $part;
            }
        }
    }
    return $gambarStr;
}

$homeBerita  = [];
$homeBanner  = [];
$homeBuletin = [];

if (isset($koneksi) && $koneksi instanceof mysqli) {

    /*
    |--------------------------------------------------------------------
    | QUERY BERITA
    |--------------------------------------------------------------------
    */

    $tableCheck = $koneksi->query("SHOW TABLES LIKE 'berita'");

    if ($tableCheck instanceof mysqli_result && $tableCheck->num_rows > 0) {

        $tableCheck->free();

        $stmtBerita = $koneksi->prepare(
            "SELECT id, judul, deskripsi, gambar, tanggal_upload
             FROM berita
             WHERE status = 'Publish'
             ORDER BY tanggal_upload DESC, id DESC
             LIMIT 3"
        );

        if ($stmtBerita) {
            $stmtBerita->execute();
            $resBerita = $stmtBerita->get_result();
            if ($resBerita instanceof mysqli_result) {
                while ($row = $resBerita->fetch_assoc()) {
                    $homeBerita[] = $row;
                }
                $resBerita->free();
            }
            $stmtBerita->close();
        }

    } elseif ($tableCheck instanceof mysqli_result) {
        $tableCheck->free();
    }

    /*
    |--------------------------------------------------------------------
    | QUERY KEGIATAN TERKINI UNTUK BANNER (Maksimal 3, Publish)
    |--------------------------------------------------------------------
    */

    $tableCheck2 = $koneksi->query("SHOW TABLES LIKE 'kegiatan_terkini'");

    if ($tableCheck2 instanceof mysqli_result && $tableCheck2->num_rows > 0) {

        $tableCheck2->free();

        $stmtKegiatan = $koneksi->prepare(
            "SELECT id, judul, gambar, tanggal_upload, deskripsi
             FROM kegiatan_terkini
             WHERE status = 'Publish'
             ORDER BY tanggal_upload DESC, id DESC
             LIMIT 3"
        );

        if ($stmtKegiatan) {
            $stmtKegiatan->execute();
            $resKegiatan = $stmtKegiatan->get_result();
            if ($resKegiatan instanceof mysqli_result) {
                while ($row = $resKegiatan->fetch_assoc()) {
                    $homeBanner[] = $row;
                }
                $resKegiatan->free();
            }
            $stmtKegiatan->close();
        }

    } elseif ($tableCheck2 instanceof mysqli_result) {
        $tableCheck2->free();
    }

    /*
    |--------------------------------------------------------------------
    | QUERY DUA BULETIN TERBARU
    |--------------------------------------------------------------------
    */

    $tableCheck3 = $koneksi->query("SHOW TABLES LIKE 'buletin'");

    if ($tableCheck3 instanceof mysqli_result && $tableCheck3->num_rows > 0) {

        $tableCheck3->free();

        $stmtBuletin = $koneksi->prepare(
            "SELECT id, judul, gambar_sampul, tanggal_upload
             FROM buletin
             WHERE status = 'Publish'
             ORDER BY tanggal_upload DESC, id DESC
             LIMIT 3"
        );

        if ($stmtBuletin) {
            $stmtBuletin->execute();
            $resBuletin = $stmtBuletin->get_result();
            if ($resBuletin instanceof mysqli_result) {
                while ($row = $resBuletin->fetch_assoc()) {
                    $homeBuletin[] = $row;
                }
                $resBuletin->free();
            }
            $stmtBuletin->close();
        }

    } elseif ($tableCheck3 instanceof mysqli_result) {
        $tableCheck3->free();
    }

}
?>

<link rel="stylesheet" href="<?php echo BASE_PATH; ?>/assets/css/home.css?v=<?= $versiHomeCSS ?>">
<link rel="stylesheet" href="<?php echo BASE_PATH; ?>/assets/css/satelit.css?v=<?= $versiSat ?>">

<div class="home-page">

    <!-- BANNER SLIDER -->
    <section class="home-hero-slider-section">
        <div class="hero-slider-container">
            <div class="hero-slider-slides">
                <?php if (count($homeBanner) === 0): ?>
                    <!-- Default fallback slide jika belum ada data kegiatan -->
                    <div class="hero-slide active" style="position: absolute; inset: 0; display: flex; align-items: center; background: linear-gradient(135deg, rgba(26, 43, 86, 0.9) 0%, rgba(43, 93, 154, 0.85) 100%), url('https://images.unsplash.com/photo-1569163138759-8d504aa39003?auto=format&fit=crop&w=1600&q=80') center/cover no-repeat; opacity: 1; z-index: 2;">
                        <div class="home-container">
                            <div class="home-hero-inner">
                                <div class="home-hero-badge">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M2 12h20M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/></svg>
                                    Selamat Datang di BMKG
                                </div>
                                <h1 class="home-hero-title">
                                    Informasi <span>Cuaca, Iklim, dan Geofisika</span> untuk Indonesia
                                </h1>
                                <p class="home-hero-desc">
                                    Kami hadir untuk memberikan informasi meteorologi, klimatologi, dan geofisika
                                    yang akurat, cepat, dan terpercaya demi keselamatan dan kesejahteraan masyarakat.
                                </p>
                            </div>
                        </div>
                    </div>
                <?php else: ?>
                    <?php foreach ($homeBanner as $idx => $slide): ?>
                        <?php
                        $slideId = (int) ($slide["id"] ?? 0);
                        $slideTitle = (string) ($slide["judul"] ?? "");
                        $titleLen = mb_strlen($slideTitle);
                        $titleClass = "";
                        if ($titleLen > 100) {
                            $titleClass = "title-long";
                        } elseif ($titleLen > 65) {
                            $titleClass = "title-medium";
                        }
                        $slideDesc = homeExcerpt((string) ($slide["deskripsi"] ?? ""), 160);
                        $slideImg = getFirstImage((string) ($slide["gambar"] ?? ""));
                        if ($slideImg !== "" && strpos($slideImg, 'http') === false) {
                            $slideImg = BASE_PATH . "/" . ltrim($slideImg, '/');
                        }
                        if ($slideImg === "") {
                            $slideImg = "https://images.unsplash.com/photo-1569163138759-8d504aa39003?auto=format&fit=crop&w=1600&q=80";
                        }
                        ?>
                        <div class="hero-slide <?php echo $idx === 0 ? 'active' : ''; ?>" style="position: absolute; inset: 0; display: flex; align-items: center; background: linear-gradient(135deg, rgba(15, 23, 42, 0.82) 0%, rgba(30, 41, 59, 0.55) 50%, rgba(15, 23, 42, 0.82) 100%), url('<?php echo htmlspecialchars($slideImg, ENT_QUOTES, "UTF-8"); ?>') center/cover no-repeat; opacity: <?php echo $idx === 0 ? '1' : '0'; ?>; z-index: <?php echo $idx === 0 ? '2' : '1'; ?>;" data-slide-index="<?php echo $idx; ?>">
                            <div class="home-container">
                                <div class="home-hero-inner" style="max-width: 750px;">
                                    <div class="home-hero-badge">
                                        <span style="background-color: #2563eb; color: white; padding: 3px 8px; border-radius: 4px; font-size: 0.72rem; font-weight: 800; margin-right: 6px; text-transform: uppercase;">Kegiatan Terkini</span>
                                        Dipublikasikan <?= homeFormatDate((string) ($slide["tanggal_upload"] ?? "")) ?>
                                    </div>
                                    <h1 class="home-hero-title <?= $titleClass ?>">
                                        <?= htmlspecialchars($slideTitle, ENT_QUOTES, "UTF-8") ?>
                                    </h1>
                                    <p class="home-hero-desc">
                                        <?= htmlspecialchars($slideDesc, ENT_QUOTES, "UTF-8") ?>
                                    </p>
                                    <div class="home-hero-actions">
                                        <a href="<?php echo BASE_PATH; ?>/kegiatan-terkini-detail?id=<?php echo $slideId; ?>" class="home-hero-btn home-hero-btn-primary">
                                            Baca Selengkapnya
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M5 12h14M12 5l7 7-7 7"/></svg>
                                        </a>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>

            <?php if (count($homeBanner) > 1): ?>
                <!-- Navigasi Panah -->
                <button type="button" class="hero-slider-nav hero-slider-prev" onclick="moveHeroSlide(-1)">‹</button>
                <button type="button" class="hero-slider-nav hero-slider-next" onclick="moveHeroSlide(1)">›</button>

                <!-- Indicator Bulat -->
                <div class="hero-slider-dots">
                    <?php foreach ($homeBanner as $idx => $slide): ?>
                        <button type="button" class="hero-dot <?php echo $idx === 0 ? 'active' : ''; ?>" onclick="setHeroSlide(<?php echo $idx; ?>)"></button>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <!-- QUICK INFO -->
    <section class="home-quick-info">
        <div class="home-container">
            <div class="home-quick-grid">
                <div class="home-quick-card" id="quick-cuaca">
                    <span class="home-quick-loading">Memuat data...</span>
                 </div>
                <a href="<?php echo BASE_PATH; ?>/prakiraan-cuaca-harian" class="home-quick-card" id="quick-prakiraan">
                    <span class="home-quick-loading">Memuat data...</span>
                </a>
                <div class="home-quick-card" id="quick-udara">
                    <span class="home-quick-loading">Memuat data...</span>
                </div>
                <a href="<?php echo BASE_PATH; ?>/warning-mews" class="home-quick-card" id="quick-nowcast">
                    <span class="home-quick-loading">Memuat data...</span>
                </a>
            </div>
        </div>
    </section>

    <!-- SLIDER PRAKIRAAN WILAYAH -->
    <section class="home-main">
        <div class="home-container">
            <div class="home-section home-wilayah">
                <div class="home-section-header">
                    <h2>Prakiraan Cuaca Wilayah</h2>
                    <a href="<?php echo BASE_PATH; ?>/prakiraan-cuaca-harian" class="home-section-link">Lihat Semua</a>
                </div>
                <div class="home-slider-wrap">
                    <button type="button" class="home-slider-btn home-slider-btn-side" id="home-slider-prev" aria-label="Sebelumnya">‹</button>
                    <div class="home-slider-track-outer">
                        <div class="home-slider-track" id="home-slider-track">
                            <p class="home-gempa-loading">Memuat prakiraan cuaca...</p>
                        </div>
                    </div>
                    <button type="button" class="home-slider-btn home-slider-btn-side" id="home-slider-next" aria-label="Selanjutnya">›</button>
                </div>
            </div>

            <!-- INFORMASI TERKINI & GEMPA -->
            <div class="home-bottom-grid">

                <!-- KOLOM KIRI: BERITA + BULETIN -->
                <div class="home-left-column">

                    <div class="home-section home-berita">
                        <div class="home-section-header">
                            <h2>Kegiatan Terkini</h2>
                            <a href="<?php echo BASE_PATH; ?>/berita" class="home-section-link">Lihat Semua</a>
                        </div>
                        <div class="home-berita-list">
                            <?php if (count($homeBerita) === 0): ?>
                                <p class="home-berita-empty">Belum ada berita yang dipublikasikan.</p>
                            <?php else: ?>
                                <?php foreach ($homeBerita as $news): ?>
                                    <?php
                                    $newsId    = (int) ($news["id"] ?? 0);
                                    $newsTitle = (string) ($news["judul"] ?? "");
                                    $newsDesc  = homeExcerpt((string) ($news["deskripsi"] ?? ""), 120);
                                    $newsDate  = homeFormatDate((string) ($news["tanggal_upload"] ?? ""));
                                    $newsImg   = trim((string) ($news["gambar"] ?? ""));
                                    if ($newsImg !== "" && strpos($newsImg, 'http') === false) {
                                        $newsImg = BASE_PATH . "/" . ltrim($newsImg, '/');
                                    }
                                    ?>
                                    <a href="<?php echo BASE_PATH; ?>/berita-detail?id=<?= $newsId ?>" class="home-berita-card">
                                        <?php if ($newsImg !== ""): ?>
                                            <img
                                                class="home-berita-thumb"
                                                src="<?= htmlspecialchars($newsImg, ENT_QUOTES, "UTF-8") ?>"
                                                alt="<?= htmlspecialchars($newsTitle, ENT_QUOTES, "UTF-8") ?>"
                                                loading="lazy"
                                            >
                                        <?php else: ?>
                                        <div class="home-berita-thumb home-berita-thumb-placeholder" style="display:flex;align-items:center;justify-content:center;color:#d1d5db;">
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" style="width:36px;height:36px;"><rect width="20" height="16" x="2" y="4" rx="2"/><path d="M6 8h12M6 12h8"/></svg>
                                        </div>
                                        <?php endif; ?>
                                        <div class="home-berita-body">
                                            <h3><?= htmlspecialchars($newsTitle, ENT_QUOTES, "UTF-8") ?></h3>
                                            <p><?= htmlspecialchars($newsDesc, ENT_QUOTES, "UTF-8") ?></p>
                                            <time><?= htmlspecialchars($newsDate, ENT_QUOTES, "UTF-8") ?></time>
                                        </div>
                                    </a>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- 2 KOLOM BULETIN -->
                    <?php if (!empty($homeBuletin)): ?>
                        <div class="home-buletin-row">
                            <?php foreach ($homeBuletin as $b):
                                $bId = (int) ($b['id'] ?? 0);
                                $bTitle = (string) ($b['judul'] ?? 'Buletin');
                                $bCover = (string) ($b['gambar_sampul'] ?? '');
                                if ($bCover !== '' && strpos($bCover, 'http') === false) {
                                    $bCover = BASE_PATH . '/' . ltrim($bCover, '/');
                                }
                            ?>
                                <a href="<?php echo BASE_PATH; ?>/buletin-detail?id=<?php echo $bId; ?>" class="home-buletin-card">
                                    <?php if ($bCover !== ''): ?>
                                        <img
                                            src="<?php echo htmlspecialchars($bCover, ENT_QUOTES, 'UTF-8'); ?>"
                                            alt="<?php echo htmlspecialchars($bTitle, ENT_QUOTES, 'UTF-8'); ?>"
                                            class="home-buletin-thumb"
                                        >
                                    <?php else: ?>
                                        <div class="home-buletin-thumb home-buletin-thumb-placeholder">PDF</div>
                                    <?php endif; ?>
                                    <div class="home-buletin-body">
                                        <div class="home-buletin-title"><?php echo htmlspecialchars($bTitle, ENT_QUOTES, 'UTF-8'); ?></div>
                                        <div class="home-buletin-tag">Buletin</div>
                                    </div>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                </div>

                <!-- KOLOM KANAN: GEMPA (TINGGI PENUH) -->
                <div class="home-section home-gempa-section">
                    <div class="home-gempa-widget">
                        <div class="home-gempa-header">Gempa Bumi Terkini</div>
                        <div class="home-gempa-body" id="home-gempa-body">
                            <p class="home-gempa-loading">Memuat data gempabumi...</p>
                        </div>
                    </div>
                </div>

            </div>
        </div>
    </section>

</div>

<!-- Gempa image lightbox (satelit-style) -->
<div class="sat-lightbox" id="sat-lightbox" aria-hidden="true">
    <div class="sat-lightbox-backdrop" id="sat-lightbox-backdrop"></div>
    <div class="sat-lightbox-inner">
        <button class="sat-lightbox-close" id="sat-lightbox-close" aria-label="Tutup">&times;</button>
        <div class="sat-lightbox-img-wrap">
            <img class="sat-lightbox-img" id="sat-lightbox-img" src="" alt="">
        </div>
        <div class="sat-lightbox-caption" id="sat-lightbox-caption"></div>
    </div>
</div>

<script>
    const BASE_PATH = <?= json_encode(BASE_PATH) ?>;
</script>
<script src="<?php echo BASE_PATH; ?>/assets/js/home.js?v=<?= $versiHomeJS ?>"></script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
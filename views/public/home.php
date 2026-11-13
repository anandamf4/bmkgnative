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
$homeHotspotDataset = null;
$homeHotspotPoints = [];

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

    $hotspotTableCheck = $koneksi->query("SHOW TABLES LIKE 'hotspot_dataset'");
    if ($hotspotTableCheck instanceof mysqli_result && $hotspotTableCheck->num_rows > 0) {
        $hotspotTableCheck->free();

        $hotspotResult = $koneksi->query(
            "SELECT id, tanggal, jam
             FROM hotspot_dataset
             WHERE status = 'publish'
             ORDER BY id DESC
             LIMIT 1"
        );
        if ($hotspotResult instanceof mysqli_result) {
            $homeHotspotDataset = $hotspotResult->fetch_assoc() ?: null;
            $hotspotResult->free();
        }

        $hotspotPointsTableCheck = $koneksi->query("SHOW TABLES LIKE 'hotspot_point'");
        if ($homeHotspotDataset && $hotspotPointsTableCheck instanceof mysqli_result && $hotspotPointsTableCheck->num_rows > 0) {
            $hotspotPointsTableCheck->free();
            $stmtHotspot = $koneksi->prepare(
                "SELECT bujur, lintang, tingkat_kepercayaan, kabupaten_kota, kecamatan, keterangan
                 FROM hotspot_point
                 WHERE dataset_id = ?
                 ORDER BY point_no ASC, id ASC"
            );
            if ($stmtHotspot) {
                $hotspotDatasetId = (int) ($homeHotspotDataset['id'] ?? 0);
                $stmtHotspot->bind_param("i", $hotspotDatasetId);
                $stmtHotspot->execute();
                $hotspotPointsResult = $stmtHotspot->get_result();
                if ($hotspotPointsResult instanceof mysqli_result) {
                    while ($point = $hotspotPointsResult->fetch_assoc()) {
                        $tingkat = strtoupper(trim(preg_replace("/\\s+/", " ", (string) ($point['tingkat_kepercayaan'] ?? 'SEDANG'))));
                        if (strpos($tingkat, 'RENDAH') !== false || $tingkat === 'LOW') {
                            $tingkat = 'RENDAH';
                            $color = '#22c55e';
                        } elseif (strpos($tingkat, 'TINGGI') !== false || $tingkat === 'HIGH') {
                            $tingkat = 'TINGGI';
                            $color = '#ef4444';
                        } else {
                            $tingkat = 'SEDANG';
                            $color = '#eab308';
                        }
                        $homeHotspotPoints[] = [
                            'bujur' => (float) ($point['bujur'] ?? 0),
                            'lintang' => (float) ($point['lintang'] ?? 0),
                            'tingkat' => $tingkat,
                            'color' => $color,
                            'kabupaten' => (string) ($point['kabupaten_kota'] ?? ''),
                            'kecamatan' => (string) ($point['kecamatan'] ?? ''),
                            'keterangan' => (string) ($point['keterangan'] ?? ''),
                        ];
                    }
                    $hotspotPointsResult->free();
                }
                $stmtHotspot->close();
            }
        } elseif ($hotspotPointsTableCheck instanceof mysqli_result) {
            $hotspotPointsTableCheck->free();
        }
    } elseif ($hotspotTableCheck instanceof mysqli_result) {
        $hotspotTableCheck->free();
    }

}
?>

<link rel="stylesheet" href="<?php echo BASE_PATH; ?>/assets/css/home.css?v=<?= $versiHomeCSS ?>">
<link rel="stylesheet" href="<?php echo BASE_PATH; ?>/assets/css/satelit.css?v=<?= $versiSat ?>">
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">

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
                            <h2>Berita Terkini</h2>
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
                                    $newsImg   = getFirstImage((string) ($news["gambar"] ?? ""));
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
                                    $coverRelativePath = ltrim($bCover, '/');
                                    $coverFilePath = __DIR__ . '/../../public/' . $coverRelativePath;
                                    if (is_file($coverFilePath)) {
                                        $bCover = BASE_PATH . '/' . $coverRelativePath;
                                    } else {
                                        $bCover = '';
                                    }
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

            <section class="home-hotspot-section" aria-label="Hotspot dan tingkat kemudahan terbakar">
                <div class="home-hotspot-grid">
                    <article class="hsp-card home-hotspot-card">
                        <div class="home-hotspot-card-header">
                            <span class="home-hotspot-icon home-hotspot-icon-fire" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12.5 22a7.5 7.5 0 0 0 7.5-7.5c0-3.7-2.5-5.8-5-8.5-.3 2.2-1.2 3.2-2.2 3.8C12.5 6.2 10.5 3.8 7 2c.5 4.2-3 7.3-3 12.5A7.5 7.5 0 0 0 11.5 22c-1.5-1-2-2.1-2-3.5a4.6 4.6 0 0 1 2.2-3.8c.3 1.6 1.5 2.3 2.3 3.4.8 1.1.5 2.6-1.5 3.9Z"/></svg>
                            </span>
                            <div>
                                <h2 class="home-hotspot-card-title">Peta Sebaran Hotspot Terkini</h2>
                                <p class="home-hotspot-card-subtitle">Titik panas terpantau satelit di Jambi</p>
                            </div>
                        </div>

                        <?php if ($homeHotspotDataset): ?>
                            <?php
                            $homeHotspotDate = (string) ($homeHotspotDataset['tanggal'] ?? '');
                            $homeHotspotJam = (string) ($homeHotspotDataset['jam'] ?? 'pagi');
                            $homeHotspotWaktu = ($homeHotspotJam === 'pagi') ? '00:00 - 23:59' : '00:00 - 16:00';
                            ?>
                            <p class="home-hotspot-meta">Data tanggal <?= htmlspecialchars($homeHotspotDate !== '' ? homeFormatDate($homeHotspotDate) : '-', ENT_QUOTES, 'UTF-8') ?>, <?= htmlspecialchars($homeHotspotWaktu, ENT_QUOTES, 'UTF-8') ?> WIB</p>
                        <?php else: ?>
                            <p class="home-hotspot-meta home-hotspot-empty">Belum ada data hotspot yang dipublikasikan.</p>
                        <?php endif; ?>

                        <div id="hotspot-map" class="hsp-map home-hotspot-map" aria-label="Peta interaktif sebaran hotspot Jambi"></div>
                        <div class="hsp-legend home-hotspot-legend">
                            <span class="hsp-legend-item"><span class="hsp-dot" style="background:#22c55e"></span> Rendah</span>
                            <span class="hsp-legend-item"><span class="hsp-dot" style="background:#eab308"></span> Sedang</span>
                            <span class="hsp-legend-item"><span class="hsp-dot" style="background:#ef4444"></span> Tinggi</span>
                        </div>
                        <div class="home-hotspot-card-footer">
                            <a href="<?php echo BASE_PATH; ?>/hotspot">Lihat Detail Hotspot <span aria-hidden="true">&#8594;</span></a>
                        </div>
                    </article>

                    <article class="hsp-card home-hotspot-card">
                        <div class="home-hotspot-card-header">
                            <span class="home-hotspot-icon home-hotspot-icon-fire" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12.5 22a7.5 7.5 0 0 0 7.5-7.5c0-3.7-2.5-5.8-5-8.5-.3 2.2-1.2 3.2-2.2 3.8C12.5 6.2 10.5 3.8 7 2c.5 4.2-3 7.3-3 12.5A7.5 7.5 0 0 0 11.5 22c-1.5-1-2-2.1-2-3.5a4.6 4.6 0 0 1 2.2-3.8c.3 1.6 1.5 2.3 2.3 3.4.8 1.1.5 2.6-1.5 3.9Z"/></svg>
                            </span>
                            <div>
                                <h2 class="home-hotspot-card-title">Tingkat Kemudahan Terbakar</h2>
                                <p class="home-hotspot-card-subtitle">Informasi kondisi bahan bakar halus (FFMC)</p>
                            </div>
                        </div>
                        <p class="home-hotspot-meta">Berlaku untuk <?= htmlspecialchars(homeFormatDate(date('Y-m-d')), ENT_QUOTES, 'UTF-8') ?></p>
                        <div class="home-hotspot-image">
                            <img src="https://dataweb.bmkg.go.id/cuaca/spartan/06_jambi_ffmc_00.png" alt="Peta tingkat kemudahan terbakar Jambi (FFMC)" loading="lazy">
                        </div>
                        <div class="home-hotspot-card-footer">
                            <a href="https://dataweb.bmkg.go.id/cuaca/spartan/06_jambi_ffmc_00.png" target="_blank" rel="noopener noreferrer">Lihat Gambar Penuh <span aria-hidden="true">&#8594;</span></a>
                        </div>
                    </article>
                </div>
            </section>

            <section class="home-section home-satellite-section" aria-labelledby="home-satellite-title">
                <div class="home-section-header">
                    <h2 id="home-satellite-title">Produk Citra Satelit</h2>
                    <a href="<?php echo BASE_PATH; ?>/satelit" class="home-section-link">Lihat Semua</a>
                </div>
                <div class="home-satellite-grid">
                    <article class="home-satellite-card">
                        <div class="home-satellite-card-head">
                            <span class="home-satellite-category">Himawari-9</span>
                            <h3 class="home-satellite-card-title">Enhanced IR</h3>
                        </div>
                        <div class="sat-card-image-wrap sat-zoomable home-satellite-image" data-src="https://inderaja.bmkg.go.id/IMAGE/HIMA/H08_EH_Jambi.png" data-caption="Himawari-9 Enhanced IR">
                            <img src="https://inderaja.bmkg.go.id/IMAGE/HIMA/H08_EH_Jambi.png" alt="Citra Himawari-9 Enhanced IR Jambi" class="sat-card-image" loading="lazy">
                        </div>
                        <div class="home-satellite-description">
                            <p>Memantau suhu puncak awan dan pertumbuhan awan yang berpotensi menjadi Cumulonimbus.</p>
                        </div>
                        <a href="https://www.bmkg.go.id/cuaca/satelit/himawari-ir-enhanced" class="home-satellite-more" target="_blank" rel="noopener noreferrer">Selengkapnya <span aria-hidden="true">&#8594;</span></a>
                    </article>

                    <article class="home-satellite-card">
                        <div class="home-satellite-card-head">
                            <span class="home-satellite-category">Himawari-9</span>
                            <h3 class="home-satellite-card-title">Potential Rainfall</h3>
                        </div>
                        <div class="sat-card-image-wrap sat-zoomable home-satellite-image" data-src="https://inderaja.bmkg.go.id/IMAGE/HIMA/H08_RP_Jambi.png" data-caption="Himawari-9 Potential Rainfall">
                            <img src="https://inderaja.bmkg.go.id/IMAGE/HIMA/H08_RP_Jambi.png" alt="Citra Satelit Himawari-9 Potential Rainfall Jambi" class="sat-card-image" loading="lazy">
                        </div>
                        <div class="home-satellite-description">
                            <p>Mengestimasi potensi curah hujan berdasarkan suhu puncak awan, dari kategori ringan hingga sangat lebat.</p>
                        </div>
                        <a href="https://www.bmkg.go.id/cuaca/satelit/himawari-rainfall-potential" class="home-satellite-more" target="_blank" rel="noopener noreferrer">Selengkapnya <span aria-hidden="true">&#8594;</span></a>
                    </article>

                    <article class="home-satellite-card">
                        <div class="home-satellite-card-head">
                            <span class="home-satellite-category">Asap</span>
                            <h3 class="home-satellite-card-title">Sebaran Asap</h3>
                        </div>
                        <div class="sat-card-image-wrap sat-zoomable home-satellite-image" data-src="https://inderaja.bmkg.go.id/Trajektori/Asap.png" data-caption="Sebaran Asap">
                            <img src="https://inderaja.bmkg.go.id/Trajektori/Asap.png" alt="Citra sebaran asap Indonesia" class="sat-card-image" loading="lazy">
                        </div>
                        <div class="home-satellite-description">
                            <p>Analisis sebaran asap dengan arah angin dan titik panas geohotspot.</p>
                        </div>
                        <a href="https://www.bmkg.go.id/cuaca/satelit/citra-sebaran-asap" class="home-satellite-more" target="_blank" rel="noopener noreferrer">Selengkapnya <span aria-hidden="true">&#8594;</span></a>
                    </article>
                </div>
            </section>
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
    window.HOTSPOT_MAP = {
        points: <?= json_encode($homeHotspotPoints, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>,
        center: [-1.61, 103.61],
        zoom: 8
    };
</script>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
<script src="<?php echo BASE_PATH; ?>/assets/js/hotspot.js?v=<?php echo (int) @filemtime(__DIR__ . '/../../public/assets/js/hotspot.js'); ?>"></script>
<script src="<?php echo BASE_PATH; ?>/assets/js/home.js?v=<?= $versiHomeJS ?>"></script>
<script src="<?php echo BASE_PATH; ?>/assets/js/satelit.js?v=<?php echo (int) @filemtime(__DIR__ . '/../../public/assets/js/satelit.js'); ?>"></script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
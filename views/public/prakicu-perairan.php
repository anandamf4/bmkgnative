<?php
$pageTitle = "Prakicu Perairan - Website Informasi BMKG";
require_once __DIR__ . '/../../config/koneksi.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function ensurePrakicuPerairanTable(mysqli $koneksi): void
{
    $koneksi->query(
        "CREATE TABLE IF NOT EXISTS prakicu_perairan (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            judul VARCHAR(220) NOT NULL,
            deskripsi TEXT NOT NULL,
            gambar TEXT NOT NULL,
            tanggal_berlaku DATE NOT NULL,
            tanggal_berakhir DATE NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
}

function decodeGambarList(string $json): array
{
    if ($json === "") {
        return [];
    }
    $decoded = json_decode($json, true);
    if (!is_array($decoded)) {
        return [];
    }
    $paths = [];
    foreach ($decoded as $path) {
        if (is_string($path) && $path !== "") {
            $paths[] = $path;
        }
    }
    return $paths;
}

function formatTanggalIndo(string $date): string
{
    if (!preg_match("/^\\d{4}-\\d{2}-\\d{2}$/", $date)) {
        return $date;
    }
    $months = [
        "01" => "Januari", "02" => "Februari", "03" => "Maret", "04" => "April",
        "05" => "Mei", "06" => "Juni", "07" => "Juli", "08" => "Agustus",
        "09" => "September", "10" => "Oktober", "11" => "November", "12" => "Desember",
    ];
    [$y, $m, $d] = explode("-", $date);
    return (int) $d . " " . ($months[$m] ?? $m) . " " . $y;
}

ensurePrakicuPerairanTable($koneksi);

$activeRecord = null;
$stmtActive = $koneksi->prepare(
    "SELECT * FROM prakicu_perairan
     WHERE tanggal_berlaku <= CURDATE() AND tanggal_berakhir >= CURDATE()
     ORDER BY tanggal_berlaku DESC, id DESC
     LIMIT 1"
);
if ($stmtActive) {
    $stmtActive->execute();
    $resActive = $stmtActive->get_result();
    $activeRecord = ($resActive instanceof mysqli_result) ? $resActive->fetch_assoc() : null;
    if ($resActive instanceof mysqli_result) {
        $resActive->free();
    }
    $stmtActive->close();
}

$displayImages = [];
if (is_array($activeRecord)) {
    $displayImages = decodeGambarList((string) ($activeRecord["gambar"] ?? ""));
}

include __DIR__ . '/../../includes/header.php';

$activeJudul = is_array($activeRecord) ? (string) ($activeRecord["judul"] ?? "") : "";
$activeDeskripsi = is_array($activeRecord) ? (string) ($activeRecord["deskripsi"] ?? "") : "";
$activeBerlaku = is_array($activeRecord) ? formatTanggalIndo((string) ($activeRecord["tanggal_berlaku"] ?? "")) : "";
$activeBerakhir = is_array($activeRecord) ? formatTanggalIndo((string) ($activeRecord["tanggal_berakhir"] ?? "")) : "";
$hasActiveData = is_array($activeRecord) && ($activeJudul !== "" || count($displayImages) > 0);
?>

<section class="prp-page">
    <div class="prp-page-head">
        <div class="prp-page-icon" aria-hidden="true">
            <svg viewBox="0 0 64 64" fill="none">
                <path d="M8 38c6-4 12-4 18 0s12 4 18 0 12-4 12 0" stroke="#00838f" stroke-width="2.4" stroke-linecap="round"/>
                <path d="M8 48c6-4 12-4 18 0s12 4 18 0 12-4 12 0" stroke="#26a69a" stroke-width="2.4" stroke-linecap="round" opacity="0.85"/>
                <path d="M32 12v8M32 12l-6 4M32 12l6 4" stroke="#1f3f67" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>
                <circle cx="32" cy="10" r="4" fill="#00838f" opacity="0.25"/>
            </svg>
        </div>
        <div class="prp-page-title-wrap">
            <span class="prp-page-line"></span>
            <h2 class="prp-page-title">Prakicu Perairan</h2>
            <span class="prp-page-line"></span>
        </div>
        <p class="prp-page-subtitle">Informasi prakicu perairan untuk wilayah perairan Jambi dan sekitarnya</p>
    </div>

    <div class="prp-card">
        <?php if (!$hasActiveData): ?>
            <div class="prp-empty-state">
                <p>Belum ada informasi prakicu perairan yang aktif saat ini.</p>
            </div>
        <?php else: ?>
            <div class="prp-card-grid">
                <div class="prp-card-media">
                    <?php if (count($displayImages) === 0): ?>
                        <div class="prp-media-placeholder">Belum ada gambar</div>
                    <?php elseif (count($displayImages) > 1): ?>
                        <div class="prp-slider" data-prp-slider>
                            <button type="button" class="prp-slider-btn prp-slider-prev" data-prp-prev aria-label="Gambar sebelumnya">&lsaquo;</button>
                            <div class="prp-slider-viewport">
                                <div class="prp-slider-track" data-prp-track>
                                    <?php foreach ($displayImages as $img): ?>
                                        <?php
                                        $imgWeb = BASE_PATH . "/" . ltrim($img, '/');
                                        ?>
                                        <div class="prp-slider-slide">
                                            <img src="<?php echo htmlspecialchars($imgWeb, ENT_QUOTES, "UTF-8"); ?>" alt="<?php echo htmlspecialchars($activeJudul, ENT_QUOTES, "UTF-8"); ?>">
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <button type="button" class="prp-slider-btn prp-slider-next" data-prp-next aria-label="Gambar berikutnya">&rsaquo;</button>
                            <div class="prp-slider-dots" data-prp-dots></div>
                        </div>
                    <?php else: ?>
                        <figure class="prp-single-image">
                            <?php
                            $imgWeb = BASE_PATH . "/" . ltrim($displayImages[0], '/');
                            ?>
                            <img src="<?php echo htmlspecialchars($imgWeb, ENT_QUOTES, "UTF-8"); ?>" alt="<?php echo htmlspecialchars($activeJudul, ENT_QUOTES, "UTF-8"); ?>">
                        </figure>
                    <?php endif; ?>
                </div>

                <div class="prp-card-info">
                    <?php if ($activeJudul !== ""): ?>
                        <span class="prp-badge"><?php echo htmlspecialchars($activeJudul, ENT_QUOTES, "UTF-8"); ?></span>
                    <?php endif; ?>

                    <?php if ($activeBerlaku !== "" && $activeBerakhir !== ""): ?>
                        <p class="prp-date">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 3v2M17 3v2M4 9h16M6 5h12a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2z"/></svg>
                            <span><?php echo htmlspecialchars($activeBerlaku, ENT_QUOTES, "UTF-8"); ?> s.d <?php echo htmlspecialchars($activeBerakhir, ENT_QUOTES, "UTF-8"); ?></span>
                        </p>
                    <?php endif; ?>

                    <?php if ($activeDeskripsi !== ""): ?>
                        <div class="prp-desc"><?php echo nl2br(htmlspecialchars($activeDeskripsi, ENT_QUOTES, "UTF-8")); ?></div>
                    <?php endif; ?>

                    <div class="prp-info-box">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 10v6M12 8h.01"/></svg>
                        <p>Informasi ini diperbarui setiap hari. Sumber data: BMKG Stasiun Meteorologi Kelas 1 Sultan Thaha Jambi</p>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>
</section>

<script>
document.addEventListener("DOMContentLoaded", function () {
    document.querySelectorAll("[data-prp-slider]").forEach(function (slider) {
        const track = slider.querySelector("[data-prp-track]");
        const dotsWrap = slider.querySelector("[data-prp-dots]");
        const prevBtn = slider.querySelector("[data-prp-prev]");
        const nextBtn = slider.querySelector("[data-prp-next]");
        if (!track || !dotsWrap) return;

        const slides = Array.from(track.children);
        if (slides.length === 0) return;

        let index = 0;

        slides.forEach(function (_, i) {
            const dot = document.createElement("button");
            dot.type = "button";
            dot.className = "prp-slider-dot" + (i === 0 ? " active" : "");
            dot.setAttribute("aria-label", "Ke gambar " + (i + 1));
            dot.addEventListener("click", function () { goTo(i); });
            dotsWrap.appendChild(dot);
        });

        const dots = Array.from(dotsWrap.children);

        function goTo(i) {
            index = (i + slides.length) % slides.length;
            track.style.transform = "translateX(-" + (index * 100) + "%)";
            dots.forEach(function (dot, di) {
                dot.classList.toggle("active", di === index);
            });
        }

        if (prevBtn) prevBtn.addEventListener("click", function () { goTo(index - 1); });
        if (nextBtn) nextBtn.addEventListener("click", function () { goTo(index + 1); });
    });
});
</script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>

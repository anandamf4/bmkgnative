<?php
$pageTitle = "Potensi Hujan Harian - Website Informasi BMKG";
require_once __DIR__ . '/../../config/koneksi.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function ensurePotensiHujanHarianTable(mysqli $koneksi): void
{
    $koneksi->query(
        "CREATE TABLE IF NOT EXISTS potensi_hujan_harian (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            judul VARCHAR(220) NOT NULL,
            deskripsi TEXT NOT NULL,
            gambar TEXT NOT NULL,
            tanggal_berlaku DATE NOT NULL,
            tanggal_berakhir DATE NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'draft',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $res = $koneksi->query("SHOW COLUMNS FROM potensi_hujan_harian LIKE 'status'");
    if ($res instanceof mysqli_result && $res->num_rows === 0) {
        $koneksi->query("ALTER TABLE potensi_hujan_harian ADD COLUMN status VARCHAR(20) NOT NULL DEFAULT 'draft' AFTER tanggal_berakhir");
    }
    if ($res instanceof mysqli_result) $res->free();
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

ensurePotensiHujanHarianTable($koneksi);

$activeRecord = null;
$stmtActive = $koneksi->prepare(
    "SELECT * FROM potensi_hujan_harian
     WHERE status = 'publish' AND tanggal_berlaku <= CURDATE() AND tanggal_berakhir >= CURDATE()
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

if (!$activeRecord) {
    $stmtActive2 = $koneksi->prepare(
        "SELECT * FROM potensi_hujan_harian WHERE status = 'publish' ORDER BY id DESC LIMIT 1"
    );
    if ($stmtActive2) {
        $stmtActive2->execute();
        $resActive2 = $stmtActive2->get_result();
        $activeRecord = ($resActive2 instanceof mysqli_result) ? $resActive2->fetch_assoc() : null;
        if ($resActive2 instanceof mysqli_result) {
            $resActive2->free();
        }
        $stmtActive2->close();
    }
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

<section class="phh-page">
    <div class="phh-page-head">
        <div class="phh-page-icon" aria-hidden="true">
            <svg viewBox="0 0 64 64" fill="none">
                <path d="M18 42h30a10 10 0 0 0 1.2-19.94A14 14 0 0 0 20.5 18.2 11 11 0 0 0 18 42z" fill="#2b5d9a" opacity="0.18"/>
                <path d="M18 42h30a10 10 0 0 0 1.2-19.94A14 14 0 0 0 20.5 18.2 11 11 0 0 0 18 42z" stroke="#1f3f67" stroke-width="2.2" stroke-linejoin="round"/>
                <path d="M24 44v4M32 44v6M40 44v4" stroke="#2b5d9a" stroke-width="2.2" stroke-linecap="round"/>
            </svg>
        </div>
        <div class="phh-page-title-wrap">
            <span class="phh-page-line"></span>
            <h2 class="phh-page-title">Potensi Hujan Harian</h2>
            <span class="phh-page-line"></span>
        </div>
        <p class="phh-page-subtitle">Informasi potensi hujan untuk wilayah Jambi dan sekitarnya</p>
    </div>

    <div class="phh-card">
        <?php if (!$hasActiveData): ?>
            <div class="phh-empty-state">
                <p>Belum ada informasi potensi hujan harian yang aktif saat ini.</p>
            </div>
        <?php else: ?>
            <div class="phh-card-grid">
                <div class="phh-card-media">
                    <?php if (count($displayImages) === 0): ?>
                        <div class="phh-media-placeholder">Belum ada gambar</div>
                    <?php elseif (count($displayImages) > 1): ?>
                        <div class="phh-slider" data-phh-slider>
                            <button type="button" class="phh-slider-btn phh-slider-prev" data-phh-prev aria-label="Gambar sebelumnya">&lsaquo;</button>
                            <div class="phh-slider-viewport">
                                <div class="phh-slider-track" data-phh-track>
                                    <?php foreach ($displayImages as $img): ?>
                                        <?php
                                        $imgWeb = BASE_PATH . "/" . ltrim($img, '/');
                                        ?>
                                        <div class="phh-slider-slide">
                                            <img src="<?php echo htmlspecialchars($imgWeb, ENT_QUOTES, "UTF-8"); ?>" alt="<?php echo htmlspecialchars($activeJudul, ENT_QUOTES, "UTF-8"); ?>">
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <button type="button" class="phh-slider-btn phh-slider-next" data-phh-next aria-label="Gambar berikutnya">&rsaquo;</button>
                            <div class="phh-slider-dots" data-phh-dots></div>
                        </div>
                    <?php else: ?>
                        <figure class="phh-single-image">
                            <?php
                            $imgWeb = BASE_PATH . "/" . ltrim($displayImages[0], '/');
                            ?>
                            <img src="<?php echo htmlspecialchars($imgWeb, ENT_QUOTES, "UTF-8"); ?>" alt="<?php echo htmlspecialchars($activeJudul, ENT_QUOTES, "UTF-8"); ?>">
                        </figure>
                    <?php endif; ?>
                </div>

                <div class="phh-card-info">
                    <?php if ($activeJudul !== ""): ?>
                        <span class="phh-badge"><?php echo htmlspecialchars($activeJudul, ENT_QUOTES, "UTF-8"); ?></span>
                    <?php endif; ?>

                    <?php if ($activeBerlaku !== "" && $activeBerakhir !== ""): ?>
                        <p class="phh-date">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 3v2M17 3v2M4 9h16M6 5h12a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2z"/></svg>
                            <span><?php echo htmlspecialchars($activeBerlaku, ENT_QUOTES, "UTF-8"); ?> s.d <?php echo htmlspecialchars($activeBerakhir, ENT_QUOTES, "UTF-8"); ?></span>
                        </p>
                    <?php endif; ?>

                    <?php if ($activeDeskripsi !== ""): ?>
                        <div class="phh-desc"><?php echo nl2br(htmlspecialchars($activeDeskripsi, ENT_QUOTES, "UTF-8")); ?></div>
                    <?php endif; ?>

                    <div class="phh-info-box">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 10v6M12 8h.01"/></svg>
                        <p>Sumber data: BMKG Stasiun Meteorologi Kelas 1 Sultan Thaha Jambi</p>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>
</section>

<script>
document.addEventListener("DOMContentLoaded", function () {
    document.querySelectorAll("[data-phh-slider]").forEach(function (slider) {
        const track = slider.querySelector("[data-phh-track]");
        const dotsWrap = slider.querySelector("[data-phh-dots]");
        const prevBtn = slider.querySelector("[data-phh-prev]");
        const nextBtn = slider.querySelector("[data-phh-next]");
        if (!track || !dotsWrap) return;

        const slides = Array.from(track.children);
        if (slides.length === 0) return;

        let index = 0;

        slides.forEach(function (_, i) {
            const dot = document.createElement("button");
            dot.type = "button";
            dot.className = "phh-slider-dot" + (i === 0 ? " active" : "");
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

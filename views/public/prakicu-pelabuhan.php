<?php
$pageTitle = "Prakicu Pelabuhan - Website Informasi BMKG";
require_once __DIR__ . '/../../config/koneksi.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function ensurePrakicuPelabuhanTable(mysqli $koneksi): void
{
    $koneksi->query(
        "CREATE TABLE IF NOT EXISTS prakicu_pelabuhan (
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

ensurePrakicuPelabuhanTable($koneksi);

$activeRecord = null;
$stmtActive = $koneksi->prepare(
    "SELECT * FROM prakicu_pelabuhan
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

<section class="pkp-page">
    <div class="pkp-page-head">
        <div class="pkp-page-icon" aria-hidden="true">
            <svg viewBox="0 0 64 64" fill="none">
                <path d="M14 46h36v4H14v-4z" fill="#1f4f82" opacity="0.2"/>
                <path d="M14 46h36M20 46V28l12-8 12 8v18" stroke="#1f3f67" stroke-width="2.2" stroke-linejoin="round"/>
                <path d="M26 46V34h12v12" stroke="#1f4f82" stroke-width="2.2" stroke-linejoin="round"/>
                <circle cx="32" cy="18" r="3" fill="#2b5d9a"/>
                <path d="M32 21v4" stroke="#2b5d9a" stroke-width="2" stroke-linecap="round"/>
            </svg>
        </div>
        <div class="pkp-page-title-wrap">
            <span class="pkp-page-line"></span>
            <h2 class="pkp-page-title">Prakicu Pelabuhan</h2>
            <span class="pkp-page-line"></span>
        </div>
        <p class="pkp-page-subtitle">Informasi prakicu pelabuhan untuk wilayah pelabuhan Jambi dan sekitarnya</p>
    </div>

    <div class="pkp-card">
        <?php if (!$hasActiveData): ?>
            <div class="pkp-empty-state">
                <p>Belum ada informasi prakicu pelabuhan yang aktif saat ini.</p>
            </div>
        <?php else: ?>
            <div class="pkp-card-grid">
                <div class="pkp-card-media">
                    <?php if (count($displayImages) === 0): ?>
                        <div class="pkp-media-placeholder">Belum ada gambar</div>
                    <?php elseif (count($displayImages) > 1): ?>
                        <div class="pkp-slider" data-pkp-slider>
                            <button type="button" class="pkp-slider-btn pkp-slider-prev" data-pkp-prev aria-label="Gambar sebelumnya">&lsaquo;</button>
                            <div class="pkp-slider-viewport">
                                <div class="pkp-slider-track" data-pkp-track>
                                    <?php foreach ($displayImages as $img): ?>
                                        <?php
                                        $imgWeb = BASE_PATH . "/" . ltrim($img, '/');
                                        ?>
                                        <div class="pkp-slider-slide">
                                            <img src="<?php echo htmlspecialchars($imgWeb, ENT_QUOTES, "UTF-8"); ?>" alt="<?php echo htmlspecialchars($activeJudul, ENT_QUOTES, "UTF-8"); ?>">
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <button type="button" class="pkp-slider-btn pkp-slider-next" data-pkp-next aria-label="Gambar berikutnya">&rsaquo;</button>
                            <div class="pkp-slider-dots" data-pkp-dots></div>
                        </div>
                    <?php else: ?>
                        <figure class="pkp-single-image">
                            <?php
                            $imgWeb = BASE_PATH . "/" . ltrim($displayImages[0], '/');
                            ?>
                            <img src="<?php echo htmlspecialchars($imgWeb, ENT_QUOTES, "UTF-8"); ?>" alt="<?php echo htmlspecialchars($activeJudul, ENT_QUOTES, "UTF-8"); ?>">
                        </figure>
                    <?php endif; ?>
                </div>

                <div class="pkp-card-info">
                    <?php if ($activeJudul !== ""): ?>
                        <span class="pkp-badge"><?php echo htmlspecialchars($activeJudul, ENT_QUOTES, "UTF-8"); ?></span>
                    <?php endif; ?>

                    <?php if ($activeBerlaku !== "" && $activeBerakhir !== ""): ?>
                        <p class="pkp-date">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 3v2M17 3v2M4 9h16M6 5h12a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2z"/></svg>
                            <span><?php echo htmlspecialchars($activeBerlaku, ENT_QUOTES, "UTF-8"); ?> s.d <?php echo htmlspecialchars($activeBerakhir, ENT_QUOTES, "UTF-8"); ?></span>
                        </p>
                    <?php endif; ?>

                    <?php if ($activeDeskripsi !== ""): ?>
                        <div class="pkp-desc"><?php echo nl2br(htmlspecialchars($activeDeskripsi, ENT_QUOTES, "UTF-8")); ?></div>
                    <?php endif; ?>

                    <div class="pkp-info-box">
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
    document.querySelectorAll("[data-pkp-slider]").forEach(function (slider) {
        const track = slider.querySelector("[data-pkp-track]");
        const dotsWrap = slider.querySelector("[data-pkp-dots]");
        const prevBtn = slider.querySelector("[data-pkp-prev]");
        const nextBtn = slider.querySelector("[data-pkp-next]");
        if (!track || !dotsWrap) return;

        const slides = Array.from(track.children);
        if (slides.length === 0) return;

        let index = 0;

        slides.forEach(function (_, i) {
            const dot = document.createElement("button");
            dot.type = "button";
            dot.className = "pkp-slider-dot" + (i === 0 ? " active" : "");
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

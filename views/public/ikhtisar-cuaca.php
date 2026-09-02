<?php
$pageTitle = "Ikhtisar Cuaca - Website Informasi BMKG";
require_once __DIR__ . '/../../config/koneksi.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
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

$activeRecord = null;
$stmtActive = $koneksi->prepare(
    "SELECT * FROM ikhtisar_cuaca
     WHERE tanggal IN (CURDATE(), DATE_SUB(CURDATE(), INTERVAL 1 DAY))
     ORDER BY tanggal DESC, id DESC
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
$activeBerlaku = is_array($activeRecord) ? formatTanggalIndo((string) ($activeRecord["tanggal"] ?? "")) : "";
$activeBerakhir = "";
$hasActiveData = is_array($activeRecord) && ($activeJudul !== "" || count($displayImages) > 0);
?>

<link rel="stylesheet" href="<?php echo BASE_PATH; ?>/assets/css/ikhtisar-cuaca.css?v=1.0.0">

<section class="ikhtisar-page">
    <div class="ikhtisar-page-head">
        <div class="ikhtisar-page-icon" aria-hidden="true">
            <svg viewBox="0 0 64 64" fill="none">
                <circle cx="32" cy="32" r="28" fill="#2b5d9a" opacity="0.12"/>
                <path d="M18 42h30a10 10 0 0 0 1.2-19.94A14 14 0 0 0 20.5 18.2 11 11 0 0 0 18 42z" fill="#2b5d9a" opacity="0.18"/>
                <path d="M18 42h30a10 10 0 0 0 1.2-19.94A14 14 0 0 0 20.5 18.2 11 11 0 0 0 18 42z" stroke="#1f3f67" stroke-width="2.2" stroke-linejoin="round"/>
                <path d="M24 44v4M32 44v6M40 44v4" stroke="#2b5d9a" stroke-width="2.2" stroke-linecap="round"/>
            </svg>
        </div>
        <div class="ikhtisar-page-title-wrap">
            <span class="ikhtisar-page-line"></span>
            <h2 class="ikhtisar-page-title">Ikhtisar Cuaca</h2>
            <span class="ikhtisar-page-line"></span>
        </div>
        <p class="ikhtisar-page-subtitle">Informasi perkembangan dan rangkuman cuaca wilayah Provinsi Jambi</p>
    </div>

    <div class="ikhtisar-card-container">
        <div class="ikhtisar-card card">
            <?php if (!$hasActiveData): ?>
                <div class="ikhtisar-empty-state">
                    <p>Belum ada informasi ikhtisar cuaca yang aktif saat ini.</p>
                </div>
            <?php else: ?>
                <div class="ikhtisar-card-grid">
                    
                    <!-- Media Slider / Image Panel -->
                    <div class="ikhtisar-card-media">
                        <?php if (count($displayImages) === 0): ?>
                            <div class="ikhtisar-media-placeholder">Belum ada gambar</div>
                        <?php elseif (count($displayImages) > 1): ?>
                            <div class="ikhtisar-slider" data-ikhtisar-slider>
                                <button type="button" class="ikhtisar-slider-btn prev-btn" data-slide-prev aria-label="Sebelumnya">&lsaquo;</button>
                                
                                <div class="ikhtisar-slider-outer">
                                    <div class="ikhtisar-slider-track" data-slide-track>
                                        <?php foreach ($displayImages as $imgIdx => $img): ?>
                                            <div class="ikhtisar-slider-item">
                                                <img src="<?php echo htmlspecialchars(BASE_PATH . '/' . ltrim($img, '/'), ENT_QUOTES, 'UTF-8'); ?>" alt="Gambar <?php echo $imgIdx + 1; ?>">
                                                <div class="ikhtisar-slider-item-badge">Halaman <?php echo $imgIdx + 1; ?> dari <?php echo count($displayImages); ?></div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                                
                                <button type="button" class="ikhtisar-slider-btn next-btn" data-slide-next aria-label="Selanjutnya">&rsaquo;</button>
                                <div class="ikhtisar-slider-dots" data-slide-dots></div>
                            </div>
                        <?php else: ?>
                            <figure class="ikhtisar-single-image">
                                <img src="<?php echo htmlspecialchars(BASE_PATH . '/' . ltrim($displayImages[0], '/'), ENT_QUOTES, 'UTF-8'); ?>" alt="<?php echo htmlspecialchars($activeJudul, ENT_QUOTES, "UTF-8"); ?>">
                            </figure>
                        <?php endif; ?>
                    </div>

                    <!-- Details / Information Panel -->
                    <div class="ikhtisar-card-info">
                        <?php if ($activeJudul !== ""): ?>
                            <span class="ikhtisar-badge"><?php echo htmlspecialchars($activeJudul, ENT_QUOTES, "UTF-8"); ?></span>
                        <?php endif; ?>

                        <?php if ($activeBerlaku !== ""): ?>
                            <p class="ikhtisar-date">
                                <svg viewBox="0 0 24 24" aria-hidden="true" style="width: 18px; height: 18px; fill: none; stroke: currentColor; stroke-width: 2; margin-right: 6px; display: inline-block; vertical-align: middle;">
                                    <rect x="3" y="4" width="18" height="18" rx="2" ry="2" />
                                    <line x1="16" y1="2" x2="16" y2="6" />
                                    <line x1="8" y1="2" x2="8" y2="6" />
                                    <line x1="3" y1="10" x2="21" y2="10" />
                                </svg>
                                <span style="vertical-align: middle; font-weight: 600; color: #1e293b;"><?php echo htmlspecialchars($activeBerlaku, ENT_QUOTES, "UTF-8"); ?></span>
                            </p>
                        <?php endif; ?>

                        <?php if ($activeDeskripsi !== ""): ?>
                            <div class="ikhtisar-desc">
                                <?php echo nl2br(htmlspecialchars($activeDeskripsi, ENT_QUOTES, "UTF-8")); ?>
                            </div>
                        <?php endif; ?>

                        <div class="ikhtisar-info-box">
                            <svg viewBox="0 0 24 24" aria-hidden="true" style="width: 20px; height: 20px; fill: none; stroke: #2b5d9a; stroke-width: 2; margin-right: 8px;">
                                <circle cx="12" cy="12" r="10"/>
                                <line x1="12" y1="16" x2="12" y2="12"/>
                                <line x1="12" y1="8" x2="12.01" y2="8"/>
                            </svg>
                            <p>Sumber data: BMKG Stasiun Meteorologi Kelas 1 Sultan Thaha Jambi</p>
                        </div>
                    </div>

                </div>
            <?php endif; ?>
        </div>
    </div>
</section>

<script src="<?php echo BASE_PATH; ?>/assets/js/ikhtisar-cuaca.js?v=1.0.0"></script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>

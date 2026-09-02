<?php
$pageTitle = "Prakiraan Iklim - Website Informasi BMKG";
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

// Mengambil data prakiraan iklim yang berstatus 'publish'
$items = [];
$result = $koneksi->query("SELECT * FROM prakiraan_iklim WHERE status = 'publish' ORDER BY id DESC");
if ($result instanceof mysqli_result) {
    while ($row = $result->fetch_assoc()) {
        $items[] = $row;
    }
    $result->free();
}

include __DIR__ . '/../../includes/header.php';
?>

<link rel="stylesheet" href="<?php echo BASE_PATH; ?>/assets/css/prakiraan-iklim.css?v=1.0.0">

<section class="iklim-page">
    <div class="iklim-page-head">
        <div class="iklim-page-icon" aria-hidden="true">
            <svg viewBox="0 0 64 64" fill="none">
                <circle cx="32" cy="32" r="28" fill="#2b5d9a" opacity="0.12"/>
                <path d="M32 12v4M32 48v4M12 32h4M48 32h4" stroke="#2b5d9a" stroke-width="2.5" stroke-linecap="round"/>
                <path d="M22 22l2.83 2.83M39.17 39.17L42 42M12 42l2.83-2.83M39.17 24.83L42 22" stroke="#2b5d9a" stroke-width="2.5" stroke-linecap="round"/>
                <circle cx="32" cy="32" r="10" stroke="#1f3f67" stroke-width="2.5"/>
            </svg>
        </div>
        <div class="iklim-page-title-wrap">
            <span class="iklim-page-line"></span>
            <h2 class="iklim-page-title">Prakiraan Iklim Wilayah</h2>
            <span class="iklim-page-line"></span>
        </div>
        <p class="iklim-page-subtitle">Informasi kondisi dan potensi iklim berkala Provinsi Jambi</p>
    </div>

    <div class="container iklim-grid" style="padding: 20px 0;">
        <?php if (count($items) === 0): ?>
            <div class="card" style="padding: 30px; text-align: center; color: #718096; width: 100%;">
                <p style="margin: 0; font-size: 16px; font-weight: 500;">Belum ada informasi prakiraan iklim yang dipublikasikan saat ini.</p>
            </div>
        <?php else: ?>
            <div style="display: flex; flex-direction: column; gap: 40px; width: 100%;">
                <?php foreach ($items as $it): ?>
                    <?php 
                    $gambarPaths = decodeGambarList((string) $it["gambar"]);
                    ?>
                    <article class="iklim-card card">
                        <div class="iklim-card-header">
                            <h3 class="iklim-card-title"><?php echo htmlspecialchars((string) $it["judul"], ENT_QUOTES, "UTF-8"); ?></h3>
                            <span class="iklim-card-date">Bulan: <strong><?php echo htmlspecialchars((string) ($it["bulan"] ?? "-"), ENT_QUOTES, "UTF-8"); ?></strong> | Dipublikasikan: <?php echo date("d M Y", strtotime((string) $it["created_at"])); ?></span>
                        </div>
                        
                        <div class="iklim-card-body">
                            <?php if (count($gambarPaths) === 0): ?>
                                <div class="iklim-empty-image">Tidak ada gambar informasi</div>
                            <?php elseif (count($gambarPaths) === 1): ?>
                                <div class="iklim-single-image">
                                    <img src="<?php echo htmlspecialchars(BASE_PATH . '/' . ltrim($gambarPaths[0], '/'), ENT_QUOTES, 'UTF-8'); ?>" alt="<?php echo htmlspecialchars((string) $it["judul"], ENT_QUOTES, "UTF-8"); ?>">
                                </div>
                            <?php else: ?>
                                <!-- Multiple Images Slider & Scroll Area -->
                                <div class="iklim-slider" data-iklim-slider>
                                    <button type="button" class="iklim-slider-btn prev-btn" data-slide-prev aria-label="Sebelumnya">&lsaquo;</button>
                                    
                                    <div class="iklim-slider-outer">
                                        <div class="iklim-slider-track" data-slide-track>
                                            <?php foreach ($gambarPaths as $imgIdx => $img): ?>
                                                <div class="iklim-slider-item">
                                                    <img src="<?php echo htmlspecialchars(BASE_PATH . '/' . ltrim($img, '/'), ENT_QUOTES, 'UTF-8'); ?>" alt="Gambar <?php echo $imgIdx + 1; ?>">
                                                    <div class="iklim-slider-item-badge">Halaman <?php echo $imgIdx + 1; ?> dari <?php echo count($gambarPaths); ?></div>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                    
                                    <button type="button" class="iklim-slider-btn next-btn" data-slide-next aria-label="Selanjutnya">&rsaquo;</button>
                                    
                                    <!-- Indicator Dots -->
                                    <div class="iklim-slider-dots" data-slide-dots></div>
                                </div>
                            <?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<script src="<?php echo BASE_PATH; ?>/assets/js/prakiraan-iklim.js?v=1.0.0"></script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>

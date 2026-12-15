<?php
$pageTitle = "Prakicu Mingguan - Website Informasi BMKG";
require_once __DIR__ . '/../../config/koneksi.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function isImageFile(string $path): bool
{
    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    return in_array($ext, ["jpg", "jpeg", "png", "webp"], true);
}

function isPdfFile(string $path): bool
{
    return strtolower(pathinfo($path, PATHINFO_EXTENSION)) === "pdf";
}

function getYoutubeEmbedUrl(string $url): ?string
{
    $pattern = '/(?:youtube\.com\/(?:[^\/]+\/.+\/|(?:v|e(?:mbed)?)\/|.*[?&]v=)|youtu\.be\/|youtube\.com\/shorts\/)([^"&?\/ ]{11})/';
    if (preg_match($pattern, $url, $matches)) {
        return "https://www.youtube-nocookie.com/embed/" . $matches[1];
    }
    return null;
}

function formatTanggalIndo(string $date): string
{
    if (!preg_match("/^\d{4}-\d{2}-\d{2}$/", $date)) {
        return $date;
    }
    $months = [
        "01" => "Januari",
        "02" => "Februari",
        "03" => "Maret",
        "04" => "April",
        "05" => "Mei",
        "06" => "Juni",
        "07" => "Juli",
        "08" => "Agustus",
        "09" => "September",
        "10" => "Oktober",
        "11" => "November",
        "12" => "Desember",
    ];
    [$y, $m, $d] = explode("-", $date);
    return (int) $d . " " . ($months[$m] ?? $m) . " " . $y;
}

function ensurePrakicuMingguanTable(mysqli $koneksi): void
{
    $koneksi->query(
        "CREATE TABLE IF NOT EXISTS prakicu_mingguan (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            judul VARCHAR(220) NOT NULL,
            file VARCHAR(255) NOT NULL,
            tautan_video VARCHAR(500) NOT NULL,
            deskripsi TEXT NOT NULL,
            tanggal_berlaku DATE NULL,
            tanggal_berakhir DATE NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'draft',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $checkBerlaku = $koneksi->query("SHOW COLUMNS FROM prakicu_mingguan LIKE 'tanggal_berlaku'");
    if ($checkBerlaku instanceof mysqli_result && $checkBerlaku->num_rows === 0) {
        $koneksi->query("ALTER TABLE prakicu_mingguan ADD COLUMN tanggal_berlaku DATE NULL AFTER deskripsi");
    }
    if ($checkBerlaku instanceof mysqli_result) {
        $checkBerlaku->free();
    }

    $checkBerakhir = $koneksi->query("SHOW COLUMNS FROM prakicu_mingguan LIKE 'tanggal_berakhir'");
    if ($checkBerakhir instanceof mysqli_result && $checkBerakhir->num_rows === 0) {
        $koneksi->query("ALTER TABLE prakicu_mingguan ADD COLUMN tanggal_berakhir DATE NULL AFTER tanggal_berlaku");
    }
    if ($checkBerakhir instanceof mysqli_result) {
        $checkBerakhir->free();
    }

    $checkStatus = $koneksi->query("SHOW COLUMNS FROM prakicu_mingguan LIKE 'status'");
    if ($checkStatus instanceof mysqli_result && $checkStatus->num_rows === 0) {
        $koneksi->query("ALTER TABLE prakicu_mingguan ADD COLUMN status VARCHAR(20) NOT NULL DEFAULT 'draft'");
    }
    if ($checkStatus instanceof mysqli_result) {
        $checkStatus->free();
    }
}

ensurePrakicuMingguanTable($koneksi);

$items = [];
$resItems = $koneksi->query("SELECT * FROM prakicu_mingguan WHERE status = 'publish' ORDER BY id DESC");
if ($resItems instanceof mysqli_result) {
    while ($row = $resItems->fetch_assoc()) {
        $items[] = $row;
    }
    $resItems->free();
}

include __DIR__ . '/../../includes/header.php';
?>

<section class="pmg-page">
    <div class="pmg-page-head">
        <div class="pmg-page-icon" aria-hidden="true">
            <svg viewBox="0 0 64 64" fill="none">
                <rect x="10" y="14" width="44" height="36" rx="4" stroke="#1f3f67" stroke-width="2.2"/>
                <path d="M10 24h44" stroke="#1f4f82" stroke-width="2"/>
                <path d="M18 34h12M18 40h20" stroke="#2b5d9a" stroke-width="2.2" stroke-linecap="round"/>
                <circle cx="46" cy="38" r="8" fill="#00838f" opacity="0.2"/>
                <path d="M43 38l3 3 6-6" stroke="#00838f" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
        </div>
        <div class="pmg-page-title-wrap">
            <span class="pmg-page-line"></span>
            <h2 class="pmg-page-title">Prakicu Mingguan</h2>
            <span class="pmg-page-line"></span>
        </div>
        <p class="pmg-page-subtitle">Informasi prakicu mingguan untuk wilayah Jambi dan sekitarnya</p>
    </div>

    <?php if (count($items) === 0): ?>
        <div class="pmg-card pmg-empty-state">
            <p>Belum ada informasi prakicu mingguan saat ini.</p>
        </div>
    <?php else: ?>
        <div class="pmg-list">
            <?php foreach ($items as $item): ?>
                <?php
                $itemJudul = (string) ($item["judul"] ?? "");
                $itemDeskripsi = (string) ($item["deskripsi"] ?? "");
                $itemFile = (string) ($item["file"] ?? "");
                $itemVideo = (string) ($item["tautan_video"] ?? "");
                $itemBerlaku = (string) ($item["tanggal_berlaku"] ?? "");
                $itemBerakhir = (string) ($item["tanggal_berakhir"] ?? "");
                $itemFileWeb = BASE_PATH . "/" . ltrim($itemFile, '/');
                $itemPeriode = "";
                if ($itemBerlaku !== "" || $itemBerakhir !== "") {
                    $itemPeriode = trim(
                        ($itemBerlaku !== "" ? formatTanggalIndo($itemBerlaku) : "") .
                        (($itemBerlaku !== "" && $itemBerakhir !== "") ? " - " : "") .
                        ($itemBerakhir !== "" ? formatTanggalIndo($itemBerakhir) : "")
                    );
                }
                ?>
                <article class="pmg-card">
                    <div class="pmg-card-grid">
                        <div class="pmg-card-media">
                            <?php if ($itemFile === ""): ?>
                                <div class="pmg-media-placeholder">Belum ada file</div>
                            <?php elseif (isImageFile($itemFile)): ?>
                                <figure class="pmg-single-image">
                                    <img src="<?php echo htmlspecialchars($itemFileWeb, ENT_QUOTES, "UTF-8"); ?>" alt="<?php echo htmlspecialchars($itemJudul, ENT_QUOTES, "UTF-8"); ?>">
                                </figure>
                            <?php elseif (isPdfFile($itemFile)): ?>
                                <div class="pmg-pdf-preview">
                                    <iframe src="<?php echo htmlspecialchars($itemFileWeb, ENT_QUOTES, "UTF-8"); ?>#navpanes=0" allowfullscreen title="<?php echo htmlspecialchars($itemJudul, ENT_QUOTES, "UTF-8"); ?>"></iframe>
                                </div>
                            <?php else: ?>
                                <div class="pmg-media-placeholder">
                                    <a href="<?php echo htmlspecialchars($itemFileWeb, ENT_QUOTES, "UTF-8"); ?>" target="_blank" rel="noopener noreferrer">Buka File</a>
                                </div>
                            <?php endif; ?>
                        </div>

                        <div class="pmg-card-info">
                            <?php if ($itemJudul !== ""): ?>
                                <h3 class="pmg-item-title"><?php echo htmlspecialchars($itemJudul, ENT_QUOTES, "UTF-8"); ?></h3>
                            <?php endif; ?>
                            <?php if ($itemPeriode !== ""): ?>
                                <p class="pmg-date">
                                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 3v2M17 3v2M4 9h16M6 5h12a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2z"/></svg>
                                    <span><?php echo htmlspecialchars($itemPeriode, ENT_QUOTES, "UTF-8"); ?></span>
                                </p>
                            <?php endif; ?>
                            <?php if ($itemDeskripsi !== ""): ?>
                                <div class="pmg-desc"><?php echo nl2br(htmlspecialchars($itemDeskripsi, ENT_QUOTES, "UTF-8")); ?></div>
                            <?php endif; ?>

                            <?php if ($itemVideo !== ""): ?>
                                <a class="btn btn-primary pmg-video-btn" href="<?php echo htmlspecialchars($itemVideo, ENT_QUOTES, "UTF-8"); ?>" target="_blank" rel="noopener noreferrer">
                                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M8 5v14l11-7L8 5z"/></svg>
                                    Tonton Video
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php if ($itemVideo !== ""): ?>
                        <?php
                        $embedUrl = getYoutubeEmbedUrl($itemVideo);
                        if ($embedUrl):
                        ?>
                            <div class="pmg-video-container" style="margin-top: 24px; border-radius: 12px; overflow: hidden; border: 1px solid #e3eaf3; aspect-ratio: 16/9; max-width: 800px; margin-left: auto; margin-right: auto; box-shadow: 0 8px 30px rgba(0,0,0,0.06);">
                                <button type="button" data-yt="<?php echo htmlspecialchars($embedUrl, ENT_QUOTES, "UTF-8"); ?>"
                                        style="display: flex; align-items: center; justify-content: center; width: 100%; height: 100%; border: 0; cursor: pointer; background: #1a2b56; color: #fff; font-weight: bold; font-size: 1rem;">&#9654; Putar video</button>
                            </div>
                        <?php endif; ?>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<script>
// Video dimuat hanya setelah tombol diklik, sehingga halaman tidak menghubungi YouTube saat dibuka
document.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-yt]');
    if (!btn) return;
    var frame = document.createElement('iframe');
    frame.src = btn.dataset.yt + '?autoplay=1';
    frame.title = 'Video prakiraan cuaca mingguan';
    frame.allow = 'autoplay; encrypted-media; picture-in-picture; fullscreen';
    frame.allowFullscreen = true;
    frame.style.cssText = 'width:100%;height:100%;border:0;display:block';
    btn.replaceWith(frame);
});
</script>
<?php include __DIR__ . '/../../includes/footer.php'; ?>

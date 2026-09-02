<?php
$pageTitle = "Kegiatan Terkini - Website Informasi BMKG";
require_once __DIR__ . '/../../config/koneksi.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function cleanText(string $value): string
{
    $value = trim($value);
    $value = preg_replace("/\\s+/", " ", $value);
    return is_string($value) ? $value : "";
}

function excerptText(string $text, int $limit = 180): string
{
    $plain = cleanText($text);
    if (strlen($plain) <= $limit) {
        return $plain;
    }
    return rtrim(substr($plain, 0, $limit)) . "...";
}

function parseKegiatanImagePaths(?string $value): array
{
    $raw = trim((string) ($value ?? ""));
    if ($raw === "") {
        return [];
    }

    $decoded = json_decode($raw, true);
    if (is_array($decoded)) {
        $decoded = array_values(array_filter(array_map(function ($item) {
            return is_string($item) ? trim($item) : "";
        }, $decoded), function ($item) {
            return $item !== "";
        }));
        return $decoded;
    }

    $parts = preg_split('/\s*\|\s*/', $raw, -1, PREG_SPLIT_NO_EMPTY);
    if ($parts === false) {
        return [];
    }

    return array_values(array_filter(array_map('trim', $parts), function ($item) {
        return $item !== "";
    }));
}

function getPrimaryKegiatanImage(?string $value): string
{
    $paths = parseKegiatanImagePaths($value);
    return $paths[0] ?? "";
}

function ensureKegiatanTerkiniTable(mysqli $koneksi): void
{
    $koneksi->query(
        "CREATE TABLE IF NOT EXISTS kegiatan_terkini (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            judul VARCHAR(220) NOT NULL,
            penulis VARCHAR(120) NOT NULL,
            kategori VARCHAR(80) NOT NULL DEFAULT 'Kegiatan',
            tanggal_upload DATE NOT NULL,
            gambar VARCHAR(255) NOT NULL,
            deskripsi TEXT NOT NULL,
            status ENUM('Publish','Draft','Terjadwal') NOT NULL DEFAULT 'Draft',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
}

ensureKegiatanTerkiniTable($koneksi);
$koneksi->query("UPDATE kegiatan_terkini SET status = 'Publish' WHERE status = 'Terjadwal' AND tanggal_upload <= CURDATE()");

// Front-end list
$publicSearch = cleanText((string) ($_GET["cari"] ?? ""));
$publicPage = max(1, (int) ($_GET["p"] ?? 1));
$publicPerPage = 5;
$pubWhere = "LOWER(status)='publish'";
$pubTypes = "";
$pubValues = [];
if ($publicSearch !== "") {
    $pubWhere .= " AND judul LIKE ?";
    $pubTypes .= "s";
    $pubValues[] = "%" . $publicSearch . "%";
}

$stmtPubCount = $koneksi->prepare("SELECT COUNT(*) AS total FROM kegiatan_terkini WHERE $pubWhere");
$publicTotal = 0;
if ($stmtPubCount) {
    if ($pubTypes !== "") $stmtPubCount->bind_param($pubTypes, ...$pubValues);
    $stmtPubCount->execute();
    $resPubCount = $stmtPubCount->get_result();
    $rowPubCount = ($resPubCount instanceof mysqli_result) ? $resPubCount->fetch_assoc() : null;
    if ($resPubCount instanceof mysqli_result) $resPubCount->free();
    $stmtPubCount->close();
    $publicTotal = (int) ($rowPubCount["total"] ?? 0);
}
$publicPages = max(1, (int) ceil($publicTotal / $publicPerPage));
if ($publicPage > $publicPages) $publicPage = $publicPages;
$publicOffset = ($publicPage - 1) * $publicPerPage;

$publishedItems = [];
$stmtPublished = $koneksi->prepare("SELECT * FROM kegiatan_terkini WHERE $pubWhere ORDER BY tanggal_upload DESC, id DESC LIMIT ? OFFSET ?");
if ($stmtPublished) {
    $types = $pubTypes . "ii";
    $vals = array_merge($pubValues, [$publicPerPage, $publicOffset]);
    $stmtPublished->bind_param($types, ...$vals);
    $stmtPublished->execute();
    $resPublished = $stmtPublished->get_result();
    if ($resPublished instanceof mysqli_result) {
        while ($row = $resPublished->fetch_assoc()) $publishedItems[] = $row;
        $resPublished->free();
    }
    $stmtPublished->close();
}

$popularItems = [];
$resPopular = $koneksi->query("SELECT id, judul, tanggal_upload FROM kegiatan_terkini WHERE LOWER(status)='publish' ORDER BY tanggal_upload DESC, id DESC LIMIT 5");
if ($resPopular instanceof mysqli_result) {
    while ($r = $resPopular->fetch_assoc()) $popularItems[] = $r;
    $resPopular->free();
}

include __DIR__ . '/../../includes/header.php';
?>

<section class="berita-layout" style="margin: 0 auto; max-width: 1200px;">
    <div class="berita-main">
        <div class="berita-head" style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px; background: #ffffff; padding: 20px 24px; border-radius: 12px; box-shadow: 0 4px 12px rgba(0,0,0,0.04); flex-wrap: wrap; gap: 14px;">
            <h2 style="font-size: 22px; font-weight: 700; color: #1e293b; margin: 0; display: flex; align-items: center; gap: 10px;">
                <svg viewBox="0 0 24 24" fill="none" stroke="#2563eb" stroke-width="2" style="width:22px;height:22px;"><rect width="18" height="18" x="3" y="4" rx="2" ry="2"/><line x1="16" x2="16" y1="2" y2="6"/><line x1="8" x2="8" y1="2" y2="6"/><line x1="3" x2="21" y1="10" y2="10"/></svg>
                Kegiatan Terkini
            </h2>
            <form method="get" class="berita-search" action="<?php echo BASE_PATH; ?>/kegiatan-terkini" style="display: flex; align-items: center; border: 1px solid #cbd5e1; border-radius: 9999px; overflow: hidden; background: #f8fafc; padding: 2px 4px 2px 14px; flex: 1 1 auto; max-width: 100%;">
                <input type="text" name="cari" placeholder="Cari kegiatan..." value="<?php echo htmlspecialchars($publicSearch, ENT_QUOTES, "UTF-8"); ?>" style="border: none; background: transparent; outline: none; font-size: 13.5px; flex: 1 1 auto; min-width: 0; width: 100%; color: #334155; padding: 6px 8px;">
                <button type="submit" aria-label="Cari" style="border: none; background: #2563eb; color: #fff; width: 34px; height: 34px; border-radius: 50%; display: flex; align-items: center; justify-content: center; cursor: pointer; transition: background 0.2s; flex-shrink: 0;">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:15px;height:15px;"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.35-4.35"/></svg>
                </button>
            </form>
        </div>

        <div class="berita-list-box" style="display: flex; flex-direction: column; gap: 20px; background: transparent; border: none; padding: 0;">
            <?php if (count($publishedItems) === 0): ?>
                <div style="background: #ffffff; padding: 40px; text-align: center; border-radius: 12px; color: #64748b; box-shadow: 0 4px 12px rgba(0,0,0,0.04);">
                    Belum ada kegiatan terkini dipublikasikan.
                </div>
            <?php else: ?>
                <?php foreach ($publishedItems as $news): ?>
                    <?php
                    $newsImg = getPrimaryKegiatanImage((string) ($news["gambar"] ?? ""));
                    if ($newsImg !== "" && strpos($newsImg, 'http') === false) {
                        $newsImg = BASE_PATH . "/" . ltrim($newsImg, '/');
                    }
                    $publishDate = !empty($news["tanggal_upload"]) ? date("d M Y", strtotime($news["tanggal_upload"])) : "-";
                    $penulisStr = !empty($news["penulis"]) ? $news["penulis"] : "BMKG";
                    $kategoriStr = !empty($news["kategori"]) ? $news["kategori"] : "Kegiatan";
                    ?>
                    <article class="berita-item" style="display: flex; flex-direction: column; gap: 16px; background: #ffffff; border-radius: 12px; padding: 20px; box-shadow: 0 4px 12px rgba(0,0,0,0.05); transition: transform 0.2s ease, box-shadow 0.2s ease; border: 1px solid #f1f5f9;">
                        <?php if ($newsImg !== ""): ?>
                            <div class="berita-image-wrap" style="width: 100%; height: 220px; border-radius: 10px; overflow: hidden; background: #f1f5f9; position: relative;">
                                <img src="<?php echo htmlspecialchars($newsImg, ENT_QUOTES, "UTF-8"); ?>" alt="<?php echo htmlspecialchars((string) ($news["judul"] ?? "Kegiatan"), ENT_QUOTES, "UTF-8"); ?>" style="width: 100%; height: 100%; object-fit: cover;">
                                <span style="position: absolute; top: 12px; left: 12px; background: rgba(37, 99, 235, 0.9); color: #fff; font-size: 11px; font-weight: 600; padding: 4px 12px; border-radius: 20px; backdrop-filter: blur(4px);">
                                    <?php echo htmlspecialchars($kategoriStr, ENT_QUOTES, "UTF-8"); ?>
                                </span>
                            </div>
                        <?php endif; ?>
                        <div class="berita-item-body" style="display: flex; flex-direction: column; gap: 10px;">
                            <div style="display: flex; align-items: center; gap: 12px; font-size: 12.5px; color: #64748b; flex-wrap: wrap;">
                                <span style="background: #eff6ff; color: #2563eb; font-weight: 600; padding: 3px 10px; border-radius: 6px; display: inline-flex; align-items: center; gap: 5px;">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:13px;height:13px;"><rect width="18" height="18" x="3" y="4" rx="2" ry="2"/><line x1="16" x2="16" y1="2" y2="6"/><line x1="8" x2="8" y1="2" y2="6"/><line x1="3" x2="21" y1="10" y2="10"/></svg>
                                    <?php echo htmlspecialchars($publishDate, ENT_QUOTES, "UTF-8"); ?>
                                </span>
                                <span style="display: inline-flex; align-items: center; gap: 5px;">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:13px;height:13px;"><path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                                    <?php echo htmlspecialchars((string) $penulisStr, ENT_QUOTES, "UTF-8"); ?>
                                </span>
                            </div>
                            <h3 style="font-size: 18px; font-weight: 700; color: #1e293b; margin: 0; line-height: 1.4;">
                                <a href="<?php echo BASE_PATH; ?>/kegiatan-terkini-detail?id=<?php echo (int) ($news["id"] ?? 0); ?>" style="color: inherit; text-decoration: none; transition: color 0.2s;">
                                    <?php echo htmlspecialchars((string) ($news["judul"] ?? ""), ENT_QUOTES, "UTF-8"); ?>
                                </a>
                            </h3>
                            <p style="font-size: 14px; color: #475569; line-height: 1.6; margin: 0; display: -webkit-box; -webkit-line-clamp: 3; -webkit-box-orient: vertical; overflow: hidden;">
                                <?php echo htmlspecialchars(excerptText((string) ($news["deskripsi"] ?? ""), 200), ENT_QUOTES, "UTF-8"); ?>
                            </p>
                            <div class="berita-item-actions" style="margin-top: 6px;">
                                <a class="berita-readmore-btn" href="<?php echo BASE_PATH; ?>/kegiatan-terkini-detail?id=<?php echo (int) ($news["id"] ?? 0); ?>" style="display: inline-flex; align-items: center; gap: 6px; padding: 8px 18px; background: #2563eb; color: #ffffff; text-decoration: none; border-radius: 6px; font-weight: 600; font-size: 13px;">
                                    Baca Selengkapnya
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" style="width:14px;height:14px;"><polyline points="9 18 15 12 9 6"/></svg>
                                </a>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <?php if ($publicPages > 1): ?>
            <div class="pagination berita-public-pagination" style="margin-top: 25px; display: flex; justify-content: center; gap: 6px;">
                <?php for ($p = 1; $p <= $publicPages; $p++): ?>
                    <a class="<?php echo $p === $publicPage ? "active" : ""; ?>" href="<?php echo BASE_PATH; ?>/kegiatan-terkini?p=<?php echo $p; ?>&cari=<?php echo urlencode($publicSearch); ?>" style="padding: 8px 14px; border-radius: 6px; text-decoration: none; border: 1px solid #cbd5e1; color: #334155; font-weight: 600; background: <?php echo $p === $publicPage ? '#2563eb' : '#fff'; ?>; color: <?php echo $p === $publicPage ? '#fff' : '#334155'; ?>;">
                        <?php echo $p; ?>
                    </a>
                <?php endfor; ?>
            </div>
        <?php endif; ?>
    </div>

    <aside class="berita-sidebar">
        <div class="sidebar-box" style="background: #ffffff; padding: 22px; border-radius: 12px; box-shadow: 0 4px 12px rgba(0,0,0,0.05); border: 1px solid #f1f5f9; position: sticky; top: 20px;">
            <h4 style="font-size: 16px; font-weight: 700; color: #1e293b; margin: 0 0 16px; border-bottom: 2px solid #2563eb; padding-bottom: 8px; display: flex; align-items: center; gap: 8px;">
                <svg viewBox="0 0 24 24" fill="none" stroke="#f97316" stroke-width="2" style="width:18px;height:18px;"><path d="M8.5 14.5A2.5 2.5 0 0 0 11 12c0-1.38-.5-2-1-3-1.072-2.143-.224-4.054 2-6 .5 2.5 2 4.9 4 6.5 2 1.6 3 3.5 3 5.5a7 7 0 1 1-14 0c0-1.153.433-2.294 1-3a2.5 2.5 0 0 0 2.5 2.5z"/></svg>
                Kegiatan Populer
            </h4>
            <ul class="popular-list" style="list-style: none; padding: 0; margin: 0; display: flex; flex-direction: column; gap: 14px;">
                <?php if (count($popularItems) === 0): ?>
                    <li style="color: #64748b; font-size: 13.5px;">Belum ada kegiatan populer.</li>
                <?php else: ?>
                    <?php foreach ($popularItems as $pop): ?>
                        <?php $popDate = !empty($pop["tanggal_upload"]) ? date("d M Y", strtotime($pop["tanggal_upload"])) : "-"; ?>
                        <li style="border-bottom: 1px solid #f1f5f9; padding-bottom: 12px;">
                            <span style="display: flex; align-items: center; gap: 4px; font-size: 11.5px; color: #94a3b8; margin-bottom: 4px;">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:11px;height:11px;"><rect width="18" height="18" x="3" y="4" rx="2" ry="2"/><line x1="16" x2="16" y1="2" y2="6"/><line x1="8" x2="8" y1="2" y2="6"/><line x1="3" x2="21" y1="10" y2="10"/></svg>
                                <?php echo htmlspecialchars($popDate, ENT_QUOTES, "UTF-8"); ?>
                            </span>
                            <a href="<?php echo BASE_PATH; ?>/kegiatan-terkini-detail?id=<?php echo (int) ($pop["id"] ?? 0); ?>" style="font-size: 14px; font-weight: 600; color: #334155; text-decoration: none; line-height: 1.4; transition: color 0.2s;">
                                <?php echo htmlspecialchars((string) ($pop["judul"] ?? ""), ENT_QUOTES, "UTF-8"); ?>
                            </a>
                        </li>
                    <?php endforeach; ?>
                <?php endif; ?>
            </ul>
        </div>
    </aside>
</section>

<?php include __DIR__ . '/../../includes/footer.php'; ?>


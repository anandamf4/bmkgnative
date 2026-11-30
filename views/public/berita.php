<?php
$pageTitle = "Berita - Website Informasi BMKG";
require_once __DIR__ . '/../../includes/request-validation.php';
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

function parseBeritaImagePaths(?string $value): array
{
    $raw = trim((string) ($value ?? ""));
    if ($raw === "") {
        return [];
    }

    $decoded = json_decode($raw, true);
    if (is_array($decoded)) {
        return array_values(array_filter(array_map(function ($item) {
            return is_string($item) ? trim($item) : "";
        }, $decoded), function ($item) {
            return $item !== "";
        }));
    }

    $parts = preg_split('/\s*\|\s*/', $raw, -1, PREG_SPLIT_NO_EMPTY);
    if ($parts === false) {
        return [];
    }

    return array_values(array_filter(array_map('trim', $parts), function ($item) {
        return $item !== "";
    }));
}

function getExistingBeritaImagePaths(?string $value, string $publicRootDir): array
{
    $rootPath = realpath($publicRootDir);
    if ($rootPath === false) {
        return [];
    }

    $rootPrefix = rtrim($rootPath, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
    $basePath = trim((string) BASE_PATH, "/\\");
    $existingPaths = [];

    foreach (parseBeritaImagePaths($value) as $imgPath) {
        if (preg_match('~^(?:https?:)?//~i', $imgPath)) {
            $existingPaths[] = $imgPath;
            continue;
        }

        $relativePath = ltrim($imgPath, "/\\");
        if ($basePath !== "" && strpos($relativePath, $basePath . "/") === 0) {
            $relativePath = substr($relativePath, strlen($basePath) + 1);
        }

        $filePath = realpath($rootPath . DIRECTORY_SEPARATOR . str_replace(["/", "\\"], DIRECTORY_SEPARATOR, $relativePath));
        if (
            $filePath !== false
            && is_file($filePath)
            && strncasecmp($filePath, $rootPrefix, strlen($rootPrefix)) === 0
        ) {
            $existingPaths[] = $imgPath;
        }
    }

    return $existingPaths;
}

function excerptText(string $text, int $limit = 180): string
{
    $plain = cleanText($text);
    if (strlen($plain) <= $limit) {
        return $plain;
    }
    return rtrim(substr($plain, 0, $limit)) . "...";
}

// Front-end list
$searchInput = queryStringParam('cari', '', 200);
$pageInput = queryPositiveIntParam('p', 1);
if ($searchInput === null || $pageInput === null) {
    http_response_code(400);
    exit('Parameter pencarian tidak valid.');
}
$publicSearch = cleanText($searchInput);
$publicPage = $pageInput;
$publicPerPage = 5;
$pubWhere = "LOWER(status)='publish'";
$pubTypes = "";
$pubValues = [];
if ($publicSearch !== "") {
    $pubWhere .= " AND judul LIKE ?";
    $pubTypes .= "s";
    $pubValues[] = "%" . $publicSearch . "%";
}

$stmtPubCount = $koneksi->prepare("SELECT COUNT(*) AS total FROM berita WHERE $pubWhere");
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
$stmtPublished = $koneksi->prepare("SELECT * FROM berita WHERE $pubWhere ORDER BY tanggal_upload DESC, id DESC LIMIT ? OFFSET ?");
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
$resPopular = $koneksi->query("SELECT id, judul, tanggal_upload FROM berita WHERE LOWER(status)='publish' ORDER BY tanggal_upload DESC, id DESC LIMIT 5");
if ($resPopular instanceof mysqli_result) {
    while ($r = $resPopular->fetch_assoc()) $popularItems[] = $r;
    $resPopular->free();
}

include __DIR__ . '/../../includes/header.php';
?>

<section class="berita-layout">
    <div class="berita-main">
        <!-- Header: Judul + Search -->
        <div class="berita-head" style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px; background: #ffffff; padding: 20px 24px; border-radius: 12px; box-shadow: 0 4px 12px rgba(0,0,0,0.04); flex-wrap: wrap; gap: 14px;">
            <h2 style="font-size: 22px; font-weight: 700; color: #1e293b; margin: 0; display: flex; align-items: center; gap: 10px;">
                <svg viewBox="0 0 24 24" fill="none" stroke="#2563eb" stroke-width="2" style="width:22px;height:22px;flex-shrink:0;"><rect width="20" height="16" x="2" y="4" rx="2"/><path d="M6 8h12M6 12h8"/></svg>
                Berita Terkini
            </h2>
            <form method="get" class="berita-search" action="<?php echo BASE_PATH; ?>/berita" style="display: flex; align-items: center; border: 1px solid #cbd5e1; border-radius: 9999px; overflow: hidden; background: #f8fafc; padding: 2px 4px 2px 14px; flex: 1 1 auto; max-width: 100%;">
                <input type="text" name="cari" placeholder="Cari berita..." value="<?php echo htmlspecialchars($publicSearch, ENT_QUOTES, "UTF-8"); ?>" style="border: none; background: transparent; outline: none; font-size: 13.5px; flex: 1 1 auto; min-width: 0; width: 100%; color: #334155; padding: 6px 8px;">
                <button type="submit" aria-label="Cari" style="border: none; background: #2563eb; color: #fff; width: 34px; height: 34px; border-radius: 50%; display: flex; align-items: center; justify-content: center; cursor: pointer; transition: background 0.2s; flex-shrink: 0;">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" style="width:15px;height:15px;"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.35-4.35"/></svg>
                </button>
            </form>
        </div>

        <!-- Daftar Artikel -->
        <div class="berita-list-box" style="display: flex; flex-direction: column; gap: 20px;">
            <?php if (count($publishedItems) === 0): ?>
                <div style="background: #ffffff; padding: 48px; text-align: center; border-radius: 12px; color: #64748b; box-shadow: 0 4px 12px rgba(0,0,0,0.04);">
                    <svg viewBox="0 0 24 24" fill="none" stroke="#cbd5e1" stroke-width="1.5" style="width:48px;height:48px;display:block;margin:0 auto 12px;"><rect width="20" height="16" x="2" y="4" rx="2"/><path d="M6 8h12M6 12h8"/></svg>
                    Belum ada berita dipublikasikan.
                </div>
            <?php else: ?>
                <?php foreach ($publishedItems as $news): ?>
                    <?php
                    $imagePaths = getExistingBeritaImagePaths((string) ($news["gambar"] ?? ""), __DIR__ . "/../../public");
                    $newsImg = $imagePaths[0] ?? "";
                    if ($newsImg !== "" && !preg_match('~^(?:https?:)?//~i', $newsImg)) {
                        $newsImg = BASE_PATH . "/" . ltrim($newsImg, '/');
                    }
                    $publishDate = !empty($news["tanggal_upload"]) ? date("d M Y", strtotime($news["tanggal_upload"])) : "-";
                    $penulisStr = !empty($news["penulis"]) ? $news["penulis"] : "BMKG";
                    ?>
                    <article class="berita-item" style="background: #ffffff; border-radius: 12px; overflow: hidden; box-shadow: 0 4px 12px rgba(0,0,0,0.05); border: 1px solid #f1f5f9; transition: transform 0.2s ease, box-shadow 0.2s ease;">
                        <!-- Gambar Berita -->
                        <div style="width: 100%; height: 220px; overflow: hidden; background: #f1f5f9;">
                            <?php if ($newsImg !== ""): ?>
                                <img src="<?php echo htmlspecialchars($newsImg, ENT_QUOTES, "UTF-8"); ?>"
                                     alt="<?php echo htmlspecialchars((string) ($news["judul"] ?? "Berita"), ENT_QUOTES, "UTF-8"); ?>"
                                     style="width: 100%; height: 100%; object-fit: cover; transition: transform 0.3s ease;"
                                     loading="lazy">
                            <?php else: ?>
                                <div style="display: flex; align-items: center; justify-content: center; height: 100%; color: #cbd5e1;">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" style="width:52px;height:52px;"><rect width="20" height="16" x="2" y="4" rx="2"/><path d="M6 8h12M6 12h8"/></svg>
                                </div>
                            <?php endif; ?>
                        </div>
                        <!-- Konten Berita -->
                        <div style="padding: 20px 24px; display: flex; flex-direction: column; gap: 10px;">
                            <div style="display: flex; align-items: center; gap: 14px; font-size: 12.5px; color: #64748b; flex-wrap: wrap;">
                                <span style="display: inline-flex; align-items: center; gap: 5px; background: #eff6ff; color: #2563eb; font-weight: 600; padding: 3px 10px; border-radius: 6px;">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:11px;height:11px;"><rect width="18" height="18" x="3" y="4" rx="2" ry="2"/><line x1="16" x2="16" y1="2" y2="6"/><line x1="8" x2="8" y1="2" y2="6"/><line x1="3" x2="21" y1="10" y2="10"/></svg>
                                    <?php echo htmlspecialchars($publishDate, ENT_QUOTES, "UTF-8"); ?>
                                </span>
                                <span style="display: inline-flex; align-items: center; gap: 5px;">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:13px;height:13px;"><path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/></svg>
                                    <?php echo htmlspecialchars((string) $penulisStr, ENT_QUOTES, "UTF-8"); ?>
                                </span>
                            </div>
                            <h3 style="font-size: 18px; font-weight: 700; color: #1e293b; margin: 0; line-height: 1.4;">
                                <a href="<?php echo BASE_PATH; ?>/berita-detail?id=<?php echo (int) ($news["id"] ?? 0); ?>"
                                   style="color: inherit; text-decoration: none; transition: color 0.2s;"
                                   onmouseover="this.style.color='#2563eb'" onmouseout="this.style.color='inherit'">
                                    <?php echo htmlspecialchars((string) ($news["judul"] ?? ""), ENT_QUOTES, "UTF-8"); ?>
                                </a>
                            </h3>
                            <p style="font-size: 14px; color: #475569; line-height: 1.65; margin: 0; display: -webkit-box; -webkit-line-clamp: 3; -webkit-box-orient: vertical; overflow: hidden;">
                                <?php echo htmlspecialchars(excerptText((string) ($news["deskripsi"] ?? ""), 220), ENT_QUOTES, "UTF-8"); ?>
                            </p>
                            <div style="margin-top: 4px;">
                                <a href="<?php echo BASE_PATH; ?>/berita-detail?id=<?php echo (int) ($news["id"] ?? 0); ?>"
                                   style="display: inline-flex; align-items: center; gap: 6px; padding: 8px 18px; background: #2563eb; color: #ffffff; text-decoration: none; border-radius: 8px; font-weight: 600; font-size: 13px; transition: background 0.2s;"
                                   onmouseover="this.style.background='#1d4ed8'" onmouseout="this.style.background='#2563eb'">
                                    Baca Selengkapnya
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" style="width:13px;height:13px;"><path d="M5 12h14M12 5l7 7-7 7"/></svg>
                                </a>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <!-- Pagination -->
        <?php if ($publicPages > 1): ?>
            <div style="margin-top: 28px; display: flex; justify-content: center; gap: 6px; flex-wrap: wrap;">
                <?php for ($p = 1; $p <= $publicPages; $p++): ?>
                    <a href="<?php echo BASE_PATH; ?>/berita?p=<?php echo $p; ?>&cari=<?php echo urlencode($publicSearch); ?>"
                       style="padding: 8px 14px; border-radius: 6px; text-decoration: none; border: 1px solid <?php echo $p === $publicPage ? '#2563eb' : '#cbd5e1'; ?>; font-weight: 600; background: <?php echo $p === $publicPage ? '#2563eb' : '#fff'; ?>; color: <?php echo $p === $publicPage ? '#fff' : '#334155'; ?>;">
                        <?php echo $p; ?>
                    </a>
                <?php endfor; ?>
            </div>
        <?php endif; ?>
    </div>

    <!-- Sidebar: Berita Populer — ditampilkan di bawah daftar artikel -->
    <aside class="berita-sidebar">
        <div class="popular-panel">
            <h4 class="popular-panel-title">
                <svg viewBox="0 0 24 24" fill="none" stroke="#2563eb" stroke-width="2"><path d="M8.5 14.5A2.5 2.5 0 0 0 11 12c0-1.38-.5-2-1-3-1.072-2.143-.224-4.054 2-6 .5 2.5 2 4.9 4 6.5 2 1.6 3 3.5 3 5.5a7 7 0 1 1-14 0c0-1.153.433-2.294 1-3a2.5 2.5 0 0 0 2.5 2.5z"/></svg>
                Berita Populer
            </h4>
            <ul class="popular-panel-list">
                <?php if (count($popularItems) === 0): ?>
                    <li class="popular-panel-empty">Belum ada berita populer.</li>
                <?php else: ?>
                    <?php foreach ($popularItems as $pop): ?>
                        <?php $popDate = !empty($pop["tanggal_upload"]) ? date("d M Y", strtotime($pop["tanggal_upload"])) : "-"; ?>
                        <li class="popular-panel-item">
                            <span class="popular-panel-date">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect width="18" height="18" x="3" y="4" rx="2" ry="2"/><line x1="16" x2="16" y1="2" y2="6"/><line x1="8" x2="8" y1="2" y2="6"/><line x1="3" x2="21" y1="10" y2="10"/></svg>
                                <?php echo htmlspecialchars($popDate, ENT_QUOTES, "UTF-8"); ?>
                            </span>
                            <a class="popular-panel-link" href="<?php echo BASE_PATH; ?>/berita-detail?id=<?php echo (int) ($pop["id"] ?? 0); ?>">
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

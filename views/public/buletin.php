<?php
$pageTitle = "Buletin - Website Informasi BMKG";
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

function excerptText(string $text, int $limit = 120): string
{
    $plain = cleanText($text);
    if (strlen($plain) <= $limit) return $plain;
    return rtrim(substr($plain, 0, $limit)) . "...";
}

$searchInput = queryStringParam('cari', '', 200);
$pageInput = queryPositiveIntParam('bpage', 1);
if ($searchInput === null || $pageInput === null) {
    http_response_code(400);
    exit('Parameter pencarian tidak valid.');
}
$searchTitle = cleanText($searchInput);
$publicPage = $pageInput;
$publicPerPage = 9;
$pubWhere = "LOWER(status)='publish'";
$pubTypes = "";
$pubValues = [];
if ($searchTitle !== "") {
    $pubWhere .= " AND judul LIKE ?";
    $pubTypes .= "s";
    $pubValues[] = "%" . $searchTitle . "%";
}

$publicTotal = 0;
$stmtPublicCount = $koneksi->prepare("SELECT COUNT(*) AS total FROM buletin WHERE $pubWhere");
if ($stmtPublicCount) {
    if ($pubTypes !== "") $stmtPublicCount->bind_param($pubTypes, ...$pubValues);
    $stmtPublicCount->execute();
    $resPublicCount = $stmtPublicCount->get_result();
    $rowPublicCount = ($resPublicCount instanceof mysqli_result) ? $resPublicCount->fetch_assoc() : null;
    if ($resPublicCount instanceof mysqli_result) $resPublicCount->free();
    $stmtPublicCount->close();
    $publicTotal = (int) ($rowPublicCount["total"] ?? 0);
}

$publicPages = max(1, (int) ceil($publicTotal / $publicPerPage));
if ($publicPage > $publicPages) $publicPage = $publicPages;
$publicOffset = ($publicPage - 1) * $publicPerPage;

$publicItems = [];
$stmtPublic = $koneksi->prepare("SELECT * FROM buletin WHERE $pubWhere ORDER BY id DESC LIMIT ? OFFSET ?");
if ($stmtPublic) {
    $publicTypes = $pubTypes . "ii";
    $publicVals = array_merge($pubValues, [$publicPerPage, $publicOffset]);
    $stmtPublic->bind_param($publicTypes, ...$publicVals);
    $stmtPublic->execute();
    $resPublic = $stmtPublic->get_result();
    if ($resPublic instanceof mysqli_result) {
        while ($row = $resPublic->fetch_assoc()) $publicItems[] = $row;
        $resPublic->free();
    }
    $stmtPublic->close();
}

include __DIR__ . '/../../includes/header.php';
?>

<section class="hero buletin-hero">
    <h2>Buletin</h2>
    <p>Halaman informasi Buletin BMKG.</p>
</section>

<!-- Search bar -->
<section class="buletin-search-wrap">
    <form method="get" class="buletin-search" action="<?php echo BASE_PATH; ?>/buletin" style="display: flex; align-items: center; gap: 10px;">
        <input type="text" name="cari" placeholder="Cari buletin..." value="<?php echo htmlspecialchars($searchTitle, ENT_QUOTES, "UTF-8"); ?>">
        <button type="submit">Cari</button>
    </form>
</section>

<!-- Grid buletin — maks 2 kolom, stack di mobile -->
<section class="buletin-grid" style="display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: 24px; margin-bottom: 0;">
    <?php if (count($publicItems) === 0): ?>
        <p style="grid-column: 1 / -1; text-align: center; color: #64748b; padding: 48px 0;">Belum ada buletin dipublikasikan.</p>
    <?php else: ?>
        <?php foreach ($publicItems as $b): ?>
            <?php
            $coverImg = (string) ($b["gambar_sampul"] ?? "");
            if ($coverImg !== "" && strpos($coverImg, 'http') === false) {
                $coverImg = BASE_PATH . "/" . ltrim($coverImg, '/');
            }
            $bulan = trim((string) ($b["bulan"] ?? ""));
            $tahun = trim((string) ($b["tahun"] ?? ""));
            $periodeStr = "";
            if ($bulan !== "" || $tahun !== "") {
                $periodeStr = trim($bulan . " " . $tahun);
            }
            ?>
            <article class="buletin-card" style="background: #ffffff; border-radius: 12px; overflow: hidden; box-shadow: 0 4px 12px rgba(0,0,0,0.06); display: flex; flex-direction: column; transition: transform 0.2s ease, box-shadow 0.2s ease; border: 1px solid #f1f5f9;">
                <!-- Cover Image -->
                <div style="width: 100%; height: 190px; overflow: hidden; position: relative; background: #f1f5f9; flex-shrink: 0;">
                    <?php if ($coverImg !== ""): ?>
                        <img src="<?php echo htmlspecialchars($coverImg, ENT_QUOTES, "UTF-8"); ?>"
                             alt="<?php echo htmlspecialchars((string) ($b["judul"] ?? "Buletin"), ENT_QUOTES, "UTF-8"); ?>"
                             style="width: 100%; height: 100%; object-fit: cover;" loading="lazy">
                    <?php else: ?>
                        <div style="display: flex; align-items: center; justify-content: center; height: 100%; color: #cbd5e1;">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" style="width:48px;height:48px;"><path d="M14.5 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7.5L14.5 2z"/><polyline points="14 2 14 8 20 8"/><line x1="16" x2="8" y1="13" y2="13"/><line x1="16" x2="8" y1="17" y2="17"/><line x1="10" x2="8" y1="9" y2="9"/></svg>
                        </div>
                    <?php endif; ?>
                    <?php if ($periodeStr !== ""): ?>
                        <span style="position: absolute; bottom: 10px; left: 10px; background: rgba(37, 99, 235, 0.92); color: #ffffff; font-size: 11.5px; font-weight: 600; padding: 4px 10px; border-radius: 20px; backdrop-filter: blur(4px); display: inline-flex; align-items: center; gap: 5px;">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:10px;height:10px;"><rect width="18" height="18" x="3" y="4" rx="2" ry="2"/><line x1="16" x2="16" y1="2" y2="6"/><line x1="8" x2="8" y1="2" y2="6"/><line x1="3" x2="21" y1="10" y2="10"/></svg>
                            <?php echo htmlspecialchars($periodeStr, ENT_QUOTES, "UTF-8"); ?>
                        </span>
                    <?php endif; ?>
                </div>

                <!-- Konten Card -->
                <div style="padding: 18px; display: flex; flex-direction: column; flex: 1;">
                    <h3 style="font-size: 15px; font-weight: 700; color: #1e293b; margin-bottom: 8px; line-height: 1.4; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; min-height: 42px;">
                        <?php echo htmlspecialchars((string) ($b["judul"] ?? ""), ENT_QUOTES, "UTF-8"); ?>
                    </h3>

                    <div style="display: flex; align-items: center; gap: 6px; color: #64748b; font-size: 12.5px; margin-bottom: 14px;">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:13px;height:13px;flex-shrink:0;"><path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/></svg>
                        <?php echo htmlspecialchars((string) ($b["penulis"] ?? "BMKG"), ENT_QUOTES, "UTF-8"); ?>
                    </div>

                    <div style="margin-top: auto;">
                        <a href="<?php echo BASE_PATH; ?>/buletin-detail?id=<?php echo (int) ($b["id"] ?? 0); ?>"
                           style="display: flex; align-items: center; justify-content: center; gap: 6px; width: 100%; padding: 9px 16px; background: #2563eb; color: #ffffff; text-decoration: none; border-radius: 8px; font-weight: 600; font-size: 13.5px; transition: background 0.2s;"
                           onmouseover="this.style.background='#1d4ed8'" onmouseout="this.style.background='#2563eb'">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:14px;height:14px;"><path d="M14.5 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7.5L14.5 2z"/><polyline points="14 2 14 8 20 8"/></svg>
                            Selengkapnya
                        </a>
                    </div>
                </div>
            </article>
        <?php endforeach; ?>
    <?php endif; ?>
</section>

<!-- Pagination -->
<?php if ($publicPages > 1): ?>
    <div style="margin-top: 30px; display: flex; justify-content: center; gap: 6px; flex-wrap: wrap;">
        <?php for ($p = 1; $p <= $publicPages; $p++): ?>
            <a href="<?php echo BASE_PATH; ?>/buletin?bpage=<?php echo $p; ?>&cari=<?php echo urlencode($searchTitle); ?>"
               style="padding: 8px 14px; border-radius: 6px; text-decoration: none; border: 1px solid <?php echo $p === $publicPage ? '#2563eb' : '#d1d5db'; ?>; font-weight: 600; background: <?php echo $p === $publicPage ? '#2563eb' : '#fff'; ?>; color: <?php echo $p === $publicPage ? '#fff' : '#374151'; ?>;">
                <?php echo $p; ?>
            </a>
        <?php endfor; ?>
    </div>
<?php endif; ?>

<?php include __DIR__ . '/../../includes/footer.php'; ?>

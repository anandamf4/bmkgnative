<?php
$pageTitle = "Indeks Kepuasan Masyarakat - Website Informasi BMKG";
require_once __DIR__ . '/../../config/koneksi.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function ensureIkmLinkTable(mysqli $koneksi): void
{
    $koneksi->query(
        "CREATE TABLE IF NOT EXISTS ikm_link (
            id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
            judul VARCHAR(120) NOT NULL DEFAULT 'Survei Kepuasan Masyarakat',
            link_url VARCHAR(500) NOT NULL,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
}

ensureIkmLinkTable($koneksi);

$ikmLink = "";
$stmtGet = $koneksi->prepare("SELECT link_url FROM ikm_link WHERE id = 1 LIMIT 1");
if ($stmtGet) {
    $stmtGet->execute();
    $res = $stmtGet->get_result();
    $row = ($res instanceof mysqli_result) ? $res->fetch_assoc() : null;
    if ($res instanceof mysqli_result) {
        $res->free();
    }
    $stmtGet->close();
    if (is_array($row)) {
        $ikmLink = (string) ($row["link_url"] ?? "");
    }
}

include __DIR__ . '/../../includes/header.php';
?>

<section class="ikm-wrapper">
    <div class="ikm-header">
        <h2>Survei Kepuasan Masyarakat</h2>
        <p>Silakan isi survei untuk membantu kami meningkatkan kualitas layanan.</p>
    </div>

    <article class="ikm-showcase">
        <div class="ikm-brand-line">
            <img src="<?php echo BASE_PATH; ?>/assets/Logo_BMKG_(2010).png" alt="Logo BMKG">
            <span>BADAN METEOROLOGI, KLIMATOLOGI DAN GEOFISIKA</span>
        </div>
        <div class="ikm-content">
            <div class="ikm-copy">
                <h3>Survei Kepuasan Masyarakat</h3>
                <p>Silakan isi survei untuk membantu kami meningkatkan kualitas layanan.</p>
                <?php if ($ikmLink !== ""): ?>
                    <a class="ikm-start-btn" href="<?php echo htmlspecialchars($ikmLink, ENT_QUOTES, "UTF-8"); ?>" target="_blank" rel="noopener noreferrer">Mulai Survei</a>
                <?php else: ?>
                    <span class="ikm-start-btn disabled" title="Silakan isi link survei terlebih dahulu">Mulai Survei</span>
                <?php endif; ?>
            </div>
            <div class="ikm-illustration" aria-hidden="true">
                <div class="clip-board" style="display:flex;align-items:center;justify-content:center;color:#2563eb;">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:48px;height:48px;"><rect width="8" height="4" x="8" y="2" rx="1" ry="1"/><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/><path d="M12 11h4"/><path d="M12 16h4"/><path d="M8 11h.01"/><path d="M8 16h.01"/></svg>
                </div>
            </div>
        </div>
    </article>
</section>

<?php include __DIR__ . '/../../includes/footer.php'; ?>

<?php
$pageTitle = "Internship - Website Informasi BMKG";
require_once __DIR__ . '/../../config/koneksi.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function ensureInternshipTable(mysqli $koneksi): void
{
    $koneksi->query(
        "CREATE TABLE IF NOT EXISTS internship (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            foto VARCHAR(255) NOT NULL,
            nama VARCHAR(150) NOT NULL,
            perguruan_tinggi VARCHAR(200) NOT NULL,
            jurusan VARCHAR(150) NOT NULL,
            periode_magang VARCHAR(100) NOT NULL,
            kesan_pesan TEXT NOT NULL,
            harapan TEXT NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $checkCol = $koneksi->query("SHOW COLUMNS FROM `internship` LIKE 'harapan'");
    if ($checkCol && $checkCol->num_rows === 0) {
        $koneksi->query("ALTER TABLE `internship` ADD COLUMN `harapan` TEXT NOT NULL AFTER `kesan_pesan`");
    }
}

function fetchInternshipItems(mysqli $koneksi): array
{
    $rows = [];
    $result = $koneksi->query("SELECT * FROM internship ORDER BY id DESC");
    if ($result instanceof mysqli_result) {
        while ($row = $result->fetch_assoc()) {
            $rows[] = $row;
        }
        $result->free();
    }
    return $rows;
}

ensureInternshipTable($koneksi);
$items = fetchInternshipItems($koneksi);

include __DIR__ . '/../../includes/header.php';
?>

<section class="internship-banner">
    <h2>INTERNSHIP (MAGANG)</h2>
    <p>Badan Meteorologi, Klimatologi dan Geofisika Sultan Thaha Jambi</p>
</section>

<section class="internship-grid">
    <?php if (count($items) === 0): ?>
        <div class="card">
            <p>Belum ada data internship.</p>
        </div>
    <?php else: ?>
        <?php foreach ($items as $it): ?>
            <?php
            $foto = (string) ($it["foto"] ?? "");
            if ($foto !== "" && strpos($foto, 'http') === false) {
                $foto = BASE_PATH . "/" . ltrim($foto, '/');
            }
            ?>
            <div class="intern-card">
                <button
                    type="button"
                    class="intern-card-main"
                    data-modal-open="#modal-intern-detail-<?php echo (int) $it["id"]; ?>">
                <div class="intern-card-photo">
                    <img src="<?php echo htmlspecialchars($foto, ENT_QUOTES, "UTF-8"); ?>" alt="<?php echo htmlspecialchars((string) $it["nama"], ENT_QUOTES, "UTF-8"); ?>">
                </div>
                <div class="intern-card-body">
                    <h4><?php echo htmlspecialchars((string) $it["nama"], ENT_QUOTES, "UTF-8"); ?></h4>
                    <p><?php echo htmlspecialchars((string) $it["perguruan_tinggi"], ENT_QUOTES, "UTF-8"); ?></p>
                    <span class="intern-card-link">Lihat Detail</span>
                </div>
                </button>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</section>

<?php foreach ($items as $it): ?>
    <?php
    $foto = (string) ($it["foto"] ?? "");
    if ($foto !== "" && strpos($foto, 'http') === false) {
        $foto = BASE_PATH . "/" . ltrim($foto, '/');
    }
    ?>
    <div class="modal" id="modal-intern-detail-<?php echo (int) $it["id"]; ?>" aria-hidden="true">
        <div class="modal-backdrop" data-modal-close></div>
        <div class="modal-dialog" role="dialog" aria-modal="true" aria-label="Detail Internship">
            <div class="modal-header">
                <h3>Detail Internship</h3>
                <button type="button" class="modal-close" data-modal-close aria-label="Tutup">&times;</button>
            </div>
            <div class="modal-body">
                <div class="intern-detail-top">
                    <img src="<?php echo htmlspecialchars($foto, ENT_QUOTES, "UTF-8"); ?>" alt="<?php echo htmlspecialchars((string) $it["nama"], ENT_QUOTES, "UTF-8"); ?>">
                    <div>
                        <h4><?php echo htmlspecialchars((string) $it["nama"], ENT_QUOTES, "UTF-8"); ?></h4>
                        <p><strong>Perguruan Tinggi:</strong> <?php echo htmlspecialchars((string) $it["perguruan_tinggi"], ENT_QUOTES, "UTF-8"); ?></p>
                        <p><strong>Jurusan:</strong> <?php echo htmlspecialchars((string) $it["jurusan"], ENT_QUOTES, "UTF-8"); ?></p>
                        <p><strong>Periode Magang:</strong> <?php echo htmlspecialchars((string) $it["periode_magang"], ENT_QUOTES, "UTF-8"); ?></p>
                    </div>
                </div>
                <div class="intern-section">
                    <h4>Kesan dan Pesan</h4>
                    <p><?php echo nl2br(htmlspecialchars((string) $it["kesan_pesan"], ENT_QUOTES, "UTF-8")); ?></p>
                </div>
                <div class="intern-section">
                    <h4>Harapan</h4>
                    <p><?php echo nl2br(htmlspecialchars((string) ($it["harapan"] ?? ""), ENT_QUOTES, "UTF-8")); ?></p>
                </div>
            </div>
        </div>
    </div>
<?php endforeach; ?>

<?php include __DIR__ . '/../../includes/footer.php'; ?>

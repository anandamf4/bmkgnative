<?php
$pageTitle = "Tentang Kami - Website Informasi BMKG";
require_once __DIR__ . '/../../config/koneksi.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function formatTanggalId(string $ymd): string
{
    $ts = strtotime($ymd);
    if (!$ts) {
        return $ymd;
    }
    $bulan = [
        1 => "Januari", 2 => "Februari", 3 => "Maret", 4 => "April", 5 => "Mei", 6 => "Juni",
        7 => "Juli", 8 => "Agustus", 9 => "September", 10 => "Oktober", 11 => "November", 12 => "Desember"
    ];
    $d = (int) date("j", $ts);
    $m = (int) date("n", $ts);
    $y = (int) date("Y", $ts);
    return $d . " " . ($bulan[$m] ?? $m) . " " . $y;
}

function getCurrentTentangKami(mysqli $koneksi): ?array
{
    try {
        $sql = "SELECT id, foto, tanggal, deskripsi, visi, misi, created_at, updated_at FROM tentang_kami ORDER BY id DESC LIMIT 1";
        $result = $koneksi->query($sql);
    } catch (Throwable $e) {
        return null;
    }
    if (!$result instanceof mysqli_result) {
        return null;
    }
    $row = $result->fetch_assoc();
    $result->free();
    return is_array($row) ? $row : null;
}

$current = getCurrentTentangKami($koneksi);
$hasData = is_array($current);

include __DIR__ . '/../../includes/header.php';
?>

<section class="hero">
    <div class="page-header">
        <div>
            <h2>Tentang Kami</h2>
            <p>Informasi profil dalam bentuk artikel.</p>
        </div>
    </div>
</section>

<section class="articles">
    <?php if (!$hasData || !is_array($current)): ?>
        <div class="card">
            <p>Belum ada data tentang kami.</p>
        </div>
    <?php else: ?>
        <?php
        $it = $current;
        $foto = (string) ($it["foto"] ?? "");
        if ($foto !== "" && strpos($foto, 'http') === false) {
            $foto = BASE_PATH . "/" . ltrim($foto, '/');
        }
        ?>
        <article class="article-card">
            <div class="article-photo">
                <img src="<?php echo htmlspecialchars($foto, ENT_QUOTES, "UTF-8"); ?>" alt="Foto Tentang Kami">
            </div>
            <div class="article-body">
                <div class="article-date"><?php echo htmlspecialchars(formatTanggalId((string) ($it["tanggal"] ?? "")), ENT_QUOTES, "UTF-8"); ?></div>
                <div class="article-section">
                    <h3>Deskripsi</h3>
                    <p><?php echo nl2br(htmlspecialchars((string) ($it["deskripsi"] ?? ""), ENT_QUOTES, "UTF-8")); ?></p>
                </div>
                <div class="article-section">
                    <h3>Visi</h3>
                    <p><?php echo nl2br(htmlspecialchars((string) ($it["visi"] ?? ""), ENT_QUOTES, "UTF-8")); ?></p>
                </div>
                <div class="article-section">
                    <h3>Misi</h3>
                    <p><?php echo nl2br(htmlspecialchars((string) ($it["misi"] ?? ""), ENT_QUOTES, "UTF-8")); ?></p>
                </div>
            </div>
        </article>
    <?php endif; ?>
</section>

<?php include __DIR__ . '/../../includes/footer.php'; ?>

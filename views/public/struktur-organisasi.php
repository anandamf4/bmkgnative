<?php
$pageTitle = "Struktur Organisasi - Website Informasi BMKG";
require_once __DIR__ . '/../../config/koneksi.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$uploadDirFs = __DIR__ . "/../../public/assets/uploads";
$uploadDirWeb = "assets/uploads";
$baseName = "struktur-organisasi";

function findExistingImage(string $dirFs, string $baseName): ?string
{
    $matches = glob($dirFs . "/" . $baseName . ".*");
    if (!$matches) {
        return null;
    }
    usort($matches, fn($a, $b) => filemtime($b) <=> filemtime($a));
    return $matches[0] ?? null;
}

function getCurrentStrukturOrganisasi(mysqli $koneksi): ?array
{
    $result = $koneksi->query("SELECT id, foto, created_at, updated_at FROM struktur_organisasi ORDER BY id DESC LIMIT 1");
    if (!$result instanceof mysqli_result) {
        return null;
    }
    $row = $result->fetch_assoc();
    $result->free();
    return is_array($row) ? $row : null;
}

$current = getCurrentStrukturOrganisasi($koneksi);
$existingWeb = is_array($current) ? (string) ($current["foto"] ?? "") : null;
$existingFs = ($existingWeb && is_file(__DIR__ . "/../../public/" . ltrim($existingWeb, "/")))
    ? (__DIR__ . "/../../public/" . ltrim($existingWeb, "/"))
    : findExistingImage($uploadDirFs, $baseName);

if (!$existingWeb && $existingFs) {
    $existingWeb = $uploadDirWeb . "/" . basename($existingFs);
}

include __DIR__ . '/../../includes/header.php';
?>

<section class="hero">
    <h2 class="org-title">Struktur Organisasi</h2>
    <p class="org-subtitle">Badan Meteorologi, Klimatologi dan Geofisika Sultan Thaha Jambi</p>
</section>

<section class="card">
    <div class="org-box loading">
        <?php if ($existingWeb): ?>
            <?php
            $photoUrl = BASE_PATH . "/" . ltrim($existingWeb, "/");
            ?>
            <img
                class="org-image"
                src="<?php echo htmlspecialchars($photoUrl, ENT_QUOTES, "UTF-8"); ?>?v=<?php echo (int) @filemtime($existingFs); ?>"
                alt="Struktur Organisasi"
                style="opacity: 0; transition: opacity 0.4s ease-in-out;"
                onload="this.style.opacity = 1; this.closest('.org-box').classList.remove('loading'); this.closest('.org-box').style.minHeight = 'auto';"
                onerror="this.style.opacity = 1; this.closest('.org-box').classList.remove('loading'); this.closest('.org-box').style.minHeight = 'auto';">
            <script>
                (function() {
                    const img = document.querySelector('.org-image');
                    if (img && img.complete) {
                        img.style.opacity = '1';
                        const box = img.closest('.org-box');
                        if (box) {
                            box.classList.remove('loading');
                            box.style.minHeight = 'auto';
                        }
                    }
                })();
            </script>
        <?php else: ?>
            <div class="org-empty" style="padding: 40px 20px;">
                <strong>Belum ada gambar struktur organisasi</strong>
            </div>
            <script>
                (function() {
                    const box = document.querySelector('.org-box');
                    if (box) {
                        box.classList.remove('loading');
                        box.style.minHeight = 'auto';
                    }
                })();
            </script>
        <?php endif; ?>
    </div>
</section>

<?php include __DIR__ . '/../../includes/footer.php'; ?>

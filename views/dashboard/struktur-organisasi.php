<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// 1. Proteksi login & role
if (!isset($_SESSION['user_id'])) {
    header("Location: " . BASE_PATH . "/auth/login");
    exit;
}

$allowedRoles = ['admin', 'tu'];
if (!in_array($_SESSION['role'], $allowedRoles)) {
    header("Location: " . BASE_PATH . "/dashboard?error=unauthorized");
    exit;
}

$pageTitle = "Kelola Struktur Organisasi - Dashboard BMKG";
require_once __DIR__ . '/../../config/koneksi.php';
require_once __DIR__ . '/../../includes/csrf.php';

$uploadDirFs = __DIR__ . "/../../public/assets/uploads";
$uploadDirWeb = "assets/uploads";
$baseName = "struktur-organisasi";
$allowedExt = ["jpg", "jpeg", "png", "webp"];
$maxBytes = 20 * 1024 * 1024;

$message = null;
$messageType = "info";

if (!is_dir($uploadDirFs)) {
    @mkdir($uploadDirFs, 0775, true);
}

function ensureStrukturOrganisasiTable(mysqli $koneksi): void
{
    $koneksi->query(
        "CREATE TABLE IF NOT EXISTS struktur_organisasi (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            foto VARCHAR(255) NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
}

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

function optimizeAndMoveImage(string $tmpPath, string $targetFs, string $ext): bool {
    if (!extension_loaded('gd')) {
        return @move_uploaded_file($tmpPath, $targetFs);
    }
    
    $image = null;
    if ($ext === 'jpg' || $ext === 'jpeg') {
        $image = @imagecreatefromjpeg($tmpPath);
    } elseif ($ext === 'png') {
        $image = @imagecreatefrompng($tmpPath);
    } elseif ($ext === 'webp') {
        $image = @imagecreatefromwebp($tmpPath);
    }
    
    if (!$image) {
        return @move_uploaded_file($tmpPath, $targetFs);
    }
    
    imagealphablending($image, false);
    imagesavealpha($image, true);
    
    $success = false;
    if ($ext === 'jpg' || $ext === 'jpeg') {
        $success = @imagejpeg($image, $targetFs, 75);
    } elseif ($ext === 'png') {
        $success = @imagepng($image, $targetFs, 6);
    } elseif ($ext === 'webp' && function_exists('imagewebp')) {
        $success = @imagewebp($image, $targetFs, 75);
    } else {
        imagedestroy($image);
        return @move_uploaded_file($tmpPath, $targetFs);
    }
    
    imagedestroy($image);
    return $success;
}

ensureStrukturOrganisasiTable($koneksi);
$current = getCurrentStrukturOrganisasi($koneksi);

// Migrasi file lama ke database jika sebelumnya belum tersimpan di tabel.
if ($current === null) {
    $legacyFs = findExistingImage($uploadDirFs, $baseName);
    if ($legacyFs) {
        $legacyWeb = $uploadDirWeb . "/" . basename($legacyFs);
        $stmtLegacy = $koneksi->prepare("INSERT INTO struktur_organisasi (foto) VALUES (?)");
        if ($stmtLegacy) {
            $stmtLegacy->bind_param("s", $legacyWeb);
            $stmtLegacy->execute();
            $stmtLegacy->close();
            $current = getCurrentStrukturOrganisasi($koneksi);
        }
    }
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!verify_csrf_token()) {
        $message = "Terjadi kesalahan, silakan coba lagi.";
        $messageType = "error";
    } elseif (!isset($_FILES["foto"]) || !is_array($_FILES["foto"])) {
        $message = "File tidak ditemukan.";
        $messageType = "error";
    } elseif ($_FILES["foto"]["error"] !== UPLOAD_ERR_OK) {
        $message = "Upload gagal. Kode error: " . (int) $_FILES["foto"]["error"];
        $messageType = "error";
    } elseif ($_FILES["foto"]["size"] > $maxBytes) {
        $message = "Ukuran file terlalu besar. Maksimal 20MB.";
        $messageType = "error";
    } else {
        $tmpPath = (string) $_FILES["foto"]["tmp_name"];
        $originalName = (string) ($_FILES["foto"]["name"] ?? "");
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

        if (!in_array($ext, $allowedExt, true)) {
            $message = "Format tidak didukung. Gunakan JPG, PNG, atau WebP.";
            $messageType = "error";
        } else {
            $imageInfo = @getimagesize($tmpPath);
            if ($imageInfo === false) {
                $message = "File yang diupload bukan gambar yang valid.";
                $messageType = "error";
            } else {
                $width = (int) ($imageInfo[0] ?? 0);
                $height = (int) ($imageInfo[1] ?? 0);
                if ($width > 4000 || $height > 4000) {
                    $message = "Dimensi gambar terlalu besar. Maksimal 4000x4000 piksel.";
                    $messageType = "error";
                } else {
                    // Hapus file lama (jika ada) supaya update tinggal upload baru
                foreach (glob($uploadDirFs . "/" . $baseName . ".*") ?: [] as $old) {
                    @unlink($old);
                }

                $targetFs = $uploadDirFs . "/" . $baseName . "." . $ext;
                if (optimizeAndMoveImage($tmpPath, $targetFs, $ext)) {
                    $photoWebPath = $uploadDirWeb . "/" . basename($targetFs);
                    if (is_array($current) && isset($current["id"])) {
                        $id = (int) $current["id"];
                        $stmt = $koneksi->prepare("UPDATE struktur_organisasi SET foto = ? WHERE id = ?");
                        if ($stmt) {
                            $stmt->bind_param("si", $photoWebPath, $id);
                            $ok = $stmt->execute();
                            $stmt->close();
                            if ($ok) {
                                $message = "Berhasil upload. Data struktur organisasi sudah diperbarui.";
                                $messageType = "success";
                            } else {
                                $message = "Upload berhasil, tapi gagal memperbarui data database.";
                                $messageType = "error";
                            }
                        } else {
                            $message = "Upload berhasil, tapi query update database gagal disiapkan.";
                            $messageType = "error";
                        }
                    } else {
                        $stmt = $koneksi->prepare("INSERT INTO struktur_organisasi (foto) VALUES (?)");
                        if ($stmt) {
                            $stmt->bind_param("s", $photoWebPath);
                            $ok = $stmt->execute();
                            $stmt->close();
                            if ($ok) {
                                $message = "Berhasil upload. Data struktur organisasi sudah ditambahkan.";
                                $messageType = "success";
                            } else {
                                $message = "Upload berhasil, tapi gagal menyimpan data ke database.";
                                $messageType = "error";
                            }
                        } else {
                            $message = "Upload berhasil, tapi query insert database gagal disiapkan.";
                            $messageType = "error";
                        }
                    }
                    $current = getCurrentStrukturOrganisasi($koneksi);
                } else {
                    $message = "Gagal menyimpan file. Pastikan folder upload memiliki izin tulis.";
                    $messageType = "error";
                }
                }
            }
        }
    }
}

$existingWeb = is_array($current) ? (string) ($current["foto"] ?? "") : null;
$existingFs = ($existingWeb && is_file(__DIR__ . "/../../public/" . ltrim($existingWeb, "/")))
    ? (__DIR__ . "/../../public/" . ltrim($existingWeb, "/"))
    : findExistingImage($uploadDirFs, $baseName);
if (!$existingWeb && $existingFs) {
    $existingWeb = $uploadDirWeb . "/" . basename($existingFs);
}

include __DIR__ . '/../../includes/header.php';
?>

<section class="container" style="padding-top: 10px; padding-bottom: 24px;">
    <a href="<?php echo BASE_PATH; ?>/dashboard" style="display: inline-block; margin-bottom: 20px; text-decoration: none; color: #0056b3; font-weight: 600;">&larr; Kembali ke Dashboard</a>

    <section class="card">
        <h3>Kelola Struktur Organisasi</h3>
        <p>Ganti bagan struktur organisasi yang ditampilkan di halaman publik.</p>
        
        <div class="org-box loading" style="margin: 20px 0; border: 1px dashed #ddd; border-radius: 6px; padding: 10px; text-align: center;">
            <?php if ($existingWeb): ?>
                <?php
                $photoUrl = BASE_PATH . "/" . ltrim($existingWeb, "/");
                ?>
                <img
                    class="org-image"
                    src="<?php echo htmlspecialchars($photoUrl, ENT_QUOTES, "UTF-8"); ?>?v=<?php echo (int) @filemtime($existingFs); ?>"
                    alt="Struktur Organisasi"
                    style="max-width: 100%; height: auto; opacity: 0; transition: opacity 0.4s ease-in-out;"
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
                    <strong>Belum ada gambar</strong>
                    <span>Silakan upload foto untuk ditampilkan di sini.</span>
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

    <section class="card" style="margin-top: 25px;">
        <h3>Upload Bagan Baru</h3>

        <?php if ($message): ?>
            <div class="alert alert-<?php echo htmlspecialchars($messageType, ENT_QUOTES, "UTF-8"); ?>">
                <?php echo htmlspecialchars($message, ENT_QUOTES, "UTF-8"); ?>
            </div>
        <?php endif; ?>

        <form method="post" enctype="multipart/form-data" class="upload-form" action="<?php echo BASE_PATH; ?>/dashboard/struktur-organisasi" style="display: flex; gap: 15px; align-items: center; margin-top: 15px;">
            <input type="file" name="foto" accept="image/png,image/jpeg,image/webp" required>
            <button type="submit" class="btn btn-primary">Upload Bagan</button>
            <?php echo csrf_field(); ?>
        </form>
        <small class="help-text" style="display: block; margin-top: 8px;">Format: JPG/PNG/WebP. Maksimal 20MB (4000x4000 piksel).</small>
    </section>
</section>

<?php include __DIR__ . '/../../includes/footer.php'; ?>

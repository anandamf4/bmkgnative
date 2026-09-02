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

$pageTitle = "Kelola Tentang Kami - Dashboard BMKG";
require_once __DIR__ . '/../../config/koneksi.php';
require_once __DIR__ . '/../../includes/csrf.php';

$uploadDirFs = __DIR__ . "/../../public/assets/uploads/tentang-kami";
$uploadDirWeb = "assets/uploads/tentang-kami";
$allowedExt = ["jpg", "jpeg", "png", "webp"];
$maxBytes = 20 * 1024 * 1024;

$message = null;
$messageType = "info";

if (!is_dir($uploadDirFs)) {
    @mkdir($uploadDirFs, 0775, true);
}

function sanitizeText(string $value): string
{
    $value = trim($value);
    $value = preg_replace("/\\s+/", " ", $value);
    return is_string($value) ? $value : "";
}

function sanitizeMultiline(string $value): string
{
    $value = trim($value);
    $value = preg_replace("/\\r\\n?/", "\n", $value);
    $value = preg_replace("/\\n{3,}/", "\n\n", $value);
    return is_string($value) ? $value : "";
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

function ensureTentangKamiTable(mysqli $koneksi): void
{
    $koneksi->query(
        "CREATE TABLE IF NOT EXISTS tentang_kami (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            foto VARCHAR(255) NOT NULL,
            tanggal DATE NOT NULL,
            deskripsi TEXT NOT NULL,
            visi TEXT NOT NULL,
            misi TEXT NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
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

ensureTentangKamiTable($koneksi);
$current = getCurrentTentangKami($koneksi);
$hasData = is_array($current);

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!verify_csrf_token()) {
        $message = "Terjadi kesalahan, silakan coba lagi.";
        $messageType = "error";
    } else {
    $deskripsi = sanitizeMultiline((string) ($_POST["deskripsi"] ?? ""));
    $visi = sanitizeMultiline((string) ($_POST["visi"] ?? ""));
    $misi = sanitizeMultiline((string) ($_POST["misi"] ?? ""));
    $tanggal = sanitizeText((string) ($_POST["tanggal"] ?? date("Y-m-d")));

    $errors = [];
    if ($deskripsi === "") {
        $errors[] = "Deskripsi wajib diisi.";
    }
    if ($visi === "") {
        $errors[] = "Visi wajib diisi.";
    }
    if ($misi === "") {
        $errors[] = "Misi wajib diisi.";
    }
    if (!preg_match("/^\\d{4}-\\d{2}-\\d{2}$/", $tanggal)) {
        $errors[] = "Tanggal tidak valid.";
    }

    $photoWebPath = $hasData ? (string) ($current["foto"] ?? "") : "";
    $oldPhotoWebPath = $photoWebPath;
    $hasNewPhoto = isset($_FILES["foto"]) && is_array($_FILES["foto"]) && (($_FILES["foto"]["error"] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE);

    if (!$hasData && !$hasNewPhoto) {
        $errors[] = "Foto wajib diupload.";
    }

    if ($hasNewPhoto) {
        if (($_FILES["foto"]["error"] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
            $errors[] = "Upload foto gagal. Kode error: " . (int) ($_FILES["foto"]["error"] ?? 0);
        } elseif (($_FILES["foto"]["size"] ?? 0) > $maxBytes) {
            $errors[] = "Ukuran foto terlalu besar. Maksimal 20MB.";
        } else {
            $tmpPath = (string) $_FILES["foto"]["tmp_name"];
            $originalName = (string) ($_FILES["foto"]["name"] ?? "");
            $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

            if (!in_array($ext, $allowedExt, true)) {
                $errors[] = "Format foto tidak didukung. Gunakan JPG, PNG, atau WebP.";
            } elseif (@getimagesize($tmpPath) === false) {
                $errors[] = "File yang diupload bukan gambar yang valid.";
            } else {
                $fileName = "tentang-kami-" . date("YmdHis") . "-" . bin2hex(random_bytes(4)) . "." . $ext;
                $targetFs = $uploadDirFs . "/" . $fileName;
                if (@move_uploaded_file($tmpPath, $targetFs)) {
                    $photoWebPath = $uploadDirWeb . "/" . $fileName;
                } else {
                    $errors[] = "Gagal menyimpan foto. Pastikan folder upload memiliki izin tulis.";
                }
            }
        }
    }

    if (count($errors) > 0) {
        $message = implode(" ", $errors);
        $messageType = "error";
    } else {
        if ($hasData) {
            $id = (int) ($current["id"] ?? 0);
            $stmt = $koneksi->prepare(
                "UPDATE tentang_kami SET foto = ?, tanggal = ?, deskripsi = ?, visi = ?, misi = ? WHERE id = ?"
            );
            if ($stmt) {
                $stmt->bind_param("sssssi", $photoWebPath, $tanggal, $deskripsi, $visi, $misi, $id);
                $ok = $stmt->execute();
                $stmt->close();
                if ($ok) {
                    if ($hasNewPhoto && $oldPhotoWebPath !== "" && $oldPhotoWebPath !== $photoWebPath) {
                        $oldPhotoFs = __DIR__ . "/../../public/" . ltrim($oldPhotoWebPath, "/");
                        if (is_file($oldPhotoFs)) {
                            @unlink($oldPhotoFs);
                        }
                    }
                    $message = "Data berhasil diperbarui.";
                    $messageType = "success";
                } else {
                    $message = "Gagal memperbarui data. Coba lagi.";
                    $messageType = "error";
                }
            }
        } else {
            $stmt = $koneksi->prepare(
                "INSERT INTO tentang_kami (foto, tanggal, deskripsi, visi, misi) VALUES (?, ?, ?, ?, ?)"
            );
            if ($stmt) {
                $stmt->bind_param("sssss", $photoWebPath, $tanggal, $deskripsi, $visi, $misi);
                $ok = $stmt->execute();
                $stmt->close();
                if ($ok) {
                    $message = "Data berhasil ditambahkan.";
                    $messageType = "success";
                } else {
                    $message = "Gagal menyimpan data. Coba lagi.";
                    $messageType = "error";
                }
            }
        }

        $current = getCurrentTentangKami($koneksi);
        $hasData = is_array($current);
    }
}
}

include __DIR__ . '/../../includes/header.php';
?>

<section class="container" style="padding-top: 10px; padding-bottom: 24px;">
    <a href="<?php echo BASE_PATH; ?>/dashboard" style="display: inline-block; margin-bottom: 20px; text-decoration: none; color: #0056b3; font-weight: 600;">&larr; Kembali ke Dashboard</a>

    <section class="hero">
        <div class="page-header" style="display: flex; justify-content: space-between; align-items: center;">
            <div>
                <h2>Kelola Tentang Kami</h2>
                <p>Ubah profil stasiun BMKG.</p>
            </div>
            <button type="button" class="btn btn-primary" data-modal-open="#modal-tentang-kami"><?php echo $hasData ? "Edit Data" : "Tambah Data"; ?></button>
        </div>

        <?php if ($message): ?>
            <div class="alert alert-<?php echo htmlspecialchars($messageType, ENT_QUOTES, "UTF-8"); ?>" style="margin-top: 15px;">
                <?php echo htmlspecialchars($message, ENT_QUOTES, "UTF-8"); ?>
            </div>
        <?php endif; ?>
    </section>

    <section class="articles" style="margin-top: 25px;">
        <?php if (!$hasData || !is_array($current)): ?>
            <div class="card">
                <p>Belum ada data. Klik <strong>Tambah Data</strong> untuk menambahkan.</p>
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
</section>

<!-- Modal Create / Edit -->
<div class="modal" id="modal-tentang-kami" aria-hidden="true">
    <div class="modal-backdrop" data-modal-close></div>
    <div class="modal-dialog" role="dialog" aria-modal="true" aria-label="Kelola Tentang Kami">
        <div class="modal-header">
            <h3><?php echo $hasData ? "Edit Data Tentang Kami" : "Tambah Data Tentang Kami"; ?></h3>
            <button type="button" class="modal-close" data-modal-close aria-label="Tutup">&times;</button>
        </div>
        <form method="post" enctype="multipart/form-data" class="modal-body form-grid" action="<?php echo BASE_PATH; ?>/dashboard/tentang-kami">
            <label class="form-field" style="grid-column: span 1;">
                <span>Upload Foto (Max 20 MB)<?php echo $hasData ? " (opsional)" : ""; ?></span>
                <input type="file" name="foto" accept="image/png,image/jpeg,image/webp" <?php echo $hasData ? "" : "required"; ?>>
            </label>
            <label class="form-field" style="grid-column: span 1;">
                <span>Tanggal</span>
                <input type="date" name="tanggal" value="<?php echo htmlspecialchars((string) ($current["tanggal"] ?? date('Y-m-d')), ENT_QUOTES, 'UTF-8'); ?>">
                <small class="help-text">Ket: Tanggal tambah/edit data</small>
            </label>
            <label class="form-field">
                <span>Visi *</span>
                <textarea name="visi" rows="3" required><?php echo htmlspecialchars((string) ($current["visi"] ?? ""), ENT_QUOTES, "UTF-8"); ?></textarea>
            </label>
            <label class="form-field">
                <span>Misi *</span>
                <textarea name="misi" rows="3" required><?php echo htmlspecialchars((string) ($current["misi"] ?? ""), ENT_QUOTES, "UTF-8"); ?></textarea>
            </label>
            <label class="form-field" style="grid-column: 1 / -1;">
                <span>Deskripsi *</span>
                <textarea name="deskripsi" rows="4" required><?php echo htmlspecialchars((string) ($current["deskripsi"] ?? ""), ENT_QUOTES, "UTF-8"); ?></textarea>
            </label>

            <div class="form-field full" style="grid-column: 1 / -1; display: flex; justify-content: center; gap: 10px; margin-top: 12px; width: 100%;">
                <button type="button" class="btn" data-modal-close>Batal</button>
                <button type="submit" class="btn btn-primary">Simpan</button>
            </div>
            <?php echo csrf_field(); ?>
        </form>
    </div>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>

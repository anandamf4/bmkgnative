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

$pageTitle = "Kelola Internship - Dashboard BMKG";
require_once __DIR__ . '/../../config/koneksi.php';
require_once __DIR__ . '/../../includes/csrf.php';

$uploadDirFs = __DIR__ . "/../../public/assets/uploads/internship";
$uploadDirWeb = "assets/uploads/internship";
$allowedExt = ["jpg", "jpeg", "png", "webp"];
$maxBytes = 20 * 1024 * 1024;

$message = null;
$messageType = "info";
if (isset($_SESSION["flash_message"], $_SESSION["flash_type"])) {
    $message = (string) $_SESSION["flash_message"];
    $messageType = (string) $_SESSION["flash_type"];
    unset($_SESSION["flash_message"], $_SESSION["flash_type"]);
}

if (!is_dir($uploadDirFs)) {
    @mkdir($uploadDirFs, 0775, true);
}

function cleanText(string $value): string
{
    $value = trim($value);
    $value = preg_replace("/\\s+/", " ", $value);
    return is_string($value) ? $value : "";
}

function cleanMultiline(string $value): string
{
    $value = trim($value);
    $value = preg_replace("/\\r\\n?/", "\n", $value);
    $value = preg_replace("/\\n{3,}/", "\n\n", $value);
    return is_string($value) ? $value : "";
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

function uploadInternshipPhoto(array $file, array $allowedExt, int $maxBytes, string $uploadDirFs, string $uploadDirWeb): array
{
    if (($file["error"] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return ["ok" => false, "error" => "Upload foto gagal. Kode error: " . (int) ($file["error"] ?? 0)];
    }
    if (($file["size"] ?? 0) > $maxBytes) {
        return ["ok" => false, "error" => "Ukuran foto terlalu besar. Maksimal 20MB."];
    }
    $tmpPath = (string) ($file["tmp_name"] ?? "");
    $originalName = (string) ($file["name"] ?? "");
    $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
    if (!in_array($ext, $allowedExt, true)) {
        return ["ok" => false, "error" => "Format foto tidak didukung. Gunakan JPG, PNG, atau WebP."];
    }
    if (@getimagesize($tmpPath) === false) {
        return ["ok" => false, "error" => "File yang diupload bukan gambar yang valid."];
    }
    $fileName = "internship-" . date("YmdHis") . "-" . bin2hex(random_bytes(4)) . "." . $ext;
    $targetFs = $uploadDirFs . "/" . $fileName;
    if (!@move_uploaded_file($tmpPath, $targetFs)) {
        return ["ok" => false, "error" => "Gagal menyimpan foto. Pastikan folder upload memiliki izin tulis."];
    }
    return ["ok" => true, "path" => $uploadDirWeb . "/" . $fileName];
}

function findInternshipById(mysqli $koneksi, int $id): ?array
{
    $stmt = $koneksi->prepare("SELECT * FROM internship WHERE id = ? LIMIT 1");
    if (!$stmt) return null;
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = ($result instanceof mysqli_result) ? $result->fetch_assoc() : null;
    if ($result instanceof mysqli_result) $result->free();
    $stmt->close();
    return is_array($row) ? $row : null;
}

ensureInternshipTable($koneksi);

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!verify_csrf_token()) {
        $_SESSION["flash_message"] = "Terjadi kesalahan, silakan coba lagi.";
        $_SESSION["flash_type"] = "error";
        header("Location: " . BASE_PATH . "/dashboard/internship");
        exit;
    }

    $action = (string) ($_POST["action"] ?? "create");
    $id = (int) ($_POST["id"] ?? 0);

    // Proteksi Hapus: Hanya untuk role admin
    if ($action === "delete") {
        if ($_SESSION['role'] !== 'admin') {
            $_SESSION["flash_message"] = "Akses ditolak: Hanya role admin yang diizinkan menghapus data internship.";
            $_SESSION["flash_type"] = "error";
            header("Location: " . BASE_PATH . "/dashboard/internship");
            exit;
        }

        $existing = findInternshipById($koneksi, $id);
        if (!$existing) {
            $_SESSION["flash_message"] = "Data internship tidak ditemukan.";
            $_SESSION["flash_type"] = "error";
        } else {
            $stmtDel = $koneksi->prepare("DELETE FROM internship WHERE id = ?");
            if ($stmtDel) {
                $stmtDel->bind_param("i", $id);
                $ok = $stmtDel->execute();
                $stmtDel->close();
                if ($ok) {
                    $photoFs = __DIR__ . "/../../public/" . ltrim((string) ($existing["foto"] ?? ""), "/");
                    if (is_file($photoFs)) @unlink($photoFs);
                    $_SESSION["flash_message"] = "Data internship berhasil dihapus.";
                    $_SESSION["flash_type"] = "success";
                } else {
                    $_SESSION["flash_message"] = "Gagal menghapus data internship.";
                    $_SESSION["flash_type"] = "error";
                }
            }
        }
        header("Location: " . BASE_PATH . "/dashboard/internship");
        exit;
    }

    // Aksi Create / Edit
    $nama = cleanText((string) ($_POST["nama"] ?? ""));
    $perguruanTinggi = cleanText((string) ($_POST["perguruan_tinggi"] ?? ""));
    $jurusan = cleanText((string) ($_POST["jurusan"] ?? ""));
    $periode = cleanText((string) ($_POST["periode_magang"] ?? ""));
    $kesanPesan = cleanMultiline((string) ($_POST["kesan_pesan"] ?? ""));
    $harapan = cleanMultiline((string) ($_POST["harapan"] ?? ""));

    $errors = [];
    if ($nama === "") $errors[] = "Nama wajib diisi.";
    if ($perguruanTinggi === "") $errors[] = "Perguruan Tinggi wajib diisi.";
    if ($jurusan === "") $errors[] = "Jurusan wajib diisi.";
    if ($periode === "") $errors[] = "Periode Magang wajib diisi.";
    if ($kesanPesan === "") $errors[] = "Kesan dan Pesan wajib diisi.";
    if ($harapan === "") $errors[] = "Harapan wajib diisi.";

    $existing = $action === "edit" ? findInternshipById($koneksi, $id) : null;
    if ($action === "edit" && !$existing) {
        $errors[] = "Data internship yang akan diedit tidak ditemukan.";
    }

    $foto = $existing ? (string) $existing["foto"] : "";
    $hasNewPhoto = isset($_FILES["foto"]) && is_array($_FILES["foto"]) && (($_FILES["foto"]["error"] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE);
    if ($action === "create" && !$hasNewPhoto) {
        $errors[] = "Foto wajib diupload.";
    }
    if ($hasNewPhoto) {
        $upload = uploadInternshipPhoto($_FILES["foto"], $allowedExt, $maxBytes, $uploadDirFs, $uploadDirWeb);
        if (!($upload["ok"] ?? false)) {
            $errors[] = (string) ($upload["error"] ?? "Upload gagal.");
        } else {
            $foto = (string) $upload["path"];
        }
    }

    if (count($errors) > 0) {
        $_SESSION["flash_message"] = implode(" ", $errors);
        $_SESSION["flash_type"] = "error";
    } else {
        if ($action === "edit" && $existing) {
            $stmtUpd = $koneksi->prepare("UPDATE internship SET foto=?, nama=?, perguruan_tinggi=?, jurusan=?, periode_magang=?, kesan_pesan=?, harapan=? WHERE id=?");
            if ($stmtUpd) {
                $stmtUpd->bind_param("sssssssi", $foto, $nama, $perguruanTinggi, $jurusan, $periode, $kesanPesan, $harapan, $id);
                $ok = $stmtUpd->execute();
                $stmtUpd->close();
                if ($ok) {
                    if ($hasNewPhoto) {
                        $oldFs = __DIR__ . "/../../public/" . ltrim((string) $existing["foto"], "/");
                        if (is_file($oldFs) && (string) $existing["foto"] !== $foto) @unlink($oldFs);
                    }
                    $_SESSION["flash_message"] = "Data internship berhasil diperbarui.";
                    $_SESSION["flash_type"] = "success";
                } else {
                    $_SESSION["flash_message"] = "Gagal memperbarui data internship.";
                    $_SESSION["flash_type"] = "error";
                }
            }
        } else {
            $stmtIns = $koneksi->prepare("INSERT INTO internship (foto, nama, perguruan_tinggi, jurusan, periode_magang, kesan_pesan, harapan) VALUES (?, ?, ?, ?, ?, ?, ?)");
            if ($stmtIns) {
                $stmtIns->bind_param("sssssss", $foto, $nama, $perguruanTinggi, $jurusan, $periode, $kesanPesan, $harapan);
                $ok = $stmtIns->execute();
                $stmtIns->close();
                if ($ok) {
                    $_SESSION["flash_message"] = "Data internship berhasil ditambahkan.";
                    $_SESSION["flash_type"] = "success";
                } else {
                    $_SESSION["flash_message"] = "Gagal menyimpan data internship.";
                    $_SESSION["flash_type"] = "error";
                }
            }
        }
    }
    header("Location: " . BASE_PATH . "/dashboard/internship");
    exit;
}

$items = fetchInternshipItems($koneksi);

include __DIR__ . '/../../includes/header.php';
?>

<section class="container" style="padding-top: 10px; padding-bottom: 24px;">
    <a href="<?php echo BASE_PATH; ?>/dashboard" style="display: inline-block; margin-bottom: 20px; text-decoration: none; color: #0056b3; font-weight: 600;">&larr; Kembali ke Dashboard</a>

    <section class="card internship-actions">
        <div class="internship-actions-left">
            <h3>Kelola Data Internship</h3>
            <p>Klik salah satu box untuk melihat detail lengkap.</p>
        </div>
        <button type="button" class="btn btn-primary" data-modal-open="#modal-internship">+ Tambah Data</button>
    </section>

    <?php if ($message): ?>
        <section class="card" style="margin-top: 20px;">
            <div class="alert alert-<?php echo htmlspecialchars($messageType, ENT_QUOTES, "UTF-8"); ?>">
                <?php echo htmlspecialchars($message, ENT_QUOTES, "UTF-8"); ?>
            </div>
        </section>
    <?php endif; ?>

    <section class="internship-grid" style="margin-top: 20px;">
        <?php if (count($items) === 0): ?>
            <div class="card">
                <p>Belum ada data internship. Klik <strong>Tambah Data</strong> untuk menambahkan.</p>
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
                    <div class="intern-card-actions">
                        <button type="button" class="btn" data-modal-open="#modal-internship-edit-<?php echo (int) $it["id"]; ?>">Edit</button>
                        
                        <!-- Hapus khusus Admin -->
                        <?php if ($_SESSION['role'] === 'admin'): ?>
                            <form method="post" onsubmit="return confirm('Yakin ingin menghapus data ini?');" style="display:inline;">
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?php echo (int) $it["id"]; ?>">
                                <button type="submit" class="btn btn-danger">Hapus</button>
                                <?php echo csrf_field(); ?>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </section>
</section>

<!-- Modal Create -->
<div class="modal" id="modal-internship" aria-hidden="true">
    <div class="modal-backdrop" data-modal-close></div>
    <div class="modal-dialog" role="dialog" aria-modal="true" aria-label="Tambah Data Internship">
        <div class="modal-header">
            <h3>Tambah Data Internship</h3>
            <button type="button" class="modal-close" data-modal-close aria-label="Tutup">&times;</button>
        </div>
        <form method="post" enctype="multipart/form-data" class="modal-body form-grid" action="<?php echo BASE_PATH; ?>/dashboard/internship">
            <input type="hidden" name="action" value="create">
            <label class="form-field">
                <span>Upload Foto *</span>
                <input type="file" name="foto" accept="image/png,image/jpeg,image/webp" required>
            </label>
            <label class="form-field">
                <span>Nama *</span>
                <input type="text" name="nama" required>
            </label>
            <label class="form-field">
                <span>Perguruan Tinggi *</span>
                <input type="text" name="perguruan_tinggi" required>
            </label>
            <label class="form-field">
                <span>Jurusan *</span>
                <input type="text" name="jurusan" required>
            </label>
            <label class="form-field">
                <span>Harapan *</span>
                <textarea name="harapan" rows="4" required></textarea>
            </label>
            <label class="form-field">
                <span>Kesan dan Pesan *</span>
                <textarea name="kesan_pesan" rows="4" required></textarea>
            </label>
            <label class="form-field">
                <span>Periode Magang *</span>
                <input type="text" name="periode_magang" placeholder="Contoh: Januari - Maret 2026" required>
            </label>
            <div class="form-actions" style="grid-column: span 2; display: flex; justify-content: center; gap: 12px; margin-top: 24px; width: 100%;">
                <button type="button" class="btn" data-modal-close>Batal</button>
                <button type="submit" class="btn btn-primary">Simpan</button>
            </div>
            <?php echo csrf_field(); ?>
        </form>
    </div>
</div>

<!-- Modals Detail & Edit -->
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

    <div class="modal" id="modal-internship-edit-<?php echo (int) $it["id"]; ?>" aria-hidden="true">
        <div class="modal-backdrop" data-modal-close></div>
        <div class="modal-dialog" role="dialog" aria-modal="true" aria-label="Edit Data Internship">
            <div class="modal-header">
                <h3>Edit Data Internship</h3>
                <button type="button" class="modal-close" data-modal-close aria-label="Tutup">&times;</button>
            </div>
            <form method="post" enctype="multipart/form-data" class="modal-body form-grid" action="<?php echo BASE_PATH; ?>/dashboard/internship">
                <input type="hidden" name="action" value="edit">
                <input type="hidden" name="id" value="<?php echo (int) $it["id"]; ?>">
                <label class="form-field">
                    <span>Upload Foto (opsional)</span>
                    <input type="file" name="foto" accept="image/png,image/jpeg,image/webp">
                </label>
                <label class="form-field">
                    <span>Nama</span>
                    <input type="text" name="nama" value="<?php echo htmlspecialchars((string) $it["nama"], ENT_QUOTES, "UTF-8"); ?>" required>
                </label>
                <label class="form-field">
                    <span>Perguruan Tinggi</span>
                    <input type="text" name="perguruan_tinggi" value="<?php echo htmlspecialchars((string) $it["perguruan_tinggi"], ENT_QUOTES, "UTF-8"); ?>" required>
                </label>
                <label class="form-field">
                    <span>Jurusan</span>
                    <input type="text" name="jurusan" value="<?php echo htmlspecialchars((string) $it["jurusan"], ENT_QUOTES, "UTF-8"); ?>" required>
                </label>
                <label class="form-field">
                    <span>Harapan</span>
                    <textarea name="harapan" rows="4" required><?php echo htmlspecialchars((string) ($it["harapan"] ?? ""), ENT_QUOTES, "UTF-8"); ?></textarea>
                </label>
                <label class="form-field">
                    <span>Kesan dan Pesan</span>
                    <textarea name="kesan_pesan" rows="4" required><?php echo htmlspecialchars((string) $it["kesan_pesan"], ENT_QUOTES, "UTF-8"); ?></textarea>
                </label>
                <label class="form-field">
                    <span>Periode Magang</span>
                    <input type="text" name="periode_magang" value="<?php echo htmlspecialchars((string) $it["periode_magang"], ENT_QUOTES, "UTF-8"); ?>" required>
                </label>
                <div class="form-actions" style="grid-column: span 2; display: flex; justify-content: center; gap: 12px; margin-top: 24px; width: 100%;">
                    <button type="button" class="btn" data-modal-close>Batal</button>
                    <button type="submit" class="btn btn-primary">Update</button>
                </div>
                <?php echo csrf_field(); ?>
            </form>
        </div>
    </div>
<?php endforeach; ?>

<?php include __DIR__ . '/../../includes/footer.php'; ?>

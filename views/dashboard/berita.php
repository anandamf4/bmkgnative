<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// 1. Proteksi login & role
if (!isset($_SESSION['user_id'])) {
    header("Location: " . BASE_PATH . "/auth/login");
    exit;
}

$allowedRoles = ['admin', 'publikasi'];
if (!in_array($_SESSION['role'], $allowedRoles)) {
    header("Location: " . BASE_PATH . "/dashboard?error=unauthorized");
    exit;
}

$pageTitle = "Kelola Berita - Dashboard BMKG";
require_once __DIR__ . '/../../config/koneksi.php';
require_once __DIR__ . '/../../includes/csrf.php';

$uploadDirFs = __DIR__ . "/../../public/assets/uploads/berita";
$uploadDirWeb = "assets/uploads/berita";
$maxImageBytes = 20 * 1024 * 1024;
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

function getPrimaryBeritaImage(?string $value): string
{
    $paths = parseBeritaImagePaths($value);
    return $paths[0] ?? "";
}

function deleteBeritaImageFiles(string $value, string $publicRootDir): void
{
    foreach (parseBeritaImagePaths($value) as $imgPath) {
        if ($imgPath === "") {
            continue;
        }

        $fullPath = $publicRootDir . "/" . ltrim($imgPath, "/");
        if (is_file($fullPath)) {
            @unlink($fullPath);
        }
    }
}

function processBeritaImageUpload(array $files, string $uploadDirFs, string $uploadDirWeb, int $maxImageBytes, array &$errors): array
{
    if (!isset($files["name"]) || !is_array($files["name"])) {
        return [];
    }

    $savedPaths = [];
    foreach ($files["name"] as $index => $name) {
        if (!is_string($name) || trim($name) === "") {
            continue;
        }

        $errorCode = (int) ($files["error"]["$index"] ?? UPLOAD_ERR_NO_FILE);
        if ($errorCode !== UPLOAD_ERR_OK) {
            $errors[] = "Upload gambar gagal pada file " . ($index + 1) . ". Kode error: " . $errorCode;
            continue;
        }

        $fileSize = (int) ($files["size"]["$index"] ?? 0);
        if ($fileSize > $maxImageBytes) {
            $errors[] = "Ukuran gambar terlalu besar pada file " . ($index + 1) . ". Maksimal 20MB.";
            continue;
        }

        $tmpPath = (string) ($files["tmp_name"]["$index"] ?? "");
        $originalName = (string) $name;
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        $mime = (string) (mime_content_type($tmpPath) ?: "");
        $allowed = [
            "jpg" => "image/jpeg",
            "jpeg" => "image/jpeg",
            "png" => "image/png",
            "webp" => "image/webp",
        ];

        if (!isset($allowed[$ext]) || $allowed[$ext] !== $mime) {
            $errors[] = "Gambar harus JPG/JPEG/PNG/WebP yang valid pada file " . ($index + 1) . ".";
            continue;
        }

        $fileName = "berita-" . date("YmdHis") . "-" . bin2hex(random_bytes(4)) . "." . $ext;
        $targetFs = $uploadDirFs . "/" . $fileName;
        if (@move_uploaded_file($tmpPath, $targetFs)) {
            $savedPaths[] = $uploadDirWeb . "/" . $fileName;
        } else {
            $errors[] = "Gagal menyimpan gambar pada file " . ($index + 1) . ".";
        }
    }

    return $savedPaths;
}

function ensureBeritaTable(mysqli $koneksi): void
{
    $koneksi->query(
        "CREATE TABLE IF NOT EXISTS berita (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            judul VARCHAR(220) NOT NULL,
            penulis VARCHAR(120) NOT NULL,
            kategori VARCHAR(80) NOT NULL DEFAULT 'Cuaca',
            tanggal_upload DATE NOT NULL,
            gambar VARCHAR(255) NOT NULL,
            deskripsi TEXT NOT NULL,
            status ENUM('Publish','Draft','Terjadwal','Arsip') NOT NULL DEFAULT 'Draft',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
}

function formatTanggalIndoBerita(string $date): string
{
    if (!preg_match("/^\\d{4}-\\d{2}-\\d{2}$/", $date)) {
        return $date;
    }
    $months = [
        "01" => "Januari", "02" => "Februari", "03" => "Maret", "04" => "April",
        "05" => "Mei", "06" => "Juni", "07" => "Juli", "08" => "Agustus",
        "09" => "September", "10" => "Oktober", "11" => "November", "12" => "Desember",
    ];
    [$y, $m, $d] = explode("-", $date);
    return (int) $d . " " . ($months[$m] ?? $m) . " " . $y;
}

ensureBeritaTable($koneksi);
$koneksi->query("ALTER TABLE berita MODIFY COLUMN gambar TEXT NOT NULL");
$koneksi->query("ALTER TABLE berita MODIFY COLUMN status ENUM('Publish','Draft','Terjadwal','Arsip') NOT NULL DEFAULT 'Draft'");
$koneksi->query("UPDATE berita SET status = 'Publish' WHERE status = 'Terjadwal' AND tanggal_upload <= CURDATE()");

$message = null;
$messageType = "info";
if (isset($_SESSION["flash_message"], $_SESSION["flash_type"])) {
    $message = (string) $_SESSION["flash_message"];
    $messageType = (string) $_SESSION["flash_type"];
    unset($_SESSION["flash_message"], $_SESSION["flash_type"]);
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!verify_csrf_token()) {
        $_SESSION["flash_message"] = "Terjadi kesalahan, silakan coba lagi.";
        $_SESSION["flash_type"] = "error";
        header("Location: " . BASE_PATH . "/dashboard/berita");
        exit;
    }

    $action = (string) ($_POST["action"] ?? "create");
    $id = (int) ($_POST["id"] ?? 0);

    // Bulk Archive
    if ($action === "bulk_archive") {
        $rawIds = explode(",", (string) ($_POST["ids_csv"] ?? ""));
        if (!is_array($rawIds)) {
            $rawIds = [];
        }
        $idsToArchive = array_values(array_filter(array_map("intval", $rawIds), function ($v) {
            return $v > 0;
        }));

        if (count($idsToArchive) > 0) {
            $placeholders = implode(",", array_fill(0, count($idsToArchive), "?"));
            $stmtArch = $koneksi->prepare("UPDATE berita SET status = 'Arsip' WHERE id IN ($placeholders)");
            $ok = false;
            if ($stmtArch) {
                $types = str_repeat("i", count($idsToArchive));
                $stmtArch->bind_param($types, ...$idsToArchive);
                $ok = $stmtArch->execute();
                $stmtArch->close();
            }
            $_SESSION["flash_message"] = $ok ? count($idsToArchive) . " berita berhasil diarsipkan." : "Gagal mengarsipkan berita terpilih.";
            $_SESSION["flash_type"] = $ok ? "success" : "error";
        } else {
            $_SESSION["flash_message"] = "Tidak ada data yang dipilih untuk diarsipkan.";
            $_SESSION["flash_type"] = "error";
        }
        header("Location: " . BASE_PATH . "/dashboard/berita");
        exit;
    }

    // Bulk Delete
    if ($action === "bulk_delete") {
        if ($_SESSION['role'] !== 'admin') {
            $_SESSION["flash_message"] = "Akses ditolak: Hanya role admin yang diizinkan menghapus berita.";
            $_SESSION["flash_type"] = "error";
            header("Location: " . BASE_PATH . "/dashboard/berita");
            exit;
        }

        $rawIds = explode(",", (string) ($_POST["ids_csv"] ?? ""));
        if (!is_array($rawIds)) {
            $rawIds = [];
        }
        $idsToDelete = array_values(array_filter(array_map("intval", $rawIds), function ($v) {
            return $v > 0;
        }));

        if (count($idsToDelete) > 0) {
            $placeholders = implode(",", array_fill(0, count($idsToDelete), "?"));
            $types = str_repeat("i", count($idsToDelete));
            $stmtSel = $koneksi->prepare("SELECT id, gambar FROM berita WHERE id IN ($placeholders)");
            if ($stmtSel) {
                $stmtSel->bind_param($types, ...$idsToDelete);
                $stmtSel->execute();
                $resGet = $stmtSel->get_result();
                if ($resGet instanceof mysqli_result) {
                    while ($rowGet = $resGet->fetch_assoc()) {
                        deleteBeritaImageFiles((string) ($rowGet["gambar"] ?? ""), __DIR__ . "/../../public");
                    }
                    $resGet->free();
                }
                $stmtSel->close();
            }
            $stmtDel = $koneksi->prepare("DELETE FROM berita WHERE id IN ($placeholders)");
            $ok = false;
            if ($stmtDel) {
                $stmtDel->bind_param($types, ...$idsToDelete);
                $ok = $stmtDel->execute();
                $stmtDel->close();
            }
            $_SESSION["flash_message"] = $ok ? count($idsToDelete) . " berita berhasil dihapus." : "Gagal menghapus berita terpilih.";
            $_SESSION["flash_type"] = $ok ? "success" : "error";
        } else {
            $_SESSION["flash_message"] = "Tidak ada data yang dipilih untuk dihapus.";
            $_SESSION["flash_type"] = "error";
        }
        header("Location: " . BASE_PATH . "/dashboard/berita");
        exit;
    }

    // Proteksi Hapus: Hanya untuk role admin
    if ($action === "delete") {
        if ($_SESSION['role'] !== 'admin') {
            $_SESSION["flash_message"] = "Akses ditolak: Hanya role admin yang diizinkan menghapus berita.";
            $_SESSION["flash_type"] = "error";
            header("Location: " . BASE_PATH . "/dashboard/berita");
            exit;
        }

        $stmtGet = $koneksi->prepare("SELECT gambar FROM berita WHERE id=? LIMIT 1");
        if ($stmtGet) {
            $stmtGet->bind_param("i", $id);
            $stmtGet->execute();
            $resGet = $stmtGet->get_result();
            $rowGet = ($resGet instanceof mysqli_result) ? $resGet->fetch_assoc() : null;
            if ($resGet instanceof mysqli_result) $resGet->free();
            $stmtGet->close();
            $stmtDel = $koneksi->prepare("DELETE FROM berita WHERE id=?");
            if ($stmtDel) {
                $stmtDel->bind_param("i", $id);
                $ok = $stmtDel->execute();
                $stmtDel->close();
                if ($ok) {
                    deleteBeritaImageFiles((string) ($rowGet["gambar"] ?? ""), __DIR__ . "/../../public");
                }
                $_SESSION["flash_message"] = $ok ? "Data berita berhasil dihapus." : "Gagal menghapus data berita.";
                $_SESSION["flash_type"] = $ok ? "success" : "error";
            }
        }
        header("Location: " . BASE_PATH . "/dashboard/berita");
        exit;
    }

    // Aksi Create / Edit
    $judul = cleanText((string) ($_POST["judul"] ?? ""));
    $penulis = cleanText((string) ($_POST["penulis"] ?? ""));
    $kategori = "Cuaca";
    $tanggalUpload = cleanText((string) ($_POST["tanggal_upload"] ?? date("Y-m-d")));
    $deskripsi = cleanMultiline((string) ($_POST["deskripsi"] ?? ""));
    $submitType = cleanText((string) ($_POST["submit_type"] ?? "publish"));
    $requestedStatus = cleanText((string) ($_POST["status"] ?? ""));

    $status = "Draft";
    if (in_array($requestedStatus, ["Publish", "Draft", "Arsip"], true)) {
        $status = $requestedStatus;
    } elseif ($submitType === "publish") {
        $status = ($tanggalUpload > date("Y-m-d")) ? "Terjadwal" : "Publish";
    }

    $errors = [];
    if ($judul === "") $errors[] = "Judul wajib diisi.";
    if ($penulis === "") $errors[] = "Penulis wajib diisi.";
    if (!preg_match("/^\d{4}-\d{2}-\d{2}$/", $tanggalUpload)) $errors[] = "Tanggal upload wajib valid.";
    if ($deskripsi === "") $errors[] = "Deskripsi wajib diisi.";

    $gambarPaths = [];
    $oldGambarPath = "";
    if ($action === "edit") {
        $keepGambar = $_POST["keep_gambar"] ?? [];
        if (!is_array($keepGambar)) {
            $keepGambar = [];
        }
        foreach ($keepGambar as $path) {
            if (is_string($path) && trim($path) !== "") {
                $gambarPaths[] = trim($path);
            }
        }
        $stmtCurrent = $koneksi->prepare("SELECT gambar FROM berita WHERE id=? LIMIT 1");
        if ($stmtCurrent) {
            $stmtCurrent->bind_param("i", $id);
            $stmtCurrent->execute();
            $resCurrent = $stmtCurrent->get_result();
            $rowCurrent = ($resCurrent instanceof mysqli_result) ? $resCurrent->fetch_assoc() : null;
            if ($resCurrent instanceof mysqli_result) $resCurrent->free();
            $stmtCurrent->close();
            $oldGambarPath = (string) ($rowCurrent["gambar"] ?? "");
        }
    }

    $hasNewImage = isset($_FILES["gambar"]) && is_array($_FILES["gambar"]) && !empty(array_filter((array) ($_FILES["gambar"]["name"] ?? []), function ($name) {
        return is_string($name) && trim($name) !== "";
    }));

    if ($action === "create" && !$hasNewImage) {
        $errors[] = "Upload gambar wajib diisi.";
    }
    if ($hasNewImage) {
        $newPaths = processBeritaImageUpload($_FILES["gambar"], $uploadDirFs, $uploadDirWeb, $maxImageBytes, $errors);
        $gambarPaths = array_merge($gambarPaths, $newPaths);
    }
    if ($action === "edit" && count($gambarPaths) === 0) {
        $errors[] = "Minimal satu gambar harus tersisa.";
    }

    $gambarPath = count($gambarPaths) > 0 ? json_encode($gambarPaths, JSON_UNESCAPED_SLASHES) : "";

    if (count($errors) > 0) {
        if (!empty($newPaths ?? [])) {
            deleteBeritaImageFiles(json_encode($newPaths, JSON_UNESCAPED_SLASHES), __DIR__ . "/../../public");
        }
        $_SESSION["flash_message"] = implode(" ", $errors);
        $_SESSION["flash_type"] = "error";
        header("Location: " . BASE_PATH . "/dashboard/berita");
        exit;
    }

    if ($action === "edit") {
        $stmt = $koneksi->prepare("UPDATE berita SET judul=?, penulis=?, kategori=?, tanggal_upload=?, gambar=?, deskripsi=?, status=? WHERE id=?");
        if ($stmt) {
            $stmt->bind_param("sssssssi", $judul, $penulis, $kategori, $tanggalUpload, $gambarPath, $deskripsi, $status, $id);
            $ok = $stmt->execute();
            $stmt->close();
            if ($ok) {
                $removed = array_diff(parseBeritaImagePaths($oldGambarPath), $gambarPaths);
                deleteBeritaImageFiles(json_encode(array_values($removed), JSON_UNESCAPED_SLASHES), __DIR__ . "/../../public");
            }
            $_SESSION["flash_message"] = $ok ? "Data berita berhasil diperbarui." : "Gagal memperbarui data berita.";
            $_SESSION["flash_type"] = $ok ? "success" : "error";
        }
    } else {
        $stmt = $koneksi->prepare("INSERT INTO berita (judul, penulis, kategori, tanggal_upload, gambar, deskripsi, status) VALUES (?, ?, ?, ?, ?, ?, ?)");
        if ($stmt) {
            $stmt->bind_param("sssssss", $judul, $penulis, $kategori, $tanggalUpload, $gambarPath, $deskripsi, $status);
            $ok = $stmt->execute();
            $stmt->close();
            $_SESSION["flash_message"] = $ok ? "Berita berhasil disimpan." : "Gagal menyimpan berita.";
            $_SESSION["flash_type"] = $ok ? "success" : "error";
        }
    }
    header("Location: " . BASE_PATH . "/dashboard/berita");
    exit;
}

// Data Admin & Filter
$adminSearch = cleanText((string) ($_GET["aq"] ?? ""));
$adminTglMulai = cleanText((string) ($_GET["atgl_mulai"] ?? ""));
$adminTglSelesai = cleanText((string) ($_GET["atgl_selesai"] ?? ""));
$adminStatus = cleanText((string) ($_GET["astatus"] ?? "semua"));
$adminPage = max(1, (int) ($_GET["apage"] ?? 1));
$adminPerPage = 10;

$adminWhere = "1=1";
$adminTypes = "";
$adminValues = [];
if ($adminSearch !== "") {
    $adminWhere .= " AND (judul LIKE ? OR penulis LIKE ?)";
    $adminTypes .= "ss";
    $adminLike = "%" . $adminSearch . "%";
    $adminValues[] = $adminLike;
    $adminValues[] = $adminLike;
}
if ($adminTglMulai !== "" && preg_match("/^\d{4}-\d{2}-\d{2}$/", $adminTglMulai)) {
    $adminWhere .= " AND tanggal_upload >= ?";
    $adminTypes .= "s";
    $adminValues[] = $adminTglMulai;
}
if ($adminTglSelesai !== "" && preg_match("/^\d{4}-\d{2}-\d{2}$/", $adminTglSelesai)) {
    $adminWhere .= " AND tanggal_upload <= ?";
    $adminTypes .= "s";
    $adminValues[] = $adminTglSelesai;
}
if ($adminStatus !== "" && in_array($adminStatus, ["Publish", "Draft", "Terjadwal", "Arsip"], true)) {
    $adminWhere .= " AND status = ?";
    $adminTypes .= "s";
    $adminValues[] = $adminStatus;
}

$adminTotal = 0;
$stmtAdminCount = $koneksi->prepare("SELECT COUNT(*) AS total FROM berita WHERE $adminWhere");
if ($stmtAdminCount) {
    if ($adminTypes !== "") $stmtAdminCount->bind_param($adminTypes, ...$adminValues);
    $stmtAdminCount->execute();
    $resAdminCount = $stmtAdminCount->get_result();
    $rowAdminCount = ($resAdminCount instanceof mysqli_result) ? $resAdminCount->fetch_assoc() : null;
    if ($resAdminCount instanceof mysqli_result) $resAdminCount->free();
    $stmtAdminCount->close();
    $adminTotal = (int) ($rowAdminCount["total"] ?? 0);
}

$adminPages = max(1, (int) ceil($adminTotal / $adminPerPage));
if ($adminPage > $adminPages) $adminPage = $adminPages;
$adminOffset = ($adminPage - 1) * $adminPerPage;

// Semua ID yang cocok dengan filter (lintas halaman), untuk "pilih semua"
$allIds = [];
$stmtIds = $koneksi->prepare("SELECT id FROM berita WHERE $adminWhere");
if ($stmtIds) {
    if ($adminTypes !== "") $stmtIds->bind_param($adminTypes, ...$adminValues);
    $stmtIds->execute();
    $resIds = $stmtIds->get_result();
    if ($resIds instanceof mysqli_result) {
        while ($row = $resIds->fetch_assoc()) $allIds[] = (string) $row["id"];
        $resIds->free();
    }
    $stmtIds->close();
}

$adminItems = [];
$stmtAdmin = $koneksi->prepare("SELECT * FROM berita WHERE $adminWhere ORDER BY id DESC LIMIT ? OFFSET ?");
if ($stmtAdmin) {
    $types = $adminTypes . "ii";
    $vals = array_merge($adminValues, [$adminPerPage, $adminOffset]);
    $stmtAdmin->bind_param($types, ...$vals);
    $stmtAdmin->execute();
    $resAdmin = $stmtAdmin->get_result();
    if ($resAdmin instanceof mysqli_result) {
        while ($row = $resAdmin->fetch_assoc()) $adminItems[] = $row;
        $resAdmin->free();
    }
    $stmtAdmin->close();
}

function renderAdminRows(array $items, int $offset): string
{
    ob_start();
    if (count($items) === 0) {
        echo '<tr><td colspan="8" style="text-align: center;">Belum ada data berita.</td></tr>';
    } else {
        foreach ($items as $idx => $it) {
            $id = (int) ($it["id"] ?? 0);
            $fileCount = count(parseBeritaImagePaths((string) ($it["gambar"] ?? "")));
            $statusVal = (string) ($it["status"] ?? "Draft");
            $badgeColor = "#64748b"; // Draft
            if ($statusVal === "Publish") {
                $badgeColor = "#22c55e";
            } elseif ($statusVal === "Terjadwal") {
                $badgeColor = "#3b82f6";
            } elseif ($statusVal === "Arsip") {
                $badgeColor = "#f97316";
            }
            ?>
            <tr>
                <td style="text-align: center;"><input type="checkbox" class="brt-item-check phh-checkbox" value="<?php echo $id; ?>"></td>
                <td style="text-align: center;"><?php echo (int) ($offset + $idx + 1); ?></td>
                <td style="text-align: center;"><?php echo htmlspecialchars((string) ($it["judul"] ?? ""), ENT_QUOTES, "UTF-8"); ?></td>
                <td style="text-align: center;"><?php echo htmlspecialchars(formatTanggalIndoBerita((string) ($it["tanggal_upload"] ?? "")), ENT_QUOTES, "UTF-8"); ?></td>
                <td style="text-align: center;"><?php echo htmlspecialchars((string) ($it["penulis"] ?? ""), ENT_QUOTES, "UTF-8"); ?></td>
                <td style="text-align: center; color: #111827; font-weight: 500;"><?php echo $fileCount; ?> File</td>
                <td style="text-align: center;">
                    <span class="hsp-badge" style="background: <?php echo htmlspecialchars($badgeColor, ENT_QUOTES, 'UTF-8'); ?> !important; background-color: <?php echo htmlspecialchars($badgeColor, ENT_QUOTES, 'UTF-8'); ?> !important; color: white; padding: 4px 10px; border-radius: 9999px; font-size: 0.72rem; font-weight: 700; text-transform: uppercase; display: inline-block;">
                        <?php echo htmlspecialchars($statusVal, ENT_QUOTES, "UTF-8"); ?>
                    </span>
                </td>
                <td class="table-actions" style="text-align: center;">
                    <div class="kebab-menu-wrap">
                        <button type="button" class="kebab-btn" aria-label="Menu Aksi">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="1.5"/><circle cx="12" cy="5" r="1.5"/><circle cx="12" cy="19" r="1.5"/></svg>
                        </button>
                        <div class="kebab-dropdown">
                            <button type="button" class="kebab-dropdown-item" data-modal-open="#modal-view-<?php echo $id; ?>">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>
                                Lihat Detail
                            </button>
                            <button type="button" class="kebab-dropdown-item" data-modal-open="#modal-edit-<?php echo $id; ?>">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 3a2.85 2.83 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5Z"/><path d="m15 5 4 4"/></svg>
                                Edit
                            </button>
                            <?php if ($_SESSION['role'] === 'admin'): ?>
                                <div class="kebab-dropdown-sep"></div>
                                <form method="post" onsubmit="return confirm('Yakin ingin menghapus berita ini?');" style="margin:0;padding:0;" action="<?php echo BASE_PATH; ?>/dashboard/berita">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?php echo $id; ?>">
                                    <button type="submit" class="kebab-dropdown-item danger">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 6h18M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/><line x1="10" x2="10" y1="11" y2="17"/><line x1="14" x2="14" y1="11" y2="17"/></svg>
                                        Hapus
                                    </button>
                                    <?php echo csrf_field(); ?>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>
                </td>
            </tr>
            <?php
        }
    }
    return (string) ob_get_clean();
}

function renderAdminPagination(int $pages, int $page, string $q, string $tglMulai, string $tglSelesai, string $status): string
{
    if ($pages <= 1) return "";

    $queryParams = [];
    if ($q !== "") $queryParams["aq"] = $q;
    if ($tglMulai !== "") $queryParams["atgl_mulai"] = $tglMulai;
    if ($tglSelesai !== "") $queryParams["atgl_selesai"] = $tglSelesai;
    if ($status !== "semua") $queryParams["astatus"] = $status;

    $buildUrl = function ($p) use ($queryParams) {
        $queryParams["apage"] = $p;
        return BASE_PATH . "/dashboard/berita?" . http_build_query($queryParams) . "#berita-admin-table";
    };

    $html = '<div class="pagination" aria-label="Navigasi Halaman">';

    for ($i = 1; $i <= $pages; $i++) {
        $activeClass = $i === $page ? " active" : "";
        $html .= '<a class="' . $activeClass . '" href="' . htmlspecialchars($buildUrl($i), ENT_QUOTES, "UTF-8") . '">' . $i . '</a>';
    }

    $html .= '</div>';
    return $html;
}

if (isset($_GET["ajax_admin"]) && (int) $_GET["ajax_admin"] === 1) {
    header("Content-Type: application/json; charset=utf-8");
    echo json_encode([
        "rowsHtml" => renderAdminRows($adminItems, $adminOffset),
        "paginationHtml" => renderAdminPagination($adminPages, $adminPage, $adminSearch, $adminTglMulai, $adminTglSelesai, $adminStatus),
        "totalData" => $adminTotal,
        "allIds" => $allIds,
    ], JSON_UNESCAPED_SLASHES);
    exit;
}

include __DIR__ . '/../../includes/header.php';
?>

<section class="container" style="padding-top: 10px; padding-bottom: 24px;">
    <a href="<?php echo BASE_PATH; ?>/dashboard" style="display: inline-block; margin-bottom: 20px; text-decoration: none; color: #0056b3; font-weight: 600;">&larr; Kembali ke Dashboard</a>

    <section class="card berita-admin-card" id="berita-admin-table">
        <div class="berita-admin-top">
            <h3>Kelola Data Berita</h3>
            <button type="button" class="btn btn-export" data-modal-open="#modal-create-berita">+ Tambah Data</button>
        </div>

        <?php if ($message): ?>
            <div class="alert alert-<?php echo htmlspecialchars($messageType, ENT_QUOTES, "UTF-8"); ?>" style="margin-top: 15px;">
                <?php echo htmlspecialchars($message, ENT_QUOTES, "UTF-8"); ?>
            </div>
        <?php endif; ?>

        <!-- Style Toolbar Filter & Bulk Action (mengikuti pola halaman Potensi Hujan Harian) -->
        <style>
        .request-table-toolbar {
            width: 100%;
            margin-top: 20px;
            margin-bottom: 15px;
        }
        .phh-filter-form {
            display: flex;
            align-items: center;
            width: 100%;
            gap: 12px;
            flex-wrap: wrap;
        }
        .phh-search-input {
            flex: 1 1 0%;
            min-width: 200px;
            height: 40px;
            padding: 8px 14px;
            border: 1px solid #d1d5db;
            border-radius: 9999px;
            font-size: 13.5px;
            outline: none;
            transition: border-color 0.2s, box-shadow 0.2s;
        }
        .phh-search-input:focus {
            border-color: #2563eb;
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.15);
        }
        .phh-date-range-container {
            display: inline-flex;
            align-items: center;
            justify-content: space-between;
            background: #ffffff;
            border: 1px solid #d1d5db;
            border-radius: 9999px;
            padding: 0 12px;
            height: 40px;
            width: 260px;
            min-width: 260px;
            max-width: 260px;
            box-sizing: border-box;
            cursor: pointer;
            position: relative;
            user-select: none;
            transition: border-color 0.2s, box-shadow 0.2s;
        }
        .phh-date-range-container:hover,
        .phh-date-range-container.active {
            border-color: #2563eb;
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12);
        }
        .phh-cal-icon {
            width: 16px;
            height: 16px;
            fill: #2563eb;
            flex-shrink: 0;
        }
        .phh-date-range-input {
            border: none;
            outline: none;
            background: transparent;
            font-size: 13px;
            color: #374151;
            font-family: inherit;
            cursor: text;
            text-align: center;
            flex: 1 1 auto;
            width: 100%;
            font-weight: 500;
            padding: 0 4px;
        }
        .phh-date-range-input::placeholder {
            color: #9ca3af;
            font-weight: 400;
        }
        .phh-clear-date-btn {
            background: none;
            border: none;
            color: #9ca3af;
            font-size: 16px;
            font-weight: bold;
            cursor: pointer;
            padding: 0;
            line-height: 1;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: 50%;
            transition: color 0.15s, background-color 0.15s, opacity 0.15s, visibility 0.15s;
            width: 20px;
            height: 20px;
            flex-shrink: 0;
            visibility: hidden;
            opacity: 0;
        }
        .phh-clear-date-btn.visible {
            visibility: visible;
            opacity: 1;
        }
        .phh-clear-date-btn:hover {
            color: #ef4444;
            background-color: #fef2f2;
        }

        /* Popover Calendar Picker */
        .phh-datepicker-popover {
            position: absolute;
            top: calc(100% + 8px);
            left: 0;
            z-index: 1050;
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            box-shadow: 0 12px 30px rgba(0, 0, 0, 0.15);
            padding: 14px;
            width: 275px;
            display: none;
            animation: brtDatePopIn 0.15s ease-out;
        }
        .phh-datepicker-popover.show {
            display: block;
        }
        @keyframes brtDatePopIn {
            from { opacity: 0; transform: translateY(-6px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .phh-dp-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 10px;
        }
        .phh-dp-month-title {
            font-size: 13.5px;
            font-weight: 700;
            color: #1e293b;
            display: flex;
            align-items: center;
            gap: 4px;
        }
        .phh-dp-select {
            background: #f8fafc;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            padding: 3px 6px;
            font-size: 12.5px;
            font-weight: 600;
            color: #1e293b;
            outline: none;
            cursor: pointer;
            transition: all 0.15s ease;
        }
        .phh-dp-select:hover,
        .phh-dp-select:focus {
            border-color: #2563eb;
            background: #ffffff;
        }
        .phh-dp-nav-btn {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 6px;
            width: 28px;
            height: 28px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            color: #475569;
            font-weight: 700;
            font-size: 14px;
            transition: all 0.15s;
        }
        .phh-dp-nav-btn:hover {
            background: #2563eb;
            color: #ffffff;
            border-color: #2563eb;
        }
        .phh-dp-weekdays {
            display: grid;
            grid-template-columns: repeat(7, 1fr);
            gap: 2px;
            text-align: center;
            font-size: 11px;
            font-weight: 700;
            color: #94a3b8;
            margin-bottom: 6px;
            text-transform: uppercase;
        }
        .phh-dp-days {
            display: grid;
            grid-template-columns: repeat(7, 1fr);
            gap: 2px;
        }
        .phh-dp-day {
            aspect-ratio: 1;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 12px;
            font-weight: 500;
            color: #334155;
            border-radius: 6px;
            cursor: pointer;
            transition: all 0.12s ease;
            user-select: none;
        }
        .phh-dp-day:hover:not(.empty) {
            background: #dbeafe;
            color: #1e40af;
        }
        .phh-dp-day.empty {
            cursor: default;
        }
        .phh-dp-day.start-range,
        .phh-dp-day.end-range {
            background: #2563eb !important;
            color: #ffffff !important;
            font-weight: 700;
        }
        .phh-dp-day.in-range {
            background: #eff6ff !important;
            color: #1e40af !important;
            border-radius: 0;
        }
        .phh-dp-footer {
            margin-top: 10px;
            padding-top: 8px;
            border-top: 1px solid #f1f5f9;
            display: flex;
            align-items: center;
            justify-content: space-between;
            font-size: 11.5px;
        }
        .phh-dp-hint {
            color: #64748b;
            font-style: italic;
        }
        .phh-dp-today-btn {
            color: #2563eb;
            font-weight: 600;
            cursor: pointer;
            background: none;
            border: none;
            padding: 0;
        }
        .phh-dp-today-btn:hover {
            text-decoration: underline;
        }
        .phh-status-select {
            height: 40px;
            padding: 0 38px 0 16px;
            border: 1px solid #d1d5db;
            border-radius: 9999px;
            background-color: #ffffff;
            font-size: 13.5px;
            color: #374151;
            outline: none;
            cursor: pointer;
            appearance: none;
            -webkit-appearance: none;
            -moz-appearance: none;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 24 24' fill='%236b7280'%3E%3Cpath d='M7 10l5 5 5-5z'/%3E%3C/svg%3E");
            background-repeat: no-repeat;
            background-position: right 14px center;
            background-size: 14px;
            transition: border-color 0.2s, box-shadow 0.2s;
        }
        .phh-status-select:focus,
        .phh-status-select:hover {
            border-color: #2563eb;
        }
        .phh-btn-filter-main {
            height: 40px;
            padding: 0 20px;
            background: #2563eb;
            color: #ffffff !important;
            border: none;
            border-radius: 9999px;
            font-size: 13.5px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            cursor: pointer;
            transition: background-color 0.2s;
        }
        .phh-btn-filter-main:hover {
            background: #1d4ed8;
        }
        .phh-btn-reset-main {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 40px;
            height: 40px;
            background: #ffffff;
            border: 1px solid #d1d5db;
            border-radius: 10px;
            color: #374151 !important;
            text-decoration: none;
            transition: background-color 0.2s, border-color 0.2s;
        }
        .phh-btn-reset-main:hover {
            background: #f3f4f6;
            border-color: #9ca3af;
        }

        /* Bulk Action Bar */
        .phh-bulk-bar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            background: #f0f7ff;
            border: 1.5px solid #d0e3ff;
            border-radius: 12px;
            padding: 12px 18px;
            margin-bottom: 20px;
        }
        .phh-bulk-left {
            display: flex;
            align-items: center;
        }
        .phh-bulk-info-badge {
            display: flex;
            align-items: center;
            user-select: none;
        }
        .phh-checkbox {
            width: 18px;
            height: 18px;
            accent-color: #2563eb;
            cursor: pointer;
            border-radius: 4px;
        }
        .phh-bulk-count-text {
            font-size: 14px;
            font-weight: 700;
            color: #1e293b;
            line-height: 1.2;
        }
        .phh-bulk-subtext {
            font-size: 11.5px;
            color: #64748b;
            margin-top: 2px;
        }
        .phh-bulk-right {
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .phh-btn-bulk-reset {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: #ffffff;
            border: 1px solid #cbd5e1;
            border-radius: 10px;
            padding: 8px 14px;
            font-size: 13px;
            font-weight: 600;
            color: #475569;
            cursor: pointer;
            transition: all 0.2s ease;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.05);
            line-height: 1;
            height: 38px;
        }
        .phh-btn-bulk-reset:hover {
            background: #f1f5f9;
            border-color: #94a3b8;
            color: #1e293b;
        }
        .phh-bulk-reset-icon {
            width: 15px;
            height: 15px;
            fill: #475569;
        }
        .phh-btn-bulk-archive {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: #ffffff;
            border: 1px solid #f97316;
            border-radius: 10px;
            padding: 8px 14px;
            font-size: 13px;
            font-weight: 600;
            color: #f97316;
            cursor: pointer;
            transition: all 0.2s ease;
            box-shadow: 0 1px 3px rgba(249, 115, 22, 0.08);
            line-height: 1;
            height: 38px;
        }
        .phh-btn-bulk-archive:hover {
            background: #fff7ed;
            border-color: #ea580c;
        }
        .phh-bulk-archive-icon {
            width: 15px;
            height: 15px;
            fill: #f97316;
        }
        .phh-btn-bulk-delete {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: #c34444;
            border: 1px solid #c34444;
            border-radius: 10px;
            padding: 8px 14px;
            font-size: 13px;
            font-weight: 600;
            color: #ffffff;
            cursor: pointer;
            transition: all 0.2s ease;
            box-shadow: 0 1px 3px rgba(195, 68, 68, 0.2);
            line-height: 1;
            height: 38px;
        }
        .phh-btn-bulk-delete:hover {
            background: #a83838;
            border-color: #a83838;
        }
        .phh-bulk-delete-icon {
            width: 15px;
            height: 15px;
            fill: #ffffff;
        }

        #berita-admin-table table {
            width: 100% !important;
            min-width: 820px !important;
        }
        #berita-admin-table th,
        #berita-admin-table td {
            text-align: center !important;
            vertical-align: middle !important;
        }
        #berita-admin-table th:nth-child(1), #berita-admin-table td:nth-child(1) { width: 40px; white-space: nowrap; text-align: center !important; }
        #berita-admin-table th:nth-child(2), #berita-admin-table td:nth-child(2) { width: 50px; white-space: nowrap; text-align: center !important; }
        #berita-admin-table th:nth-child(3), #berita-admin-table td:nth-child(3) { min-width: 220px; max-width: 320px; word-break: break-word; white-space: normal; line-height: 1.5; padding: 12px 16px; text-align: center !important; }
        #berita-admin-table th:nth-child(4), #berita-admin-table td:nth-child(4) { width: 140px; white-space: nowrap; text-align: center !important; }
        #berita-admin-table th:nth-child(5), #berita-admin-table td:nth-child(5) { width: 140px; white-space: nowrap; text-align: center !important; }
        #berita-admin-table th:nth-child(6), #berita-admin-table td:nth-child(6) { width: 90px; white-space: nowrap; text-align: center !important; }
        #berita-admin-table th:nth-child(7), #berita-admin-table td:nth-child(7) { width: 110px; white-space: nowrap; text-align: center !important; }
        #berita-admin-table th:nth-child(8), #berita-admin-table td:nth-child(8) { width: 100px; white-space: nowrap; text-align: center !important; }
        #berita-admin-table td.table-actions {
            display: table-cell !important;
            vertical-align: middle !important;
            text-align: center !important;
        }
        .phh-action-btns-wrap {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            vertical-align: middle;
        }
        .hsp-badge {
            font-size: 11px !important;
            font-weight: 600 !important;
            padding: 4px 10px !important;
            border-radius: 9999px !important;
            letter-spacing: 0.3px !important;
            display: inline-block !important;
        }
        </style>

        <!-- Toolbar Filter -->
        <div class="request-table-toolbar">
            <form method="get" class="phh-filter-form" id="berita-admin-filter-form" action="<?php echo BASE_PATH; ?>/dashboard/berita#berita-admin-table">
                <input type="text" name="aq" id="berita-admin-search" value="<?php echo htmlspecialchars($adminSearch, ENT_QUOTES, "UTF-8"); ?>" placeholder="Cari judul atau penulis..." class="phh-search-input">

                <div class="phh-date-range-container" id="brt-date-range-wrap">
                    <svg class="phh-cal-icon" viewBox="0 0 24 24"><path d="M19 4h-1V2h-2v2H8V2H6v2H5c-1.11 0-1.99.9-1.99 2L3 20c0 1.1.89 2 2 2h14c1.1 0 2-.9 2-2V6c0-1.1-.9-2-2-2zm0 16H5V10h14v10zm0-12H5V6h14v2z"/></svg>
                    <input type="text" id="brt-date-range-display" class="phh-date-range-input" placeholder="dd/mm/yyyy → dd/mm/yyyy">
                    <input type="hidden" name="atgl_mulai" id="berita-admin-tgl-mulai" value="<?php echo htmlspecialchars($adminTglMulai, ENT_QUOTES, "UTF-8"); ?>">
                    <input type="hidden" name="atgl_selesai" id="berita-admin-tgl-selesai" value="<?php echo htmlspecialchars($adminTglSelesai, ENT_QUOTES, "UTF-8"); ?>">
                    <button type="button" id="brt-clear-date-btn" title="Hapus Tanggal" class="phh-clear-date-btn <?php echo ($adminTglMulai !== "" || $adminTglSelesai !== "") ? 'visible' : ''; ?>">&times;</button>
                    
                    <div class="phh-datepicker-popover" id="brt-dp-popover">
                        <div class="phh-dp-header">
                            <button type="button" class="phh-dp-nav-btn" id="brt-dp-prev">&lsaquo;</button>
                            <div class="phh-dp-month-title" id="brt-dp-title">
                                <select id="brt-dp-month-select" class="phh-dp-select" aria-label="Pilih Bulan"></select>
                                <select id="brt-dp-year-select" class="phh-dp-select" aria-label="Pilih Tahun"></select>
                            </div>
                            <button type="button" class="phh-dp-nav-btn" id="brt-dp-next">&rsaquo;</button>
                        </div>
                        <div class="phh-dp-weekdays">
                            <div>Min</div><div>Sen</div><div>Sel</div><div>Rab</div><div>Kam</div><div>Jum</div><div>Sab</div>
                        </div>
                        <div class="phh-dp-days" id="brt-dp-days-grid"></div>
                        <div class="phh-dp-footer">
                            <span class="phh-dp-hint" id="brt-dp-hint">Pilih rentang tanggal</span>
                            <button type="button" class="phh-dp-today-btn" id="brt-dp-today">Hari Ini</button>
                        </div>
                    </div>
                </div>

                <select name="astatus" id="berita-admin-status" class="phh-status-select">
                    <option value="semua" <?php echo $adminStatus === "semua" ? "selected" : ""; ?>>Semua Status</option>
                    <option value="Publish" <?php echo $adminStatus === "Publish" ? "selected" : ""; ?>>Publish</option>
                    <option value="Draft" <?php echo $adminStatus === "Draft" ? "selected" : ""; ?>>Draft</option>
                    <option value="Terjadwal" <?php echo $adminStatus === "Terjadwal" ? "selected" : ""; ?>>Terjadwal</option>
                    <option value="Arsip" <?php echo $adminStatus === "Arsip" ? "selected" : ""; ?>>Arsip</option>
                </select>

                <div class="dashboard-filter-actions">
                <button type="submit" class="btn phh-btn-filter-main">
                    <svg viewBox="0 0 24 24" style="width: 15px; height: 15px; fill: currentColor;"><path d="M10 18h4v-2h-4v2zM3 6v2h18V6H3zm3 7h12v-2H6v2z"/></svg>
                    Filter
                </button>

                <a href="<?php echo BASE_PATH; ?>/dashboard/berita#berita-admin-table" class="btn phh-btn-reset-main" id="berita-admin-reset" title="Refresh / Reset Filter" aria-label="Reset Filter">
                    <svg viewBox="0 0 24 24" style="width: 16px; height: 16px; fill: currentColor;"><path d="M17.65 6.35A7.958 7.958 0 0 0 12 4c-4.42 0-7.99 3.58-7.99 8s3.57 8 7.99 8c3.73 0 6.84-2.55 7.73-6h-2.08A5.99 5.99 0 0 1 12 18c-3.31 0-6-2.69-6-6s2.69-6 6-6c1.66 0 3.14.69 4.22 1.78L13 11h7V4l-2.35 2.35z"/></svg>
                </a>
                </div>
            </form>
        </div>

        <!-- Bulk Action Toolbar Bar -->
        <div class="phh-bulk-bar" id="berita-bulk-bar">
            <div class="phh-bulk-left">
                <div class="phh-bulk-info-badge">
                    <div>
                        <div class="phh-bulk-count-text" id="berita-bulk-count-text">0 data dipilih</div>
                        <div class="phh-bulk-subtext">Pilih beberapa data untuk melakukan aksi massal.</div>
                    </div>
                </div>
            </div>

            <div class="phh-bulk-right">
                <button type="button" class="phh-btn-bulk-reset" id="berita-bulk-reset-btn">
                    <svg viewBox="0 0 24 24" class="phh-bulk-reset-icon"><path d="M17.65 6.35A7.958 7.958 0 0 0 12 4c-4.42 0-7.99 3.58-7.99 8s3.57 8 7.99 8c3.73 0 6.84-2.55 7.73-6h-2.08A5.99 5.99 0 0 1 12 18c-3.31 0-6-2.69-6-6s2.69-6 6-6c1.66 0 3.14.69 4.22 1.78L13 11h7V4l-2.35 2.35z"/></svg>
                    <span>Reset</span>
                </button>

                <button type="button" class="phh-btn-bulk-archive" id="berita-bulk-opt-archive" data-action="bulk_archive">
                    <svg viewBox="0 0 24 24" class="phh-bulk-archive-icon"><path d="M20.54 5.23l-1.39-1.68C18.88 3.21 18.47 3 18 3H6c-.47 0-.88.21-1.16.55L3.46 5.23C3.17 5.57 3 6.02 3 6.5V19c0 1.1.9 2 2 2h14c1.1 0 2-.9 2-2V6.5c0-.48-.17-.93-.46-1.27zM12 17.5L6.5 12H10v-2h4v2h3.5L12 17.5zM5.12 5l.81-1h12.14l.81 1H5.12z"/></svg>
                    <span>Arsipkan</span>
                </button>

                <?php if ($_SESSION['role'] === 'admin'): ?>
                <button type="button" class="phh-btn-bulk-delete" id="berita-bulk-opt-delete" data-action="bulk_delete">
                    <svg viewBox="0 0 24 24" class="phh-bulk-delete-icon"><path d="M6 19c0 1.1.9 2 2 2h8c1.1 0 2-.9 2-2V7H6v12zM19 4h-3.5l-1-1h-5l-1 1H5v2h14V4z"/></svg>
                    <span>Hapus</span>
                </button>
                <?php endif; ?>
            </div>
        </div>

        <!-- Form tersembunyi untuk submit Bulk Action -->
        <form id="berita-bulk-form" method="post" action="<?php echo BASE_PATH; ?>/dashboard/berita">
            <input type="hidden" name="action" id="berita-bulk-action-input" value="">
            <div id="berita-bulk-ids-holder"></div>
            <?php echo csrf_field(); ?>
        </form>

        <div class="request-table-scroll">
            <table class="request-table dashboard-admin-table">
                <thead>
                    <tr>
                        <th style="width: 40px; text-align: center;"><input type="checkbox" id="berita-header-check" class="phh-checkbox" title="Pilih semua data (semua halaman)" aria-label="Pilih semua data di semua halaman"></th>
                        <th style="text-align: center;">No</th>
                        <th style="text-align: center;">Judul</th>
                        <th style="text-align: center;">Tanggal Upload</th>
                        <th style="text-align: center;">Penulis</th>
                        <th style="text-align: center;">File</th>
                        <th style="text-align: center;">Status</th>
                        <th style="text-align: center;">Aksi</th>
                    </tr>
                </thead>
                <tbody id="berita-admin-tbody"><?php echo renderAdminRows($adminItems, $adminOffset); ?></tbody>
            </table>
        </div>
        <div id="berita-admin-pagination"><?php echo renderAdminPagination($adminPages, $adminPage, $adminSearch, $adminTglMulai, $adminTglSelesai, $adminStatus); ?></div>
    </section>
</section>

<!-- Modal Create -->
<div class="modal" id="modal-create-berita" aria-hidden="true">
    <div class="modal-backdrop" data-modal-close></div>
    <div class="modal-dialog" role="dialog" aria-modal="true" aria-label="Tambah Berita">
        <div class="modal-header">
            <h3>Tambah Data Berita</h3>
            <button type="button" class="modal-close" data-modal-close aria-label="Tutup">&times;</button>
        </div>
        <form method="post" enctype="multipart/form-data" class="modal-body form-grid" action="<?php echo BASE_PATH; ?>/dashboard/berita">
            <input type="hidden" name="action" value="create">
            <label class="form-field"><span>Judul *</span><input type="text" name="judul" required></label>
            <label class="form-field"><span>Penulis *</span><input type="text" name="penulis" required></label>
            <label class="form-field"><span>Tanggal Upload *</span><input type="date" name="tanggal_upload" value="<?php echo htmlspecialchars(date("Y-m-d"), ENT_QUOTES, "UTF-8"); ?>" required></label>
            <div class="form-field full">
                <span>Upload Gambar / Foto *</span>
                <div class="berita-create-upload-list" data-berita-create-upload-list>
                    <div class="berita-create-upload-row" draggable="true" style="display:flex; align-items:center; gap:8px; margin-top:8px; cursor:grab;">
                        <span class="berita-create-upload-handle" aria-hidden="true" style="font-size:18px; color:#64748b;">&#9776;</span>
                        <input type="file" name="gambar[]" accept="image/jpeg,image/png,image/webp" required style="flex:1;">
                        <button type="button" class="icon-btn danger berita-create-remove-upload" aria-label="Hapus gambar" hidden>
                            <svg viewBox="0 0 24 24"><path d="M6 7h12l-1 14H7L6 7zm3-3h6l1 2H8l1-2z"/></svg>
                        </button>
                    </div>
                </div>
                <button type="button" class="btn" data-berita-create-add-upload style="margin-top:10px;">+ Tambah Gambar</button>
            </div>
            <label class="form-field full"><span>Deskripsi *</span><textarea name="deskripsi" rows="4" required></textarea></label>
            <div class="form-actions full" style="grid-column: span 2; display: flex; justify-content: center; gap: 12px; margin-top: 12px; width: 100%;">
                <button type="submit" name="submit_type" value="draft" class="btn">Simpan Draft</button>
                <button type="submit" name="submit_type" value="publish" class="btn btn-primary">Publish</button>
            </div>
            <?php echo csrf_field(); ?>
        </form>
    </div>
</div>

<!-- Modals View & Edit -->
<?php foreach ($adminItems as $item): ?>
    <?php
    $id = (int) ($item["id"] ?? 0);
    $galleryImages = parseBeritaImagePaths((string) ($item["gambar"] ?? ""));
    $newsImg = getPrimaryBeritaImage((string) ($item["gambar"] ?? ""));
    if ($newsImg !== "" && strpos($newsImg, 'http') === false) {
        $newsImg = BASE_PATH . "/" . ltrim($newsImg, '/');
    }
    foreach ($galleryImages as $idx => $imgPath) {
        if ($imgPath !== "" && strpos($imgPath, 'http') === false) {
            $galleryImages[$idx] = BASE_PATH . "/" . ltrim($imgPath, '/');
        }
    }
    ?>
    <div class="modal" id="modal-view-<?php echo $id; ?>" aria-hidden="true">
        <div class="modal-backdrop" data-modal-close></div>
        <div class="modal-dialog" role="dialog" aria-modal="true" aria-label="Detail Berita">
            <div class="modal-header">
                <h3>Detail Berita</h3>
                <button type="button" class="modal-close" data-modal-close aria-label="Tutup">&times;</button>
            </div>
            <div class="modal-body request-detail">
                <p><strong>Judul:</strong> <?php echo htmlspecialchars((string) ($item["judul"] ?? ""), ENT_QUOTES, "UTF-8"); ?></p>
                <p><strong>Penulis:</strong> <?php echo htmlspecialchars((string) ($item["penulis"] ?? ""), ENT_QUOTES, "UTF-8"); ?></p>
                <p><strong>Tanggal Upload:</strong> <?php echo htmlspecialchars((string) ($item["tanggal_upload"] ?? ""), ENT_QUOTES, "UTF-8"); ?></p>
                <p><strong>Status:</strong> <?php echo htmlspecialchars((string) ($item["status"] ?? ""), ENT_QUOTES, "UTF-8"); ?></p>

                <?php if (!empty($galleryImages)): ?>
                    <div style="margin: 14px 0 10px;">
                        <?php foreach ($galleryImages as $gimg): ?>
                            <p><img src="<?php echo htmlspecialchars($gimg, ENT_QUOTES, "UTF-8"); ?>" alt="Gambar berita" class="berita-view-image" style="max-width:100%; height:auto; border-radius:6px;"></p>
                        <?php endforeach; ?>
                    </div>
                <?php elseif (!empty($newsImg)): ?>
                    <p><img src="<?php echo htmlspecialchars($newsImg, ENT_QUOTES, "UTF-8"); ?>" alt="Gambar berita" class="berita-view-image" style="max-width:100%; height:auto; border-radius:6px;"></p>
                <?php endif; ?>

                <p><strong>Deskripsi:</strong><br><?php echo nl2br(htmlspecialchars((string) ($item["deskripsi"] ?? ""), ENT_QUOTES, "UTF-8")); ?></p>
            </div>
        </div>
    </div>

    <div class="modal" id="modal-edit-<?php echo $id; ?>" aria-hidden="true">
        <div class="modal-backdrop" data-modal-close></div>
        <div class="modal-dialog" role="dialog" aria-modal="true" aria-label="Edit Berita">
            <div class="modal-header">
                <h3>Edit Berita</h3>
                <button type="button" class="modal-close" data-modal-close aria-label="Tutup">&times;</button>
            </div>
            <form method="post" enctype="multipart/form-data" class="modal-body form-grid" action="<?php echo BASE_PATH; ?>/dashboard/berita">
                <input type="hidden" name="action" value="edit">
                <input type="hidden" name="id" value="<?php echo $id; ?>">
                <label class="form-field"><span>Judul *</span><input type="text" name="judul" value="<?php echo htmlspecialchars((string) ($item["judul"] ?? ""), ENT_QUOTES, "UTF-8"); ?>" required></label>
                <label class="form-field"><span>Penulis *</span><input type="text" name="penulis" value="<?php echo htmlspecialchars((string) ($item["penulis"] ?? ""), ENT_QUOTES, "UTF-8"); ?>" required></label>
                <label class="form-field"><span>Tanggal Upload *</span><input type="date" name="tanggal_upload" value="<?php echo htmlspecialchars((string) ($item["tanggal_upload"] ?? date("Y-m-d")), ENT_QUOTES, "UTF-8"); ?>" required></label>
                <label class="form-field"><span>Status</span>
                    <select name="status" required>
                        <?php
                        $currentStatus = (string) ($item["status"] ?? "Draft");
                        $selectedStatus = in_array($currentStatus, ["Publish", "Draft", "Arsip"], true) ? $currentStatus : "Publish";
                        ?>
                        <option value="Publish" <?php echo $selectedStatus === "Publish" ? "selected" : "" ?>>Publish</option>
                        <option value="Draft" <?php echo $selectedStatus === "Draft" ? "selected" : "" ?>>Draft</option>
                        <option value="Arsip" <?php echo $selectedStatus === "Arsip" ? "selected" : "" ?>>Arsip</option>
                    </select>
                </label>
                <div class="form-field full">
                    <span>Gambar Saat Ini</span>
                    <?php if (!empty($galleryImages)): ?>
                        <div style="display:flex; gap:10px; flex-wrap:wrap; margin-top:10px;">
                            <?php foreach ($galleryImages as $imgIndex => $gimg): ?>
                                <div class="berita-existing-image" draggable="true" style="position:relative; display:inline-block; cursor:grab;">
                                    <img src="<?php echo htmlspecialchars($gimg, ENT_QUOTES, "UTF-8"); ?>" alt="Gambar berita" style="width:100px; height:75px; object-fit:cover; border-radius:4px; border:1px solid #ccc;">
                                    <input type="hidden" name="keep_gambar[]" value="<?php echo htmlspecialchars(parseBeritaImagePaths((string) ($item["gambar"] ?? ""))[$imgIndex] ?? "", ENT_QUOTES, "UTF-8"); ?>">
                                    <button type="button" class="icon-btn danger berita-remove-existing" aria-label="Hapus gambar" style="position:absolute; top:-5px; right:-5px; padding:2px; border-radius:50%; font-size:10px;">
                                        <svg viewBox="0 0 24 24" style="width:14px; height:14px;"><path d="M6 7h12l-1 14H7L6 7zm3-3h6l1 2H8l1-2z"/></svg>
                                    </button>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <p>Belum ada gambar.</p>
                    <?php endif; ?>
                </div>
                <label class="form-field full"><span>Tambah Gambar Baru (bisa lebih dari satu)</span><input type="file" name="gambar[]" accept="image/jpeg,image/png,image/webp" multiple></label>
                <label class="form-field full"><span>Deskripsi *</span><textarea name="deskripsi" rows="4" required><?php echo htmlspecialchars((string) ($item["deskripsi"] ?? ""), ENT_QUOTES, "UTF-8"); ?></textarea></label>
                <div class="form-actions full" style="grid-column: span 2; display: flex; justify-content: center; gap: 12px; margin-top: 12px; width: 100%;">
                    <button type="button" class="btn" data-modal-close>Batal</button>
                    <button type="submit" class="btn btn-primary">Simpan</button>
                </div>
                <?php echo csrf_field(); ?>
            </form>
        </div>
    </div>
<?php endforeach; ?>

<script>
document.addEventListener("DOMContentLoaded", function () {
    const form = document.getElementById("berita-admin-filter-form");
    const tableWrap = document.getElementById("berita-admin-table");
    const tbodyEl = document.getElementById("berita-admin-tbody");
    const paginationEl = document.getElementById("berita-admin-pagination");
    const searchEl = document.getElementById("berita-admin-search");
    const tglMulaiEl = document.getElementById("berita-admin-tgl-mulai");
    const tglSelesaiEl = document.getElementById("berita-admin-tgl-selesai");
    const statusEl = document.getElementById("berita-admin-status");
    const resetBtn = document.getElementById("berita-admin-reset");

    if (form && tbodyEl && paginationEl) {
        let activeController = null;

        function setLoading(flag) {
            if (!tableWrap) return;
            tableWrap.style.transition = "opacity .18s ease";
            tableWrap.style.opacity = flag ? "0.65" : "1";
        }

        async function loadAdminData(page = 1) {
            const params = new URLSearchParams();
            params.set("ajax_admin", "1");
            params.set("aq", searchEl ? searchEl.value.trim() : "");
            params.set("atgl_mulai", tglMulaiEl ? tglMulaiEl.value : "");
            params.set("atgl_selesai", tglSelesaiEl ? tglSelesaiEl.value : "");
            params.set("astatus", statusEl ? statusEl.value : "semua");
            params.set("apage", String(page));

            if (activeController) activeController.abort();
            activeController = new AbortController();
            setLoading(true);
            try {
                const response = await fetch("<?php echo BASE_PATH; ?>/dashboard/berita?" + params.toString(), {
                    method: "GET",
                    headers: { "X-Requested-With": "XMLHttpRequest" },
                    signal: activeController.signal
                });
                if (!response.ok) throw new Error("Gagal memuat data berita.");
                const data = await response.json();
                tbodyEl.innerHTML = data.rowsHtml || "";
                allMatchingIds = data.allIds || [];
                // Data yang tidak lagi cocok dengan filter dibuang agar tidak ikut diproses
                const stillMatching = new Set(allMatchingIds);
                selectedBulkIds.forEach(function (id) { if (!stillMatching.has(id)) selectedBulkIds.delete(id); });
                updateBeritaBulkUI();
                paginationEl.innerHTML = data.paginationHtml || "";
                if (typeof updateBeritaBulkUI === "function") {
                    updateBeritaBulkUI();
                }

                const urlParams = new URLSearchParams();
                if (searchEl && searchEl.value.trim() !== "") urlParams.set("aq", searchEl.value.trim());
                if (tglMulaiEl && tglMulaiEl.value !== "") urlParams.set("atgl_mulai", tglMulaiEl.value);
                if (tglSelesaiEl && tglSelesaiEl.value !== "") urlParams.set("atgl_selesai", tglSelesaiEl.value);
                if (statusEl && statusEl.value !== "semua") urlParams.set("astatus", statusEl.value);
                if (page > 1) urlParams.set("apage", String(page));
                window.history.replaceState({}, "", "<?php echo BASE_PATH; ?>/dashboard/berita" + (urlParams.toString() ? "?" + urlParams.toString() : "") + "#berita-admin-table");
            } catch (err) {
                if (err.name !== "AbortError") console.error(err);
            } finally {
                setLoading(false);
            }
        }

        if (searchEl) {
            searchEl.addEventListener("input", function () {
                const urlParams = new URLSearchParams();
                if (searchEl.value.trim() !== "") urlParams.set("aq", searchEl.value.trim());
                if (tglMulaiEl && tglMulaiEl.value !== "") urlParams.set("atgl_mulai", tglMulaiEl.value);
                if (tglSelesaiEl && tglSelesaiEl.value !== "") urlParams.set("atgl_selesai", tglSelesaiEl.value);
                if (statusEl && statusEl.value !== "semua") urlParams.set("astatus", statusEl.value);
                window.history.replaceState({}, "", "<?php echo BASE_PATH; ?>/dashboard/berita" + (urlParams.toString() ? "?" + urlParams.toString() : "") + "#berita-admin-table");
            });
        }
        if (statusEl) {
            statusEl.addEventListener("change", function () {
                const urlParams = new URLSearchParams();
                if (searchEl && searchEl.value.trim() !== "") urlParams.set("aq", searchEl.value.trim());
                if (tglMulaiEl && tglMulaiEl.value !== "") urlParams.set("atgl_mulai", tglMulaiEl.value);
                if (tglSelesaiEl && tglSelesaiEl.value !== "") urlParams.set("atgl_selesai", tglSelesaiEl.value);
                if (statusEl.value !== "semua") urlParams.set("astatus", statusEl.value);
                window.history.replaceState({}, "", "<?php echo BASE_PATH; ?>/dashboard/berita" + (urlParams.toString() ? "?" + urlParams.toString() : "") + "#berita-admin-table");
            });
        }
        if (resetBtn) {
            resetBtn.addEventListener("click", function (event) {
                event.preventDefault();
                if (searchEl) searchEl.value = "";
                if (tglMulaiEl) tglMulaiEl.value = "";
                if (tglSelesaiEl) tglSelesaiEl.value = "";
                if (statusEl) statusEl.value = "semua";
                const clearDateBtn = document.getElementById("brt-clear-date-btn");
                if (clearDateBtn) clearDateBtn.click();
                window.history.replaceState({}, "", "<?php echo BASE_PATH; ?>/dashboard/berita#berita-admin-table");
                loadAdminData(1);
            });
        }

        form.addEventListener("submit", function (event) {
            event.preventDefault();
            loadAdminData(1);
        });

        paginationEl.addEventListener("click", function (event) {
            const target = event.target;
            if (!(target instanceof HTMLElement)) return;
            const link = target.closest("a");
            if (!link) return;
            event.preventDefault();
            try {
                const pageFromQuery = new URL(link.href, window.location.href).searchParams.get("apage");
                const page = Number(pageFromQuery);
                if (!Number.isInteger(page) || page < 1) {
                    window.location.assign(link.href);
                    return;
                }
                loadAdminData(page);
            } catch (err) {
                console.error("Gagal membaca halaman tujuan berita.", err);
                window.location.assign(link.href);
            }
        });
    }

    // Bulk Action Controller Logic (Persistent Selection Across AJAX Filter & Pagination)
    const headerCheck = document.getElementById("berita-header-check");
    const countText = document.getElementById("berita-bulk-count-text");
    const bulkResetBtn = document.getElementById("berita-bulk-reset-btn");
    const bulkForm = document.getElementById("berita-bulk-form");
    const bulkActionInput = document.getElementById("berita-bulk-action-input");
    const idsHolder = document.getElementById("berita-bulk-ids-holder");

    const selectedBulkIds = new Set();
    let allMatchingIds = <?php echo json_encode($allIds); ?>;

    function updateBeritaBulkUI() {
        const visibleChecks = Array.from(document.querySelectorAll(".brt-item-check"));

        visibleChecks.forEach(function (ch) {
            ch.checked = selectedBulkIds.has(String(ch.value));
        });

        const totalCount = selectedBulkIds.size;
        if (countText) {
            countText.textContent = totalCount + " dari " + allMatchingIds.length + " data dipilih";
        }

        if (headerCheck) {
            const isAll = allMatchingIds.length > 0 && allMatchingIds.every(function (id) { return selectedBulkIds.has(id); });
            headerCheck.checked = isAll;
            headerCheck.indeterminate = !isAll && selectedBulkIds.size > 0;
        }
    }

    function toggleAll(checked) {
        allMatchingIds.forEach(function (id) { if (checked) selectedBulkIds.add(id); else selectedBulkIds.delete(id); });
        updateBeritaBulkUI();
    }

    function resetBulkSelection() {
        selectedBulkIds.clear();
        updateBeritaBulkUI();
    }
    window.resetBeritaBulkSelection = resetBulkSelection;
    window.updateBeritaBulkUI = updateBeritaBulkUI;

    if (headerCheck) {
        headerCheck.addEventListener("change", function () {
            toggleAll(headerCheck.checked);
        });
    }

    if (bulkResetBtn) {
        bulkResetBtn.addEventListener("click", function () {
            resetBulkSelection();
        });
    }

    document.addEventListener("change", function (e) {
        if (e.target && e.target.classList.contains("brt-item-check")) {
            const val = String(e.target.value);
            if (e.target.checked) {
                selectedBulkIds.add(val);
            } else {
                selectedBulkIds.delete(val);
            }
            updateBeritaBulkUI();
        }
    });

    document.querySelectorAll("#berita-bulk-bar button[data-action]").forEach(function (itemBtn) {
        itemBtn.addEventListener("click", function () {
            const action = itemBtn.getAttribute("data-action");
            if (selectedBulkIds.size === 0) {
                alert("Silakan pilih minimal satu data terlebih dahulu.");
                return;
            }

            const count = selectedBulkIds.size;
            let confirmMsg = "";
            if (action === "bulk_archive") {
                confirmMsg = "Yakin ingin mengarsipkan " + count + " berita yang dipilih?";
            } else if (action === "bulk_delete") {
                confirmMsg = "Yakin ingin menghapus " + count + " berita yang dipilih?";
            }

            if (confirmMsg && !(action === "bulk_delete" ? (prompt(confirmMsg + " Ketik HAPUS untuk melanjutkan.") || "").trim().toUpperCase() === "HAPUS" : confirm(confirmMsg))) {
                return;
            }

            if (bulkActionInput && idsHolder && bulkForm) {
                bulkActionInput.value = action;
                idsHolder.innerHTML = "";
                const input = document.createElement("input");
                input.type = "hidden";
                input.name = "ids_csv";
                input.value = Array.from(selectedBulkIds).join(",");
                idsHolder.appendChild(input);
                bulkForm.submit();
            }
        });
    });

    // Custom Single-Calendar Range Datepicker Logic
    (function () {
        const wrapEl = document.getElementById("brt-date-range-wrap");
        const displayEl = document.getElementById("brt-date-range-display");
        const tglMulaiInputEl = document.getElementById("berita-admin-tgl-mulai");
        const tglSelesaiInputEl = document.getElementById("berita-admin-tgl-selesai");
        const clearBtn = document.getElementById("brt-clear-date-btn");
        const popover = document.getElementById("brt-dp-popover");
        const titleEl = document.getElementById("brt-dp-title");
        const monthSelect = document.getElementById("brt-dp-month-select");
        const yearSelect = document.getElementById("brt-dp-year-select");
        const daysGrid = document.getElementById("brt-dp-days-grid");
        const prevBtn = document.getElementById("brt-dp-prev");
        const nextBtn = document.getElementById("brt-dp-next");
        const todayBtn = document.getElementById("brt-dp-today");
        const hintEl = document.getElementById("brt-dp-hint");

        if (!wrapEl || !displayEl || !tglMulaiInputEl || !tglSelesaiInputEl) return;

        const monthNames = [
            "Januari", "Februari", "Maret", "April", "Mei", "Juni",
            "Juli", "Agustus", "September", "Oktober", "November", "Desember"
        ];

        let startDateStr = tglMulaiInputEl.value || "";
        let endDateStr = tglSelesaiInputEl.value || "";
        let selectingState = false;

        let viewYear = new Date().getFullYear();
        let viewMonth = new Date().getMonth();

        if (startDateStr && /^\d{4}-\d{2}-\d{2}$/.test(startDateStr)) {
            const parts = startDateStr.split("-");
            viewYear = parseInt(parts[0], 10);
            viewMonth = parseInt(parts[1], 10) - 1;
        }

        function populateMonthYearDropdowns() {
            if (monthSelect && monthSelect.options.length === 0) {
                monthNames.forEach(function (m, idx) {
                    const opt = document.createElement("option");
                    opt.value = String(idx);
                    opt.textContent = m;
                    monthSelect.appendChild(opt);
                });
            }

            if (yearSelect) {
                const currentYear = new Date().getFullYear();
                const minYear = Math.min(2015, viewYear - 5);
                const maxYear = Math.max(currentYear + 10, viewYear + 5);

                const existingOpts = Array.from(yearSelect.options).map(o => parseInt(o.value, 10));
                if (existingOpts.length === 0 || !existingOpts.includes(minYear) || !existingOpts.includes(maxYear)) {
                    yearSelect.innerHTML = "";
                    for (let y = minYear; y <= maxYear; y++) {
                        const opt = document.createElement("option");
                        opt.value = String(y);
                        opt.textContent = String(y);
                        yearSelect.appendChild(opt);
                    }
                }
            }
        }

        if (monthSelect) {
            monthSelect.addEventListener("change", function (e) {
                e.stopPropagation();
                viewMonth = parseInt(monthSelect.value, 10);
                renderCalendar();
            });
            monthSelect.addEventListener("click", function (e) {
                e.stopPropagation();
            });
        }

        if (yearSelect) {
            yearSelect.addEventListener("change", function (e) {
                e.stopPropagation();
                viewYear = parseInt(yearSelect.value, 10);
                renderCalendar();
            });
            yearSelect.addEventListener("click", function (e) {
                e.stopPropagation();
            });
        }

        function formatDisplayDate(ymdStr) {
            if (!ymdStr || !/^\d{4}-\d{2}-\d{2}$/.test(ymdStr)) return "";
            const [y, m, d] = ymdStr.split("-");
            return `${d}/${m}/${y}`;
        }

        function updateRangeDisplay() {
            const startFmt = formatDisplayDate(startDateStr);
            const endFmt = formatDisplayDate(endDateStr);
            if (startFmt && endFmt) {
                displayEl.value = `${startFmt}  →  ${endFmt}`;
                if (clearBtn) clearBtn.classList.add("visible");
            } else if (startFmt) {
                displayEl.value = `${startFmt}  →  ${startFmt}`;
                if (clearBtn) clearBtn.classList.add("visible");
            } else {
                displayEl.value = "";
                if (clearBtn) clearBtn.classList.remove("visible");
            }
        }

        updateRangeDisplay();

        function renderCalendar() {
            if (!daysGrid) return;
            populateMonthYearDropdowns();
            if (monthSelect) monthSelect.value = String(viewMonth);
            if (yearSelect) yearSelect.value = String(viewYear);

            daysGrid.innerHTML = "";

            const firstDay = new Date(viewYear, viewMonth, 1).getDay();
            const daysInMonth = new Date(viewYear, viewMonth + 1, 0).getDate();

            for (let i = 0; i < firstDay; i++) {
                const emptyCell = document.createElement("div");
                emptyCell.className = "phh-dp-day empty";
                daysGrid.appendChild(emptyCell);
            }

            for (let d = 1; d <= daysInMonth; d++) {
                const mStr = String(viewMonth + 1).padStart(2, '0');
                const dStr = String(d).padStart(2, '0');
                const curYmd = `${viewYear}-${mStr}-${dStr}`;

                const dayCell = document.createElement("div");
                dayCell.className = "phh-dp-day";
                dayCell.textContent = String(d);
                dayCell.dataset.ymd = curYmd;

                if (startDateStr && curYmd === startDateStr) {
                    dayCell.classList.add("start-range");
                }
                if (endDateStr && curYmd === endDateStr) {
                    dayCell.classList.add("end-range");
                }
                if (startDateStr && endDateStr && curYmd > startDateStr && curYmd < endDateStr) {
                    dayCell.classList.add("in-range");
                }

                dayCell.addEventListener("click", function (e) {
                    e.stopPropagation();
                    if (!selectingState) {
                        startDateStr = curYmd;
                        endDateStr = "";
                        selectingState = true;
                        if (hintEl) hintEl.textContent = "Pilih tanggal akhir (atau klik lagi)";
                        updateRangeDisplay();
                        renderCalendar();
                    } else {
                        if (curYmd < startDateStr) {
                            startDateStr = curYmd;
                            endDateStr = "";
                            selectingState = true;
                            if (hintEl) hintEl.textContent = "Pilih tanggal akhir (atau klik lagi)";
                        } else {
                            endDateStr = curYmd;
                            tglMulaiInputEl.value = startDateStr;
                            tglSelesaiInputEl.value = endDateStr;
                            selectingState = false;
                            if (hintEl) hintEl.textContent = "Pilih rentang tanggal";
                            updateRangeDisplay();
                            closePopover();
                        }
                        renderCalendar();
                    }
                });

                dayCell.addEventListener("mouseenter", function () {
                    if (selectingState && startDateStr && !endDateStr) {
                        const hoverYmd = curYmd;
                        daysGrid.querySelectorAll(".phh-dp-day[data-ymd]").forEach(function (cell) {
                            const y = cell.dataset.ymd;
                            if (y > startDateStr && y < hoverYmd) {
                                cell.classList.add("in-range");
                            } else if (y !== startDateStr && y !== endDateStr) {
                                cell.classList.remove("in-range");
                            }
                        });
                    }
                });

                daysGrid.appendChild(dayCell);
            }
        }

        function openPopover() {
            if (!popover) return;
            popover.classList.add("show");
            wrapEl.classList.add("active");
            renderCalendar();
        }

        function closePopover() {
            if (!popover) return;
            popover.classList.remove("show");
            wrapEl.classList.remove("active");
            if (selectingState && startDateStr && !endDateStr) {
                endDateStr = startDateStr;
                tglMulaiInputEl.value = startDateStr;
                tglSelesaiInputEl.value = endDateStr;
                selectingState = false;
                updateRangeDisplay();
            }
        }

        function parseSingleDate(str) {
            if (!str) return null;
            str = str.trim();
            let m = str.match(/^(\d{4})[-/.](\d{1,2})[-/.](\d{1,2})$/);
            if (m) {
                let y = parseInt(m[1], 10), mo = parseInt(m[2], 10), d = parseInt(m[3], 10);
                if (mo >= 1 && mo <= 12 && d >= 1 && d <= 31) {
                    return `${y}-${String(mo).padStart(2, '0')}-${String(d).padStart(2, '0')}`;
                }
            }
            m = str.match(/^(\d{1,2})[-/.](\d{1,2})[-/.](\d{4})$/);
            if (m) {
                let d = parseInt(m[1], 10), mo = parseInt(m[2], 10), y = parseInt(m[3], 10);
                if (mo >= 1 && mo <= 12 && d >= 1 && d <= 31) {
                    return `${y}-${String(mo).padStart(2, '0')}-${String(d).padStart(2, '0')}`;
                }
            }
            return null;
        }

        function parseRangeInput(val) {
            if (!val) return { start: "", end: "" };
            const parts = val.split(/\s*(?:→|->|s\/d|sampai|to|~|\s-\s|\s\s+)\s*/i);
            if (parts.length >= 2) {
                const start = parseSingleDate(parts[0]);
                const end = parseSingleDate(parts[1]);
                return { start: start || "", end: end || "" };
            } else if (parts.length === 1) {
                const start = parseSingleDate(parts[0]);
                return { start: start || "", end: "" };
            }
            return { start: "", end: "" };
        }

        displayEl.addEventListener("focus", function () {
            openPopover();
        });

        displayEl.addEventListener("click", function (e) {
            e.stopPropagation();
            if (!popover.classList.contains("show")) {
                openPopover();
            }
        });

        displayEl.addEventListener("input", function () {
            const val = displayEl.value;
            if (!val.trim()) {
                startDateStr = "";
                endDateStr = "";
                tglMulaiInputEl.value = "";
                tglSelesaiInputEl.value = "";
                if (clearBtn) clearBtn.classList.remove("visible");
                renderCalendar();
                return;
            }
            const parsed = parseRangeInput(val);
            if (parsed.start) {
                startDateStr = parsed.start;
                tglMulaiInputEl.value = parsed.start;
                const [y, m] = parsed.start.split("-");
                viewYear = parseInt(y, 10);
                viewMonth = parseInt(m, 10) - 1;
                if (clearBtn) clearBtn.classList.add("visible");
            }
            if (parsed.end) {
                endDateStr = parsed.end;
                tglSelesaiInputEl.value = parsed.end;
            }
            if (parsed.start || parsed.end) {
                renderCalendar();
            }
        });

        displayEl.addEventListener("blur", function () {
            setTimeout(function () {
                if (startDateStr || endDateStr) {
                    updateRangeDisplay();
                }
            }, 150);
        });

        wrapEl.addEventListener("click", function (e) {
            if (e.target.closest("#brt-clear-date-btn")) return;
            e.stopPropagation();
            if (!popover.classList.contains("show")) {
                openPopover();
            }
        });

        if (prevBtn) {
            prevBtn.addEventListener("click", function (e) {
                e.stopPropagation();
                viewMonth--;
                if (viewMonth < 0) {
                    viewMonth = 11;
                    viewYear--;
                }
                renderCalendar();
            });
        }

        if (nextBtn) {
            nextBtn.addEventListener("click", function (e) {
                e.stopPropagation();
                viewMonth++;
                if (viewMonth > 11) {
                    viewMonth = 0;
                    viewYear++;
                }
                renderCalendar();
            });
        }

        if (todayBtn) {
            todayBtn.addEventListener("click", function (e) {
                e.stopPropagation();
                const now = new Date();
                const mStr = String(now.getMonth() + 1).padStart(2, '0');
                const dStr = String(now.getDate()).padStart(2, '0');
                const todayYmd = `${now.getFullYear()}-${mStr}-${dStr}`;

                startDateStr = todayYmd;
                endDateStr = todayYmd;
                tglMulaiInputEl.value = todayYmd;
                tglSelesaiInputEl.value = todayYmd;
                selectingState = false;
                updateRangeDisplay();
                closePopover();
            });
        }

        if (clearBtn) {
            clearBtn.addEventListener("click", function (e) {
                e.stopPropagation();
                startDateStr = "";
                endDateStr = "";
                tglMulaiInputEl.value = "";
                tglSelesaiInputEl.value = "";
                selectingState = false;
                updateRangeDisplay();
                closePopover();
            });
        }

        document.addEventListener("click", function (e) {
            if (popover && !wrapEl.contains(e.target)) {
                closePopover();
            }
        });
    })();
});
</script>

<script>
document.addEventListener("click", function (event) {
    const removeButton = event.target.closest(".berita-remove-existing");
    if (!removeButton) return;
    const imageItem = removeButton.closest(".berita-existing-image");
    if (imageItem) imageItem.remove();
});
</script>

<script>
document.querySelectorAll(".berita-existing-image").forEach(function (imageItem) {
    imageItem.addEventListener("dragstart", function () {
        imageItem.classList.add("is-dragging");
    });
    imageItem.addEventListener("dragend", function () {
        imageItem.classList.remove("is-dragging");
    });
    imageItem.addEventListener("dragover", function (event) {
        event.preventDefault();
        const list = imageItem.parentElement;
        const draggingItem = list ? list.querySelector(".is-dragging") : null;
        if (!draggingItem || draggingItem === imageItem) return;
        const bounds = imageItem.getBoundingClientRect();
        const insertAfter = event.clientX > bounds.left + bounds.width / 2;
        list.insertBefore(draggingItem, insertAfter ? imageItem.nextSibling : imageItem);
    });
});
</script>

<script>
(function () {
    const list = document.querySelector("[data-berita-create-upload-list]");
    const addButton = document.querySelector("[data-berita-create-add-upload]");
    if (!list || !addButton) return;

    function refreshRows() {
        const rows = Array.from(list.querySelectorAll(".berita-create-upload-row"));
        rows.forEach(function (row, index) {
            const removeButton = row.querySelector(".berita-create-remove-upload");
            const input = row.querySelector('input[type="file"]');
            if (removeButton) removeButton.hidden = rows.length <= 1;
            if (input) input.required = index === 0;
        });
    }

    function makeSortable(row) {
        row.addEventListener("dragstart", function () {
            row.classList.add("is-dragging");
        });
        row.addEventListener("dragend", function () {
            row.classList.remove("is-dragging");
        });
        row.addEventListener("dragover", function (event) {
            event.preventDefault();
            const draggingRow = list.querySelector(".is-dragging");
            if (!draggingRow || draggingRow === row) return;
            const bounds = row.getBoundingClientRect();
            list.insertBefore(draggingRow, event.clientY > bounds.top + bounds.height / 2 ? row.nextSibling : row);
        });
    }

    addButton.addEventListener("click", function () {
        const row = list.querySelector(".berita-create-upload-row").cloneNode(true);
        const input = row.querySelector('input[type="file"]');
        if (input) {
            input.value = "";
            input.required = false;
        }
        list.appendChild(row);
        makeSortable(row);
        refreshRows();
    });

    list.addEventListener("click", function (event) {
        const removeButton = event.target.closest(".berita-create-remove-upload");
        if (!removeButton || list.children.length <= 1) return;
        removeButton.closest(".berita-create-upload-row").remove();
        refreshRows();
    });

    list.querySelectorAll(".berita-create-upload-row").forEach(makeSortable);
    refreshRows();
})();
</script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// 1. Proteksi login & role
if (!isset($_SESSION['user_id'])) {
    header("Location: " . BASE_PATH . "/auth/login");
    exit;
}

$allowedRoles = ['admin', 'forecaster'];
if (!in_array($_SESSION['role'], $allowedRoles)) {
    header("Location: " . BASE_PATH . "/dashboard?error=unauthorized");
    exit;
}

$pageTitle = "Kelola Prakicu Mingguan - Dashboard BMKG";
require_once __DIR__ . '/../../config/koneksi.php';
require_once __DIR__ . '/../../includes/csrf.php';

$uploadDirFs = __DIR__ . "/../../public/assets/uploads/prakicu-mingguan";
$uploadDirWeb = "assets/uploads/prakicu-mingguan";
$maxFileBytes = 20 * 1024 * 1024;

if (!is_dir($uploadDirFs)) {
    @mkdir($uploadDirFs, 0775, true);
}

$message = null;
$messageType = "info";
if (isset($_SESSION["flash_message"], $_SESSION["flash_type"])) {
    $message = (string) $_SESSION["flash_message"];
    $messageType = (string) $_SESSION["flash_type"];
    unset($_SESSION["flash_message"], $_SESSION["flash_type"]);
}

function cleanText(string $value): string
{
    $value = trim($value);
    $value = preg_replace("/\s+/", " ", $value);
    return is_string($value) ? $value : "";
}

function cleanMultiline(string $value): string
{
    $value = trim($value);
    $value = preg_replace("/\r\n?/", "\n", $value);
    $value = preg_replace("/\n{3,}/", "\n\n", $value);
    return is_string($value) ? $value : "";
}

function deleteUploadedFile(string $path): void
{
    if ($path === "") {
        return;
    }
    $fs = __DIR__ . "/../../public/" . ltrim($path, "/");
    if (is_file($fs)) {
        @unlink($fs);
    }
}

function isImageFile(string $path): bool
{
    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    return in_array($ext, ["jpg", "jpeg", "png", "webp"], true);
}

function isPdfFile(string $path): bool
{
    return strtolower(pathinfo($path, PATHINFO_EXTENSION)) === "pdf";
}

function formatTanggalIndo(string $date): string
{
    if ($date === "") {
        return "";
    }
    $timestamp = strtotime($date);
    if ($timestamp === false) {
        return "";
    }
    $months = [
        1 => "Januari", 2 => "Februari", 3 => "Maret", 4 => "April",
        5 => "Mei", 6 => "Juni", 7 => "Juli", 8 => "Agustus",
        9 => "September", 10 => "Oktober", 11 => "November", 12 => "Desember",
    ];
    $day = date("j", $timestamp);
    $month = (int) date("n", $timestamp);
    $year = date("Y", $timestamp);
    return sprintf("%d %s %s", $day, $months[$month] ?? "", $year);
}

function ensurePrakicuMingguanTable(mysqli $koneksi): void
{
    $koneksi->query(
        "CREATE TABLE IF NOT EXISTS prakicu_mingguan (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            judul VARCHAR(220) NOT NULL,
            file VARCHAR(255) NOT NULL,
            tautan_video VARCHAR(500) NOT NULL,
            deskripsi TEXT NOT NULL,
            tanggal_berlaku DATE NULL,
            tanggal_berakhir DATE NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'draft',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $checkBerlaku = $koneksi->query("SHOW COLUMNS FROM prakicu_mingguan LIKE 'tanggal_berlaku'");
    if ($checkBerlaku instanceof mysqli_result && $checkBerlaku->num_rows === 0) {
        $koneksi->query("ALTER TABLE prakicu_mingguan ADD COLUMN tanggal_berlaku DATE NULL AFTER deskripsi");
    }
    if ($checkBerlaku instanceof mysqli_result) {
        $checkBerlaku->free();
    }

    $checkBerakhir = $koneksi->query("SHOW COLUMNS FROM prakicu_mingguan LIKE 'tanggal_berakhir'");
    if ($checkBerakhir instanceof mysqli_result && $checkBerakhir->num_rows === 0) {
        $koneksi->query("ALTER TABLE prakicu_mingguan ADD COLUMN tanggal_berakhir DATE NULL AFTER tanggal_berlaku");
    }
    if ($checkBerakhir instanceof mysqli_result) {
        $checkBerakhir->free();
    }

    $res = $koneksi->query("SHOW COLUMNS FROM prakicu_mingguan LIKE 'status'");
    if ($res && $res->num_rows === 0) {
        $koneksi->query("ALTER TABLE prakicu_mingguan ADD COLUMN status VARCHAR(20) NOT NULL DEFAULT 'draft'");
    }
    if ($res instanceof mysqli_result) {
        $res->free();
    }
}

function autoArchivePreviousPublishPMG(mysqli $koneksi, int $currentId = 0): void
{
    if ($currentId > 0) {
        $stmt = $koneksi->prepare("UPDATE prakicu_mingguan SET status = 'arsip' WHERE status = 'publish' AND id != ?");
        if ($stmt) {
            $stmt->bind_param("i", $currentId);
            $stmt->execute();
            $stmt->close();
        }
    } else {
        $koneksi->query("UPDATE prakicu_mingguan SET status = 'arsip' WHERE status = 'publish'");
    }
}

function processUploadedFile(array $file, string $uploadDirFs, string $uploadDirWeb, int $maxBytes, array &$errors): string
{
    $error = (int) ($file["error"] ?? UPLOAD_ERR_NO_FILE);
    if ($error === UPLOAD_ERR_NO_FILE) {
        return "";
    }
    if ($error !== UPLOAD_ERR_OK) {
        $errors[] = "Upload file gagal.";
        return "";
    }
    $size = (int) ($file["size"] ?? 0);
    if ($size > $maxBytes) {
        $errors[] = "Ukuran file maksimal 20MB.";
        return "";
    }
    $tmp = (string) ($file["tmp_name"] ?? "");
    $name = (string) ($file["name"] ?? "");
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    $mime = (string) (mime_content_type($tmp) ?: "");
    $allowed = [
        "jpg" => "image/jpeg",
        "jpeg" => "image/jpeg",
        "png" => "image/png",
        "webp" => "image/webp",
        "pdf" => "application/pdf",
    ];
    if (!isset($allowed[$ext]) || $allowed[$ext] !== $mime) {
        $errors[] = "File harus JPG/JPEG/PNG/WebP/PDF yang valid.";
        return "";
    }
    $fileName = "prakicu-mingguan-" . date("YmdHis") . "-" . bin2hex(random_bytes(4)) . "." . $ext;
    $targetFs = $uploadDirFs . "/" . $fileName;
    if (@move_uploaded_file($tmp, $targetFs)) {
        return $uploadDirWeb . "/" . $fileName;
    }
    $errors[] = "Gagal menyimpan file.";
    return "";
}

function isValidUrl(string $url): bool
{
    if ($url === "") {
        return false;
    }
    if (!filter_var($url, FILTER_VALIDATE_URL)) {
        return false;
    }
    $scheme = parse_url($url, PHP_URL_SCHEME);
    return in_array($scheme, ["http", "https"], true);
}

function truncateUrl(string $url, int $max = 48): string
{
    if (strlen($url) <= $max) {
        return $url;
    }
    return substr($url, 0, $max - 3) . "...";
}

ensurePrakicuMingguanTable($koneksi);

$koneksi->query(
    "UPDATE prakicu_mingguan
     SET status = 'arsip'
     WHERE status = 'publish' AND tanggal_berakhir IS NOT NULL AND tanggal_berakhir < CURDATE()"
);

// Handlers POST
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!verify_csrf_token()) {
        $_SESSION["flash_message"] = "Terjadi kesalahan, silakan coba lagi.";
        $_SESSION["flash_type"] = "error";
        header("Location: " . BASE_PATH . "/dashboard/prakicu-mingguan");
        exit;
    }

    $action = (string) ($_POST["action"] ?? "create");
    $id = (int) ($_POST["id"] ?? 0);

    // 1. Bulk Archive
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
            $stmtArch = $koneksi->prepare("UPDATE prakicu_mingguan SET status = 'arsip' WHERE id IN ($placeholders)");
            $ok = false;
            if ($stmtArch) {
                $types = str_repeat("i", count($idsToArchive));
                $stmtArch->bind_param($types, ...$idsToArchive);
                $ok = $stmtArch->execute();
                $stmtArch->close();
            }
            $_SESSION["flash_message"] = $ok ? count($idsToArchive) . " data prakicu mingguan berhasil diarsipkan." : "Gagal mengarsipkan data terpilih.";
            $_SESSION["flash_type"] = $ok ? "success" : "error";
        } else {
            $_SESSION["flash_message"] = "Tidak ada data yang dipilih untuk diarsipkan.";
            $_SESSION["flash_type"] = "error";
        }
        header("Location: " . BASE_PATH . "/dashboard/prakicu-mingguan");
        exit;
    }

    // 2. Bulk Delete
    if ($action === "bulk_delete") {
        if ($_SESSION['role'] !== 'admin') {
            $_SESSION["flash_message"] = "Akses ditolak: Hanya role admin yang diizinkan menghapus data.";
            $_SESSION["flash_type"] = "error";
            header("Location: " . BASE_PATH . "/dashboard/prakicu-mingguan");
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
            $stmtSel = $koneksi->prepare("SELECT file FROM prakicu_mingguan WHERE id IN ($placeholders)");
            if ($stmtSel) {
                $stmtSel->bind_param($types, ...$idsToDelete);
                $stmtSel->execute();
                $resGet = $stmtSel->get_result();
                if ($resGet instanceof mysqli_result) {
                    while ($rowGet = $resGet->fetch_assoc()) {
                        deleteUploadedFile((string) ($rowGet["file"] ?? ""));
                    }
                    $resGet->free();
                }
                $stmtSel->close();
            }
            $stmtDel = $koneksi->prepare("DELETE FROM prakicu_mingguan WHERE id IN ($placeholders)");
            $ok = false;
            if ($stmtDel) {
                $stmtDel->bind_param($types, ...$idsToDelete);
                $ok = $stmtDel->execute();
                $stmtDel->close();
            }
            $_SESSION["flash_message"] = $ok ? count($idsToDelete) . " data prakicu mingguan berhasil dihapus." : "Gagal menghapus data terpilih.";
            $_SESSION["flash_type"] = $ok ? "success" : "error";
        } else {
            $_SESSION["flash_message"] = "Tidak ada data yang dipilih untuk dihapus.";
            $_SESSION["flash_type"] = "error";
        }
        header("Location: " . BASE_PATH . "/dashboard/prakicu-mingguan");
        exit;
    }

    // 3. Single Delete
    if ($action === "delete") {
        if ($_SESSION['role'] !== 'admin') {
            $_SESSION["flash_message"] = "Akses ditolak: Hanya role admin yang diizinkan menghapus data prakicu mingguan.";
            $_SESSION["flash_type"] = "error";
            header("Location: " . BASE_PATH . "/dashboard/prakicu-mingguan");
            exit;
        }

        $stmtGet = $koneksi->prepare("SELECT file FROM prakicu_mingguan WHERE id = ? LIMIT 1");
        if ($stmtGet) {
            $stmtGet->bind_param("i", $id);
            $stmtGet->execute();
            $resGet = $stmtGet->get_result();
            $rowGet = ($resGet instanceof mysqli_result) ? $resGet->fetch_assoc() : null;
            if ($resGet instanceof mysqli_result) {
                $resGet->free();
            }
            $stmtGet->close();

            $stmtDel = $koneksi->prepare("DELETE FROM prakicu_mingguan WHERE id = ?");
            if ($stmtDel) {
                $stmtDel->bind_param("i", $id);
                $ok = $stmtDel->execute();
                $stmtDel->close();
                if ($ok && is_array($rowGet)) {
                    deleteUploadedFile((string) ($rowGet["file"] ?? ""));
                }
                $_SESSION["flash_message"] = $ok ? "Data prakicu mingguan berhasil dihapus." : "Gagal menghapus data.";
                $_SESSION["flash_type"] = $ok ? "success" : "error";
            }
        }
        header("Location: " . BASE_PATH . "/dashboard/prakicu-mingguan");
        exit;
    }

    // 4. Create / Edit
    $judul = cleanText((string) ($_POST["judul"] ?? ""));
    $tautanVideo = cleanText((string) ($_POST["tautan_video"] ?? ""));
    $deskripsi = cleanMultiline((string) ($_POST["deskripsi"] ?? ""));
    $tanggalBerlaku = trim((string) ($_POST["tanggal_berlaku"] ?? ""));
    $tanggalBerakhir = trim((string) ($_POST["tanggal_berakhir"] ?? ""));
    $statusInput = cleanText((string) ($_POST["status"] ?? "draft"));

    $allowedStatus = ["publish", "draft", "terjadwal"];
    if (!in_array($statusInput, $allowedStatus, true)) {
        $statusInput = "draft";
    }

    $errors = [];
    if ($judul === "") {
        $errors[] = "Judul wajib diisi.";
    }
    if ($deskripsi === "") {
        $errors[] = "Deskripsi wajib diisi.";
    }
    if (!isValidUrl($tautanVideo)) {
        $errors[] = "Tautan video wajib valid (http/https).";
    }
    if (!preg_match("/^\d{4}-\d{2}-\d{2}$/", $tanggalBerlaku)) {
        $errors[] = "Tanggal berlaku wajib valid.";
    }
    if (!preg_match("/^\d{4}-\d{2}-\d{2}$/", $tanggalBerakhir)) {
        $errors[] = "Tanggal berakhir wajib valid.";
    }
    if ($tanggalBerlaku !== "" && $tanggalBerakhir !== "" && $tanggalBerakhir < $tanggalBerlaku) {
        $errors[] = "Tanggal berakhir tidak boleh lebih awal dari tanggal berlaku.";
    }

    $filePath = "";
    $oldFilePath = "";

    if ($action === "edit") {
        $stmtCurrent = $koneksi->prepare("SELECT file FROM prakicu_mingguan WHERE id = ? LIMIT 1");
        if ($stmtCurrent) {
            $stmtCurrent->bind_param("i", $id);
            $stmtCurrent->execute();
            $resCurrent = $stmtCurrent->get_result();
            $rowCurrent = ($resCurrent instanceof mysqli_result) ? $resCurrent->fetch_assoc() : null;
            if ($resCurrent instanceof mysqli_result) {
                $resCurrent->free();
            }
            $stmtCurrent->close();
            $oldFilePath = (string) ($rowCurrent["file"] ?? "");
            $filePath = $oldFilePath;
        }
    }

    $hasNewFile = isset($_FILES["file"]) && is_array($_FILES["file"]) && (($_FILES["file"]["error"] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE);
    $newUpload = "";
    if ($hasNewFile) {
        $newUpload = processUploadedFile($_FILES["file"], $uploadDirFs, $uploadDirWeb, $maxFileBytes, $errors);
        if ($newUpload !== "") {
            $filePath = $newUpload;
        }
    }

    if ($action === "create" && $filePath === "") {
        $errors[] = "File wajib diupload.";
    }
    if ($action === "edit" && $filePath === "") {
        $errors[] = "File harus tersedia.";
    }

    if (count($errors) > 0) {
        if ($newUpload !== "") {
            deleteUploadedFile($newUpload);
        }
        $_SESSION["flash_message"] = implode(" ", array_unique($errors));
        $_SESSION["flash_type"] = "error";
        header("Location: " . BASE_PATH . "/dashboard/prakicu-mingguan");
        exit;
    }

    if ($action === "edit") {
        $stmt = $koneksi->prepare(
            "UPDATE prakicu_mingguan SET judul=?, file=?, tautan_video=?, deskripsi=?, tanggal_berlaku=?, tanggal_berakhir=?, status=? WHERE id=?"
        );
        if ($stmt) {
            $stmt->bind_param("sssssssi", $judul, $filePath, $tautanVideo, $deskripsi, $tanggalBerlaku, $tanggalBerakhir, $statusInput, $id);
            $ok = $stmt->execute();
            $stmt->close();
            if ($ok && $statusInput === "publish") {
                autoArchivePreviousPublishPMG($koneksi, $id);
            }
            if ($ok && $newUpload !== "" && $oldFilePath !== "" && $oldFilePath !== $newUpload) {
                deleteUploadedFile($oldFilePath);
            }
            $_SESSION["flash_message"] = $ok ? "Data prakicu mingguan berhasil diperbarui." : "Gagal memperbarui data.";
            $_SESSION["flash_type"] = $ok ? "success" : "error";
        }
    } else {
        $stmt = $koneksi->prepare(
            "INSERT INTO prakicu_mingguan (judul, file, tautan_video, deskripsi, tanggal_berlaku, tanggal_berakhir, status) VALUES (?, ?, ?, ?, ?, ?, ?)"
        );
        if ($stmt) {
            $stmt->bind_param("sssssss", $judul, $filePath, $tautanVideo, $deskripsi, $tanggalBerlaku, $tanggalBerakhir, $statusInput);
            $ok = $stmt->execute();
            $newId = (int) $koneksi->insert_id;
            $stmt->close();
            if ($ok && $newId > 0 && $statusInput === "publish") {
                autoArchivePreviousPublishPMG($koneksi, $newId);
            }
            $_SESSION["flash_message"] = $ok ? "Data prakicu mingguan berhasil disimpan." : "Gagal menyimpan data.";
            $_SESSION["flash_type"] = $ok ? "success" : "error";
        }
    }

    header("Location: " . BASE_PATH . "/dashboard/prakicu-mingguan");
    exit;
}

// Data Fetch & Filtering
$filterSearch = cleanText((string) ($_GET["q"] ?? ""));
$filterTglMulai = cleanText((string) ($_GET["tgl_mulai"] ?? ""));
$filterTglSelesai = cleanText((string) ($_GET["tgl_selesai"] ?? ""));
$filterStatus = cleanText((string) ($_GET["status"] ?? "semua"));

$whereClauses = [];
$whereParams = [];
$whereTypes = "";

if ($filterSearch !== "") {
    $whereClauses[] = "(judul LIKE ? OR deskripsi LIKE ? OR tautan_video LIKE ?)";
    $searchWildcard = "%" . $filterSearch . "%";
    $whereParams[] = $searchWildcard;
    $whereParams[] = $searchWildcard;
    $whereParams[] = $searchWildcard;
    $whereTypes .= "sss";
}

if ($filterTglMulai !== "" && preg_match("/^\d{4}-\d{2}-\d{2}$/", $filterTglMulai)) {
    $whereClauses[] = "tanggal_berlaku >= ?";
    $whereParams[] = $filterTglMulai;
    $whereTypes .= "s";
}

if ($filterTglSelesai !== "" && preg_match("/^\d{4}-\d{2}-\d{2}$/", $filterTglSelesai)) {
    $whereClauses[] = "tanggal_berakhir <= ?";
    $whereParams[] = $filterTglSelesai;
    $whereTypes .= "s";
}

if ($filterStatus !== "" && in_array($filterStatus, ["publish", "arsip", "draft", "terjadwal"], true)) {
    $whereClauses[] = "status = ?";
    $whereParams[] = $filterStatus;
    $whereTypes .= "s";
}

$whereSql = "";
if (count($whereClauses) > 0) {
    $whereSql = " WHERE " . implode(" AND ", $whereClauses);
}

// Hitung total data
$countSql = "SELECT COUNT(*) AS total FROM prakicu_mingguan" . $whereSql;
$stmtCount = $koneksi->prepare($countSql);
if ($stmtCount && $whereTypes !== "") {
    $stmtCount->bind_param($whereTypes, ...$whereParams);
}
if ($stmtCount) {
    $stmtCount->execute();
    $resCount = $stmtCount->get_result();
    $totalData = ($resCount instanceof mysqli_result) ? (int) ($resCount->fetch_assoc()["total"] ?? 0) : 0;
    if ($resCount instanceof mysqli_result) $resCount->free();
    $stmtCount->close();
} else {
    $totalData = 0;
}

$perPage = 10;
$page = (int) ($_GET["page"] ?? 1);
if ($page < 1) $page = 1;
$totalPages = (int) ceil($totalData / $perPage);
if ($totalPages < 1) $totalPages = 1;
if ($page > $totalPages) $page = $totalPages;
$offset = ($page - 1) * $perPage;

$dataSql = "SELECT * FROM prakicu_mingguan" . $whereSql . " ORDER BY id DESC LIMIT ? OFFSET ?";
$dataTypes = $whereTypes . "ii";
$dataParams = array_merge($whereParams, [$perPage, $offset]);

$stmtData = $koneksi->prepare($dataSql);
if ($stmtData && $dataTypes !== "") {
    $stmtData->bind_param($dataTypes, ...$dataParams);
}

// Semua ID yang cocok dengan filter (lintas halaman), untuk "pilih semua"
$allIds = [];
$stmtIds = $koneksi->prepare("SELECT id FROM prakicu_mingguan" . $whereSql);
if ($stmtIds) {
    if ($whereTypes !== "") $stmtIds->bind_param($whereTypes, ...$whereParams);
    $stmtIds->execute();
    $resIds = $stmtIds->get_result();
    if ($resIds instanceof mysqli_result) {
        while ($row = $resIds->fetch_assoc()) $allIds[] = (string) $row["id"];
        $resIds->free();
    }
    $stmtIds->close();
}

$items = [];
if ($stmtData) {
    $stmtData->execute();
    $resData = $stmtData->get_result();
    if ($resData instanceof mysqli_result) {
        while ($row = $resData->fetch_assoc()) {
            $items[] = $row;
        }
        $resData->free();
    }
    $stmtData->close();
}

function renderPMGRows(array $items, int $startNo, array $allowedRoles): string
{
    if (count($items) === 0) {
        return '<tr><td colspan="9" style="text-align: center;">Belum ada data prakicu mingguan.</td></tr>';
    }

    ob_start();
    foreach ($items as $idx => $it):
        $id = (int) ($it["id"] ?? 0);
        $filePath = (string) ($it["file"] ?? "");
        $videoUrl = (string) ($it["tautan_video"] ?? "");
        $statusVal = strtolower((string) ($it["status"] ?? "draft"));
        $badgeClass = "bg-secondary";
        $statusLabel = "Draft";
        if ($statusVal === "publish") {
            $badgeClass = "bg-success";
            $statusLabel = "Publish";
        } elseif ($statusVal === "terjadwal") {
            $badgeClass = "bg-primary";
            $statusLabel = "Terjadwal";
        } elseif ($statusVal === "arsip") {
            $badgeClass = "bg-warning";
            $statusLabel = "Arsip";
        }
        ?>
        <tr>
            <td style="text-align: center;"><input type="checkbox" class="pmg-item-check phh-checkbox" value="<?php echo $id; ?>"></td>
            <td style="text-align: center;"><?php echo (int) ($startNo + $idx); ?></td>
            <td style="text-align: center;"><?php echo htmlspecialchars((string) ($it["judul"] ?? ""), ENT_QUOTES, "UTF-8"); ?></td>
            <td style="text-align: center;"><?php echo htmlspecialchars(formatTanggalIndo((string) ($it["tanggal_berlaku"] ?? "")), ENT_QUOTES, "UTF-8"); ?></td>
            <td style="text-align: center;"><?php echo htmlspecialchars(formatTanggalIndo((string) ($it["tanggal_berakhir"] ?? "")), ENT_QUOTES, "UTF-8"); ?></td>
            <td style="text-align: center;">
                <?php if ($filePath !== ""): ?>
                    <?php $fileWeb = BASE_PATH . "/" . ltrim($filePath, '/'); ?>
                    <a class="file-icon-link" href="<?php echo htmlspecialchars($fileWeb, ENT_QUOTES, "UTF-8"); ?>" target="_blank" rel="noopener noreferrer" aria-label="Buka file" style="display:inline-flex;align-items:center;color:#2563eb;">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:16px;height:16px;"><path d="M14.5 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7.5L14.5 2z"/><polyline points="14 2 14 8 20 8"/></svg>
                    </a>
                <?php else: ?>
                    -
                <?php endif; ?>
            </td>
            <td style="text-align: center;">
                <?php if ($videoUrl !== ""): ?>
                    <a href="<?php echo htmlspecialchars($videoUrl, ENT_QUOTES, "UTF-8"); ?>" target="_blank" rel="noopener noreferrer"><?php echo htmlspecialchars(truncateUrl($videoUrl), ENT_QUOTES, "UTF-8"); ?></a>
                <?php else: ?>
                    -
                <?php endif; ?>
            </td>
            <td style="text-align: center;">
                <span class="badge <?php echo $badgeClass; ?>"><?php echo strtoupper($statusLabel); ?></span>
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
                            <form method="post" onsubmit="return confirm('Yakin ingin menghapus data ini?');" style="margin:0;padding:0;" action="<?php echo BASE_PATH; ?>/dashboard/prakicu-mingguan">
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
    endforeach;
    return ob_get_clean();
}

function renderPMGPagination(int $page, int $totalPages, string $filterSearch, string $filterTglMulai, string $filterTglSelesai, string $filterStatus): string
{
    if ($totalPages <= 1) {
        return "";
    }

    $queryParams = [];
    if ($filterSearch !== "") $queryParams["q"] = $filterSearch;
    if ($filterTglMulai !== "") $queryParams["tgl_mulai"] = $filterTglMulai;
    if ($filterTglSelesai !== "") $queryParams["tgl_selesai"] = $filterTglSelesai;
    if ($filterStatus !== "semua") $queryParams["status"] = $filterStatus;

    $buildUrl = function ($p) use ($queryParams) {
        $queryParams["page"] = $p;
        return BASE_PATH . "/dashboard/prakicu-mingguan?" . http_build_query($queryParams) . "#pmg-admin-table";
    };

    $html = '<nav class="pagination-nav" aria-label="Navigasi Halaman" style="margin-top: 20px; display: flex; justify-content: flex-end;">';
    $html .= '<ul class="pagination" style="display: flex; gap: 4px; list-style: none; padding: 0; margin: 0;">';

    if ($page > 1) {
        $html .= '<li><a href="' . htmlspecialchars($buildUrl($page - 1), ENT_QUOTES, "UTF-8") . '" class="pagination-link" style="padding: 6px 12px; border: 1px solid #d1d5db; border-radius: 6px; text-decoration: none; color: #374151;">&lt;</a></li>';
    }

    for ($i = 1; $i <= $totalPages; $i++) {
        if ($i === $page) {
            $html .= '<li><span class="pagination-link active" style="padding: 6px 12px; background: #2563eb; color: #fff; border-radius: 6px; font-weight: 600;">' . $i . '</span></li>';
        } else {
            $html .= '<li><a href="' . htmlspecialchars($buildUrl($i), ENT_QUOTES, "UTF-8") . '" class="pagination-link" style="padding: 6px 12px; border: 1px solid #d1d5db; border-radius: 6px; text-decoration: none; color: #374151;">' . $i . '</a></li>';
        }
    }

    if ($page < $totalPages) {
        $html .= '<li><a href="' . htmlspecialchars($buildUrl($page + 1), ENT_QUOTES, "UTF-8") . '" class="pagination-link" style="padding: 6px 12px; border: 1px solid #d1d5db; border-radius: 6px; text-decoration: none; color: #374151;">&gt;</a></li>';
    }

    $html .= '</ul></nav>';
    return $html;
}

// Handling Request AJAX Filter
if (isset($_GET["ajax"]) && $_GET["ajax"] === "1") {
    header("Content-Type: application/json; charset=utf-8");
    $rowsHtml = renderPMGRows($items, $offset + 1, $allowedRoles);
    $paginationHtml = renderPMGPagination($page, $totalPages, $filterSearch, $filterTglMulai, $filterTglSelesai, $filterStatus);

    echo json_encode([
        "success" => true,
        "rowsHtml" => $rowsHtml,
        "paginationHtml" => $paginationHtml,
        "totalData" => $totalData,
        "allIds" => $allIds,
        "page" => $page,
        "totalPages" => $totalPages
    ], JSON_UNESCAPED_SLASHES);
    exit;
}

include __DIR__ . '/../../includes/header.php';
?>

<section class="container" style="padding-top: 10px; padding-bottom: 24px;">
    <a href="<?php echo BASE_PATH; ?>/dashboard" style="display: inline-block; margin-bottom: 20px; text-decoration: none; color: #0056b3; font-weight: 600;">&larr; Kembali ke Dashboard</a>

    <section class="card berita-admin-card" id="pmg-admin-table">
        <div class="berita-admin-top">
            <h3>Kelola Prakicu Mingguan</h3>
            <button type="button" class="btn btn-primary" data-modal-open="#modal-create-pmg">+ Tambah Data</button>
        </div>

        <?php if ($message): ?>
            <div class="alert alert-<?php echo htmlspecialchars($messageType, ENT_QUOTES, "UTF-8"); ?>" style="margin-top: 15px;">
                <?php echo htmlspecialchars($message, ENT_QUOTES, "UTF-8"); ?>
            </div>
        <?php endif; ?>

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
            animation: phhDatePopIn 0.15s ease-out;
        }
        .phh-datepicker-popover.show {
            display: block;
        }
        @keyframes phhDatePopIn {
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

        #pmg-admin-table th,
            display: inline-flex; align-items: center; gap: 6px; background: #ffffff; border: 1px solid #f87171;
            border-radius: 10px; padding: 8px 14px; font-size: 13px; font-weight: 600; color: #ef4444; cursor: pointer;
            transition: all 0.2s ease; box-shadow: 0 1px 3px rgba(239, 68, 68, 0.08); line-height: 1;
        }
        .phh-btn-bulk-reset:hover { background: #fef2f2; border-color: #ef4444; }
        .phh-bulk-reset-icon { width: 15px; height: 15px; fill: #475569; }
        .phh-text-center { text-align: center; }
        .phh-btn-bulk-trigger {
            display: inline-flex; align-items: center; gap: 8px; background: #ffffff; border: 1px solid #cbd5e1;
            border-radius: 10px; padding: 8px 14px; font-size: 13px; font-weight: 600; color: #2563eb; cursor: pointer; transition: all 0.2s ease; box-shadow: 0 1px 3px rgba(0, 0, 0, 0.05);
        }
        .phh-btn-bulk-trigger:hover { background: #f8fafc; border-color: #94a3b8; }
        .phh-bulk-btn-icon { width: 16px; height: 16px; fill: #2563eb; }
        .phh-bulk-chevron { width: 16px; height: 16px; fill: #2563eb; transition: transform 0.2s ease; }
        .phh-btn-bulk-trigger.active .phh-bulk-chevron { transform: rotate(180deg); }
        .phh-bulk-dropdown-menu {
            display: none; position: absolute; top: calc(100% + 6px); left: 0; width: 230px; background: #ffffff;
            border: 1px solid #e2e8f0; border-radius: 12px; box-shadow: 0 10px 25px rgba(0, 0, 0, 0.12); padding: 6px; z-index: 100;
        }
        .phh-bulk-dropdown-menu.show { display: block; animation: phhFadeIn 0.15s ease-out; }
        @keyframes phhFadeIn { from { opacity: 0; transform: translateY(-6px); } to { opacity: 1; transform: translateY(0); } }
        .phh-bulk-item {
            display: flex; align-items: center; gap: 12px; width: 100%; background: transparent; border: none;
            border-radius: 8px; padding: 10px 12px; text-align: left; cursor: pointer; transition: background 0.15s ease;
        }
        .phh-bulk-item:hover { background: #f1f5f9; }
        .phh-bulk-item-icon { width: 32px; height: 32px; border-radius: 8px; display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
        .phh-bulk-item-icon.warning { background: #fff7ed; }
        .phh-bulk-item-icon.warning svg { width: 18px; height: 18px; fill: #f97316; }
        .phh-bulk-item-icon.danger { background: #fef2f2; }
        .phh-bulk-item-icon.danger svg { width: 18px; height: 18px; fill: #ef4444; }
        .phh-bulk-item-title { font-size: 13.5px; font-weight: 600; color: #1e293b; }
        .phh-bulk-item-title.danger { color: #ef4444; }
        .phh-bulk-item-sub { font-size: 11.5px; color: #64748b; margin-top: 1px; }

        #pmg-admin-table table {
            width: 100% !important;
            min-width: 850px !important;
        }
        #pmg-admin-table th, 
        #pmg-admin-table td {
            text-align: center !important;
            vertical-align: middle !important;
        }
        #pmg-admin-table th:nth-child(1), #pmg-admin-table td:nth-child(1) { width: 40px; white-space: nowrap; text-align: center !important; }
        #pmg-admin-table th:nth-child(2), #pmg-admin-table td:nth-child(2) { width: 50px; white-space: nowrap; text-align: center !important; }
        #pmg-admin-table th:nth-child(3), #pmg-admin-table td:nth-child(3) { min-width: 220px; max-width: 320px; word-break: break-word; white-space: normal; line-height: 1.5; padding: 12px 16px; text-align: center !important; }
        #pmg-admin-table th:nth-child(4), #pmg-admin-table td:nth-child(4) { width: 140px; white-space: nowrap; text-align: center !important; }
        #pmg-admin-table th:nth-child(5), #pmg-admin-table td:nth-child(5) { width: 140px; white-space: nowrap; text-align: center !important; }
        #pmg-admin-table th:nth-child(6), #pmg-admin-table td:nth-child(6) { width: 80px; white-space: nowrap; text-align: center !important; }
        #pmg-admin-table th:nth-child(7), #pmg-admin-table td:nth-child(7) { max-width: 160px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; text-align: center !important; }
        #pmg-admin-table th:nth-child(8), #pmg-admin-table td:nth-child(8) { width: 110px; white-space: nowrap; text-align: center !important; }
        #pmg-admin-table th:nth-child(9), #pmg-admin-table td:nth-child(9) { width: 100px; white-space: nowrap; text-align: center !important; }
        #pmg-admin-table td.table-actions {
            display: table-cell !important;
            vertical-align: middle !important;
            text-align: center !important;
        }
        
        .badge.bg-success { background-color: #22c55e !important; color: #ffffff !important; font-size: 11px; font-weight: 600; padding: 4px 10px; border-radius: 9999px; letter-spacing: 0.3px; display: inline-block; }
        .badge.bg-warning { background-color: #f97316 !important; color: #ffffff !important; font-size: 11px; font-weight: 600; padding: 4px 10px; border-radius: 9999px; letter-spacing: 0.3px; display: inline-block; }
        .badge.bg-secondary { background-color: #64748b !important; color: #ffffff !important; font-size: 11px; font-weight: 600; padding: 4px 10px; border-radius: 9999px; letter-spacing: 0.3px; display: inline-block; }
        
        .phh-action-btns-wrap { display: inline-flex; align-items: center; justify-content: center; gap: 6px; vertical-align: middle; }
        </style>

        <!-- Toolbar Filter -->
        <div class="request-table-toolbar">
            <form method="get" class="phh-filter-form" id="pmg-filter-form" action="<?php echo BASE_PATH; ?>/dashboard/prakicu-mingguan#pmg-admin-table">
                <input type="text" name="q" id="pmg-search" value="<?php echo htmlspecialchars($filterSearch, ENT_QUOTES, "UTF-8"); ?>" placeholder="Masukkan judul..." class="phh-search-input">
                
                <div class="phh-date-range-container" id="pmg-date-range-wrap">
                    <svg class="phh-cal-icon" viewBox="0 0 24 24"><path d="M19 4h-1V2h-2v2H8V2H6v2H5c-1.11 0-1.99.9-1.99 2L3 20c0 1.1.89 2 2 2h14c1.1 0 2-.9 2-2V6c0-1.1-.9-2-2-2zm0 16H5V10h14v10zm0-12H5V6h14v2z"/></svg>
                    <input type="text" id="pmg-date-range-display" class="phh-date-range-input" placeholder="dd/mm/yyyy → dd/mm/yyyy">
                    <input type="hidden" name="tgl_mulai" id="pmg-tgl-mulai" value="<?php echo htmlspecialchars($filterTglMulai, ENT_QUOTES, "UTF-8"); ?>">
                    <input type="hidden" name="tgl_selesai" id="pmg-tgl-selesai" value="<?php echo htmlspecialchars($filterTglSelesai, ENT_QUOTES, "UTF-8"); ?>">
                    <button type="button" id="pmg-clear-date-btn" title="Hapus Tanggal" class="phh-clear-date-btn <?php echo ($filterTglMulai !== "" || $filterTglSelesai !== "") ? 'visible' : ''; ?>">&times;</button>
                    
                    <div class="phh-datepicker-popover" id="pmg-dp-popover">
                        <div class="phh-dp-header">
                            <button type="button" class="phh-dp-nav-btn" id="pmg-dp-prev">&lsaquo;</button>
                            <div class="phh-dp-month-title" id="pmg-dp-title">
                                <select id="pmg-dp-month-select" class="phh-dp-select" aria-label="Pilih Bulan"></select>
                                <select id="pmg-dp-year-select" class="phh-dp-select" aria-label="Pilih Tahun"></select>
                            </div>
                            <button type="button" class="phh-dp-nav-btn" id="pmg-dp-next">&rsaquo;</button>
                        </div>
                        <div class="phh-dp-weekdays">
                            <div>Min</div><div>Sen</div><div>Sel</div><div>Rab</div><div>Kam</div><div>Jum</div><div>Sab</div>
                        </div>
                        <div class="phh-dp-days" id="pmg-dp-days-grid"></div>
                        <div class="phh-dp-footer">
                            <span class="phh-dp-hint" id="pmg-dp-hint">Pilih rentang tanggal</span>
                            <button type="button" class="phh-dp-today-btn" id="pmg-dp-today">Hari Ini</button>
                        </div>
                    </div>
                </div>

                <select name="status" id="pmg-status-filter" class="phh-status-select">
                    <option value="semua" <?php echo $filterStatus === "semua" ? "selected" : ""; ?>>Semua Status</option>
                    <option value="publish" <?php echo $filterStatus === "publish" ? "selected" : ""; ?>>Publish</option>
                    <option value="terjadwal" <?php echo $filterStatus === "terjadwal" ? "selected" : ""; ?>>Terjadwal</option>
                    <option value="arsip" <?php echo $filterStatus === "arsip" ? "selected" : ""; ?>>Arsip</option>
                    <option value="draft" <?php echo $filterStatus === "draft" ? "selected" : ""; ?>>Draft</option>
                </select>

                <div class="dashboard-filter-actions">
                <button type="submit" class="btn phh-btn-filter-main">
                    <svg viewBox="0 0 24 24" style="width: 15px; height: 15px; fill: currentColor;"><path d="M10 18h4v-2h-4v2zM3 6v2h18V6H3zm3 7h12v-2H6v2z"/></svg>
                    Filter
                </button>

                <a href="<?php echo BASE_PATH; ?>/dashboard/prakicu-mingguan#pmg-admin-table" class="btn phh-btn-reset-main" id="pmg-reset-btn" title="Refresh / Reset Filter" aria-label="Reset Filter">
                    <svg viewBox="0 0 24 24" style="width: 16px; height: 16px; fill: currentColor;"><path d="M17.65 6.35A7.958 7.958 0 0 0 12 4c-4.42 0-7.99 3.58-7.99 8s3.57 8 7.99 8c3.73 0 6.84-2.55 7.73-6h-2.08A5.99 5.99 0 0 1 12 18c-3.31 0-6-2.69-6-6s2.69-6 6-6c1.66 0 3.14.69 4.22 1.78L13 11h7V4l-2.35 2.35z"/></svg>
                </a>
                </div>
            </form>
        </div>

        <!-- Bulk Action Toolbar Bar -->
        <div class="phh-bulk-bar" id="pmg-bulk-bar">
            <div class="phh-bulk-left">
                <div class="phh-bulk-info-badge">
                    <div>
                        <div class="phh-bulk-count-text" id="pmg-bulk-count-text">0 data dipilih</div>
                        <div class="phh-bulk-subtext">Pilih beberapa data untuk melakukan aksi massal.</div>
                    </div>
                </div>
            </div>
            
            <div class="phh-bulk-right">
                <button type="button" class="phh-btn-bulk-reset" id="pmg-bulk-reset-btn">
                    <svg viewBox="0 0 24 24" class="phh-bulk-reset-icon"><path d="M17.65 6.35A7.958 7.958 0 0 0 12 4c-4.42 0-7.99 3.58-7.99 8s3.57 8 7.99 8c3.73 0 6.84-2.55 7.73-6h-2.08A5.99 5.99 0 0 1 12 18c-3.31 0-6-2.69-6-6s2.69-6 6-6c1.66 0 3.14.69 4.22 1.78L13 11h7V4l-2.35 2.35z"/></svg>
                    <span>Reset</span>
                </button>

                <button type="button" class="phh-btn-bulk-archive" id="pmg-bulk-opt-archive" data-action="bulk_archive">
                    <svg viewBox="0 0 24 24" class="phh-bulk-archive-icon"><path d="M20.54 5.23l-1.39-1.68C18.88 3.21 18.47 3 18 3H6c-.47 0-.88.21-1.16.55L3.46 5.23C3.17 5.57 3 6.02 3 6.5V19c0 1.1.9 2 2 2h14c1.1 0 2-.9 2-2V6.5c0-.48-.17-.93-.46-1.27zM12 17.5L6.5 12H10v-2h4v2h3.5L12 17.5zM5.12 5l.81-1h12.14l.81 1H5.12z"/></svg>
                    <span>Arsipkan</span>
                </button>

                <?php if ($_SESSION['role'] === 'admin'): ?>
                <button type="button" class="phh-btn-bulk-delete" id="pmg-bulk-opt-delete" data-action="bulk_delete">
                    <svg viewBox="0 0 24 24" class="phh-bulk-delete-icon"><path d="M6 19c0 1.1.9 2 2 2h8c1.1 0 2-.9 2-2V7H6v12zM19 4h-3.5l-1-1h-5l-1 1H5v2h14V4z"/></svg>
                    <span>Hapus</span>
                </button>
                <?php endif; ?>
            </div>
        </div>

        <!-- Form tersembunyi untuk submit Bulk Action -->
        <form id="pmg-bulk-form" method="post" action="<?php echo BASE_PATH; ?>/dashboard/prakicu-mingguan">
            <input type="hidden" name="action" id="pmg-bulk-action-input" value="">
            <div id="pmg-bulk-ids-holder"></div>
            <?php echo csrf_field(); ?>
        </form>

        <div class="request-table-scroll" style="margin-top: 10px;">
            <table class="request-table">
                <thead>
                    <tr>
                        <th style="width: 40px; text-align: center;"><input type="checkbox" id="pmg-header-check" class="phh-checkbox" title="Pilih semua data (semua halaman)" aria-label="Pilih semua data di semua halaman"></th>
                        <th style="width: 50px; text-align: center;">No</th>
                        <th style="text-align: center;">Judul</th>
                        <th style="text-align: center;">Tanggal Berlaku</th>
                        <th style="text-align: center;">Tanggal Berakhir</th>
                        <th style="text-align: center;">File</th>
                        <th style="text-align: center;">Tautan Video</th>
                        <th style="text-align: center;">Status</th>
                        <th style="text-align: center;">Aksi</th>
                    </tr>
                </thead>
                <tbody id="pmg-tbody">
                    <?php echo renderPMGRows($items, $offset + 1, $allowedRoles); ?>
                </tbody>
            </table>
        </div>

        <div id="pmg-pagination">
            <?php echo renderPMGPagination($page, $totalPages, $filterSearch, $filterTglMulai, $filterTglSelesai, $filterStatus); ?>
        </div>
    </section>
</section>

<!-- Modal Create -->
<div class="modal" id="modal-create-pmg" aria-hidden="true">
    <div class="modal-backdrop" data-modal-close></div>
    <div class="modal-dialog" role="dialog" aria-modal="true" aria-label="Tambah Prakicu Mingguan">
        <div class="modal-header">
            <h3>Tambah Data Prakicu Mingguan</h3>
            <button type="button" class="modal-close" data-modal-close aria-label="Tutup">&times;</button>
        </div>
        <form method="post" enctype="multipart/form-data" class="modal-body form-grid pmg-form" action="<?php echo BASE_PATH; ?>/dashboard/prakicu-mingguan">
            <input type="hidden" name="action" value="create">
            <label class="form-field full"><span>Judul *</span><input type="text" name="judul" required></label>
            <label class="form-field"><span>Tanggal Berlaku *</span><input type="date" name="tanggal_berlaku" required></label>
            <label class="form-field"><span>Tanggal Berakhir *</span><input type="date" name="tanggal_berakhir" required></label>
            <label class="form-field full"><span>Upload File (JPG/PNG/WebP/PDF, Max 20MB) *</span><input type="file" name="file" accept="image/jpeg,image/png,image/webp,application/pdf" required></label>
            <label class="form-field full"><span>Tautan Video *</span><input type="text" name="tautan_video" placeholder="https://..." required></label>
            <label class="form-field full"><span>Deskripsi *</span><textarea name="deskripsi" rows="4" required></textarea></label>
            <label class="form-field full">
                <span>Status *</span>
                <select name="status" required style="width: 100%; height: 38px; border: 1px solid #d1d5db; border-radius: 6px; padding: 0 10px;">
                    <option value="publish">Publish</option>
                    <option value="terjadwal">Terjadwal</option>
                    <option value="draft" selected>Draft</option>
                </select>
            </label>
            <div class="form-actions full form-actions-right" style="grid-column: span 2; display: flex; justify-content: center; gap: 12px; margin-top: 12px; width: 100%;">
                <button type="button" class="btn" data-modal-close>Batal</button>
                <button type="submit" class="btn btn-primary">Simpan</button>
            </div>
            <?php echo csrf_field(); ?>
        </form>
    </div>
</div>

<!-- Modals View & Edit -->
<?php foreach ($items as $it): ?>
    <?php
    $id = (int) ($it["id"] ?? 0);
    $filePath = (string) ($it["file"] ?? "");
    $videoUrl = (string) ($it["tautan_video"] ?? "");
    $statusVal = strtolower((string) ($it["status"] ?? "draft"));
    ?>
    <div class="modal" id="modal-view-<?php echo $id; ?>" aria-hidden="true">
        <div class="modal-backdrop" data-modal-close></div>
        <div class="modal-dialog" role="dialog" aria-modal="true" aria-label="Detail Prakicu Mingguan">
            <div class="modal-header">
                <h3>Detail Prakicu Mingguan</h3>
                <button type="button" class="modal-close" data-modal-close aria-label="Tutup">&times;</button>
            </div>
            <div class="modal-body request-detail">
                <p><strong>Judul:</strong> <?php echo htmlspecialchars((string) ($it["judul"] ?? ""), ENT_QUOTES, "UTF-8"); ?></p>
                <p><strong>Tanggal Berlaku:</strong> <?php echo htmlspecialchars(formatTanggalIndo((string) ($it["tanggal_berlaku"] ?? "")), ENT_QUOTES, "UTF-8"); ?></p>
                <p><strong>Tanggal Berakhir:</strong> <?php echo htmlspecialchars(formatTanggalIndo((string) ($it["tanggal_berakhir"] ?? "")), ENT_QUOTES, "UTF-8"); ?></p>
                <p><strong>Status:</strong> <?php echo strtoupper($statusVal); ?></p>
                <p><strong>Tautan Video:</strong>
                    <?php if ($videoUrl !== ""): ?>
                        <a href="<?php echo htmlspecialchars($videoUrl, ENT_QUOTES, "UTF-8"); ?>" target="_blank" rel="noopener noreferrer"><?php echo htmlspecialchars($videoUrl, ENT_QUOTES, "UTF-8"); ?></a>
                    <?php else: ?>
                        -
                    <?php endif; ?>
                </p>
                <p><strong>Deskripsi:</strong></p>
                <div class="pmg-view-desc"><?php echo nl2br(htmlspecialchars((string) ($it["deskripsi"] ?? ""), ENT_QUOTES, "UTF-8")); ?></div>
                <?php if ($filePath !== ""): ?>
                    <?php $fileWeb = BASE_PATH . "/" . ltrim($filePath, '/'); ?>
                    <p><strong>File:</strong> <a href="<?php echo htmlspecialchars($fileWeb, ENT_QUOTES, "UTF-8"); ?>" target="_blank" rel="noopener noreferrer">Buka File</a></p>
                    <?php if (isImageFile($filePath)): ?>
                        <img src="<?php echo htmlspecialchars($fileWeb, ENT_QUOTES, "UTF-8"); ?>" class="berita-view-image" alt="Prakicu Mingguan" style="max-width: 100%; border: 1px solid #ccc; border-radius: 4px;">
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="modal" id="modal-edit-<?php echo $id; ?>" aria-hidden="true">
        <div class="modal-backdrop" data-modal-close></div>
        <div class="modal-dialog" role="dialog" aria-modal="true" aria-label="Edit Prakicu Mingguan">
            <div class="modal-header">
                <h3>Edit Data Prakicu Mingguan</h3>
                <button type="button" class="modal-close" data-modal-close aria-label="Tutup">&times;</button>
            </div>
            <form method="post" enctype="multipart/form-data" class="modal-body form-grid pmg-form" action="<?php echo BASE_PATH; ?>/dashboard/prakicu-mingguan">
                <input type="hidden" name="action" value="edit">
                <input type="hidden" name="id" value="<?php echo $id; ?>">
                <label class="form-field full"><span>Judul *</span><input type="text" name="judul" value="<?php echo htmlspecialchars((string) ($it["judul"] ?? ""), ENT_QUOTES, "UTF-8"); ?>" required></label>
                <label class="form-field"><span>Tanggal Berlaku *</span><input type="date" name="tanggal_berlaku" value="<?php echo htmlspecialchars((string) ($it["tanggal_berlaku"] ?? ""), ENT_QUOTES, "UTF-8"); ?>" required></label>
                <label class="form-field"><span>Tanggal Berakhir *</span><input type="date" name="tanggal_berakhir" value="<?php echo htmlspecialchars((string) ($it["tanggal_berakhir"] ?? ""), ENT_QUOTES, "UTF-8"); ?>" required></label>
                <label class="form-field full">
                    <span>Status *</span>
                    <select name="status" required style="width: 100%; height: 38px; border: 1px solid #d1d5db; border-radius: 6px; padding: 0 10px;">
                        <option value="publish" <?php echo $statusVal === "publish" ? "selected" : ""; ?>>Publish</option>
                        <option value="terjadwal" <?php echo $statusVal === "terjadwal" ? "selected" : ""; ?>>Terjadwal</option>
                        <option value="draft" <?php echo $statusVal === "draft" ? "selected" : ""; ?>>Draft</option>
                        <option value="arsip" <?php echo $statusVal === "arsip" ? "selected" : ""; ?>>Arsip</option>
                    </select>
                </label>
                <label class="form-field full">
                    <span>File Saat Ini</span>
                    <?php if ($filePath !== ""): ?>
                        <?php $fileWeb = BASE_PATH . "/" . ltrim($filePath, '/'); ?>
                        <p class="pmg-current-file"><a href="<?php echo htmlspecialchars($fileWeb, ENT_QUOTES, "UTF-8"); ?>" target="_blank" rel="noopener noreferrer">Buka file saat ini</a></p>
                    <?php else: ?>
                        <p>Belum ada file.</p>
                    <?php endif; ?>
                </label>
                <label class="form-field full"><span>Upload File Baru (JPG/PNG/WebP/PDF, Max 20MB)</span><input type="file" name="file" accept="image/jpeg,image/png,image/webp,application/pdf"></label>
                <label class="form-field full"><span>Tautan Video *</span><input type="text" name="tautan_video" value="<?php echo htmlspecialchars($videoUrl, ENT_QUOTES, "UTF-8"); ?>" placeholder="https://..." required></label>
                <label class="form-field full"><span>Deskripsi *</span><textarea name="deskripsi" rows="4" required><?php echo htmlspecialchars((string) ($it["deskripsi"] ?? ""), ENT_QUOTES, "UTF-8"); ?></textarea></label>
                <div class="form-actions full form-actions-right" style="grid-column: span 2; display: flex; justify-content: center; gap: 12px; margin-top: 12px; width: 100%;">
                    <button type="button" class="btn" data-modal-close>Batal</button>
                    <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
                </div>
                <?php echo csrf_field(); ?>
            </form>
        </div>
    </div>
<?php endforeach; ?>

<script>
document.addEventListener("DOMContentLoaded", function () {
    const filterForm = document.getElementById("pmg-filter-form");
    const searchInput = document.getElementById("pmg-search");
    const tglMulaiInput = document.getElementById("pmg-tgl-mulai");
    const tglSelesaiInput = document.getElementById("pmg-tgl-selesai");
    const statusSelect = document.getElementById("pmg-status-filter");
    const resetBtn = document.getElementById("pmg-reset-btn");
    const tbodyEl = document.getElementById("pmg-tbody");
    const paginationEl = document.getElementById("pmg-pagination");
    const tableWrap = document.getElementById("pmg-admin-table");

    if (filterForm && tbodyEl) {
        let activeRequestController = null;

        function applyLoadingState(isLoading) {
            if (!tableWrap) return;
            if (isLoading) {
                tableWrap.style.opacity = "0.65";
                tableWrap.style.transition = "opacity .18s ease";
            } else {
                tableWrap.style.opacity = "1";
            }
        }

        async function loadFilteredData(page = 1, pushUrl = true) {
            const params = new URLSearchParams();
            params.set("ajax", "1");
            if (searchInput) params.set("q", searchInput.value.trim());
            if (tglMulaiInput) params.set("tgl_mulai", tglMulaiInput.value);
            if (tglSelesaiInput) params.set("tgl_selesai", tglSelesaiInput.value);
            if (statusSelect) params.set("status", statusSelect.value);
            params.set("page", String(page));

            if (activeRequestController) {
                activeRequestController.abort();
            }
            activeRequestController = new AbortController();
            applyLoadingState(true);

            try {
                const response = await fetch("<?php echo BASE_PATH; ?>/dashboard/prakicu-mingguan?" + params.toString(), {
                    method: "GET",
                    headers: { "X-Requested-With": "XMLHttpRequest" },
                    signal: activeRequestController.signal
                });
                if (!response.ok) throw new Error("Gagal memuat data.");
                const result = await response.json();

                tbodyEl.innerHTML = result.rowsHtml || "";
                allMatchingIds = result.allIds || [];
                // Data yang tidak lagi cocok dengan filter dibuang agar tidak ikut diproses
                const stillMatching = new Set(allMatchingIds);
                selectedBulkIds.forEach(function (id) { if (!stillMatching.has(id)) selectedBulkIds.delete(id); });
                if (paginationEl) paginationEl.innerHTML = result.paginationHtml || "";
                if (typeof updateBulkUI === "function") {
                    updateBulkUI();
                }

                if (pushUrl) {
                    const urlParams = new URLSearchParams();
                    if (searchInput && searchInput.value.trim() !== "") urlParams.set("q", searchInput.value.trim());
                    if (tglMulaiInput && tglMulaiInput.value !== "") urlParams.set("tgl_mulai", tglMulaiInput.value);
                    if (tglSelesaiInput && tglSelesaiInput.value !== "") urlParams.set("tgl_selesai", tglSelesaiInput.value);
                    if (statusSelect && statusSelect.value !== "semua") urlParams.set("status", statusSelect.value);
                    if (page > 1) urlParams.set("page", String(page));
                    const nextUrl = "<?php echo BASE_PATH; ?>/dashboard/prakicu-mingguan" + (urlParams.toString() ? "?" + urlParams.toString() : "") + "#pmg-admin-table";
                    window.history.replaceState({}, "", nextUrl);
                }
            } catch (err) {
                if (err.name !== "AbortError") {
                    console.error(err);
                }
            } finally {
                applyLoadingState(false);
            }
        }

        filterForm.addEventListener("submit", function (event) {
            event.preventDefault();
            loadFilteredData(1, true);
        });

        if (resetBtn) {
            resetBtn.addEventListener("click", function (event) {
                event.preventDefault();
                if (searchInput) searchInput.value = "";
                if (tglMulaiInput) tglMulaiInput.value = "";
                if (tglSelesaiInput) tglSelesaiInput.value = "";
                if (statusSelect) statusSelect.value = "semua";
                loadFilteredData(1, true);
            });
        }

        if (paginationEl) {
            paginationEl.addEventListener("click", function (event) {
                const target = event.target;
                if (!(target instanceof HTMLElement)) return;
                const link = target.closest("a");
                if (!link) return;
                event.preventDefault();
                let page = 1;
                try {
                    const href = link.getAttribute("href") || "";
                    const query = href.split("?")[1] || "";
                    const pageFromQuery = new URLSearchParams(query).get("page");
                    page = Math.max(1, Number(pageFromQuery || "1"));
                } catch (_) {}
                loadFilteredData(page, true);
            });
        }
    }

    // Bulk Action Controller Logic
    const headerCheck = document.getElementById("pmg-header-check");
    const countText = document.getElementById("pmg-bulk-count-text");
    const triggerBtn = document.getElementById("pmg-bulk-trigger-btn");
    const dropdownMenu = document.getElementById("pmg-bulk-dropdown-menu");
    const bulkResetBtn = document.getElementById("pmg-bulk-reset-btn");
    const bulkForm = document.getElementById("pmg-bulk-form");
    const bulkActionInput = document.getElementById("pmg-bulk-action-input");
    const idsHolder = document.getElementById("pmg-bulk-ids-holder");

    const selectedBulkIds = new Set();
    let allMatchingIds = <?php echo json_encode($allIds); ?>;

    function updateBulkUI() {
        const visibleChecks = Array.from(document.querySelectorAll(".pmg-item-check"));

        visibleChecks.forEach(function (ch) {
            ch.checked = selectedBulkIds.has(String(ch.value));
        });

        const totalCount = selectedBulkIds.size;
        if (countText) {
            countText.textContent = totalCount + " dari " + allMatchingIds.length + " data dipilih";
        }

        if (headerCheck) {
            const isAll = allMatchingIds.length > 0 && allMatchingIds.every(function (id) {
                return selectedBulkIds.has(id);
            });
            headerCheck.checked = isAll;
            headerCheck.indeterminate = !isAll && totalCount > 0;
        }
    }

    function toggleAll(checked) {
        allMatchingIds.forEach(function (id) {
            if (checked) {
                selectedBulkIds.add(id);
            } else {
                selectedBulkIds.delete(id);
            }
        });
        updateBulkUI();
    }

    function resetBulkSelection() {
        selectedBulkIds.clear();
        updateBulkUI();
    }
    window.resetBulkSelection = resetBulkSelection;
    window.updateBulkUI = updateBulkUI;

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
        if (e.target && e.target.classList.contains("pmg-item-check")) {
            const val = String(e.target.value);
            if (e.target.checked) {
                selectedBulkIds.add(val);
            } else {
                selectedBulkIds.delete(val);
            }
            updateBulkUI();
        }
    });

    document.querySelectorAll("#pmg-bulk-bar button[data-action]").forEach(function (itemBtn) {
        itemBtn.addEventListener("click", function () {
            const action = itemBtn.getAttribute("data-action");
            if (selectedBulkIds.size === 0) {
                alert("Silakan pilih minimal satu data terlebih dahulu.");
                return;
            }

            const count = selectedBulkIds.size;
            let confirmMsg = "";
            if (action === "bulk_archive") {
                confirmMsg = "Yakin ingin mengarsipkan " + count + " data yang dipilih?";
            } else if (action === "bulk_delete") {
                confirmMsg = "Yakin ingin menghapus " + count + " data yang dipilih?";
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

    // Custom Single-Calendar Range Datepicker Logic for Prakicu Mingguan
    (function () {
        const wrapEl = document.getElementById("pmg-date-range-wrap");
        const displayEl = document.getElementById("pmg-date-range-display");
        const tglMulaiInput = document.getElementById("pmg-tgl-mulai");
        const tglSelesaiInput = document.getElementById("pmg-tgl-selesai");
        const clearBtn = document.getElementById("pmg-clear-date-btn");
        const popover = document.getElementById("pmg-dp-popover");
        const titleEl = document.getElementById("pmg-dp-title");
        const monthSelect = document.getElementById("pmg-dp-month-select");
        const yearSelect = document.getElementById("pmg-dp-year-select");
        const daysGrid = document.getElementById("pmg-dp-days-grid");
        const prevBtn = document.getElementById("pmg-dp-prev");
        const nextBtn = document.getElementById("pmg-dp-next");
        const todayBtn = document.getElementById("pmg-dp-today");
        const hintEl = document.getElementById("pmg-dp-hint");

        if (!wrapEl || !displayEl || !tglMulaiInput || !tglSelesaiInput) return;

        const monthNames = [
            "Januari", "Februari", "Maret", "April", "Mei", "Juni",
            "Juli", "Agustus", "September", "Oktober", "November", "Desember"
        ];

        let startDateStr = tglMulaiInput.value || "";
        let endDateStr = tglSelesaiInput.value || "";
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
                            tglMulaiInput.value = startDateStr;
                            tglSelesaiInput.value = endDateStr;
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
                tglMulaiInput.value = startDateStr;
                tglSelesaiInput.value = endDateStr;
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
                tglMulaiInput.value = "";
                tglSelesaiInput.value = "";
                if (clearBtn) clearBtn.classList.remove("visible");
                renderCalendar();
                return;
            }
            const parsed = parseRangeInput(val);
            if (parsed.start) {
                startDateStr = parsed.start;
                tglMulaiInput.value = parsed.start;
                const [y, m] = parsed.start.split("-");
                viewYear = parseInt(y, 10);
                viewMonth = parseInt(m, 10) - 1;
                if (clearBtn) clearBtn.classList.add("visible");
            }
            if (parsed.end) {
                endDateStr = parsed.end;
                tglSelesaiInput.value = parsed.end;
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
            if (e.target.closest("#pmg-clear-date-btn")) return;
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
                tglMulaiInput.value = todayYmd;
                tglSelesaiInput.value = todayYmd;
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
                tglMulaiInput.value = "";
                tglSelesaiInput.value = "";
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

<?php include __DIR__ . '/../../includes/footer.php'; ?>

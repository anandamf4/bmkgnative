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

$pageTitle = "Kelola Peringatan Dini Cuaca 3 Hari - Dashboard BMKG";
require_once __DIR__ . '/../../config/koneksi.php';
require_once __DIR__ . '/../../includes/csrf.php';

$uploadDirFs = __DIR__ . "/../../public/assets/uploads/peringatan-dini-cuaca-3-hari";
$uploadDirWeb = "assets/uploads/peringatan-dini-cuaca-3-hari";
$maxImageBytes = 20 * 1024 * 1024;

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

function ensurePeringatanDiniCuaca3HariTable(mysqli $koneksi): void
{
    $koneksi->query(
        "CREATE TABLE IF NOT EXISTS peringatan_dini_cuaca_3_hari (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            judul VARCHAR(220) NOT NULL,
            deskripsi TEXT NOT NULL,
            gambar TEXT NOT NULL,
            tanggal_berlaku DATE NOT NULL,
            tanggal_berakhir DATE NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'draft',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $res = $koneksi->query("SHOW COLUMNS FROM peringatan_dini_cuaca_3_hari LIKE 'status'");
    if ($res && $res->num_rows === 0) {
        $koneksi->query("ALTER TABLE peringatan_dini_cuaca_3_hari ADD COLUMN status VARCHAR(20) NOT NULL DEFAULT 'draft'");
    }
    if ($res instanceof mysqli_result) {
        $res->free();
    }
}

function autoArchivePreviousPublishPDC3(mysqli $koneksi, int $currentId = 0): void
{
    if ($currentId > 0) {
        $stmt = $koneksi->prepare("UPDATE peringatan_dini_cuaca_3_hari SET status = 'arsip' WHERE status = 'publish' AND id != ?");
        if ($stmt) {
            $stmt->bind_param("i", $currentId);
            $stmt->execute();
            $stmt->close();
        }
    } else {
        $koneksi->query("UPDATE peringatan_dini_cuaca_3_hari SET status = 'arsip' WHERE status = 'publish'");
    }
}

function decodeGambarList(string $json): array
{
    if ($json === "") {
        return [];
    }
    $decoded = json_decode($json, true);
    if (!is_array($decoded)) {
        return [];
    }
    $paths = [];
    foreach ($decoded as $path) {
        if (is_string($path) && $path !== "") {
            $paths[] = $path;
        }
    }
    return $paths;
}

function encodeGambarList(array $paths): string
{
    $clean = [];
    foreach ($paths as $path) {
        if (is_string($path) && $path !== "") {
            $clean[] = $path;
        }
    }
    return json_encode(array_values($clean), JSON_UNESCAPED_SLASHES);
}

function deleteGambarFiles(array $paths): void
{
    foreach ($paths as $path) {
        $fs = __DIR__ . "/../../public/" . ltrim($path, "/");
        if (is_file($fs)) {
            @unlink($fs);
        }
    }
}

function processUploadedGambar(array $files, string $uploadDirFs, string $uploadDirWeb, int $maxBytes, array &$errors): array
{
    $saved = [];
    if (!isset($files["name"]) || !is_array($files["name"])) {
        return $saved;
    }

    $count = count($files["name"]);
    for ($i = 0; $i < $count; $i++) {
        $error = (int) ($files["error"][$i] ?? UPLOAD_ERR_NO_FILE);
        if ($error === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        if ($error !== UPLOAD_ERR_OK) {
            $errors[] = "Upload gambar gagal.";
            continue;
        }
        $size = (int) ($files["size"][$i] ?? 0);
        if ($size > $maxBytes) {
            $errors[] = "Ukuran gambar maksimal 20MB.";
            continue;
        }
        $tmp = (string) ($files["tmp_name"][$i] ?? "");
        $name = (string) ($files["name"][$i] ?? "");
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $mime = (string) (mime_content_type($tmp) ?: "");
        $allowed = [
            "jpg" => "image/jpeg",
            "jpeg" => "image/jpeg",
            "png" => "image/png",
            "webp" => "image/webp",
        ];
        if (!isset($allowed[$ext]) || $allowed[$ext] !== $mime) {
            $errors[] = "Gambar harus JPG/JPEG/PNG/WebP yang valid.";
            continue;
        }
        $fileName = "peringatan-dini-" . date("YmdHis") . "-" . bin2hex(random_bytes(4)) . "." . $ext;
        $targetFs = $uploadDirFs . "/" . $fileName;
        if (@move_uploaded_file($tmp, $targetFs)) {
            $saved[] = $uploadDirWeb . "/" . $fileName;
        } else {
            $errors[] = "Gagal menyimpan gambar.";
        }
    }

    return $saved;
}

function formatTanggalIndo(string $date): string
{
    if (!preg_match("/^\d{4}-\d{2}-\d{2}$/", $date)) {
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

ensurePeringatanDiniCuaca3HariTable($koneksi);

// Handlers POST
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!verify_csrf_token()) {
        $_SESSION["flash_message"] = "Terjadi kesalahan, silakan coba lagi.";
        $_SESSION["flash_type"] = "error";
        header("Location: " . BASE_PATH . "/dashboard/peringatan-dini-cuaca-3-hari");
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
            $stmtArch = $koneksi->prepare("UPDATE peringatan_dini_cuaca_3_hari SET status = 'arsip' WHERE id IN ($placeholders)");
            $ok = false;
            if ($stmtArch) {
                $types = str_repeat("i", count($idsToArchive));
                $stmtArch->bind_param($types, ...$idsToArchive);
                $ok = $stmtArch->execute();
                $stmtArch->close();
            }
            $_SESSION["flash_message"] = $ok ? count($idsToArchive) . " data peringatan dini cuaca 3 hari berhasil diarsipkan." : "Gagal mengarsipkan data terpilih.";
            $_SESSION["flash_type"] = $ok ? "success" : "error";
        } else {
            $_SESSION["flash_message"] = "Tidak ada data yang dipilih untuk diarsipkan.";
            $_SESSION["flash_type"] = "error";
        }
        header("Location: " . BASE_PATH . "/dashboard/peringatan-dini-cuaca-3-hari");
        exit;
    }

    // 2. Bulk Delete
    if ($action === "bulk_delete") {
        if ($_SESSION['role'] !== 'admin') {
            $_SESSION["flash_message"] = "Akses ditolak: Hanya role admin yang diizinkan menghapus data.";
            $_SESSION["flash_type"] = "error";
            header("Location: " . BASE_PATH . "/dashboard/peringatan-dini-cuaca-3-hari");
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
            $stmtSel = $koneksi->prepare("SELECT gambar FROM peringatan_dini_cuaca_3_hari WHERE id IN ($placeholders)");
            if ($stmtSel) {
                $stmtSel->bind_param($types, ...$idsToDelete);
                $stmtSel->execute();
                $resGet = $stmtSel->get_result();
                if ($resGet instanceof mysqli_result) {
                    while ($rowGet = $resGet->fetch_assoc()) {
                        deleteGambarFiles(decodeGambarList((string) ($rowGet["gambar"] ?? "")));
                    }
                    $resGet->free();
                }
                $stmtSel->close();
            }
            $stmtDel = $koneksi->prepare("DELETE FROM peringatan_dini_cuaca_3_hari WHERE id IN ($placeholders)");
            $ok = false;
            if ($stmtDel) {
                $stmtDel->bind_param($types, ...$idsToDelete);
                $ok = $stmtDel->execute();
                $stmtDel->close();
            }
            $_SESSION["flash_message"] = $ok ? count($idsToDelete) . " data peringatan dini cuaca 3 hari berhasil dihapus." : "Gagal menghapus data terpilih.";
            $_SESSION["flash_type"] = $ok ? "success" : "error";
        } else {
            $_SESSION["flash_message"] = "Tidak ada data yang dipilih untuk dihapus.";
            $_SESSION["flash_type"] = "error";
        }
        header("Location: " . BASE_PATH . "/dashboard/peringatan-dini-cuaca-3-hari");
        exit;
    }

    // 3. Single Delete
    if ($action === "delete") {
        if ($_SESSION['role'] !== 'admin') {
            $_SESSION["flash_message"] = "Akses ditolak: Hanya role admin yang diizinkan menghapus data peringatan 3 hari.";
            $_SESSION["flash_type"] = "error";
            header("Location: " . BASE_PATH . "/dashboard/peringatan-dini-cuaca-3-hari");
            exit;
        }

        $stmtGet = $koneksi->prepare("SELECT gambar FROM peringatan_dini_cuaca_3_hari WHERE id = ? LIMIT 1");
        if ($stmtGet) {
            $stmtGet->bind_param("i", $id);
            $stmtGet->execute();
            $resGet = $stmtGet->get_result();
            $rowGet = ($resGet instanceof mysqli_result) ? $resGet->fetch_assoc() : null;
            if ($resGet instanceof mysqli_result) {
                $resGet->free();
            }
            $stmtGet->close();

            $stmtDel = $koneksi->prepare("DELETE FROM peringatan_dini_cuaca_3_hari WHERE id = ?");
            if ($stmtDel) {
                $stmtDel->bind_param("i", $id);
                $ok = $stmtDel->execute();
                $stmtDel->close();
                if ($ok && is_array($rowGet)) {
                    deleteGambarFiles(decodeGambarList((string) ($rowGet["gambar"] ?? "")));
                }
                $_SESSION["flash_message"] = $ok ? "Data peringatan dini cuaca 3 hari berhasil dihapus." : "Gagal menghapus data.";
                $_SESSION["flash_type"] = $ok ? "success" : "error";
            }
        }
        header("Location: " . BASE_PATH . "/dashboard/peringatan-dini-cuaca-3-hari");
        exit;
    }

    // 4. Create / Edit
    $judul = cleanText((string) ($_POST["judul"] ?? ""));
    $deskripsi = cleanMultiline((string) ($_POST["deskripsi"] ?? ""));
    $tanggalBerlaku = cleanText((string) ($_POST["tanggal_berlaku"] ?? ""));
    $tanggalBerakhir = cleanText((string) ($_POST["tanggal_berakhir"] ?? ""));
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
    if (!preg_match("/^\d{4}-\d{2}-\d{2}$/", $tanggalBerlaku)) {
        $errors[] = "Tanggal berlaku wajib valid.";
    }
    if (!preg_match("/^\d{4}-\d{2}-\d{2}$/", $tanggalBerakhir)) {
        $errors[] = "Tanggal berakhir wajib valid.";
    }
    if ($tanggalBerlaku !== "" && $tanggalBerakhir !== "" && $tanggalBerakhir < $tanggalBerlaku) {
        $errors[] = "Tanggal berakhir tidak boleh lebih awal dari tanggal berlaku.";
    }

    $gambarPaths = [];
    $oldGambarPaths = [];

    if ($action === "edit") {
        $keepGambar = $_POST["keep_gambar"] ?? [];
        if (!is_array($keepGambar)) {
            $keepGambar = [];
        }
        foreach ($keepGambar as $path) {
            if (is_string($path) && $path !== "") {
                $gambarPaths[] = $path;
            }
        }

        $stmtCurrent = $koneksi->prepare("SELECT gambar FROM peringatan_dini_cuaca_3_hari WHERE id = ? LIMIT 1");
        if ($stmtCurrent) {
            $stmtCurrent->bind_param("i", $id);
            $stmtCurrent->execute();
            $resCurrent = $stmtCurrent->get_result();
            $rowCurrent = ($resCurrent instanceof mysqli_result) ? $resCurrent->fetch_assoc() : null;
            if ($resCurrent instanceof mysqli_result) {
                $resCurrent->free();
            }
            $stmtCurrent->close();
            $oldGambarPaths = decodeGambarList((string) ($rowCurrent["gambar"] ?? ""));
        }
    }

    $newUploads = processUploadedGambar(
        $_FILES["gambar"] ?? [],
        $uploadDirFs,
        $uploadDirWeb,
        $maxImageBytes,
        $errors
    );
    $gambarPaths = array_merge($gambarPaths, $newUploads);

    if ($action === "create" && count($gambarPaths) === 0) {
        $errors[] = "Minimal satu gambar wajib diupload.";
    }
    if ($action === "edit" && count($gambarPaths) === 0) {
        $errors[] = "Minimal satu gambar harus tersisa.";
    }

    if (count($errors) > 0) {
        deleteGambarFiles($newUploads);
        $_SESSION["flash_message"] = implode(" ", array_unique($errors));
        $_SESSION["flash_type"] = "error";
        header("Location: " . BASE_PATH . "/dashboard/peringatan-dini-cuaca-3-hari");
        exit;
    }

    $gambarJson = encodeGambarList($gambarPaths);

    if ($action === "edit") {
        if ($statusInput === "publish") {
            autoArchivePreviousPublishPDC3($koneksi, $id);
        }
        $stmt = $koneksi->prepare(
            "UPDATE peringatan_dini_cuaca_3_hari SET judul=?, deskripsi=?, gambar=?, tanggal_berlaku=?, tanggal_berakhir=?, status=? WHERE id=?"
        );
        if ($stmt) {
            $stmt->bind_param("ssssssi", $judul, $deskripsi, $gambarJson, $tanggalBerlaku, $tanggalBerakhir, $statusInput, $id);
            $ok = $stmt->execute();
            $stmt->close();
            if ($ok) {
                $removed = array_diff($oldGambarPaths, $gambarPaths);
                deleteGambarFiles(array_values($removed));
            }
            $_SESSION["flash_message"] = $ok ? "Data peringatan dini cuaca 3 hari berhasil diperbarui." : "Gagal memperbarui data.";
            $_SESSION["flash_type"] = $ok ? "success" : "error";
        }
    } else {
        if ($statusInput === "publish") {
            autoArchivePreviousPublishPDC3($koneksi, 0);
        }
        $stmt = $koneksi->prepare(
            "INSERT INTO peringatan_dini_cuaca_3_hari (judul, deskripsi, gambar, tanggal_berlaku, tanggal_berakhir, status) VALUES (?, ?, ?, ?, ?, ?)"
        );
        if ($stmt) {
            $stmt->bind_param("ssssss", $judul, $deskripsi, $gambarJson, $tanggalBerlaku, $tanggalBerakhir, $statusInput);
            $ok = $stmt->execute();
            $stmt->close();
            $_SESSION["flash_message"] = $ok ? "Data peringatan dini cuaca 3 hari berhasil disimpan." : "Gagal menyimpan data.";
            $_SESSION["flash_type"] = $ok ? "success" : "error";
        }
    }

    header("Location: " . BASE_PATH . "/dashboard/peringatan-dini-cuaca-3-hari");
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
    $whereClauses[] = "(judul LIKE ? OR deskripsi LIKE ?)";
    $searchWildcard = "%" . $filterSearch . "%";
    $whereParams[] = $searchWildcard;
    $whereParams[] = $searchWildcard;
    $whereTypes .= "ss";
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
$countSql = "SELECT COUNT(*) AS total FROM peringatan_dini_cuaca_3_hari" . $whereSql;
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

$dataSql = "SELECT * FROM peringatan_dini_cuaca_3_hari" . $whereSql . " ORDER BY id DESC LIMIT ? OFFSET ?";
$dataTypes = $whereTypes . "ii";
$dataParams = array_merge($whereParams, [$perPage, $offset]);

$stmtData = $koneksi->prepare($dataSql);
if ($stmtData && $dataTypes !== "") {
    $stmtData->bind_param($dataTypes, ...$dataParams);
}

// Semua ID yang cocok dengan filter (lintas halaman), untuk "pilih semua"
$allIds = [];
$stmtIds = $koneksi->prepare("SELECT id FROM peringatan_dini_cuaca_3_hari" . $whereSql);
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

function renderPDC3Rows(array $items, int $startNo, array $allowedRoles): string
{
    if (count($items) === 0) {
        return '<tr><td colspan="8" style="text-align: center;">Belum ada data peringatan dini cuaca 3 hari.</td></tr>';
    }

    ob_start();
    foreach ($items as $idx => $it):
        $id = (int) ($it["id"] ?? 0);
        $gambarList = decodeGambarList((string) ($it["gambar"] ?? ""));
        $fileCount = count($gambarList);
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
            <td style="text-align: center;"><input type="checkbox" class="pdc3-item-check phh-checkbox" value="<?php echo $id; ?>"></td>
            <td style="text-align: center;"><?php echo (int) ($startNo + $idx); ?></td>
            <td style="text-align: center;"><?php echo htmlspecialchars((string) ($it["judul"] ?? ""), ENT_QUOTES, "UTF-8"); ?></td>
            <td style="text-align: center;"><?php echo htmlspecialchars(formatTanggalIndo((string) ($it["tanggal_berlaku"] ?? "")), ENT_QUOTES, "UTF-8"); ?></td>
            <td style="text-align: center;"><?php echo htmlspecialchars(formatTanggalIndo((string) ($it["tanggal_berakhir"] ?? "")), ENT_QUOTES, "UTF-8"); ?></td>
            <td style="text-align: center;"><?php echo $fileCount; ?> File</td>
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
                            <form method="post" onsubmit="return confirm('Yakin ingin menghapus data ini?');" style="margin:0;padding:0;" action="<?php echo BASE_PATH; ?>/dashboard/peringatan-dini-cuaca-3-hari">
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

function renderPDC3Pagination(int $page, int $totalPages, string $filterSearch, string $filterTglMulai, string $filterTglSelesai, string $filterStatus): string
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
        return BASE_PATH . "/dashboard/peringatan-dini-cuaca-3-hari?" . http_build_query($queryParams) . "#pdc3-admin-table";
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
    $rowsHtml = renderPDC3Rows($items, $offset + 1, $allowedRoles);
    $paginationHtml = renderPDC3Pagination($page, $totalPages, $filterSearch, $filterTglMulai, $filterTglSelesai, $filterStatus);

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

    <section class="card berita-admin-card" id="pdc3-admin-table">
        <div class="berita-admin-top">
            <h3>Kelola Peringatan Dini Cuaca 3 Hari</h3>
            <button type="button" class="btn btn-primary" data-modal-open="#modal-create-pdc3">+ Tambah Data</button>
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

        #pdc3-admin-table table {
            width: 100% !important;
            min-width: 780px !important;
        }
        #pdc3-admin-table th, 
        #pdc3-admin-table td {
            text-align: center !important;
            vertical-align: middle !important;
        }
        #pdc3-admin-table th:nth-child(1), #pdc3-admin-table td:nth-child(1) { width: 40px; white-space: nowrap; text-align: center !important; }
        #pdc3-admin-table th:nth-child(2), #pdc3-admin-table td:nth-child(2) { width: 50px; white-space: nowrap; text-align: center !important; }
        #pdc3-admin-table th:nth-child(3), #pdc3-admin-table td:nth-child(3) { min-width: 220px; max-width: 320px; word-break: break-word; white-space: normal; line-height: 1.5; padding: 12px 16px; text-align: center !important; }
        #pdc3-admin-table th:nth-child(4), #pdc3-admin-table td:nth-child(4) { width: 140px; white-space: nowrap; text-align: center !important; }
        #pdc3-admin-table th:nth-child(5), #pdc3-admin-table td:nth-child(5) { width: 140px; white-space: nowrap; text-align: center !important; }
        #pdc3-admin-table th:nth-child(6), #pdc3-admin-table td:nth-child(6) { width: 80px; white-space: nowrap; text-align: center !important; }
        #pdc3-admin-table th:nth-child(7), #pdc3-admin-table td:nth-child(7) { width: 110px; white-space: nowrap; text-align: center !important; }
        #pdc3-admin-table th:nth-child(8), #pdc3-admin-table td:nth-child(8) { width: 100px; white-space: nowrap; text-align: center !important; }
        #pdc3-admin-table td.table-actions {
            display: table-cell !important;
            vertical-align: middle !important;
            text-align: center !important;
        }
        
        .badge.bg-success { background-color: #22c55e !important; color: #ffffff !important; font-size: 11px; font-weight: 600; padding: 4px 10px; border-radius: 9999px; letter-spacing: 0.3px; display: inline-block; }
        .badge.bg-warning { background-color: #f97316 !important; color: #ffffff !important; font-size: 11px; font-weight: 600; padding: 4px 10px; border-radius: 9999px; letter-spacing: 0.3px; display: inline-block; }
        .badge.bg-secondary { background-color: #64748b !important; color: #ffffff !important; font-size: 11px; font-weight: 600; padding: 4px 10px; border-radius: 9999px; letter-spacing: 0.3px; display: inline-block; }
        
        .phh-action-btns-wrap {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            vertical-align: middle;
        }
        </style>

        <!-- Toolbar Filter -->
        <div class="request-table-toolbar">
            <form method="get" class="phh-filter-form" id="pdc3-filter-form" action="<?php echo BASE_PATH; ?>/dashboard/peringatan-dini-cuaca-3-hari#pdc3-admin-table">
                <input type="text" name="q" id="pdc3-search" value="<?php echo htmlspecialchars($filterSearch, ENT_QUOTES, "UTF-8"); ?>" placeholder="Masukkan judul..." class="phh-search-input">
                
                <div class="phh-date-range-container" id="pdc3-date-range-wrap">
                    <svg class="phh-cal-icon" viewBox="0 0 24 24"><path d="M19 4h-1V2h-2v2H8V2H6v2H5c-1.11 0-1.99.9-1.99 2L3 20c0 1.1.89 2 2 2h14c1.1 0 2-.9 2-2V6c0-1.1-.9-2-2-2zm0 16H5V10h14v10zm0-12H5V6h14v2z"/></svg>
                    <input type="text" id="pdc3-date-range-display" class="phh-date-range-input" placeholder="dd/mm/yyyy → dd/mm/yyyy">
                    <input type="hidden" name="tgl_mulai" id="pdc3-tgl-mulai" value="<?php echo htmlspecialchars($filterTglMulai, ENT_QUOTES, "UTF-8"); ?>">
                    <input type="hidden" name="tgl_selesai" id="pdc3-tgl-selesai" value="<?php echo htmlspecialchars($filterTglSelesai, ENT_QUOTES, "UTF-8"); ?>">
                    <button type="button" id="pdc3-clear-date-btn" title="Hapus Tanggal" class="phh-clear-date-btn <?php echo ($filterTglMulai !== "" || $filterTglSelesai !== "") ? 'visible' : ''; ?>">&times;</button>
                    
                    <div class="phh-datepicker-popover" id="pdc3-dp-popover">
                        <div class="phh-dp-header">
                            <button type="button" class="phh-dp-nav-btn" id="pdc3-dp-prev">&lsaquo;</button>
                            <div class="phh-dp-month-title" id="pdc3-dp-title">
                                <select id="pdc3-dp-month-select" class="phh-dp-select" aria-label="Pilih Bulan"></select>
                                <select id="pdc3-dp-year-select" class="phh-dp-select" aria-label="Pilih Tahun"></select>
                            </div>
                            <button type="button" class="phh-dp-nav-btn" id="pdc3-dp-next">&rsaquo;</button>
                        </div>
                        <div class="phh-dp-weekdays">
                            <div>Min</div><div>Sen</div><div>Sel</div><div>Rab</div><div>Kam</div><div>Jum</div><div>Sab</div>
                        </div>
                        <div class="phh-dp-days" id="pdc3-dp-days-grid"></div>
                        <div class="phh-dp-footer">
                            <span class="phh-dp-hint" id="pdc3-dp-hint">Pilih rentang tanggal</span>
                            <button type="button" class="phh-dp-today-btn" id="pdc3-dp-today">Hari Ini</button>
                        </div>
                    </div>
                </div>

                <select name="status" id="pdc3-status-filter" class="phh-status-select">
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

                <a href="<?php echo BASE_PATH; ?>/dashboard/peringatan-dini-cuaca-3-hari#pdc3-admin-table" class="btn phh-btn-reset-main" id="pdc3-reset-btn" title="Refresh / Reset Filter" aria-label="Reset Filter">
                    <svg viewBox="0 0 24 24" style="width: 16px; height: 16px; fill: currentColor;"><path d="M17.65 6.35A7.958 7.958 0 0 0 12 4c-4.42 0-7.99 3.58-7.99 8s3.57 8 7.99 8c3.73 0 6.84-2.55 7.73-6h-2.08A5.99 5.99 0 0 1 12 18c-3.31 0-6-2.69-6-6s2.69-6 6-6c1.66 0 3.14.69 4.22 1.78L13 11h7V4l-2.35 2.35z"/></svg>
                </a>
                </div>
            </form>
        </div>

        <!-- Bulk Action Toolbar Bar -->
        <div class="phh-bulk-bar" id="pdc3-bulk-bar">
            <div class="phh-bulk-left">
                <div class="phh-bulk-info-badge">
                    <div>
                        <div class="phh-bulk-count-text" id="pdc3-bulk-count-text">0 data dipilih</div>
                        <div class="phh-bulk-subtext">Pilih beberapa data untuk melakukan aksi massal.</div>
                    </div>
                </div>
            </div>
            
            <div class="phh-bulk-right">
                <button type="button" class="phh-btn-bulk-reset" id="pdc3-bulk-reset-btn">
                    <svg viewBox="0 0 24 24" class="phh-bulk-reset-icon"><path d="M17.65 6.35A7.958 7.958 0 0 0 12 4c-4.42 0-7.99 3.58-7.99 8s3.57 8 7.99 8c3.73 0 6.84-2.55 7.73-6h-2.08A5.99 5.99 0 0 1 12 18c-3.31 0-6-2.69-6-6s2.69-6 6-6c1.66 0 3.14.69 4.22 1.78L13 11h7V4l-2.35 2.35z"/></svg>
                    <span>Reset</span>
                </button>

                <button type="button" class="phh-btn-bulk-archive" id="pdc3-bulk-opt-archive" data-action="bulk_archive">
                    <svg viewBox="0 0 24 24" class="phh-bulk-archive-icon"><path d="M20.54 5.23l-1.39-1.68C18.88 3.21 18.47 3 18 3H6c-.47 0-.88.21-1.16.55L3.46 5.23C3.17 5.57 3 6.02 3 6.5V19c0 1.1.9 2 2 2h14c1.1 0 2-.9 2-2V6.5c0-.48-.17-.93-.46-1.27zM12 17.5L6.5 12H10v-2h4v2h3.5L12 17.5zM5.12 5l.81-1h12.14l.81 1H5.12z"/></svg>
                    <span>Arsipkan</span>
                </button>

                <?php if ($_SESSION['role'] === 'admin'): ?>
                <button type="button" class="phh-btn-bulk-delete" id="pdc3-bulk-opt-delete" data-action="bulk_delete">
                    <svg viewBox="0 0 24 24" class="phh-bulk-delete-icon"><path d="M6 19c0 1.1.9 2 2 2h8c1.1 0 2-.9 2-2V7H6v12zM19 4h-3.5l-1-1h-5l-1 1H5v2h14V4z"/></svg>
                    <span>Hapus</span>
                </button>
                <?php endif; ?>
            </div>
        </div>

        <!-- Form tersembunyi untuk submit Bulk Action -->
        <form id="pdc3-bulk-form" method="post" action="<?php echo BASE_PATH; ?>/dashboard/peringatan-dini-cuaca-3-hari">
            <input type="hidden" name="action" id="pdc3-bulk-action-input" value="">
            <div id="pdc3-bulk-ids-holder"></div>
            <?php echo csrf_field(); ?>
        </form>

        <div class="request-table-scroll" style="margin-top: 10px;">
            <table class="request-table">
                <thead>
                    <tr>
                        <th style="width: 40px; text-align: center;"><input type="checkbox" id="pdc3-header-check" class="phh-checkbox" title="Pilih semua data (semua halaman)" aria-label="Pilih semua data di semua halaman"></th>
                        <th style="width: 50px; text-align: center;">No</th>
                        <th style="text-align: center;">Judul</th>
                        <th style="text-align: center;">Tanggal Berlaku</th>
                        <th style="text-align: center;">Tanggal Berakhir</th>
                        <th style="text-align: center;">File</th>
                        <th style="text-align: center;">Status</th>
                        <th style="text-align: center;">Aksi</th>
                    </tr>
                </thead>
                <tbody id="pdc3-tbody">
                    <?php echo renderPDC3Rows($items, $offset + 1, $allowedRoles); ?>
                </tbody>
            </table>
        </div>

        <div id="pdc3-pagination">
            <?php echo renderPDC3Pagination($page, $totalPages, $filterSearch, $filterTglMulai, $filterTglSelesai, $filterStatus); ?>
        </div>
    </section>
</section>

<!-- Modal Create -->
<div class="modal" id="modal-create-pdc3" aria-hidden="true">
    <div class="modal-backdrop" data-modal-close></div>
    <div class="modal-dialog" role="dialog" aria-modal="true" aria-label="Tambah Peringatan Dini Cuaca 3 Hari">
        <div class="modal-header">
            <h3>Tambah Data Peringatan Dini Cuaca 3 Hari</h3>
            <button type="button" class="modal-close" data-modal-close aria-label="Tutup">&times;</button>
        </div>
        <form method="post" enctype="multipart/form-data" class="modal-body form-grid pdc3-form" action="<?php echo BASE_PATH; ?>/dashboard/peringatan-dini-cuaca-3-hari">
            <input type="hidden" name="action" value="create">
            <label class="form-field full"><span>Judul *</span><input type="text" name="judul" required></label>
            <label class="form-field full"><span>Deskripsi *</span><textarea name="deskripsi" rows="4" required></textarea></label>
            <label class="form-field"><span>Tanggal Berlaku *</span><input type="date" name="tanggal_berlaku" required></label>
            <label class="form-field"><span>Tanggal Berakhir *</span><input type="date" name="tanggal_berakhir" required></label>
            <label class="form-field full">
                <span>Status *</span>
                <select name="status" required style="width: 100%; height: 38px; border: 1px solid #d1d5db; border-radius: 6px; padding: 0 10px;">
                    <option value="publish">Publish</option>
                    <option value="terjadwal">Terjadwal</option>
                    <option value="draft" selected>Draft</option>
                </select>
            </label>
            <div class="form-field full">
                <span>Upload Gambar (Max 20MB) *</span>
                <div class="pdc3-upload-list" data-pdc3-upload-list>
                    <div class="pdc3-upload-row">
                        <input type="file" name="gambar[]" accept="image/jpeg,image/png,image/webp" required>
                        <button type="button" class="icon-btn danger pdc3-remove-upload" aria-label="Hapus gambar" hidden>
                            <svg viewBox="0 0 24 24"><path d="M6 7h12l-1 14H7L6 7zm3-3h6l1 2H8l1-2z"/></svg>
                        </button>
                    </div>
                </div>
                <button type="button" class="btn pdc3-add-upload" data-pdc3-add-upload style="margin-top: 10px;">+ Tambah Gambar</button>
            </div>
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
    $gambarList = decodeGambarList((string) ($it["gambar"] ?? ""));
    $statusVal = strtolower((string) ($it["status"] ?? "draft"));
    ?>
    <div class="modal" id="modal-view-<?php echo $id; ?>" aria-hidden="true">
        <div class="modal-backdrop" data-modal-close></div>
        <div class="modal-dialog" role="dialog" aria-modal="true" aria-label="Detail Peringatan Dini Cuaca 3 Hari">
            <div class="modal-header">
                <h3>Detail Peringatan Dini Cuaca 3 Hari</h3>
                <button type="button" class="modal-close" data-modal-close aria-label="Tutup">&times;</button>
            </div>
            <div class="modal-body request-detail">
                <p><strong>Judul:</strong> <?php echo htmlspecialchars((string) ($it["judul"] ?? ""), ENT_QUOTES, "UTF-8"); ?></p>
                <p><strong>Tanggal Berlaku:</strong> <?php echo htmlspecialchars(formatTanggalIndo((string) ($it["tanggal_berlaku"] ?? "")), ENT_QUOTES, "UTF-8"); ?></p>
                <p><strong>Tanggal Berakhir:</strong> <?php echo htmlspecialchars(formatTanggalIndo((string) ($it["tanggal_berakhir"] ?? "")), ENT_QUOTES, "UTF-8"); ?></p>
                <p><strong>Status:</strong> <?php echo strtoupper($statusVal); ?></p>
                <p><strong>Deskripsi:</strong></p>
                <div class="pdc3-view-desc"><?php echo nl2br(htmlspecialchars((string) ($it["deskripsi"] ?? ""), ENT_QUOTES, "UTF-8")); ?></div>
                <p><strong>Jumlah File:</strong> <?php echo count($gambarList); ?> file</p>
                <?php if (count($gambarList) > 0): ?>
                    <div class="pdc3-view-images" style="display: flex; gap: 10px; flex-wrap: wrap; margin-top: 10px;">
                        <?php foreach ($gambarList as $img): ?>
                            <?php
                            $imgWeb = BASE_PATH . "/" . ltrim($img, '/');
                            ?>
                            <img src="<?php echo htmlspecialchars($imgWeb, ENT_QUOTES, "UTF-8"); ?>" class="berita-view-image" alt="Peringatan Dini Cuaca 3 Hari" style="max-width: 200px; max-height: 150px; border: 1px solid #ccc; border-radius: 4px; object-fit: cover;">
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="modal" id="modal-edit-<?php echo $id; ?>" aria-hidden="true">
        <div class="modal-backdrop" data-modal-close></div>
        <div class="modal-dialog" role="dialog" aria-modal="true" aria-label="Edit Peringatan Dini Cuaca 3 Hari">
            <div class="modal-header">
                <h3>Edit Data Peringatan Dini Cuaca 3 Hari</h3>
                <button type="button" class="modal-close" data-modal-close aria-label="Tutup">&times;</button>
            </div>
            <form method="post" enctype="multipart/form-data" class="modal-body form-grid pdc3-form" action="<?php echo BASE_PATH; ?>/dashboard/peringatan-dini-cuaca-3-hari">
                <input type="hidden" name="action" value="edit">
                <input type="hidden" name="id" value="<?php echo $id; ?>">
                <label class="form-field full"><span>Judul *</span><input type="text" name="judul" value="<?php echo htmlspecialchars((string) ($it["judul"] ?? ""), ENT_QUOTES, "UTF-8"); ?>" required></label>
                <label class="form-field full"><span>Deskripsi *</span><textarea name="deskripsi" rows="4" required><?php echo htmlspecialchars((string) ($it["deskripsi"] ?? ""), ENT_QUOTES, "UTF-8"); ?></textarea></label>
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
                <div class="form-field full">
                    <span>Gambar Saat Ini</span>
                    <?php if (count($gambarList) > 0): ?>
                        <div class="pdc3-existing-list" style="display: flex; gap: 10px; flex-wrap: wrap; margin-top: 10px;">
                            <?php foreach ($gambarList as $img): ?>
                                <?php
                                $imgWeb = BASE_PATH . "/" . ltrim($img, '/');
                                ?>
                                <div class="pdc3-existing-item" style="position: relative; display: inline-block;">
                                    <img src="<?php echo htmlspecialchars($imgWeb, ENT_QUOTES, "UTF-8"); ?>" alt="Gambar" style="width: 100px; height: 75px; object-fit: cover; border-radius: 4px; border: 1px solid #ccc;">
                                    <input type="hidden" name="keep_gambar[]" value="<?php echo htmlspecialchars($img, ENT_QUOTES, "UTF-8"); ?>">
                                    <button type="button" class="icon-btn danger pdc3-remove-existing" aria-label="Hapus gambar" style="position: absolute; top: -8px; right: -8px; width: 28px; height: 28px; padding: 4px; border-radius: 50%; font-size: 10px; z-index: 1; background: #c34444; border-color: #c34444;">
                                        <svg viewBox="0 0 24 24" style="width: 14px; height: 14px;"><path d="M6 7h12l-1 14H7L6 7zm3-3h6l1 2H8l1-2z"/></svg>
                                    </button>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <p>Belum ada gambar.</p>
                    <?php endif; ?>
                </div>
                <div class="form-field full">
                    <span>Tambah Gambar Baru (Max 20MB)</span>
                    <div class="pdc3-upload-list" data-pdc3-upload-list>
                        <div class="pdc3-upload-row">
                            <input type="file" name="gambar[]" accept="image/jpeg,image/png,image/webp">
                            <button type="button" class="icon-btn danger pdc3-remove-upload" aria-label="Hapus gambar" hidden>
                                <svg viewBox="0 0 24 24"><path d="M6 7h12l-1 14H7L6 7zm3-3h6l1 2H8l1-2z"/></svg>
                            </button>
                        </div>
                    </div>
                    <button type="button" class="btn pdc3-add-upload" data-pdc3-add-upload style="margin-top: 10px;">+ Tambah Gambar</button>
                </div>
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
    const filterForm = document.getElementById("pdc3-filter-form");
    const searchInput = document.getElementById("pdc3-search");
    const tglMulaiInput = document.getElementById("pdc3-tgl-mulai");
    const tglSelesaiInput = document.getElementById("pdc3-tgl-selesai");
    const statusSelect = document.getElementById("pdc3-status-filter");
    const resetBtn = document.getElementById("pdc3-reset-btn");
    const tbodyEl = document.getElementById("pdc3-tbody");
    const paginationEl = document.getElementById("pdc3-pagination");
    const tableWrap = document.getElementById("pdc3-admin-table");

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
                const response = await fetch("<?php echo BASE_PATH; ?>/dashboard/peringatan-dini-cuaca-3-hari?" + params.toString(), {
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
                    const nextUrl = "<?php echo BASE_PATH; ?>/dashboard/peringatan-dini-cuaca-3-hari" + (urlParams.toString() ? "?" + urlParams.toString() : "") + "#pdc3-admin-table";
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
                const clearDateBtn = document.getElementById("pdc3-clear-date-btn");
                if (clearDateBtn) clearDateBtn.click();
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

    function refreshUploadRows(list) {
        const rows = list.querySelectorAll(".pdc3-upload-row");
        rows.forEach(function (row, idx) {
            const removeBtn = row.querySelector(".pdc3-remove-upload");
            if (!removeBtn) return;
            removeBtn.hidden = rows.length <= 1;
            const input = row.querySelector('input[type="file"]');
            if (input && idx === 0 && list.closest("#modal-create-pdc3")) {
                input.required = rows.length === 1;
            }
        });
    }

    document.querySelectorAll("[data-pdc3-add-upload]").forEach(function (btn) {
        btn.addEventListener("click", function () {
            const form = btn.closest(".pdc3-form");
            if (!form) return;
            const list = form.querySelector("[data-pdc3-upload-list]");
            if (!list) return;
            const firstRow = list.querySelector(".pdc3-upload-row");
            if (!firstRow) return;
            const clone = firstRow.cloneNode(true);
            const input = clone.querySelector('input[type="file"]');
            if (input) {
                input.value = "";
                input.required = false;
            }
            list.appendChild(clone);
            refreshUploadRows(list);
        });
    });

    document.addEventListener("click", function (event) {
        const removeUpload = event.target.closest(".pdc3-remove-upload");
        if (removeUpload) {
            const row = removeUpload.closest(".pdc3-upload-row");
            const list = removeUpload.closest("[data-pdc3-upload-list]");
            if (!row || !list) return;
            const rows = list.querySelectorAll(".pdc3-upload-row");
            if (rows.length <= 1) return;
            row.remove();
            refreshUploadRows(list);
            return;
        }

        const removeExisting = event.target.closest(".pdc3-remove-existing");
        if (removeExisting) {
            const item = removeExisting.closest(".pdc3-existing-item");
            if (item) item.remove();
        }
    });

    document.querySelectorAll("[data-pdc3-upload-list]").forEach(refreshUploadRows);

    // Bulk Action Controller Logic
    const headerCheck = document.getElementById("pdc3-header-check");
    const countText = document.getElementById("pdc3-bulk-count-text");
    const triggerBtn = document.getElementById("pdc3-bulk-trigger-btn");
    const dropdownMenu = document.getElementById("pdc3-bulk-dropdown-menu");
    const bulkResetBtn = document.getElementById("pdc3-bulk-reset-btn");
    const bulkForm = document.getElementById("pdc3-bulk-form");
    const bulkActionInput = document.getElementById("pdc3-bulk-action-input");
    const idsHolder = document.getElementById("pdc3-bulk-ids-holder");

    const selectedBulkIds = new Set();
    let allMatchingIds = <?php echo json_encode($allIds); ?>;

    function updateBulkUI() {
        const visibleChecks = Array.from(document.querySelectorAll(".pdc3-item-check"));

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
        if (e.target && e.target.classList.contains("pdc3-item-check")) {
            const val = String(e.target.value);
            if (e.target.checked) {
                selectedBulkIds.add(val);
            } else {
                selectedBulkIds.delete(val);
            }
            updateBulkUI();
        }
    });

    document.querySelectorAll("#pdc3-bulk-bar button[data-action]").forEach(function (itemBtn) {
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

    // Custom Single-Calendar Range Datepicker Logic
    (function () {
        const wrapEl = document.getElementById("pdc3-date-range-wrap");
        const displayEl = document.getElementById("pdc3-date-range-display");
        const tglMulaiInput = document.getElementById("pdc3-tgl-mulai");
        const tglSelesaiInput = document.getElementById("pdc3-tgl-selesai");
        const clearBtn = document.getElementById("pdc3-clear-date-btn");
        const popover = document.getElementById("pdc3-dp-popover");
        const titleEl = document.getElementById("pdc3-dp-title");
        const monthSelect = document.getElementById("pdc3-dp-month-select");
        const yearSelect = document.getElementById("pdc3-dp-year-select");
        const daysGrid = document.getElementById("pdc3-dp-days-grid");
        const prevBtn = document.getElementById("pdc3-dp-prev");
        const nextBtn = document.getElementById("pdc3-dp-next");
        const todayBtn = document.getElementById("pdc3-dp-today");
        const hintEl = document.getElementById("pdc3-dp-hint");

        if (!wrapEl || !displayEl || !tglMulaiInput || !tglSelesaiInput) return;

        const monthNames = [
            "Januari", "Februari", "Maret", "April", "Mei", "Juni",
            "Juli", "Agustus", "September", "Oktober", "November", "Desember"
        ];

        let startDateStr = tglMulaiInput.value || "";
        let endDateStr = tglSelesaiInput.value || "";
        let selectingState = false; // true if startDate selected, waiting for endDate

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
            if (e.target.closest("#pdc3-clear-date-btn")) return;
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

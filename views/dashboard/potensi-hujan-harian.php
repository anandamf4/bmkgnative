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

$pageTitle = "Kelola Potensi Hujan Harian - Dashboard BMKG";
require_once __DIR__ . '/../../config/koneksi.php';
require_once __DIR__ . '/../../includes/csrf.php';

$uploadDirFs = __DIR__ . "/../../public/assets/uploads/potensi-hujan-harian";
$uploadDirWeb = "assets/uploads/potensi-hujan-harian";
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

function ensurePotensiHujanHarianTable(mysqli $koneksi): void
{
    $koneksi->query(
        "CREATE TABLE IF NOT EXISTS potensi_hujan_harian (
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

    $res = $koneksi->query("SHOW COLUMNS FROM potensi_hujan_harian LIKE 'status'");
    if ($res instanceof mysqli_result && $res->num_rows === 0) {
        $koneksi->query("ALTER TABLE potensi_hujan_harian ADD COLUMN status VARCHAR(20) NOT NULL DEFAULT 'draft' AFTER tanggal_berakhir");
    }
    if ($res instanceof mysqli_result) $res->free();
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
        $fileName = "potensi-hujan-" . date("YmdHis") . "-" . bin2hex(random_bytes(4)) . "." . $ext;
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

ensurePotensiHujanHarianTable($koneksi);

// Handlers POST
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!verify_csrf_token()) {
        $_SESSION["flash_message"] = "Terjadi kesalahan, silakan coba lagi.";
        $_SESSION["flash_type"] = "error";
        header("Location: " . BASE_PATH . "/dashboard/potensi-hujan-harian");
        exit;
    }

    $action = (string) ($_POST["action"] ?? "create");
    $id = (int) ($_POST["id"] ?? 0);

    // Proteksi Hapus: Hanya untuk role admin
    if ($action === "delete") {
        if ($_SESSION['role'] !== 'admin') {
            $_SESSION["flash_message"] = "Akses ditolak: Hanya role admin yang diizinkan menghapus data potensi hujan.";
            $_SESSION["flash_type"] = "error";
            header("Location: " . BASE_PATH . "/dashboard/potensi-hujan-harian");
            exit;
        }

        $stmtGet = $koneksi->prepare("SELECT gambar FROM potensi_hujan_harian WHERE id = ? LIMIT 1");
        if ($stmtGet) {
            $stmtGet->bind_param("i", $id);
            $stmtGet->execute();
            $resGet = $stmtGet->get_result();
            $rowGet = ($resGet instanceof mysqli_result) ? $resGet->fetch_assoc() : null;
            if ($resGet instanceof mysqli_result) {
                $resGet->free();
            }
            $stmtGet->close();

            $stmtDel = $koneksi->prepare("DELETE FROM potensi_hujan_harian WHERE id = ?");
            if ($stmtDel) {
                $stmtDel->bind_param("i", $id);
                $ok = $stmtDel->execute();
                $stmtDel->close();
                if ($ok && is_array($rowGet)) {
                    deleteGambarFiles(decodeGambarList((string) ($rowGet["gambar"] ?? "")));
                }
                $_SESSION["flash_message"] = $ok ? "Data potensi hujan harian berhasil dihapus." : "Gagal menghapus data.";
                $_SESSION["flash_type"] = $ok ? "success" : "error";
            }
        }
        header("Location: " . BASE_PATH . "/dashboard/potensi-hujan-harian");
        exit;
    }

    if ($action === "bulk_archive") {
        $rawIds = explode(",", (string) ($_POST["ids_csv"] ?? ""));
        if (count($rawIds) > 0) {
            $cleanIds = array_map("intval", $rawIds);
            $cleanIds = array_values(array_filter($cleanIds, function ($v) { return $v > 0; }));
            if (count($cleanIds) > 0) {
                $placeholders = implode(",", array_fill(0, count($cleanIds), "?"));
                $stmtArch = $koneksi->prepare("UPDATE potensi_hujan_harian SET status = 'arsip' WHERE id IN ($placeholders)");
                $ok = false;
                if ($stmtArch) {
                    $types = str_repeat("i", count($cleanIds));
                    $stmtArch->bind_param($types, ...$cleanIds);
                    $ok = $stmtArch->execute();
                    $stmtArch->close();
                }
                $_SESSION["flash_message"] = $ok ? count($cleanIds) . " data potensi hujan harian berhasil diarsipkan." : "Gagal mengarsipkan data.";
                $_SESSION["flash_type"] = $ok ? "success" : "error";
            }
        }
        header("Location: " . BASE_PATH . "/dashboard/potensi-hujan-harian");
        exit;
    }

    if ($action === "bulk_delete") {
        if ($_SESSION["role"] !== "admin") {
            $_SESSION["flash_message"] = "Anda tidak memiliki akses untuk menghapus data.";
            $_SESSION["flash_type"] = "error";
            header("Location: " . BASE_PATH . "/dashboard/potensi-hujan-harian");
            exit;
        }
        $rawIds = explode(",", (string) ($_POST["ids_csv"] ?? ""));
        if (count($rawIds) > 0) {
            $cleanIds = array_map("intval", $rawIds);
            $cleanIds = array_values(array_filter($cleanIds, function ($v) { return $v > 0; }));
            if (count($cleanIds) > 0) {
                $placeholders = implode(",", array_fill(0, count($cleanIds), "?"));
                $types = str_repeat("i", count($cleanIds));
                $stmtSel = $koneksi->prepare("SELECT gambar FROM potensi_hujan_harian WHERE id IN ($placeholders)");
                if ($stmtSel) {
                    $stmtSel->bind_param($types, ...$cleanIds);
                    $stmtSel->execute();
                    $resImg = $stmtSel->get_result();
                    if ($resImg instanceof mysqli_result) {
                        while ($rowImg = $resImg->fetch_assoc()) {
                            deleteGambarFiles(decodeGambarList((string) ($rowImg["gambar"] ?? "")));
                        }
                        $resImg->free();
                    }
                    $stmtSel->close();
                }
                $stmtDel = $koneksi->prepare("DELETE FROM potensi_hujan_harian WHERE id IN ($placeholders)");
                $ok = false;
                if ($stmtDel) {
                    $stmtDel->bind_param($types, ...$cleanIds);
                    $ok = $stmtDel->execute();
                    $stmtDel->close();
                }
                $_SESSION["flash_message"] = $ok ? count($cleanIds) . " data potensi hujan harian berhasil dihapus." : "Gagal menghapus data.";
                $_SESSION["flash_type"] = $ok ? "success" : "error";
            }
        }
        header("Location: " . BASE_PATH . "/dashboard/potensi-hujan-harian");
        exit;
    }

    // Aksi Create / Edit
    $judul = cleanText((string) ($_POST["judul"] ?? ""));
    $deskripsi = cleanMultiline((string) ($_POST["deskripsi"] ?? ""));
    $tanggalBerlaku = cleanText((string) ($_POST["tanggal_berlaku"] ?? ""));
    $tanggalBerakhir = cleanText((string) ($_POST["tanggal_berakhir"] ?? ""));

    $status = cleanText((string) ($_POST["status"] ?? "draft"));
    if (!in_array($status, ["publish", "draft", "arsip", "terjadwal"], true)) {
        $status = "draft";
    }

    $errors = [];
    if ($judul === "") {
        $errors[] = "Judul wajib diisi.";
    }
    if ($deskripsi === "") {
        $errors[] = "Deskripsi wajib diisi.";
    }
    if (!preg_match("/^\\d{4}-\\d{2}-\\d{2}$/", $tanggalBerlaku)) {
        $errors[] = "Tanggal berlaku wajib valid.";
    }
    if (!preg_match("/^\\d{4}-\\d{2}-\\d{2}$/", $tanggalBerakhir)) {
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

        $stmtCurrent = $koneksi->prepare("SELECT gambar FROM potensi_hujan_harian WHERE id = ? LIMIT 1");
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
        header("Location: " . BASE_PATH . "/dashboard/potensi-hujan-harian");
        exit;
    }

    $gambarJson = encodeGambarList($gambarPaths);

    if ($action === "edit") {
        $stmt = $koneksi->prepare(
            "UPDATE potensi_hujan_harian SET judul=?, deskripsi=?, gambar=?, tanggal_berlaku=?, tanggal_berakhir=?, status=? WHERE id=?"
        );
        if ($stmt) {
            $stmt->bind_param("ssssssi", $judul, $deskripsi, $gambarJson, $tanggalBerlaku, $tanggalBerakhir, $status, $id);
            $ok = $stmt->execute();
            $stmt->close();
            if ($ok) {
                if ($status === 'publish') {
                    $stmtPub = $koneksi->prepare("UPDATE potensi_hujan_harian SET status = 'arsip' WHERE status = 'publish' AND id != ?");
                    if ($stmtPub) {
                        $stmtPub->bind_param("i", $id);
                        $stmtPub->execute();
                        $stmtPub->close();
                    }
                }
                $removed = array_diff($oldGambarPaths, $gambarPaths);
                deleteGambarFiles(array_values($removed));
            }
            $_SESSION["flash_message"] = $ok ? "Data potensi hujan harian berhasil diperbarui." : "Gagal memperbarui data.";
            $_SESSION["flash_type"] = $ok ? "success" : "error";
        }
    } else {
        $stmt = $koneksi->prepare(
            "INSERT INTO potensi_hujan_harian (judul, deskripsi, gambar, tanggal_berlaku, tanggal_berakhir, status) VALUES (?, ?, ?, ?, ?, ?)"
        );
        if ($stmt) {
            $stmt->bind_param("ssssss", $judul, $deskripsi, $gambarJson, $tanggalBerlaku, $tanggalBerakhir, $status);
            $ok = $stmt->execute();
            $newId = (int) $koneksi->insert_id;
            $stmt->close();
            if ($ok && $newId > 0 && $status === 'publish') {
                $stmtPub = $koneksi->prepare("UPDATE potensi_hujan_harian SET status = 'arsip' WHERE status = 'publish' AND id != ?");
                if ($stmtPub) {
                    $stmtPub->bind_param("i", $newId);
                    $stmtPub->execute();
                    $stmtPub->close();
                }
            }
            $_SESSION["flash_message"] = $ok ? "Data potensi hujan harian berhasil disimpan." : "Gagal menyimpan data.";
            $_SESSION["flash_type"] = $ok ? "success" : "error";
        }
    }

    header("Location: " . BASE_PATH . "/dashboard/potensi-hujan-harian");
    exit;
}

// Filter + pagination parameters
$filterSearch = cleanText((string) ($_GET["q"] ?? ""));
$filterTglMulai = cleanText((string) ($_GET["tgl_mulai"] ?? ""));
$filterTglSelesai = cleanText((string) ($_GET["tgl_selesai"] ?? ""));
$filterStatus = cleanText((string) ($_GET["status"] ?? "semua"));
$page = max(1, (int) ($_GET["page"] ?? 1));
$perPage = 10;

$where = "1=1";
$bindTypes = "";
$bindValues = [];

if ($filterSearch !== "") {
    $where .= " AND (judul LIKE ? OR deskripsi LIKE ?)";
    $bindTypes .= "ss";
    $searchLike = "%" . $filterSearch . "%";
    $bindValues[] = $searchLike;
    $bindValues[] = $searchLike;
}

if ($filterTglMulai !== "" && preg_match("/^\\d{4}-\\d{2}-\\d{2}$/", $filterTglMulai)) {
    $where .= " AND tanggal_berlaku >= ?";
    $bindTypes .= "s";
    $bindValues[] = $filterTglMulai;
}

if ($filterTglSelesai !== "" && preg_match("/^\\d{4}-\\d{2}-\\d{2}$/", $filterTglSelesai)) {
    $where .= " AND tanggal_berlaku <= ?";
    $bindTypes .= "s";
    $bindValues[] = $filterTglSelesai;
}

if (in_array($filterStatus, ["publish", "arsip", "draft", "terjadwal"], true)) {
    $where .= " AND status = ?";
    $bindTypes .= "s";
    $bindValues[] = $filterStatus;
}

$stmtCount = $koneksi->prepare("SELECT COUNT(*) AS total FROM potensi_hujan_harian WHERE $where");
$totalData = 0;
if ($stmtCount) {
    if ($bindTypes !== "") $stmtCount->bind_param($bindTypes, ...$bindValues);
    $stmtCount->execute();
    $resCount = $stmtCount->get_result();
    $rowCount = ($resCount instanceof mysqli_result) ? $resCount->fetch_assoc() : null;
    if ($resCount instanceof mysqli_result) $resCount->free();
    $stmtCount->close();
    $totalData = (int) ($rowCount["total"] ?? 0);
}

$totalPages = max(1, (int) ceil($totalData / $perPage));
if ($page > $totalPages) $page = $totalPages;
$offset = ($page - 1) * $perPage;

$items = [];
$stmtData = $koneksi->prepare("SELECT * FROM potensi_hujan_harian WHERE $where ORDER BY id DESC LIMIT ? OFFSET ?");
if ($stmtData) {
    $types = $bindTypes . "ii";
    $values = array_merge($bindValues, [$perPage, $offset]);
    $stmtData->bind_param($types, ...$values);
    $stmtData->execute();
    $resData = $stmtData->get_result();
    if ($resData instanceof mysqli_result) {
        while ($row = $resData->fetch_assoc()) $items[] = $row;
        $resData->free();
    }
    $stmtData->close();
}

// Semua ID yang cocok dengan filter (lintas halaman), untuk "pilih semua"
$allIds = [];
$stmtIds = $koneksi->prepare("SELECT id FROM potensi_hujan_harian WHERE $where");
if ($stmtIds) {
    if ($bindTypes !== "") $stmtIds->bind_param($bindTypes, ...$bindValues);
    $stmtIds->execute();
    $resIds = $stmtIds->get_result();
    if ($resIds instanceof mysqli_result) {
        while ($row = $resIds->fetch_assoc()) $allIds[] = (string) $row["id"];
        $resIds->free();
    }
    $stmtIds->close();
}

$allModalItems = [];
$resAll = $koneksi->query("SELECT * FROM potensi_hujan_harian ORDER BY id DESC");
if ($resAll instanceof mysqli_result) {
    while ($row = $resAll->fetch_assoc()) {
        $allModalItems[] = $row;
    }
    $resAll->free();
}

function renderPotensiHujanRows(array $items, int $offset): string
{
    ob_start();
    if (count($items) === 0) {
        echo '<tr><td colspan="8" style="text-align: center;">Belum ada data potensi hujan harian.</td></tr>';
    } else {
        foreach ($items as $idx => $it) {
            $id = (int) ($it["id"] ?? 0);
            $gambarList = decodeGambarList((string) ($it["gambar"] ?? ""));
            $fileCount = count($gambarList);
            $statusVal = strtolower((string) ($it["status"] ?? "draft"));
            $statusText = ucfirst($statusVal);
            
            $badgeColor = "#64748b"; // Draft
            if ($statusVal === "publish") {
                $badgeColor = "#22c55e"; // Publish
            } elseif ($statusVal === "terjadwal") {
                $badgeColor = "#3b82f6"; // Terjadwal
            } elseif ($statusVal === "arsip") {
                $badgeColor = "#f97316"; // Arsip
            }
            ?>
            <tr>
                <td style="text-align: center;"><input type="checkbox" class="phh-item-check phh-checkbox" value="<?php echo $id; ?>"></td>
                <td style="text-align: center; color: #2563eb; font-weight: 500;"><?php echo (int) ($offset + $idx + 1); ?></td>
                <td style="text-align: center;"><?php echo htmlspecialchars((string) ($it["judul"] ?? ""), ENT_QUOTES, "UTF-8"); ?></td>
                <td style="text-align: center; color: #111827; font-weight: 500;"><?php echo htmlspecialchars(formatTanggalIndo((string) ($it["tanggal_berlaku"] ?? "")), ENT_QUOTES, "UTF-8"); ?></td>
                <td style="text-align: center; color: #111827; font-weight: 500;"><?php echo htmlspecialchars(formatTanggalIndo((string) ($it["tanggal_berakhir"] ?? "")), ENT_QUOTES, "UTF-8"); ?></td>
                <td style="text-align: center;"><?php echo $fileCount; ?> File</td>
                <td style="text-align: center;">
                    <span class="hsp-badge" style="background: <?php echo htmlspecialchars($badgeColor, ENT_QUOTES, 'UTF-8'); ?> !important; background-color: <?php echo htmlspecialchars($badgeColor, ENT_QUOTES, 'UTF-8'); ?> !important; color: white; padding: 4px 10px; border-radius: 9999px; font-size: 0.72rem; font-weight: 700; text-transform: uppercase; display: inline-block;">
                        <?php echo htmlspecialchars($statusText, ENT_QUOTES, "UTF-8"); ?>
                    </span>
                </td>
                <td class="table-actions" style="text-align: center; vertical-align: middle;">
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
                                <form method="post" onsubmit="return confirm('Yakin ingin menghapus data ini?');" style="margin:0;padding:0;" action="<?php echo BASE_PATH; ?>/dashboard/potensi-hujan-harian">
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

function renderPotensiHujanPagination(int $totalPages, int $page, string $filterSearch, string $filterTglMulai, string $filterTglSelesai, string $filterStatus): string
{
    if ($totalPages <= 1) {
        return "";
    }
    ob_start();
    ?>
    <div class="pagination">
        <?php for ($p = 1; $p <= $totalPages; $p++): ?>
            <a class="<?php echo $p === $page ? "active" : ""; ?>" href="<?php echo BASE_PATH; ?>/dashboard/potensi-hujan-harian?page=<?php echo $p; ?>&q=<?php echo urlencode($filterSearch); ?>&tgl_mulai=<?php echo urlencode($filterTglMulai); ?>&tgl_selesai=<?php echo urlencode($filterTglSelesai); ?>&status=<?php echo urlencode($filterStatus); ?>#phh-admin-table">
                <?php echo $p; ?>
            </a>
        <?php endfor; ?>
    </div>
    <?php
    return (string) ob_get_clean();
}

if (isset($_GET["ajax"]) && (int) $_GET["ajax"] === 1) {
    header("Content-Type: application/json; charset=utf-8");
    echo json_encode([
        "rowsHtml" => renderPotensiHujanRows($items, $offset),
        "paginationHtml" => renderPotensiHujanPagination($totalPages, $page, $filterSearch, $filterTglMulai, $filterTglSelesai, $filterStatus),
        "totalData" => $totalData,
        "allIds" => $allIds,
    ]);
    exit;
}

include __DIR__ . '/../../includes/header.php';
?>

<section class="container" style="padding-top: 10px; padding-bottom: 24px;">
    <a href="<?php echo BASE_PATH; ?>/dashboard" style="display: inline-block; margin-bottom: 20px; text-decoration: none; color: #0056b3; font-weight: 600;">&larr; Kembali ke Dashboard</a>

    <section class="card berita-admin-card" id="phh-admin-table">
        <div class="berita-admin-top" style="margin-bottom: 15px;">
            <h3>Kelola Potensi Hujan Harian</h3>
            <button type="button" class="btn btn-primary" data-modal-open="#modal-create-phh">+ Tambah Data</button>
        </div>

        <?php if ($message): ?>
            <div class="alert alert-<?php echo htmlspecialchars($messageType, ENT_QUOTES, "UTF-8"); ?>" style="margin-bottom: 15px;">
                <?php echo htmlspecialchars($message, ENT_QUOTES, "UTF-8"); ?>
            </div>
        <?php endif; ?>

        <!-- Style khusus Toolbar Filter (Persis Mockup User) -->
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
            flex: 1;
            min-width: 180px;
            background: #ffffff;
            border: 1px solid #d1d5db;
            border-radius: 9999px;
            padding: 9px 14px;
            height: 40px;
            font-size: 13px;
            color: #374151;
            outline: none;
            transition: border-color 0.2s, box-shadow 0.2s;
        }
        .phh-search-input::placeholder {
            color: #9ca3af;
        }
        .phh-search-input:focus {
            border-color: #2563eb;
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.1);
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

        #phh-admin-table table {
            width: 100% !important;
            min-width: 780px !important;
        }
        #phh-admin-table th, 
        #phh-admin-table td {
            text-align: center !important;
            vertical-align: middle !important;
        }
        #phh-admin-table th:nth-child(1), #phh-admin-table td:nth-child(1) { width: 40px; white-space: nowrap; text-align: center !important; }
        #phh-admin-table th:nth-child(2), #phh-admin-table td:nth-child(2) { width: 50px; white-space: nowrap; text-align: center !important; }
        #phh-admin-table th:nth-child(3), #phh-admin-table td:nth-child(3) { min-width: 220px; max-width: 320px; word-break: break-word; white-space: normal; line-height: 1.5; padding: 12px 16px; text-align: center !important; }
        #phh-admin-table th:nth-child(4), #phh-admin-table td:nth-child(4) { width: 140px; white-space: nowrap; text-align: center !important; }
        #phh-admin-table th:nth-child(5), #phh-admin-table td:nth-child(5) { width: 140px; white-space: nowrap; text-align: center !important; }
        #phh-admin-table th:nth-child(6), #phh-admin-table td:nth-child(6) { width: 80px; white-space: nowrap; text-align: center !important; }
        #phh-admin-table th:nth-child(7), #phh-admin-table td:nth-child(7) { width: 110px; white-space: nowrap; text-align: center !important; }
        #phh-admin-table th:nth-child(8), #phh-admin-table td:nth-child(8) { width: 100px; white-space: nowrap; text-align: center !important; }
        #phh-admin-table td.table-actions {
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

        <!-- Toolbar Filter Persis Mockup -->
        <div class="request-table-toolbar">
            <form method="get" class="phh-filter-form" id="phh-filter-form" action="<?php echo BASE_PATH; ?>/dashboard/potensi-hujan-harian#phh-admin-table">
                <!-- Search Box Input -->
                <input type="text" name="q" id="phh-search" value="<?php echo htmlspecialchars($filterSearch, ENT_QUOTES, "UTF-8"); ?>" placeholder="Masukkan judul..." class="phh-search-input">
                
                <!-- Unified Date Range Container (Bingkai Biru) -->
                <div class="phh-date-range-container" id="phh-date-range-wrap">
                    <svg class="phh-cal-icon" viewBox="0 0 24 24"><path d="M19 4h-1V2h-2v2H8V2H6v2H5c-1.11 0-1.99.9-1.99 2L3 20c0 1.1.89 2 2 2h14c1.1 0 2-.9 2-2V6c0-1.1-.9-2-2-2zm0 16H5V10h14v10zm0-12H5V6h14v2z"/></svg>
                    <input type="text" id="phh-date-range-display" class="phh-date-range-input" placeholder="dd/mm/yyyy → dd/mm/yyyy">
                    <input type="hidden" name="tgl_mulai" id="phh-tgl-mulai" value="<?php echo htmlspecialchars($filterTglMulai, ENT_QUOTES, "UTF-8"); ?>">
                    <input type="hidden" name="tgl_selesai" id="phh-tgl-selesai" value="<?php echo htmlspecialchars($filterTglSelesai, ENT_QUOTES, "UTF-8"); ?>">
                    <button type="button" id="phh-clear-date-btn" title="Hapus Tanggal" class="phh-clear-date-btn <?php echo ($filterTglMulai !== "" || $filterTglSelesai !== "") ? 'visible' : ''; ?>">&times;</button>
                    
                    <div class="phh-datepicker-popover" id="phh-dp-popover">
                        <div class="phh-dp-header">
                            <button type="button" class="phh-dp-nav-btn" id="phh-dp-prev">&lsaquo;</button>
                            <div class="phh-dp-month-title" id="phh-dp-title">
                                <select id="phh-dp-month-select" class="phh-dp-select" aria-label="Pilih Bulan"></select>
                                <select id="phh-dp-year-select" class="phh-dp-select" aria-label="Pilih Tahun"></select>
                            </div>
                            <button type="button" class="phh-dp-nav-btn" id="phh-dp-next">&rsaquo;</button>
                        </div>
                        <div class="phh-dp-weekdays">
                            <div>Min</div><div>Sen</div><div>Sel</div><div>Rab</div><div>Kam</div><div>Jum</div><div>Sab</div>
                        </div>
                        <div class="phh-dp-days" id="phh-dp-days-grid"></div>
                        <div class="phh-dp-footer">
                            <span class="phh-dp-hint" id="phh-dp-hint">Pilih rentang tanggal</span>
                            <button type="button" class="phh-dp-today-btn" id="phh-dp-today">Hari Ini</button>
                        </div>
                    </div>
                </div>

                <!-- Status Select -->
                <select name="status" id="phh-status-filter" class="phh-status-select">
                    <option value="semua" <?php echo $filterStatus === "semua" ? "selected" : ""; ?>>Semua Status</option>
                    <option value="publish" <?php echo $filterStatus === "publish" ? "selected" : ""; ?>>Publish</option>
                    <option value="terjadwal" <?php echo $filterStatus === "terjadwal" ? "selected" : ""; ?>>Terjadwal</option>
                    <option value="arsip" <?php echo $filterStatus === "arsip" ? "selected" : ""; ?>>Arsip</option>
                    <option value="draft" <?php echo $filterStatus === "draft" ? "selected" : ""; ?>>Draft</option>
                </select>

                <div class="dashboard-filter-actions">
                <!-- Filter Button -->
                <button type="submit" class="btn phh-btn-filter-main">
                    <svg viewBox="0 0 24 24" style="width: 15px; height: 15px; fill: currentColor;"><path d="M10 18h4v-2h-4v2zM3 6v2h18V6H3zm3 7h12v-2H6v2z"/></svg>
                    Filter
                </button>

                <!-- Refresh Button -->
                <a href="<?php echo BASE_PATH; ?>/dashboard/potensi-hujan-harian#phh-admin-table" class="btn phh-btn-reset-main" id="phh-reset-btn" title="Refresh / Reset Filter" aria-label="Reset Filter">
                    <svg viewBox="0 0 24 24" style="width: 16px; height: 16px; fill: currentColor;"><path d="M17.65 6.35A7.958 7.958 0 0 0 12 4c-4.42 0-7.99 3.58-7.99 8s3.57 8 7.99 8c3.73 0 6.84-2.55 7.73-6h-2.08A5.99 5.99 0 0 1 12 18c-3.31 0-6-2.69-6-6s2.69-6 6-6c1.66 0 3.14.69 4.22 1.78L13 11h7V4l-2.35 2.35z"/></svg>
                </a>
                </div>
            </form>
        </div>

        <!-- Bulk Action Toolbar Bar -->
        <div class="phh-bulk-bar" id="phh-bulk-bar">
            <div class="phh-bulk-left">
                <div class="phh-bulk-info-badge">
                    <div>
                        <div class="phh-bulk-count-text" id="phh-bulk-count-text">0 data dipilih</div>
                        <div class="phh-bulk-subtext">Pilih beberapa data untuk melakukan aksi massal.</div>
                    </div>
                </div>
            </div>
            
            <div class="phh-bulk-right">
                <button type="button" class="phh-btn-bulk-reset" id="phh-bulk-reset-btn">
                    <svg viewBox="0 0 24 24" class="phh-bulk-reset-icon"><path d="M17.65 6.35A7.958 7.958 0 0 0 12 4c-4.42 0-7.99 3.58-7.99 8s3.57 8 7.99 8c3.73 0 6.84-2.55 7.73-6h-2.08A5.99 5.99 0 0 1 12 18c-3.31 0-6-2.69-6-6s2.69-6 6-6c1.66 0 3.14.69 4.22 1.78L13 11h7V4l-2.35 2.35z"/></svg>
                    <span>Reset</span>
                </button>

                <button type="button" class="phh-btn-bulk-archive" id="phh-bulk-opt-archive" data-action="bulk_archive">
                    <svg viewBox="0 0 24 24" class="phh-bulk-archive-icon"><path d="M20.54 5.23l-1.39-1.68C18.88 3.21 18.47 3 18 3H6c-.47 0-.88.21-1.16.55L3.46 5.23C3.17 5.57 3 6.02 3 6.5V19c0 1.1.9 2 2 2h14c1.1 0 2-.9 2-2V6.5c0-.48-.17-.93-.46-1.27zM12 17.5L6.5 12H10v-2h4v2h3.5L12 17.5zM5.12 5l.81-1h12.14l.81 1H5.12z"/></svg>
                    <span>Arsipkan</span>
                </button>

                <?php if ($_SESSION['role'] === 'admin'): ?>
                <button type="button" class="phh-btn-bulk-delete" id="phh-bulk-opt-delete" data-action="bulk_delete">
                    <svg viewBox="0 0 24 24" class="phh-bulk-delete-icon"><path d="M6 19c0 1.1.9 2 2 2h8c1.1 0 2-.9 2-2V7H6v12zM19 4h-3.5l-1-1h-5l-1 1H5v2h14V4z"/></svg>
                    <span>Hapus</span>
                </button>
                <?php endif; ?>
            </div>
        </div>

        <!-- Form tersembunyi untuk submit Bulk Action -->
        <form id="phh-bulk-form" method="post" action="<?php echo BASE_PATH; ?>/dashboard/potensi-hujan-harian">
            <input type="hidden" name="action" id="phh-bulk-action-input" value="">
            <div id="phh-bulk-ids-holder"></div>
            <?php echo csrf_field(); ?>
        </form>

        <div class="request-table-scroll">
            <table class="request-table">
                <thead>
                    <tr>
                        <th style="width: 40px; text-align: center;"><input type="checkbox" id="phh-header-check" class="phh-checkbox" title="Pilih semua data (semua halaman)" aria-label="Pilih semua data di semua halaman"></th>
                        <th style="text-align: center;">No</th>
                        <th style="text-align: center;">Judul</th>
                        <th style="text-align: center;">Tanggal Berlaku</th>
                        <th style="text-align: center;">Tanggal Berakhir</th>
                        <th style="text-align: center;">File</th>
                        <th style="text-align: center;">Status</th>
                        <th style="text-align: center;">Aksi</th>
                    </tr>
                </thead>
                <tbody id="phh-tbody">
                    <?php echo renderPotensiHujanRows($items, $offset); ?>
                </tbody>
            </table>
        </div>

        <div id="phh-pagination">
            <?php echo renderPotensiHujanPagination($totalPages, $page, $filterSearch, $filterTglMulai, $filterTglSelesai, $filterStatus); ?>
        </div>
    </section>
</section>

<!-- Modal Create -->
<div class="modal" id="modal-create-phh" aria-hidden="true">
    <div class="modal-backdrop" data-modal-close></div>
    <div class="modal-dialog" role="dialog" aria-modal="true" aria-label="Tambah Potensi Hujan Harian">
        <div class="modal-header">
            <h3>Tambah Data Potensi Hujan Harian</h3>
            <button type="button" class="modal-close" data-modal-close aria-label="Tutup">&times;</button>
        </div>
        <form method="post" enctype="multipart/form-data" class="modal-body form-grid phh-form" action="<?php echo BASE_PATH; ?>/dashboard/potensi-hujan-harian">
            <input type="hidden" name="action" value="create">
            <label class="form-field full"><span>Judul *</span><input type="text" name="judul" required></label>
            <label class="form-field full"><span>Deskripsi *</span><textarea name="deskripsi" rows="4" required></textarea></label>
            <label class="form-field"><span>Tanggal Berlaku *</span><input type="date" name="tanggal_berlaku" required></label>
            <label class="form-field"><span>Tanggal Berakhir *</span><input type="date" name="tanggal_berakhir" required></label>
            
            <label class="form-field full">
                <span>Status *</span>
                <select name="status" id="create-phh-status-select" class="form-control" style="width: 100%; padding: 8px; border: 1px solid #dfe6f1; border-radius: 6px;">
                    <option value="publish" selected>Publish</option>
                    <option value="terjadwal">Terjadwal</option>
                    <option value="draft">Draft</option>
                </select>
            </label>

            <div class="form-field full">
                <span>Upload Gambar (Max 20MB) *</span>
                <div class="phh-upload-list" data-phh-upload-list>
                    <div class="phh-upload-row">
                        <input type="file" name="gambar[]" accept="image/jpeg,image/png,image/webp" required>
                        <button type="button" class="icon-btn danger phh-remove-upload" aria-label="Hapus gambar" hidden>
                            <svg viewBox="0 0 24 24"><path d="M6 7h12l-1 14H7L6 7zm3-3h6l1 2H8l1-2z"/></svg>
                        </button>
                    </div>
                </div>
                <button type="button" class="btn phh-add-upload" data-phh-add-upload style="margin-top: 10px;">+ Tambah Gambar</button>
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
<?php foreach ($allModalItems as $it): ?>
    <?php
    $id = (int) ($it["id"] ?? 0);
    $gambarList = decodeGambarList((string) ($it["gambar"] ?? ""));
    $statusVal = strtolower((string) ($it["status"] ?? "draft"));
    $statusText = ucfirst($statusVal);
    $badgeColor = "#64748b"; // Draft
    if ($statusVal === "publish") {
        $badgeColor = "#22c55e"; // Publish
    } elseif ($statusVal === "arsip") {
        $badgeColor = "#f97316"; // Arsip
    }
    ?>
    <div class="modal" id="modal-view-<?php echo $id; ?>" aria-hidden="true">
        <div class="modal-backdrop" data-modal-close></div>
        <div class="modal-dialog" role="dialog" aria-modal="true" aria-label="Detail Potensi Hujan Harian">
            <div class="modal-header">
                <h3>Detail Potensi Hujan Harian</h3>
                <button type="button" class="modal-close" data-modal-close aria-label="Tutup">&times;</button>
            </div>
            <div class="modal-body request-detail">
                <p><strong>Judul:</strong> <?php echo htmlspecialchars((string) ($it["judul"] ?? ""), ENT_QUOTES, "UTF-8"); ?></p>
                <p><strong>Tanggal Berlaku:</strong> <?php echo htmlspecialchars(formatTanggalIndo((string) ($it["tanggal_berlaku"] ?? "")), ENT_QUOTES, "UTF-8"); ?></p>
                <p><strong>Tanggal Berakhir:</strong> <?php echo htmlspecialchars(formatTanggalIndo((string) ($it["tanggal_berakhir"] ?? "")), ENT_QUOTES, "UTF-8"); ?></p>
                <p><strong>Status:</strong> 
                    <span class="hsp-badge" style="background: <?php echo htmlspecialchars($badgeColor, ENT_QUOTES, 'UTF-8'); ?> !important; background-color: <?php echo htmlspecialchars($badgeColor, ENT_QUOTES, 'UTF-8'); ?> !important; color: white; padding: 2px 8px; border-radius: 9999px; font-size: 0.75rem; font-weight: 700; text-transform: uppercase;">
                        <?php echo htmlspecialchars($statusText, ENT_QUOTES, "UTF-8"); ?>
                    </span>
                </p>
                <p><strong>Deskripsi:</strong></p>
                <div class="phh-view-desc"><?php echo nl2br(htmlspecialchars((string) ($it["deskripsi"] ?? ""), ENT_QUOTES, "UTF-8")); ?></div>
                <p><strong>Jumlah File:</strong> <?php echo count($gambarList); ?> file</p>
                <?php if (count($gambarList) > 0): ?>
                    <div class="phh-view-images" style="display: flex; gap: 10px; flex-wrap: wrap; margin-top: 10px;">
                        <?php foreach ($gambarList as $img): ?>
                            <?php
                            $imgWeb = BASE_PATH . "/" . ltrim($img, '/');
                            ?>
                            <img src="<?php echo htmlspecialchars($imgWeb, ENT_QUOTES, "UTF-8"); ?>" class="berita-view-image" alt="Potensi Hujan Harian" style="max-width: 200px; max-height: 150px; border: 1px solid #ccc; border-radius: 4px; object-fit: cover;">
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="modal" id="modal-edit-<?php echo $id; ?>" aria-hidden="true">
        <div class="modal-backdrop" data-modal-close></div>
        <div class="modal-dialog" role="dialog" aria-modal="true" aria-label="Edit Potensi Hujan Harian">
            <div class="modal-header">
                <h3>Edit Data Potensi Hujan Harian</h3>
                <button type="button" class="modal-close" data-modal-close aria-label="Tutup">&times;</button>
            </div>
            <form method="post" enctype="multipart/form-data" class="modal-body form-grid phh-form" action="<?php echo BASE_PATH; ?>/dashboard/potensi-hujan-harian">
                <input type="hidden" name="action" value="edit">
                <input type="hidden" name="id" value="<?php echo $id; ?>">
                <label class="form-field full"><span>Judul *</span><input type="text" name="judul" value="<?php echo htmlspecialchars((string) ($it["judul"] ?? ""), ENT_QUOTES, "UTF-8"); ?>" required></label>
                <label class="form-field full"><span>Deskripsi *</span><textarea name="deskripsi" rows="4" required><?php echo htmlspecialchars((string) ($it["deskripsi"] ?? ""), ENT_QUOTES, "UTF-8"); ?></textarea></label>
                <label class="form-field"><span>Tanggal Berlaku *</span><input type="date" name="tanggal_berlaku" value="<?php echo htmlspecialchars((string) ($it["tanggal_berlaku"] ?? ""), ENT_QUOTES, "UTF-8"); ?>" required></label>
                <label class="form-field"><span>Tanggal Berakhir *</span><input type="date" name="tanggal_berakhir" value="<?php echo htmlspecialchars((string) ($it["tanggal_berakhir"] ?? ""), ENT_QUOTES, "UTF-8"); ?>" required></label>
                
                <label class="form-field full">
                    <span>Status *</span>
                    <select name="status" id="edit-phh-status-select-<?php echo $id; ?>" class="form-control" style="width: 100%; padding: 8px; border: 1px solid #dfe6f1; border-radius: 6px;">
                        <option value="publish" <?php echo (($it["status"] ?? "") === "publish") ? 'selected' : ''; ?>>Publish</option>
                        <option value="terjadwal" <?php echo (($it["status"] ?? "") === "terjadwal") ? 'selected' : ''; ?>>Terjadwal</option>
                        <option value="draft" <?php echo (($it["status"] ?? "") === "draft") ? 'selected' : ''; ?>>Draft</option>
                        <option value="arsip" <?php echo (($it["status"] ?? "") === "arsip") ? 'selected' : ''; ?>>Arsip</option>
                    </select>
                </label>

                <div class="form-field full">
                    <span>Gambar Saat Ini</span>
                    <?php if (count($gambarList) > 0): ?>
                        <div class="phh-existing-list" style="display: flex; gap: 10px; flex-wrap: wrap; margin-top: 10px;">
                            <?php foreach ($gambarList as $img): ?>
                                <?php
                                $imgWeb = BASE_PATH . "/" . ltrim($img, '/');
                                ?>
                                <div class="phh-existing-item" style="position: relative; display: inline-block;">
                                    <img src="<?php echo htmlspecialchars($imgWeb, ENT_QUOTES, "UTF-8"); ?>" alt="Gambar" style="width: 100px; height: 75px; object-fit: cover; border-radius: 4px; border: 1px solid #ccc;">
                                    <input type="hidden" name="keep_gambar[]" value="<?php echo htmlspecialchars($img, ENT_QUOTES, "UTF-8"); ?>">
                                    <button type="button" class="icon-btn danger phh-remove-existing" aria-label="Hapus gambar" style="position: absolute; top: -8px; right: -8px; width: 28px; height: 28px; padding: 4px; border-radius: 50%; font-size: 10px; z-index: 1; background: #c34444; border-color: #c34444;">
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
                    <div class="phh-upload-list" data-phh-upload-list>
                        <div class="phh-upload-row">
                            <input type="file" name="gambar[]" accept="image/jpeg,image/png,image/webp">
                            <button type="button" class="icon-btn danger phh-remove-upload" aria-label="Hapus gambar" hidden>
                                <svg viewBox="0 0 24 24"><path d="M6 7h12l-1 14H7L6 7zm3-3h6l1 2H8l1-2z"/></svg>
                            </button>
                        </div>
                    </div>
                    <button type="button" class="btn phh-add-upload" data-phh-add-upload style="margin-top: 10px;">+ Tambah Gambar</button>
                </div>
                <div class="form-actions full form-actions-right" style="grid-column: span 2; display: flex; justify-content: center; gap: 12px; margin-top: 12px; width: 100%;">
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
    const filterForm = document.getElementById("phh-filter-form");
    const searchInput = document.getElementById("phh-search");
    const tglMulaiInput = document.getElementById("phh-tgl-mulai");
    const tglSelesaiInput = document.getElementById("phh-tgl-selesai");
    const statusSelect = document.getElementById("phh-status-filter");
    const resetBtn = document.getElementById("phh-reset-btn");
    const tbodyEl = document.getElementById("phh-tbody");
    const paginationEl = document.getElementById("phh-pagination");
    const tableWrap = document.getElementById("phh-admin-table");

    if (filterForm && tbodyEl) {
        let searchDebounce;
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
                const response = await fetch("<?php echo BASE_PATH; ?>/dashboard/potensi-hujan-harian?" + params.toString(), {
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
                    const nextUrl = "<?php echo BASE_PATH; ?>/dashboard/potensi-hujan-harian" + (urlParams.toString() ? "?" + urlParams.toString() : "") + "#phh-admin-table";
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
                const clearDateBtn = document.getElementById("phh-clear-date-btn");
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
        const rows = list.querySelectorAll(".phh-upload-row");
        rows.forEach(function (row, idx) {
            const removeBtn = row.querySelector(".phh-remove-upload");
            if (!removeBtn) return;
            removeBtn.hidden = rows.length <= 1;
            const input = row.querySelector('input[type="file"]');
            if (input && idx === 0 && list.closest("#modal-create-phh")) {
                input.required = rows.length === 1;
            }
        });
    }

    document.querySelectorAll("[data-phh-add-upload]").forEach(function (btn) {
        btn.addEventListener("click", function () {
            const form = btn.closest(".phh-form");
            if (!form) return;
            const list = form.querySelector("[data-phh-upload-list]");
            if (!list) return;
            const firstRow = list.querySelector(".phh-upload-row");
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
        const removeUpload = event.target.closest(".phh-remove-upload");
        if (removeUpload) {
            const row = removeUpload.closest(".phh-upload-row");
            const list = removeUpload.closest("[data-phh-upload-list]");
            if (!row || !list) return;
            const rows = list.querySelectorAll(".phh-upload-row");
            if (rows.length <= 1) return;
            row.remove();
            refreshUploadRows(list);
            return;
        }

        const removeExisting = event.target.closest(".phh-remove-existing");
        if (removeExisting) {
            const item = removeExisting.closest(".phh-existing-item");
            if (item) item.remove();
        }
    });

    document.querySelectorAll("[data-phh-upload-list]").forEach(refreshUploadRows);

    // Bulk Action Controller Logic (Persistent Selection Across AJAX Filter & Pagination)
    const headerCheck = document.getElementById("phh-header-check");
    const countText = document.getElementById("phh-bulk-count-text");
    const triggerBtn = document.getElementById("phh-bulk-trigger-btn");
    const dropdownMenu = document.getElementById("phh-bulk-dropdown-menu");
    const bulkResetBtn = document.getElementById("phh-bulk-reset-btn");
    const bulkForm = document.getElementById("phh-bulk-form");
    const bulkActionInput = document.getElementById("phh-bulk-action-input");
    const idsHolder = document.getElementById("phh-bulk-ids-holder");

    const selectedBulkIds = new Set();
    let allMatchingIds = <?php echo json_encode($allIds); ?>;

    function updateBulkUI() {
        const visibleChecks = Array.from(document.querySelectorAll(".phh-item-check"));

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
        if (e.target && e.target.classList.contains("phh-item-check")) {
            const val = String(e.target.value);
            if (e.target.checked) {
                selectedBulkIds.add(val);
            } else {
                selectedBulkIds.delete(val);
            }
            updateBulkUI();
        }
    });

    document.querySelectorAll("#phh-bulk-bar button[data-action]").forEach(function (itemBtn) {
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
        const wrapEl = document.getElementById("phh-date-range-wrap");
        const displayEl = document.getElementById("phh-date-range-display");
        const tglMulaiInput = document.getElementById("phh-tgl-mulai");
        const tglSelesaiInput = document.getElementById("phh-tgl-selesai");
        const clearBtn = document.getElementById("phh-clear-date-btn");
        const popover = document.getElementById("phh-dp-popover");
        const titleEl = document.getElementById("phh-dp-title");
        const monthSelect = document.getElementById("phh-dp-month-select");
        const yearSelect = document.getElementById("phh-dp-year-select");
        const daysGrid = document.getElementById("phh-dp-days-grid");
        const prevBtn = document.getElementById("phh-dp-prev");
        const nextBtn = document.getElementById("phh-dp-next");
        const todayBtn = document.getElementById("phh-dp-today");
        const hintEl = document.getElementById("phh-dp-hint");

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
            if (e.target.closest("#phh-clear-date-btn")) return;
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

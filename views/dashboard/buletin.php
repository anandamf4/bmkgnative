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

$pageTitle = "Kelola Buletin - Dashboard BMKG";
require_once __DIR__ . '/../../config/koneksi.php';
require_once __DIR__ . '/../../includes/csrf.php';

// Path berkas di file system (diarahkan ke folder /public/assets)
$coverDirFs = __DIR__ . "/../../public/assets/uploads/buletin-cover";
$coverDirWeb = "assets/uploads/buletin-cover";
$fileDirFs = __DIR__ . "/../../public/assets/uploads/buletin-file";
$fileDirWeb = "assets/uploads/buletin-file";
$maxImageBytes = 20 * 1024 * 1024;
$maxPdfBytes = 20 * 1024 * 1024;

if (!is_dir($coverDirFs)) @mkdir($coverDirFs, 0775, true);
if (!is_dir($fileDirFs)) @mkdir($fileDirFs, 0775, true);

$monthsList = [
    "Januari", "Februari", "Maret", "April", "Mei", "Juni",
    "Juli", "Agustus", "September", "Oktober", "November", "Desember"
];

function cleanText(string $value): string
{
    $value = trim($value);
    $value = preg_replace("/\\s+/", " ", $value);
    return is_string($value) ? $value : "";
}

function monthIndexOfBuletin(string $bulan, array $monthsList): int
{
    $idx = array_search($bulan, $monthsList, true);
    return $idx === false ? 0 : ((int) $idx + 1);
}

function isFutureBuletinPeriod(string $bulan, string $tahun, array $monthsList): bool
{
    if (!preg_match('/^\d{4}$/', $tahun)) {
        return false;
    }
    $monthIndex = monthIndexOfBuletin($bulan, $monthsList);
    if ($monthIndex < 1 || $monthIndex > 12) {
        return false;
    }
    $currentYear = (int) date('Y');
    $currentMonth = (int) date('n');
    $yearValue = (int) $tahun;
    return $yearValue > $currentYear || ($yearValue === $currentYear && $monthIndex > $currentMonth);
}

function ensureBuletinTable(mysqli $koneksi): void
{
    $koneksi->query(
        "CREATE TABLE IF NOT EXISTS buletin (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            judul VARCHAR(220) NOT NULL,
            penulis VARCHAR(120) NOT NULL,
            gambar_sampul VARCHAR(255) NOT NULL,
            file_pdf VARCHAR(255) NOT NULL,
            bulan VARCHAR(20) NOT NULL DEFAULT '',
            tahun VARCHAR(4) NOT NULL DEFAULT '',
            status VARCHAR(20) NOT NULL DEFAULT 'draft',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $checkBulan = $koneksi->query("SHOW COLUMNS FROM buletin LIKE 'bulan'");
    if ($checkBulan instanceof mysqli_result && $checkBulan->num_rows === 0) {
        $koneksi->query("ALTER TABLE buletin ADD COLUMN bulan VARCHAR(20) NOT NULL DEFAULT '' AFTER file_pdf");
    }
    if ($checkBulan instanceof mysqli_result) $checkBulan->free();

    $checkTahun = $koneksi->query("SHOW COLUMNS FROM buletin LIKE 'tahun'");
    if ($checkTahun instanceof mysqli_result && $checkTahun->num_rows === 0) {
        $koneksi->query("ALTER TABLE buletin ADD COLUMN tahun VARCHAR(4) NOT NULL DEFAULT '' AFTER bulan");
    }
    if ($checkTahun instanceof mysqli_result) $checkTahun->free();

    // Migrasi kolom tanggal_upload lama (jika masih ada di tabel versi sebelumnya)
    // dilonggarkan menjadi opsional supaya tidak menghambat insert data baru.
    $checkTanggal = $koneksi->query("SHOW COLUMNS FROM buletin LIKE 'tanggal_upload'");
    if ($checkTanggal instanceof mysqli_result && $checkTanggal->num_rows > 0) {
        $koneksi->query("ALTER TABLE buletin MODIFY COLUMN tanggal_upload DATE NULL DEFAULT NULL");
    }
    if ($checkTanggal instanceof mysqli_result) $checkTanggal->free();

    // Migrasi status dari ENUM lama ('Publish','Draft','Terjadwal','Arsip')
    // menjadi VARCHAR lowercase ('publish','draft','arsip') seperti pola Prakiraan Iklim.
    $checkStatus = $koneksi->query("SHOW COLUMNS FROM buletin LIKE 'status'");
    if ($checkStatus instanceof mysqli_result) {
        $col = $checkStatus->fetch_assoc();
        $checkStatus->free();
        if ($col && isset($col['Type']) && stripos((string) $col['Type'], 'enum') !== false) {
            $koneksi->query("ALTER TABLE buletin MODIFY COLUMN status VARCHAR(20) NOT NULL DEFAULT 'draft'");
            $koneksi->query("UPDATE buletin SET status = 'publish' WHERE status = 'Publish'");
            $koneksi->query("UPDATE buletin SET status = 'draft' WHERE status = 'Draft'");
            $koneksi->query("UPDATE buletin SET status = 'terjadwal' WHERE status = 'Terjadwal'");
            $koneksi->query("UPDATE buletin SET status = 'arsip' WHERE status = 'Arsip'");
        }
    }
}

function decodeGambarListBuletin(string $json): array
{
    if ($json === "") return [];
    $decoded = json_decode($json, true);
    if (!is_array($decoded)) return [];
    $paths = [];
    foreach ($decoded as $path) {
        if (is_string($path) && $path !== "") $paths[] = $path;
    }
    return $paths;
}

function findBuletinById(mysqli $koneksi, int $id): ?array
{
    $stmt = $koneksi->prepare("SELECT * FROM buletin WHERE id = ? LIMIT 1");
    if (!$stmt) return null;
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = ($result instanceof mysqli_result) ? $result->fetch_assoc() : null;
    if ($result instanceof mysqli_result) $result->free();
    $stmt->close();
    return is_array($row) ? $row : null;
}

ensureBuletinTable($koneksi);

$message = null;
$messageType = "info";
if (isset($_SESSION["flash_message"], $_SESSION["flash_type"])) {
    $message = (string) $_SESSION["flash_message"];
    $messageType = (string) $_SESSION["flash_type"];
    unset($_SESSION["flash_message"], $_SESSION["flash_type"]);
}

/*
|--------------------------------------------------------------------------
| HANDLERS POST
|--------------------------------------------------------------------------
*/

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!verify_csrf_token()) {
        $_SESSION["flash_message"] = "Terjadi kesalahan, silakan coba lagi.";
        $_SESSION["flash_type"] = "error";
        header("Location: " . BASE_PATH . "/dashboard/buletin");
        exit;
    }

    $action = (string) ($_POST["action"] ?? "create");
    $id = (int) ($_POST["id"] ?? 0);

    // 1. Bulk Archive
    if ($action === "bulk_archive") {
        $rawIds = explode(",", (string) ($_POST["ids_csv"] ?? ""));
        if (!is_array($rawIds)) $rawIds = [];
        $idsToArchive = array_values(array_filter(array_map("intval", $rawIds), function ($v) { return $v > 0; }));

        if (count($idsToArchive) > 0) {
            $placeholders = implode(",", array_fill(0, count($idsToArchive), "?"));
            $stmtArch = $koneksi->prepare("UPDATE buletin SET status = 'arsip' WHERE id IN ($placeholders)");
            $ok = false;
            if ($stmtArch) {
                $types = str_repeat("i", count($idsToArchive));
                $stmtArch->bind_param($types, ...$idsToArchive);
                $ok = $stmtArch->execute();
                $stmtArch->close();
            }
            $_SESSION["flash_message"] = $ok ? count($idsToArchive) . " data buletin berhasil diarsipkan." : "Gagal mengarsipkan data terpilih.";
            $_SESSION["flash_type"] = $ok ? "success" : "error";
        } else {
            $_SESSION["flash_message"] = "Tidak ada data yang dipilih untuk diarsipkan.";
            $_SESSION["flash_type"] = "error";
        }
        header("Location: " . BASE_PATH . "/dashboard/buletin");
        exit;
    }

    // 2. Bulk Delete
    if ($action === "bulk_delete") {
        if ($_SESSION['role'] !== 'admin') {
            $_SESSION["flash_message"] = "Akses ditolak: Hanya role admin yang diizinkan menghapus data.";
            $_SESSION["flash_type"] = "error";
            header("Location: " . BASE_PATH . "/dashboard/buletin");
            exit;
        }

        $rawIds = explode(",", (string) ($_POST["ids_csv"] ?? ""));
        if (!is_array($rawIds)) $rawIds = [];
        $idsToDelete = array_values(array_filter(array_map("intval", $rawIds), function ($v) { return $v > 0; }));

        if (count($idsToDelete) > 0) {
            $placeholders = implode(",", array_fill(0, count($idsToDelete), "?"));
            $types = str_repeat("i", count($idsToDelete));
            $stmtSel = $koneksi->prepare("SELECT gambar_sampul, file_pdf FROM buletin WHERE id IN ($placeholders)");
            if ($stmtSel) {
                $stmtSel->bind_param($types, ...$idsToDelete);
                $stmtSel->execute();
                $resGet = $stmtSel->get_result();
                if ($resGet instanceof mysqli_result) {
                    while ($rowGet = $resGet->fetch_assoc()) {
                        $coverFs = __DIR__ . "/../../public/" . ltrim((string) ($rowGet["gambar_sampul"] ?? ""), "/");
                        $pdfFs = __DIR__ . "/../../public/" . ltrim((string) ($rowGet["file_pdf"] ?? ""), "/");
                        if (is_file($coverFs)) @unlink($coverFs);
                        if (is_file($pdfFs)) @unlink($pdfFs);
                    }
                    $resGet->free();
                }
                $stmtSel->close();
            }
            $stmtDel = $koneksi->prepare("DELETE FROM buletin WHERE id IN ($placeholders)");
            $ok = false;
            if ($stmtDel) {
                $stmtDel->bind_param($types, ...$idsToDelete);
                $ok = $stmtDel->execute();
                $stmtDel->close();
            }
            $_SESSION["flash_message"] = $ok ? count($idsToDelete) . " data buletin berhasil dihapus." : "Gagal menghapus data terpilih.";
            $_SESSION["flash_type"] = $ok ? "success" : "error";
        } else {
            $_SESSION["flash_message"] = "Tidak ada data yang dipilih untuk dihapus.";
            $_SESSION["flash_type"] = "error";
        }
        header("Location: " . BASE_PATH . "/dashboard/buletin");
        exit;
    }

    // 3. Single Delete (Hanya Admin)
    if ($action === "delete") {
        if ($_SESSION['role'] !== 'admin') {
            $_SESSION["flash_message"] = "Akses ditolak: Hanya role admin yang diizinkan menghapus data.";
            $_SESSION["flash_type"] = "error";
            header("Location: " . BASE_PATH . "/dashboard/buletin");
            exit;
        }

        $stmtGet = $koneksi->prepare("SELECT gambar_sampul, file_pdf FROM buletin WHERE id = ? LIMIT 1");
        if ($stmtGet) {
            $stmtGet->bind_param("i", $id);
            $stmtGet->execute();
            $resGet = $stmtGet->get_result();
            $rowGet = ($resGet instanceof mysqli_result) ? $resGet->fetch_assoc() : null;
            if ($resGet instanceof mysqli_result) $resGet->free();
            $stmtGet->close();
            $stmtDel = $koneksi->prepare("DELETE FROM buletin WHERE id = ?");
            if ($stmtDel) {
                $stmtDel->bind_param("i", $id);
                $ok = $stmtDel->execute();
                $stmtDel->close();
                if ($ok && is_array($rowGet)) {
                    $oldCover = __DIR__ . "/../../public/" . ltrim((string) ($rowGet["gambar_sampul"] ?? ""), "/");
                    $oldPdf = __DIR__ . "/../../public/" . ltrim((string) ($rowGet["file_pdf"] ?? ""), "/");
                    if (is_file($oldCover)) @unlink($oldCover);
                    if (is_file($oldPdf)) @unlink($oldPdf);
                }
                $_SESSION["flash_message"] = $ok ? "Data buletin berhasil dihapus." : "Gagal menghapus data buletin.";
                $_SESSION["flash_type"] = $ok ? "success" : "error";
            }
        }
        header("Location: " . BASE_PATH . "/dashboard/buletin");
        exit;
    }

    // 4. Create / Edit
    $judul = cleanText((string) ($_POST["judul"] ?? ""));
    $penulis = cleanText((string) ($_POST["penulis"] ?? ""));
    $bulan = cleanText((string) ($_POST["bulan"] ?? ""));
    $tahun = cleanText((string) ($_POST["tahun"] ?? ""));
    $requestedStatus = cleanText((string) ($_POST["status"] ?? "draft"));
    $status = "draft";
    if (in_array($requestedStatus, ["publish", "draft", "arsip"], true)) {
        $status = $requestedStatus;
    }
    if ($status === "publish" && isFutureBuletinPeriod($bulan, $tahun, $monthsList)) {
        $status = "terjadwal";
    }

    $errors = [];
    if ($judul === "") $errors[] = "Judul wajib diisi.";
    if ($penulis === "") $errors[] = "Penulis wajib diisi.";
    if ($bulan === "" || !in_array($bulan, $monthsList, true)) $errors[] = "Bulan wajib dipilih.";
    if ($tahun === "") {
        $errors[] = "Tahun wajib diisi.";
    } elseif (!preg_match('/^\d{4}$/', $tahun)) {
        $errors[] = "Tahun tidak valid.";
    }

    $gambarPath = "";
    $pdfPath = "";
    $oldGambarPath = "";
    $oldPdfPath = "";

    if ($action === "edit") {
        $stmtCurrent = $koneksi->prepare("SELECT gambar_sampul, file_pdf FROM buletin WHERE id = ? LIMIT 1");
        if ($stmtCurrent) {
            $stmtCurrent->bind_param("i", $id);
            $stmtCurrent->execute();
            $resCurrent = $stmtCurrent->get_result();
            $rowCurrent = ($resCurrent instanceof mysqli_result) ? $resCurrent->fetch_assoc() : null;
            if ($resCurrent instanceof mysqli_result) $resCurrent->free();
            $stmtCurrent->close();
            $oldGambarPath = (string) ($rowCurrent["gambar_sampul"] ?? "");
            $oldPdfPath = (string) ($rowCurrent["file_pdf"] ?? "");
            $gambarPath = $oldGambarPath;
            $pdfPath = $oldPdfPath;
        }
    }

    $hasNewCover = isset($_FILES["gambar_sampul"]) && is_array($_FILES["gambar_sampul"]) && (($_FILES["gambar_sampul"]["error"] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE);
    $hasNewPdf = isset($_FILES["file_pdf"]) && is_array($_FILES["file_pdf"]) && (($_FILES["file_pdf"]["error"] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE);
    if ($action === "create" && !$hasNewCover) $errors[] = "Gambar sampul wajib diupload.";
    if ($action === "create" && !$hasNewPdf) $errors[] = "File buletin wajib diupload.";

    if ($hasNewCover) {
        if (($_FILES["gambar_sampul"]["error"] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
            $errors[] = "Upload gambar gagal.";
        } elseif (($_FILES["gambar_sampul"]["size"] ?? 0) > $maxImageBytes) {
            $errors[] = "Ukuran gambar sampul maksimal 20MB.";
        } else {
            $tmp = (string) ($_FILES["gambar_sampul"]["tmp_name"] ?? "");
            $name = (string) ($_FILES["gambar_sampul"]["name"] ?? "");
            $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            $mime = (string) (mime_content_type($tmp) ?: "");
            $allowed = ["jpg" => "image/jpeg", "jpeg" => "image/jpeg", "png" => "image/png", "webp" => "image/webp"];
            if (!isset($allowed[$ext]) || $allowed[$ext] !== $mime) {
                $errors[] = "Gambar sampul harus JPG/JPEG/PNG/WebP.";
            } else {
                $fileName = "buletin-cover-" . date("YmdHis") . "-" . bin2hex(random_bytes(4)) . "." . $ext;
                $targetFs = $coverDirFs . "/" . $fileName;
                if (@move_uploaded_file($tmp, $targetFs)) {
                    $gambarPath = $coverDirWeb . "/" . $fileName;
                } else {
                    $errors[] = "Gagal menyimpan gambar sampul.";
                }
            }
        }
    }

    if ($hasNewPdf) {
        if (($_FILES["file_pdf"]["error"] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
            $errors[] = "Upload file buletin gagal.";
        } elseif (($_FILES["file_pdf"]["size"] ?? 0) > $maxPdfBytes) {
            $errors[] = "Ukuran file buletin maksimal 20MB.";
        } else {
            $tmp = (string) ($_FILES["file_pdf"]["tmp_name"] ?? "");
            $name = (string) ($_FILES["file_pdf"]["name"] ?? "");
            $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            $mime = (string) (mime_content_type($tmp) ?: "");
            if ($ext !== "pdf" || $mime !== "application/pdf") {
                $errors[] = "File buletin harus PDF.";
            } else {
                $fileName = "buletin-file-" . date("YmdHis") . "-" . bin2hex(random_bytes(4)) . ".pdf";
                $targetFs = $fileDirFs . "/" . $fileName;
                if (@move_uploaded_file($tmp, $targetFs)) {
                    $pdfPath = $fileDirWeb . "/" . $fileName;
                } else {
                    $errors[] = "Gagal menyimpan file PDF.";
                }
            }
        }
    }

    if (count($errors) > 0) {
        $_SESSION["flash_message"] = implode(" ", array_unique($errors));
        $_SESSION["flash_type"] = "error";
        header("Location: " . BASE_PATH . "/dashboard/buletin");
        exit;
    }

    if ($action === "edit") {
        $stmt = $koneksi->prepare("UPDATE buletin SET judul=?, penulis=?, gambar_sampul=?, file_pdf=?, bulan=?, tahun=?, status=? WHERE id=?");
        if ($stmt) {
            $stmt->bind_param("sssssssi", $judul, $penulis, $gambarPath, $pdfPath, $bulan, $tahun, $status, $id);
            $ok = $stmt->execute();
            $stmt->close();
            if ($ok) {
                if ($hasNewCover && $oldGambarPath !== "" && $oldGambarPath !== $gambarPath) {
                    $oldFs = __DIR__ . "/../../public/" . ltrim($oldGambarPath, "/");
                    if (is_file($oldFs)) @unlink($oldFs);
                }
                if ($hasNewPdf && $oldPdfPath !== "" && $oldPdfPath !== $pdfPath) {
                    $oldFs = __DIR__ . "/../../public/" . ltrim($oldPdfPath, "/");
                    if (is_file($oldFs)) @unlink($oldFs);
                }
            }
            $_SESSION["flash_message"] = $ok ? "Data buletin berhasil diperbarui." : "Gagal memperbarui data buletin.";
            $_SESSION["flash_type"] = $ok ? "success" : "error";
        }
    } else {
        $stmt = $koneksi->prepare("INSERT INTO buletin (judul, penulis, gambar_sampul, file_pdf, bulan, tahun, status) VALUES (?, ?, ?, ?, ?, ?, ?)");
        if ($stmt) {
            $stmt->bind_param("sssssss", $judul, $penulis, $gambarPath, $pdfPath, $bulan, $tahun, $status);
            $ok = $stmt->execute();
            $stmt->close();
            $_SESSION["flash_message"] = $ok ? "Data buletin berhasil disimpan." : "Gagal menyimpan data buletin.";
            $_SESSION["flash_type"] = $ok ? "success" : "error";
        }
    }
    header("Location: " . BASE_PATH . "/dashboard/buletin");
    exit;
}

/*
|--------------------------------------------------------------------------
| FILTER & PAGINATION
| Catatan: filter periode (bulan/tahun) dihitung di PHP, bukan SQL,
| supaya mendukung mode "1 bulan saja lintas beberapa tahun" maupun
| mode "rentang bulan-tahun penuh" secara fleksibel (sama seperti
| halaman Prakiraan Iklim).
|--------------------------------------------------------------------------
*/

$filterSearch = cleanText((string) ($_GET["q"] ?? ""));
$filterStatus = cleanText((string) ($_GET["status"] ?? "semua"));
$filterBulanDari = cleanText((string) ($_GET["bulan_dari"] ?? ""));
$filterTahunDari = cleanText((string) ($_GET["tahun_dari"] ?? ""));
$filterBulanSampai = cleanText((string) ($_GET["bulan_sampai"] ?? ""));
$filterTahunSampai = cleanText((string) ($_GET["tahun_sampai"] ?? ""));

$where = "1=1";
$bindTypes = "";
$bindValues = [];

if ($filterSearch !== "") {
    $where .= " AND (judul LIKE ? OR penulis LIKE ?)";
    $bindTypes .= "ss";
    $like = "%" . $filterSearch . "%";
    $bindValues[] = $like;
    $bindValues[] = $like;
}

if (in_array($filterStatus, ["publish", "draft", "terjadwal", "arsip"], true)) {
    $where .= " AND status = ?";
    $bindTypes .= "s";
    $bindValues[] = $filterStatus;
}

$stmtAll = $koneksi->prepare("SELECT * FROM buletin WHERE $where ORDER BY id DESC");
$allFiltered = [];
if ($stmtAll) {
    if ($bindTypes !== "") $stmtAll->bind_param($bindTypes, ...$bindValues);
    $stmtAll->execute();
    $resAll = $stmtAll->get_result();
    if ($resAll instanceof mysqli_result) {
        while ($row = $resAll->fetch_assoc()) $allFiltered[] = $row;
        $resAll->free();
    }
    $stmtAll->close();
}

// Terapkan filter periode bulan/tahun bila diisi
$hasTahunRange = ($filterTahunDari !== "" && preg_match('/^\d{4}$/', $filterTahunDari))
    && ($filterTahunSampai !== "" && preg_match('/^\d{4}$/', $filterTahunSampai));

if ($hasTahunRange) {
    $tahunDari = (int) $filterTahunDari;
    $tahunSampai = (int) $filterTahunSampai;
    if ($tahunDari > $tahunSampai) {
        [$tahunDari, $tahunSampai] = [$tahunSampai, $tahunDari];
    }

    $bulanDariValid = $filterBulanDari !== "" && in_array($filterBulanDari, $monthsList, true);
    $bulanSampaiValid = $filterBulanSampai !== "" && in_array($filterBulanSampai, $monthsList, true);

    $idxDari = $bulanDariValid ? monthIndexOfBuletin($filterBulanDari, $monthsList) : 1;
    $idxSampai = $bulanSampaiValid ? monthIndexOfBuletin($filterBulanSampai, $monthsList) : 12;

    $periodeDari = ($tahunDari * 12) + $idxDari;
    $periodeSampai = ($tahunSampai * 12) + $idxSampai;
    if ($periodeDari > $periodeSampai) {
        [$periodeDari, $periodeSampai] = [$periodeSampai, $periodeDari];
    }

    $allFiltered = array_values(array_filter($allFiltered, function ($it) use ($periodeDari, $periodeSampai, $monthsList) {
        $tahunItem = (int) ($it["tahun"] ?? 0);
        $idxItem = monthIndexOfBuletin((string) ($it["bulan"] ?? ""), $monthsList);
        $periodeItem = ($tahunItem * 12) + $idxItem;
        return $periodeItem >= $periodeDari && $periodeItem <= $periodeSampai;
    }));
}

// Semua ID yang cocok dengan filter (lintas halaman), untuk "pilih semua"
$allIds = array_map("strval", array_column($allFiltered, "id"));

$totalData = count($allFiltered);
$perPage = 10;
$page = max(1, (int) ($_GET["page"] ?? 1));
$totalPages = max(1, (int) ceil($totalData / $perPage));
if ($page > $totalPages) $page = $totalPages;
$offset = ($page - 1) * $perPage;
$items = array_slice($allFiltered, $offset, $perPage);

/*
|--------------------------------------------------------------------------
| RENDER HELPERS
|--------------------------------------------------------------------------
*/

function renderBuletinBadge(string $statusVal): array
{
    $statusVal = strtolower($statusVal);
    $badgeColor = "#64748b";
    $label = "Draft";
    if ($statusVal === "publish") { $badgeColor = "#22c55e"; $label = "Publish"; }
    elseif ($statusVal === "terjadwal") { $badgeColor = "#2563eb"; $label = "Terjadwal"; }
    elseif ($statusVal === "arsip") { $badgeColor = "#f97316"; $label = "Arsip"; }
    return [$badgeColor, $label];
}

function renderBuletinRows(array $items, int $startNo): string
{
    if (count($items) === 0) {
        return '<tr><td colspan="7" style="text-align: center;">Belum ada data buletin.</td></tr>';
    }

    ob_start();
    foreach ($items as $idx => $it):
        $id = (int) ($it["id"] ?? 0);
        $pdfFile = (string) ($it["file_pdf"] ?? "");
        if ($pdfFile !== "" && strpos($pdfFile, 'http') === false) {
            $pdfFile = BASE_PATH . "/" . ltrim($pdfFile, '/');
        }
        $statusVal = strtolower((string) ($it["status"] ?? "draft"));
        [$badgeColor, $label] = renderBuletinBadge($statusVal);
        $periode = trim((string) ($it["bulan"] ?? "") . " " . (string) ($it["tahun"] ?? "")) ?: "-";
        ?>
        <tr>
            <td style="text-align: center;"><input type="checkbox" class="blt-item-check phh-checkbox" value="<?php echo $id; ?>"></td>
            <td style="text-align: center;"><?php echo (int) ($startNo + $idx); ?></td>
            <td style="text-align: center;"><?php echo htmlspecialchars((string) ($it["judul"] ?? ""), ENT_QUOTES, "UTF-8"); ?></td>
            <td style="text-align: center;"><?php echo htmlspecialchars((string) ($it["penulis"] ?? ""), ENT_QUOTES, "UTF-8"); ?></td>
            <td style="text-align: center;"><?php echo htmlspecialchars($periode, ENT_QUOTES, "UTF-8"); ?></td>
            <td style="text-align: center;"><?php if (!empty($it["file_pdf"])): ?><a class="file-icon-link" href="<?php echo htmlspecialchars($pdfFile, ENT_QUOTES, "UTF-8"); ?>" target="_blank" rel="noopener noreferrer" aria-label="Buka PDF" style="display:inline-flex;align-items:center;color:#ef4444;"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:18px;height:18px;"><path d="M14.5 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7.5L14.5 2z"/><polyline points="14 2 14 8 20 8"/></svg></a><?php else: ?>-<?php endif; ?></td>
            <td style="text-align: center;">
                <span class="hsp-badge" style="background: <?php echo htmlspecialchars($badgeColor, ENT_QUOTES, 'UTF-8'); ?> !important; background-color: <?php echo htmlspecialchars($badgeColor, ENT_QUOTES, 'UTF-8'); ?> !important; color: #fff;"><?php echo strtoupper($label); ?></span>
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
                            <form method="post" onsubmit="return confirm('Yakin ingin menghapus data buletin ini?');" style="margin:0;padding:0;" action="<?php echo BASE_PATH; ?>/dashboard/buletin">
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

function renderBuletinPagination(int $page, int $totalPages, string $q, string $status, string $bulanDari, string $tahunDari, string $bulanSampai, string $tahunSampai): string
{
    if ($totalPages <= 1) return "";

    $queryParams = [];
    if ($q !== "") $queryParams["q"] = $q;
    if ($status !== "semua") $queryParams["status"] = $status;
    if ($bulanDari !== "") $queryParams["bulan_dari"] = $bulanDari;
    if ($tahunDari !== "") $queryParams["tahun_dari"] = $tahunDari;
    if ($bulanSampai !== "") $queryParams["bulan_sampai"] = $bulanSampai;
    if ($tahunSampai !== "") $queryParams["tahun_sampai"] = $tahunSampai;

    $buildUrl = function ($p) use ($queryParams) {
        $queryParams["page"] = $p;
        return BASE_PATH . "/dashboard/buletin?" . http_build_query($queryParams) . "#buletin-admin-table";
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

// AJAX filter/pagination
if (isset($_GET["ajax_admin"]) && (int) $_GET["ajax_admin"] === 1) {
    header("Content-Type: application/json; charset=utf-8");
    echo json_encode([
        "success" => true,
        "rowsHtml" => renderBuletinRows($items, $offset + 1),
        "paginationHtml" => renderBuletinPagination($page, $totalPages, $filterSearch, $filterStatus, $filterBulanDari, $filterTahunDari, $filterBulanSampai, $filterTahunSampai),
        "totalData" => $totalData,
        "allIds" => $allIds,
        "page" => $page,
        "totalPages" => $totalPages
    ], JSON_UNESCAPED_SLASHES);
    exit;
}

// Untuk modal view/edit, tetap butuh seluruh data (tanpa filter) agar modal selalu tersedia
$allModalItems = [];
$resAllModal = $koneksi->query("SELECT * FROM buletin ORDER BY id DESC");
if ($resAllModal instanceof mysqli_result) {
    while ($row = $resAllModal->fetch_assoc()) $allModalItems[] = $row;
    $resAllModal->free();
}

// Rentang tahun untuk opsi dropdown (dari data yang ada, minimal tahun ini +/-5)
$yearOptions = [];
$curYear = (int) date("Y");
foreach ($allModalItems as $it) {
    $y = (int) ($it["tahun"] ?? 0);
    if ($y > 0) $yearOptions[$y] = true;
}
for ($y = $curYear - 5; $y <= $curYear + 2; $y++) $yearOptions[$y] = true;
$yearOptions = array_keys($yearOptions);
sort($yearOptions);

include __DIR__ . '/../../includes/header.php';
?>

<section class="container" style="padding-top: 10px; padding-bottom: 24px;">
    <a href="<?php echo BASE_PATH; ?>/dashboard" style="display: inline-block; margin-bottom: 20px; text-decoration: none; color: #0056b3; font-weight: 600;">&larr; Kembali ke Dashboard</a>

    <section class="card berita-admin-card" id="buletin-admin-table">
        <div class="berita-admin-top">
            <h3>Kelola Data Buletin</h3>
            <button type="button" class="btn btn-export" data-modal-open="#modal-create-buletin">+ Tambah Data</button>
        </div>

        <?php if ($message): ?>
            <div class="alert alert-<?php echo htmlspecialchars($messageType, ENT_QUOTES, "UTF-8"); ?>" style="margin-top: 15px;">
                <?php echo htmlspecialchars($message, ENT_QUOTES, "UTF-8"); ?>
            </div>
        <?php endif; ?>

        <style>
        .request-table-toolbar { width: 100%; margin-top: 20px; margin-bottom: 15px; }
        .phh-filter-form { display: flex; align-items: center; width: 100%; gap: 12px; flex-wrap: wrap; }
        .phh-search-input {
            flex: 1 1 0%; min-width: 200px; height: 40px; padding: 8px 14px;
            border: 1px solid #d1d5db; border-radius: 9999px; font-size: 13.5px; outline: none;
            transition: border-color 0.2s, box-shadow 0.2s;
        }
        .phh-search-input:focus { border-color: #2563eb; box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.15); }

        .blt-periode-container {
            display: inline-flex; align-items: center; justify-content: space-between;
            background: #ffffff; border: 1px solid #d1d5db; border-radius: 9999px;
            padding: 0 12px; height: 40px; width: 300px; min-width: 300px; max-width: 300px;
            box-sizing: border-box; cursor: pointer; position: relative; user-select: none;
            transition: border-color 0.2s, box-shadow 0.2s;
        }
        .blt-periode-container:hover, .blt-periode-container.active { border-color: #2563eb; box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12); }
        .phh-cal-icon { width: 16px; height: 16px; fill: #2563eb; flex-shrink: 0; }
        .blt-periode-display {
            border: none; outline: none; background: transparent; font-size: 13px; color: #374151;
            font-family: inherit; cursor: pointer; text-align: center; flex: 1 1 auto; width: 100%;
            font-weight: 500; padding: 0 4px;
        }
        .blt-periode-display::placeholder { color: #9ca3af; font-weight: 400; }
        .phh-clear-date-btn {
            background: none; border: none; color: #9ca3af; font-size: 16px; font-weight: bold; cursor: pointer;
            padding: 0; line-height: 1; display: inline-flex; align-items: center; justify-content: center;
            border-radius: 50%; transition: color 0.15s, background-color 0.15s, opacity 0.15s, visibility 0.15s;
            width: 20px; height: 20px; flex-shrink: 0; visibility: hidden; opacity: 0;
        }
        .phh-clear-date-btn.visible { visibility: visible; opacity: 1; }
        .phh-clear-date-btn:hover { color: #ef4444; background-color: #fef2f2; }

        .blt-periode-popover {
            position: absolute; top: calc(100% + 8px); right: 0; z-index: 1050;
            background: #ffffff; border: 1px solid #e2e8f0; border-radius: 14px;
            box-shadow: 0 12px 30px rgba(0, 0, 0, 0.15); padding: 16px; width: 330px;
            display: none; animation: bltDatePopIn 0.15s ease-out;
        }
        .blt-periode-popover.show { display: block; }
        @keyframes bltDatePopIn { from { opacity: 0; transform: translateY(-6px); } to { opacity: 1; transform: translateY(0); } }
        .blt-periode-cols { display: flex; gap: 12px; }
        .blt-periode-col { flex: 1; display: flex; flex-direction: column; gap: 8px; }
        .blt-periode-col-title { font-size: 11.5px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em; color: #64748b; }
        .blt-periode-col select {
            height: 36px; border: 1px solid #d1d5db; border-radius: 8px; padding: 0 10px;
            font-size: 13px; color: #374151; outline: none; background: #fff;
        }
        .blt-periode-col select:focus { border-color: #2563eb; }
        .blt-periode-hint { margin-top: 12px; font-size: 11.5px; color: #64748b; font-style: italic; }
        .blt-periode-footer { margin-top: 14px; padding-top: 10px; border-top: 1px solid #f1f5f9; display: flex; justify-content: flex-end; gap: 8px; }
        .blt-periode-btn-apply {
            height: 34px; padding: 0 16px; background: #2563eb; color: #fff; border: none;
            border-radius: 8px; font-size: 12.5px; font-weight: 600; cursor: pointer;
        }
        .blt-periode-btn-apply:hover { background: #1d4ed8; }
        .blt-periode-btn-clear {
            height: 34px; padding: 0 16px; background: #fff; color: #475569; border: 1px solid #cbd5e1;
            border-radius: 8px; font-size: 12.5px; font-weight: 600; cursor: pointer;
        }
        .blt-periode-btn-clear:hover { background: #f1f5f9; }

        .phh-status-select {
            height: 40px; padding: 0 38px 0 16px; border: 1px solid #d1d5db; border-radius: 9999px;
            background-color: #ffffff; font-size: 13.5px; color: #374151; outline: none; cursor: pointer;
            appearance: none; -webkit-appearance: none; -moz-appearance: none;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 24 24' fill='%236b7280'%3E%3Cpath d='M7 10l5 5 5-5z'/%3E%3C/svg%3E");
            background-repeat: no-repeat; background-position: right 14px center; background-size: 14px;
            transition: border-color 0.2s, box-shadow 0.2s;
        }
        .phh-status-select:focus, .phh-status-select:hover { border-color: #2563eb; }

        .phh-btn-filter-main {
            height: 40px; padding: 0 20px; background: #2563eb; color: #ffffff !important; border: none;
            border-radius: 9999px; font-size: 13.5px; font-weight: 600; display: inline-flex; align-items: center;
            gap: 6px; cursor: pointer; transition: background-color 0.2s;
        }
        .phh-btn-filter-main:hover { background: #1d4ed8; }
        .phh-btn-reset-main {
            display: inline-flex; align-items: center; justify-content: center; width: 40px; height: 40px;
            background: #ffffff; border: 1px solid #d1d5db; border-radius: 10px; color: #374151 !important;
            text-decoration: none; transition: background-color 0.2s, border-color 0.2s;
        }
        .phh-btn-reset-main:hover { background: #f3f4f6; border-color: #9ca3af; }

        .phh-bulk-bar {
            display: flex; align-items: center; justify-content: space-between; background: #f0f7ff;
            border: 1.5px solid #d0e3ff; border-radius: 12px; padding: 12px 18px; margin-bottom: 20px;
        }
        .phh-bulk-left { display: flex; align-items: center; }
        .phh-bulk-info-badge { display: flex; align-items: center; user-select: none; }
        .phh-checkbox { width: 18px; height: 18px; accent-color: #2563eb; cursor: pointer; border-radius: 4px; }
        .phh-bulk-count-text { font-size: 14px; font-weight: 700; color: #1e293b; line-height: 1.2; }
        .phh-bulk-subtext { font-size: 11.5px; color: #64748b; margin-top: 2px; }
        .phh-bulk-right { display: flex; align-items: center; gap: 10px; }
        .phh-btn-bulk-reset {
            display: inline-flex; align-items: center; gap: 6px; background: #ffffff; border: 1px solid #cbd5e1;
            border-radius: 10px; padding: 8px 14px; font-size: 13px; font-weight: 600; color: #475569;
            cursor: pointer; transition: all 0.2s ease; box-shadow: 0 1px 3px rgba(0, 0, 0, 0.05); line-height: 1; height: 38px;
        }
        .phh-btn-bulk-reset:hover { background: #f1f5f9; border-color: #94a3b8; color: #1e293b; }
        .phh-bulk-reset-icon { width: 15px; height: 15px; fill: #475569; }
        .phh-btn-bulk-archive {
            display: inline-flex; align-items: center; gap: 6px; background: #ffffff; border: 1px solid #f97316;
            border-radius: 10px; padding: 8px 14px; font-size: 13px; font-weight: 600; color: #f97316;
            cursor: pointer; transition: all 0.2s ease; box-shadow: 0 1px 3px rgba(249, 115, 22, 0.08); line-height: 1; height: 38px;
        }
        .phh-btn-bulk-archive:hover { background: #fff7ed; border-color: #ea580c; }
        .phh-bulk-archive-icon { width: 15px; height: 15px; fill: #f97316; }
        .phh-btn-bulk-delete {
            display: inline-flex; align-items: center; gap: 6px; background: #c34444; border: 1px solid #c34444;
            border-radius: 10px; padding: 8px 14px; font-size: 13px; font-weight: 600; color: #ffffff;
            cursor: pointer; transition: all 0.2s ease; box-shadow: 0 1px 3px rgba(195, 68, 68, 0.2); line-height: 1; height: 38px;
        }
        .phh-btn-bulk-delete:hover { background: #a83838; border-color: #a83838; }
        .phh-bulk-delete-icon { width: 15px; height: 15px; fill: #ffffff; }

        #buletin-admin-table table {
            width: 100% !important;
            min-width: 820px !important;
        }
        #buletin-admin-table th, #buletin-admin-table td { text-align: center !important; vertical-align: middle !important; }
        #buletin-admin-table th:nth-child(1), #buletin-admin-table td:nth-child(1) { width: 40px; white-space: nowrap; }
        #buletin-admin-table th:nth-child(2), #buletin-admin-table td:nth-child(2) { width: 50px; white-space: nowrap; }
        #buletin-admin-table th:nth-child(3), #buletin-admin-table td:nth-child(3) { min-width: 220px; max-width: 320px; word-break: break-word; white-space: normal; line-height: 1.5; padding: 12px 16px; }
        #buletin-admin-table th:nth-child(4), #buletin-admin-table td:nth-child(4) { width: 140px; white-space: nowrap; }
        #buletin-admin-table th:nth-child(5), #buletin-admin-table td:nth-child(5) { width: 160px; white-space: nowrap; }
        #buletin-admin-table th:nth-child(6), #buletin-admin-table td:nth-child(6) { width: 90px; white-space: nowrap; }
        #buletin-admin-table th:nth-child(7), #buletin-admin-table td:nth-child(7) { width: 110px; white-space: nowrap; }
        #buletin-admin-table th:nth-child(8), #buletin-admin-table td:nth-child(8) { width: 100px; white-space: nowrap; }
        #buletin-admin-table td.table-actions { display: table-cell !important; vertical-align: middle !important; text-align: center !important; }

        .hsp-badge { font-size: 11px !important; font-weight: 600 !important; padding: 4px 10px !important; border-radius: 9999px !important; letter-spacing: 0.3px !important; display: inline-block !important; }
        .phh-action-btns-wrap { display: inline-flex; align-items: center; justify-content: center; gap: 6px; vertical-align: middle; }
        </style>

        <!-- Toolbar Filter -->
        <div class="request-table-toolbar">
            <form method="get" class="phh-filter-form" id="buletin-filter-form" action="<?php echo BASE_PATH; ?>/dashboard/buletin#buletin-admin-table">
                <input type="text" name="q" id="buletin-search" value="<?php echo htmlspecialchars($filterSearch, ENT_QUOTES, "UTF-8"); ?>" placeholder="Cari judul atau penulis..." class="phh-search-input">

                <div class="blt-periode-container" id="blt-periode-wrap">
                    <svg class="phh-cal-icon" viewBox="0 0 24 24"><path d="M19 4h-1V2h-2v2H8V2H6v2H5c-1.11 0-1.99.9-1.99 2L3 20c0 1.1.89 2 2 2h14c1.1 0 2-.9 2-2V6c0-1.1-.9-2-2-2zm0 16H5V10h14v10zm0-12H5V6h14v2z"/></svg>
                    <input type="text" id="blt-periode-display" class="blt-periode-display" placeholder="Semua periode" readonly>
                    <input type="hidden" name="bulan_dari" id="blt-bulan-dari" value="<?php echo htmlspecialchars($filterBulanDari, ENT_QUOTES, "UTF-8"); ?>">
                    <input type="hidden" name="tahun_dari" id="blt-tahun-dari" value="<?php echo htmlspecialchars($filterTahunDari, ENT_QUOTES, "UTF-8"); ?>">
                    <input type="hidden" name="bulan_sampai" id="blt-bulan-sampai" value="<?php echo htmlspecialchars($filterBulanSampai, ENT_QUOTES, "UTF-8"); ?>">
                    <input type="hidden" name="tahun_sampai" id="blt-tahun-sampai" value="<?php echo htmlspecialchars($filterTahunSampai, ENT_QUOTES, "UTF-8"); ?>">
                    <button type="button" id="blt-clear-periode-btn" title="Hapus Periode" class="phh-clear-date-btn <?php echo ($filterTahunDari !== "" || $filterTahunSampai !== "") ? 'visible' : ''; ?>">&times;</button>

                    <div class="blt-periode-popover" id="blt-periode-popover">
                        <div class="blt-periode-cols">
                            <div class="blt-periode-col">
                                <div class="blt-periode-col-title">Dari</div>
                                <select id="blt-select-bulan-dari">
                                    <option value="">Semua Bulan</option>
                                    <?php foreach ($monthsList as $m): ?>
                                        <option value="<?php echo $m; ?>" <?php echo $filterBulanDari === $m ? "selected" : ""; ?>><?php echo $m; ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <select id="blt-select-tahun-dari">
                                    <option value="">Tahun</option>
                                    <?php foreach ($yearOptions as $y): ?>
                                        <option value="<?php echo $y; ?>" <?php echo $filterTahunDari === (string) $y ? "selected" : ""; ?>><?php echo $y; ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="blt-periode-col">
                                <div class="blt-periode-col-title">Sampai</div>
                                <select id="blt-select-bulan-sampai">
                                    <option value="">Semua Bulan</option>
                                    <?php foreach ($monthsList as $m): ?>
                                        <option value="<?php echo $m; ?>" <?php echo $filterBulanSampai === $m ? "selected" : ""; ?>><?php echo $m; ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <select id="blt-select-tahun-sampai">
                                    <option value="">Tahun</option>
                                    <?php foreach ($yearOptions as $y): ?>
                                        <option value="<?php echo $y; ?>" <?php echo $filterTahunSampai === (string) $y ? "selected" : ""; ?>><?php echo $y; ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <p class="blt-periode-hint">Tips: pilih bulan dan tahun yang sama di kedua sisi untuk melihat 1 bulan tertentu saja.</p>
                        <div class="blt-periode-footer">
                            <button type="button" class="blt-periode-btn-clear" id="blt-periode-clear-inner">Reset</button>
                            <button type="button" class="blt-periode-btn-apply" id="blt-periode-apply">Terapkan</button>
                        </div>
                    </div>
                </div>

                <select name="status" id="buletin-status-filter" class="phh-status-select">
                    <option value="semua" <?php echo $filterStatus === "semua" ? "selected" : ""; ?>>Semua Status</option>
                    <option value="publish" <?php echo $filterStatus === "publish" ? "selected" : ""; ?>>Publish</option>
                    <option value="draft" <?php echo $filterStatus === "draft" ? "selected" : ""; ?>>Draft</option>
                    <option value="terjadwal" <?php echo $filterStatus === "terjadwal" ? "selected" : ""; ?>>Terjadwal</option>
                    <option value="arsip" <?php echo $filterStatus === "arsip" ? "selected" : ""; ?>>Arsip</option>
                </select>

                <div class="dashboard-filter-actions">
                <button type="submit" class="btn phh-btn-filter-main">
                    <svg viewBox="0 0 24 24" style="width: 15px; height: 15px; fill: currentColor;"><path d="M10 18h4v-2h-4v2zM3 6v2h18V6H3zm3 7h12v-2H6v2z"/></svg>
                    Filter
                </button>

                <a href="<?php echo BASE_PATH; ?>/dashboard/buletin#buletin-admin-table" class="btn phh-btn-reset-main" id="buletin-reset-btn" title="Refresh / Reset Filter" aria-label="Reset Filter">
                    <svg viewBox="0 0 24 24" style="width: 16px; height: 16px; fill: currentColor;"><path d="M17.65 6.35A7.958 7.958 0 0 0 12 4c-4.42 0-7.99 3.58-7.99 8s3.57 8 7.99 8c3.73 0 6.84-2.55 7.73-6h-2.08A5.99 5.99 0 0 1 12 18c-3.31 0-6-2.69-6-6s2.69-6 6-6c1.66 0 3.14.69 4.22 1.78L13 11h7V4l-2.35 2.35z"/></svg>
                </a>
                </div>
            </form>
        </div>

        <!-- Bulk Action Toolbar Bar -->
        <div class="phh-bulk-bar" id="buletin-bulk-bar">
            <div class="phh-bulk-left">
                <div class="phh-bulk-info-badge">
                    <div>
                        <div class="phh-bulk-count-text" id="buletin-bulk-count-text">0 data dipilih</div>
                        <div class="phh-bulk-subtext">Pilih beberapa data untuk melakukan aksi massal.</div>
                    </div>
                </div>
            </div>
            <div class="phh-bulk-right">
                <button type="button" class="phh-btn-bulk-reset" id="buletin-bulk-reset-btn">
                    <svg viewBox="0 0 24 24" class="phh-bulk-reset-icon"><path d="M17.65 6.35A7.958 7.958 0 0 0 12 4c-4.42 0-7.99 3.58-7.99 8s3.57 8 7.99 8c3.73 0 6.84-2.55 7.73-6h-2.08A5.99 5.99 0 0 1 12 18c-3.31 0-6-2.69-6-6s2.69-6 6-6c1.66 0 3.14.69 4.22 1.78L13 11h7V4l-2.35 2.35z"/></svg>
                    <span>Reset</span>
                </button>
                <button type="button" class="phh-btn-bulk-archive" id="buletin-bulk-opt-archive" data-action="bulk_archive">
                    <svg viewBox="0 0 24 24" class="phh-bulk-archive-icon"><path d="M20.54 5.23l-1.39-1.68C18.88 3.21 18.47 3 18 3H6c-.47 0-.88.21-1.16.55L3.46 5.23C3.17 5.57 3 6.02 3 6.5V19c0 1.1.9 2 2 2h14c1.1 0 2-.9 2-2V6.5c0-.48-.17-.93-.46-1.27zM12 17.5L6.5 12H10v-2h4v2h3.5L12 17.5zM5.12 5l.81-1h12.14l.81 1H5.12z"/></svg>
                    <span>Arsipkan</span>
                </button>
                <?php if ($_SESSION['role'] === 'admin'): ?>
                <button type="button" class="phh-btn-bulk-delete" id="buletin-bulk-opt-delete" data-action="bulk_delete">
                    <svg viewBox="0 0 24 24" class="phh-bulk-delete-icon"><path d="M6 19c0 1.1.9 2 2 2h8c1.1 0 2-.9 2-2V7H6v12zM19 4h-3.5l-1-1h-5l-1 1H5v2h14V4z"/></svg>
                    <span>Hapus</span>
                </button>
                <?php endif; ?>
            </div>
        </div>

        <form id="buletin-bulk-form" method="post" action="<?php echo BASE_PATH; ?>/dashboard/buletin">
            <input type="hidden" name="action" id="buletin-bulk-action-input" value="">
            <div id="buletin-bulk-ids-holder"></div>
            <?php echo csrf_field(); ?>
        </form>

        <div class="request-table-scroll" style="margin-top: 10px;">
            <table class="request-table dashboard-admin-table">
                <thead>
                    <tr>
                        <th style="width: 40px; text-align: center;"><input type="checkbox" id="buletin-header-check" class="phh-checkbox" title="Pilih semua data (semua halaman)" aria-label="Pilih semua data di semua halaman"></th>
                        <th style="text-align: center;">No</th>
                        <th style="text-align: center;">Judul</th>
                        <th style="text-align: center;">Penulis</th>
                        <th style="text-align: center;">Bulan / Tahun</th>
                        <th style="text-align: center;">File</th>
                        <th style="text-align: center;">Status</th>
                        <th style="text-align: center;">Aksi</th>
                    </tr>
                </thead>
                <tbody id="buletin-admin-tbody"><?php echo renderBuletinRows($items, $offset + 1); ?></tbody>
            </table>
        </div>
        <div id="buletin-admin-pagination"><?php echo renderBuletinPagination($page, $totalPages, $filterSearch, $filterStatus, $filterBulanDari, $filterTahunDari, $filterBulanSampai, $filterTahunSampai); ?></div>
    </section>
</section>

<!-- Modal Create -->
<div class="modal" id="modal-create-buletin" aria-hidden="true">
    <div class="modal-backdrop" data-modal-close></div>
    <div class="modal-dialog" role="dialog" aria-modal="true" aria-label="Tambah Buletin">
        <div class="modal-header">
            <h3>Tambah Data Buletin</h3>
            <button type="button" class="modal-close" data-modal-close aria-label="Tutup">&times;</button>
        </div>
        <form method="post" enctype="multipart/form-data" class="modal-body form-grid" action="<?php echo BASE_PATH; ?>/dashboard/buletin">
            <input type="hidden" name="action" value="create">
            <label class="form-field"><span>Judul *</span><input type="text" name="judul" required></label>
            <label class="form-field"><span>Penulis *</span><input type="text" name="penulis" required></label>

            <label class="form-field">
                <span>Bulan *</span>
                <select name="bulan" required>
                    <option value="" disabled selected>-- Pilih Bulan --</option>
                    <?php foreach ($monthsList as $m): ?>
                        <option value="<?php echo $m; ?>"><?php echo $m; ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="form-field">
                <span>Tahun *</span>
                <input type="number" name="tahun" required min="2000" max="2100" value="<?php echo date('Y'); ?>">
            </label>

            <label class="form-field full"><span>Gambar Sampul (Max 20MB) *</span><input type="file" name="gambar_sampul" accept="image/jpeg,image/png,image/webp" required></label>
            <label class="form-field full"><span>File (PDF) *</span><input type="file" name="file_pdf" accept="application/pdf" required></label>

            <label class="form-field full">
                <span>Status *</span>
                <select name="status" required style="width: 100%; height: 38px; border: 1px solid #d1d5db; border-radius: 6px; padding: 0 10px;">
                    <option value="publish">Publish</option>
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

<!-- Modal View & Edit -->
<?php foreach ($allModalItems as $it): ?>
    <?php
    $id = (int) ($it["id"] ?? 0);
    $coverImg = (string) ($it["gambar_sampul"] ?? "");
    if ($coverImg !== "" && strpos($coverImg, 'http') === false) {
        $coverImg = BASE_PATH . "/" . ltrim($coverImg, '/');
    }
    $pdfFile = (string) ($it["file_pdf"] ?? "");
    if ($pdfFile !== "" && strpos($pdfFile, 'http') === false) {
        $pdfFile = BASE_PATH . "/" . ltrim($pdfFile, '/');
    }
    $statusVal = strtolower((string) ($it["status"] ?? "draft"));
    [$badgeColor, $label] = renderBuletinBadge($statusVal);
    ?>
    <div class="modal" id="modal-view-<?php echo $id; ?>" aria-hidden="true">
        <div class="modal-backdrop" data-modal-close></div>
        <div class="modal-dialog" role="dialog" aria-modal="true" aria-label="Detail Buletin">
            <div class="modal-header">
                <h3>Detail Buletin</h3>
                <button type="button" class="modal-close" data-modal-close aria-label="Tutup">&times;</button>
            </div>
            <div class="modal-body request-detail">
                <p><strong>Judul:</strong> <?php echo htmlspecialchars((string) ($it["judul"] ?? ""), ENT_QUOTES, "UTF-8"); ?></p>
                <p><strong>Penulis:</strong> <?php echo htmlspecialchars((string) ($it["penulis"] ?? ""), ENT_QUOTES, "UTF-8"); ?></p>
                <p><strong>Periode:</strong> <?php echo htmlspecialchars(trim((string) ($it["bulan"] ?? "") . " " . (string) ($it["tahun"] ?? "")) ?: "-", ENT_QUOTES, "UTF-8"); ?></p>
                <p><strong>Status:</strong>
                    <span class="hsp-badge" style="background: <?php echo htmlspecialchars($badgeColor, ENT_QUOTES, 'UTF-8'); ?> !important; background-color: <?php echo htmlspecialchars($badgeColor, ENT_QUOTES, 'UTF-8'); ?> !important; color: #fff;"><?php echo strtoupper($label); ?></span>
                </p>
                <?php if (!empty($it["gambar_sampul"])): ?><p><img src="<?php echo htmlspecialchars($coverImg, ENT_QUOTES, "UTF-8"); ?>" class="berita-view-image" alt="Sampul" style="max-width:100%; height:auto; border-radius:6px;"></p><?php endif; ?>
                <?php if (!empty($it["file_pdf"])): ?><p><strong>File:</strong> <a href="<?php echo htmlspecialchars($pdfFile, ENT_QUOTES, "UTF-8"); ?>" target="_blank" rel="noopener noreferrer">Buka PDF</a></p><?php endif; ?>
            </div>
        </div>
    </div>

    <div class="modal" id="modal-edit-<?php echo $id; ?>" aria-hidden="true">
        <div class="modal-backdrop" data-modal-close></div>
        <div class="modal-dialog" role="dialog" aria-modal="true" aria-label="Edit Buletin">
            <div class="modal-header">
                <h3>Edit Buletin</h3>
                <button type="button" class="modal-close" data-modal-close aria-label="Tutup">&times;</button>
            </div>
            <form method="post" enctype="multipart/form-data" class="modal-body form-grid" action="<?php echo BASE_PATH; ?>/dashboard/buletin">
                <input type="hidden" name="action" value="edit">
                <input type="hidden" name="id" value="<?php echo $id; ?>">
                <label class="form-field"><span>Judul *</span><input type="text" name="judul" value="<?php echo htmlspecialchars((string) ($it["judul"] ?? ""), ENT_QUOTES, "UTF-8"); ?>" required></label>
                <label class="form-field"><span>Penulis *</span><input type="text" name="penulis" value="<?php echo htmlspecialchars((string) ($it["penulis"] ?? ""), ENT_QUOTES, "UTF-8"); ?>" required></label>

                <label class="form-field">
                    <span>Bulan *</span>
                    <select name="bulan" required>
                        <?php foreach ($monthsList as $m): ?>
                            <option value="<?php echo $m; ?>" <?php echo (($it["bulan"] ?? "") === $m) ? 'selected' : ''; ?>><?php echo $m; ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="form-field">
                    <span>Tahun *</span>
                    <input type="number" name="tahun" required min="2000" max="2100" value="<?php echo htmlspecialchars((string) ($it["tahun"] ?? date('Y')), ENT_QUOTES, "UTF-8"); ?>">
                </label>

                <div class="form-field full">
                    <span>Gambar Sampul Saat Ini</span>
                    <?php if (!empty($it["gambar_sampul"])): ?>
                        <p><img src="<?php echo htmlspecialchars($coverImg, ENT_QUOTES, "UTF-8"); ?>" alt="Sampul buletin" style="width:120px; height:80px; object-fit:cover; border-radius:6px; border:1px solid #e2e8f0;"></p>
                    <?php else: ?>
                        <p>Belum ada gambar sampul.</p>
                    <?php endif; ?>
                </div>
                <label class="form-field full"><span>Ganti Gambar Sampul (Max 20MB)</span><input type="file" name="gambar_sampul" accept="image/jpeg,image/png,image/webp"></label>

                <div class="form-field full">
                    <span>File PDF Saat Ini</span>
                    <?php if (!empty($it["file_pdf"])): ?>
                        <p><a href="<?php echo htmlspecialchars($pdfFile, ENT_QUOTES, "UTF-8"); ?>" target="_blank" rel="noopener noreferrer">Buka file PDF saat ini</a></p>
                    <?php else: ?>
                        <p>Belum ada file PDF.</p>
                    <?php endif; ?>
                </div>
                <label class="form-field full"><span>Upload File Baru (PDF, Max 20MB)</span><input type="file" name="file_pdf" accept="application/pdf"></label>

                <label class="form-field full">
                    <span>Status *</span>
                    <select name="status" required style="width: 100%; height: 38px; border: 1px solid #d1d5db; border-radius: 6px; padding: 0 10px;">
                        <option value="publish" <?php echo $statusVal === "publish" ? "selected" : ""; ?>>Publish</option>
                        <option value="draft" <?php echo $statusVal === "draft" ? "selected" : ""; ?>>Draft</option>
                        <option value="arsip" <?php echo $statusVal === "arsip" ? "selected" : ""; ?>>Arsip</option>
                    </select>
                </label>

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
    const filterForm = document.getElementById("buletin-filter-form");
    const searchInput = document.getElementById("buletin-search");
    const statusSelect = document.getElementById("buletin-status-filter");
    const bulanDariInput = document.getElementById("blt-bulan-dari");
    const tahunDariInput = document.getElementById("blt-tahun-dari");
    const bulanSampaiInput = document.getElementById("blt-bulan-sampai");
    const tahunSampaiInput = document.getElementById("blt-tahun-sampai");
    const resetBtn = document.getElementById("buletin-reset-btn");
    const tbodyEl = document.getElementById("buletin-admin-tbody");
    const paginationEl = document.getElementById("buletin-admin-pagination");
    const tableWrap = document.getElementById("buletin-admin-table");

    if (filterForm && tbodyEl) {
        let activeRequestController = null;

        function applyLoadingState(isLoading) {
            if (!tableWrap) return;
            tableWrap.style.transition = "opacity .18s ease";
            tableWrap.style.opacity = isLoading ? "0.65" : "1";
        }

        async function loadFilteredData(page = 1, pushUrl = true) {
            const params = new URLSearchParams();
            params.set("ajax_admin", "1");
            if (searchInput) params.set("q", searchInput.value.trim());
            if (statusSelect) params.set("status", statusSelect.value);
            if (bulanDariInput) params.set("bulan_dari", bulanDariInput.value);
            if (tahunDariInput) params.set("tahun_dari", tahunDariInput.value);
            if (bulanSampaiInput) params.set("bulan_sampai", bulanSampaiInput.value);
            if (tahunSampaiInput) params.set("tahun_sampai", tahunSampaiInput.value);
            params.set("page", String(page));

            if (activeRequestController) activeRequestController.abort();
            activeRequestController = new AbortController();
            applyLoadingState(true);

            try {
                const response = await fetch("<?php echo BASE_PATH; ?>/dashboard/buletin?" + params.toString(), {
                    method: "GET",
                    headers: { "X-Requested-With": "XMLHttpRequest" },
                    signal: activeRequestController.signal
                });
                if (!response.ok) throw new Error("Gagal memuat data buletin.");
                const result = await response.json();

                tbodyEl.innerHTML = result.rowsHtml || "";
                allMatchingIds = result.allIds || [];
                // Data yang tidak lagi cocok dengan filter dibuang agar tidak ikut diproses
                const stillMatching = new Set(allMatchingIds);
                selectedBulkIds.forEach(function (id) { if (!stillMatching.has(id)) selectedBulkIds.delete(id); });
                updateBuletinBulkUI();
                if (paginationEl) paginationEl.innerHTML = result.paginationHtml || "";
                if (typeof updateBuletinBulkUI === "function") updateBuletinBulkUI();

                if (pushUrl) {
                    const urlParams = new URLSearchParams();
                    if (searchInput && searchInput.value.trim() !== "") urlParams.set("q", searchInput.value.trim());
                    if (statusSelect && statusSelect.value !== "semua") urlParams.set("status", statusSelect.value);
                    if (bulanDariInput && bulanDariInput.value !== "") urlParams.set("bulan_dari", bulanDariInput.value);
                    if (tahunDariInput && tahunDariInput.value !== "") urlParams.set("tahun_dari", tahunDariInput.value);
                    if (bulanSampaiInput && bulanSampaiInput.value !== "") urlParams.set("bulan_sampai", bulanSampaiInput.value);
                    if (tahunSampaiInput && tahunSampaiInput.value !== "") urlParams.set("tahun_sampai", tahunSampaiInput.value);
                    if (page > 1) urlParams.set("page", String(page));
                    const nextUrl = "<?php echo BASE_PATH; ?>/dashboard/buletin" + (urlParams.toString() ? "?" + urlParams.toString() : "") + "#buletin-admin-table";
                    window.history.replaceState({}, "", nextUrl);
                }
            } catch (err) {
                if (err.name !== "AbortError") console.error(err);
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
                if (statusSelect) statusSelect.value = "semua";
                if (bulanDariInput) bulanDariInput.value = "";
                if (tahunDariInput) tahunDariInput.value = "";
                if (bulanSampaiInput) bulanSampaiInput.value = "";
                if (tahunSampaiInput) tahunSampaiInput.value = "";
                const clearBtn = document.getElementById("blt-clear-periode-btn");
                if (clearBtn) clearBtn.classList.remove("visible");
                const display = document.getElementById("blt-periode-display");
                if (display) display.value = "";
                loadFilteredData(1, true);
            });
        }

        if (paginationEl) {
            paginationEl.addEventListener("click", function (event) {
                const link = event.target instanceof HTMLElement ? event.target.closest("a") : null;
                if (!link) return;
                event.preventDefault();
                let page = 1;
                try {
                    const href = link.getAttribute("href") || "";
                    const query = href.split("?")[1] || "";
                    page = Math.max(1, Number(new URLSearchParams(query).get("page") || "1"));
                } catch (_) {}
                loadFilteredData(page, true);
            });
        }
    }

    // Bulk Action Controller
    const headerCheck = document.getElementById("buletin-header-check");
    const countText = document.getElementById("buletin-bulk-count-text");
    const bulkResetBtn = document.getElementById("buletin-bulk-reset-btn");
    const bulkForm = document.getElementById("buletin-bulk-form");
    const bulkActionInput = document.getElementById("buletin-bulk-action-input");
    const idsHolder = document.getElementById("buletin-bulk-ids-holder");

    const selectedBulkIds = new Set();
    let allMatchingIds = <?php echo json_encode($allIds); ?>;

    function updateBuletinBulkUI() {
        const visibleChecks = Array.from(document.querySelectorAll(".blt-item-check"));
        visibleChecks.forEach(function (ch) { ch.checked = selectedBulkIds.has(String(ch.value)); });
        if (countText) countText.textContent = selectedBulkIds.size + " dari " + allMatchingIds.length + " data dipilih";
        if (headerCheck) {
            const isAll = allMatchingIds.length > 0 && allMatchingIds.every(function (id) { return selectedBulkIds.has(id); });
            headerCheck.checked = isAll;
            headerCheck.indeterminate = !isAll && selectedBulkIds.size > 0;
        }
    }
    window.updateBuletinBulkUI = updateBuletinBulkUI;

    if (headerCheck) {
        headerCheck.addEventListener("change", function () {
            allMatchingIds.forEach(function (id) { if (headerCheck.checked) selectedBulkIds.add(id); else selectedBulkIds.delete(id); });
            updateBuletinBulkUI();
        });
    }

    if (bulkResetBtn) {
        bulkResetBtn.addEventListener("click", function () { selectedBulkIds.clear(); updateBuletinBulkUI(); });
    }

    document.addEventListener("change", function (e) {
        if (e.target && e.target.classList.contains("blt-item-check")) {
            const val = String(e.target.value);
            if (e.target.checked) selectedBulkIds.add(val); else selectedBulkIds.delete(val);
            updateBuletinBulkUI();
        }
    });

    document.querySelectorAll("#buletin-bulk-bar button[data-action]").forEach(function (itemBtn) {
        itemBtn.addEventListener("click", function () {
            const action = itemBtn.getAttribute("data-action");
            if (selectedBulkIds.size === 0) {
                alert("Silakan pilih minimal satu data terlebih dahulu.");
                return;
            }
            const count = selectedBulkIds.size;
            let confirmMsg = "";
            if (action === "bulk_archive") confirmMsg = "Yakin ingin mengarsipkan " + count + " data buletin yang dipilih?";
            else if (action === "bulk_delete") confirmMsg = "Yakin ingin menghapus " + count + " data buletin yang dipilih?";
            if (confirmMsg && !(action === "bulk_delete" ? (prompt(confirmMsg + " Ketik HAPUS untuk melanjutkan.") || "").trim().toUpperCase() === "HAPUS" : confirm(confirmMsg))) return;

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

    // Periode (bulan-tahun) picker
    (function () {
        const wrapEl = document.getElementById("blt-periode-wrap");
        const displayEl = document.getElementById("blt-periode-display");
        const popover = document.getElementById("blt-periode-popover");
        const clearBtn = document.getElementById("blt-clear-periode-btn");

        const bulanDariHidden = document.getElementById("blt-bulan-dari");
        const tahunDariHidden = document.getElementById("blt-tahun-dari");
        const bulanSampaiHidden = document.getElementById("blt-bulan-sampai");
        const tahunSampaiHidden = document.getElementById("blt-tahun-sampai");

        const selBulanDari = document.getElementById("blt-select-bulan-dari");
        const selTahunDari = document.getElementById("blt-select-tahun-dari");
        const selBulanSampai = document.getElementById("blt-select-bulan-sampai");
        const selTahunSampai = document.getElementById("blt-select-tahun-sampai");

        const applyBtn = document.getElementById("blt-periode-apply");
        const clearInnerBtn = document.getElementById("blt-periode-clear-inner");

        if (!wrapEl || !displayEl || !popover) return;

        function refreshDisplay() {
            const bd = bulanDariHidden.value, td = tahunDariHidden.value;
            const bs = bulanSampaiHidden.value, ts = tahunSampaiHidden.value;

            if (!td && !ts) {
                displayEl.value = "";
                clearBtn.classList.remove("visible");
                return;
            }

            let text = "";
            if (bd && bs && bd === bs) {
                text = bd + " (" + td + " → " + ts + ")";
            } else {
                text = (bd ? bd + " " : "") + td + "  →  " + (bs ? bs + " " : "") + ts;
            }
            displayEl.value = text;
            clearBtn.classList.add("visible");
        }

        refreshDisplay();

        function openPopover() { popover.classList.add("show"); wrapEl.classList.add("active"); }
        function closePopover() { popover.classList.remove("show"); wrapEl.classList.remove("active"); }

        wrapEl.addEventListener("click", function (e) {
            if (e.target.closest("#blt-clear-periode-btn")) return;
            if (e.target.closest(".blt-periode-popover")) return;
            e.stopPropagation();
            if (!popover.classList.contains("show")) openPopover(); else closePopover();
        });

        popover.addEventListener("click", function (e) { e.stopPropagation(); });

        if (applyBtn) {
            applyBtn.addEventListener("click", function () {
                bulanDariHidden.value = selBulanDari.value;
                tahunDariHidden.value = selTahunDari.value;
                bulanSampaiHidden.value = selBulanSampai.value;
                tahunSampaiHidden.value = selTahunSampai.value;
                refreshDisplay();
                closePopover();
            });
        }

        if (clearInnerBtn) {
            clearInnerBtn.addEventListener("click", function () {
                selBulanDari.value = ""; selTahunDari.value = "";
                selBulanSampai.value = ""; selTahunSampai.value = "";
                bulanDariHidden.value = ""; tahunDariHidden.value = "";
                bulanSampaiHidden.value = ""; tahunSampaiHidden.value = "";
                refreshDisplay();
            });
        }

        if (clearBtn) {
            clearBtn.addEventListener("click", function (e) {
                e.stopPropagation();
                selBulanDari.value = ""; selTahunDari.value = "";
                selBulanSampai.value = ""; selTahunSampai.value = "";
                bulanDariHidden.value = ""; tahunDariHidden.value = "";
                bulanSampaiHidden.value = ""; tahunSampaiHidden.value = "";
                refreshDisplay();
                closePopover();
            });
        }

        document.addEventListener("click", function (e) {
            if (popover && !wrapEl.contains(e.target)) closePopover();
        });
    })();
});
</script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
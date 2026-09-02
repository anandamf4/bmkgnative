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

$pageTitle = "Kelola Prakiraan Iklim - Dashboard BMKG";
require_once __DIR__ . '/../../config/koneksi.php';
require_once __DIR__ . '/../../includes/csrf.php';

$uploadDirFs = __DIR__ . "/../../public/assets/uploads/prakiraan-iklim";
$uploadDirWeb = "assets/uploads/prakiraan-iklim";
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

$monthsList = [
    "Januari", "Februari", "Maret", "April", "Mei", "Juni",
    "Juli", "Agustus", "September", "Oktober", "November", "Desember"
];

function cleanText(string $value): string
{
    $value = trim($value);
    $value = preg_replace("/\s+/", " ", $value);
    return is_string($value) ? $value : "";
}

function monthIndexOf(string $bulan, array $monthsList): int
{
    $idx = array_search($bulan, $monthsList, true);
    return $idx === false ? 0 : ((int) $idx + 1);
}

function ensurePrakiraanIklimTable(mysqli $koneksi): void
{
    $koneksi->query(
        "CREATE TABLE IF NOT EXISTS prakiraan_iklim (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            judul VARCHAR(220) NOT NULL,
            gambar TEXT NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'draft',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $checkBulan = $koneksi->query("SHOW COLUMNS FROM prakiraan_iklim LIKE 'bulan'");
    if ($checkBulan instanceof mysqli_result && $checkBulan->num_rows === 0) {
        $koneksi->query("ALTER TABLE prakiraan_iklim ADD COLUMN bulan VARCHAR(20) NOT NULL AFTER judul");
    }
    if ($checkBulan instanceof mysqli_result) $checkBulan->free();

    $checkTahun = $koneksi->query("SHOW COLUMNS FROM prakiraan_iklim LIKE 'tahun'");
    if ($checkTahun instanceof mysqli_result && $checkTahun->num_rows === 0) {
        $koneksi->query("ALTER TABLE prakiraan_iklim ADD COLUMN tahun VARCHAR(4) NOT NULL DEFAULT '' AFTER bulan");
    }
    if ($checkTahun instanceof mysqli_result) $checkTahun->free();

    // Migrasi status: pastikan mendukung nilai 'arsip' (longgarkan dari ENUM ke VARCHAR agar fleksibel)
    $checkStatus = $koneksi->query("SHOW COLUMNS FROM prakiraan_iklim LIKE 'status'");
    if ($checkStatus instanceof mysqli_result) {
        $col = $checkStatus->fetch_assoc();
        $checkStatus->free();
        if ($col && isset($col['Type']) && stripos((string) $col['Type'], 'enum') !== false) {
            $koneksi->query("ALTER TABLE prakiraan_iklim MODIFY COLUMN status VARCHAR(20) NOT NULL DEFAULT 'draft'");
        }
    }
}

function autoArchivePreviousPublishIklim(mysqli $koneksi, int $currentId = 0): void
{
    if ($currentId > 0) {
        $stmt = $koneksi->prepare("UPDATE prakiraan_iklim SET status = 'arsip' WHERE status = 'publish' AND id != ?");
        if ($stmt) {
            $stmt->bind_param("i", $currentId);
            $stmt->execute();
            $stmt->close();
        }
    } else {
        $koneksi->query("UPDATE prakiraan_iklim SET status = 'arsip' WHERE status = 'publish'");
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
            $errors[] = "Upload gambar ke-" . ($i + 1) . " gagal.";
            continue;
        }
        $size = (int) ($files["size"][$i] ?? 0);
        if ($size > $maxBytes) {
            $errors[] = "Ukuran gambar ke-" . ($i + 1) . " maksimal 20MB.";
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
            $errors[] = "Gambar ke-" . ($i + 1) . " harus format JPG/JPEG/PNG/WebP yang valid.";
            continue;
        }
        $fileName = "prakiraan-iklim-" . date("YmdHis") . "-" . bin2hex(random_bytes(4)) . "." . $ext;
        $targetFs = $uploadDirFs . "/" . $fileName;
        if (@move_uploaded_file($tmp, $targetFs)) {
            $saved[] = $uploadDirWeb . "/" . $fileName;
        } else {
            $errors[] = "Gagal menyimpan gambar ke-" . ($i + 1) . ".";
        }
    }

    return $saved;
}

function findPrakiraanIklimById(mysqli $koneksi, int $id): ?array
{
    $stmt = $koneksi->prepare("SELECT * FROM prakiraan_iklim WHERE id = ? LIMIT 1");
    if (!$stmt) return null;
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = ($result instanceof mysqli_result) ? $result->fetch_assoc() : null;
    if ($result instanceof mysqli_result) $result->free();
    $stmt->close();
    return is_array($row) ? $row : null;
}

ensurePrakiraanIklimTable($koneksi);

/*
|--------------------------------------------------------------------------
| HANDLERS POST
|--------------------------------------------------------------------------
*/

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!verify_csrf_token()) {
        $_SESSION["flash_message"] = "Terjadi kesalahan, silakan coba lagi.";
        $_SESSION["flash_type"] = "error";
        header("Location: " . BASE_PATH . "/dashboard/prakiraan-iklim");
        exit;
    }

    $action = (string) ($_POST["action"] ?? "create");
    $id = (int) ($_POST["id"] ?? 0);

    // 1. Bulk Archive
    if ($action === "bulk_archive") {
        $rawIds = $_POST["ids"] ?? [];
        if (!is_array($rawIds)) $rawIds = [];
        $idsToArchive = array_values(array_filter(array_map("intval", $rawIds), function ($v) { return $v > 0; }));

        if (count($idsToArchive) > 0) {
            $placeholders = implode(",", array_fill(0, count($idsToArchive), "?"));
            $stmtArch = $koneksi->prepare("UPDATE prakiraan_iklim SET status = 'arsip' WHERE id IN ($placeholders)");
            $ok = false;
            if ($stmtArch) {
                $types = str_repeat("i", count($idsToArchive));
                $stmtArch->bind_param($types, ...$idsToArchive);
                $ok = $stmtArch->execute();
                $stmtArch->close();
            }
            $_SESSION["flash_message"] = $ok ? count($idsToArchive) . " data prakiraan iklim berhasil diarsipkan." : "Gagal mengarsipkan data terpilih.";
            $_SESSION["flash_type"] = $ok ? "success" : "error";
        } else {
            $_SESSION["flash_message"] = "Tidak ada data yang dipilih untuk diarsipkan.";
            $_SESSION["flash_type"] = "error";
        }
        header("Location: " . BASE_PATH . "/dashboard/prakiraan-iklim");
        exit;
    }

    // 2. Bulk Delete
    if ($action === "bulk_delete") {
        if ($_SESSION['role'] !== 'admin') {
            $_SESSION["flash_message"] = "Akses ditolak: Hanya role admin yang diizinkan menghapus data.";
            $_SESSION["flash_type"] = "error";
            header("Location: " . BASE_PATH . "/dashboard/prakiraan-iklim");
            exit;
        }

        $rawIds = $_POST["ids"] ?? [];
        if (!is_array($rawIds)) $rawIds = [];
        $idsToDelete = array_values(array_filter(array_map("intval", $rawIds), function ($v) { return $v > 0; }));

        if (count($idsToDelete) > 0) {
            $placeholders = implode(",", array_fill(0, count($idsToDelete), "?"));
            $types = str_repeat("i", count($idsToDelete));
            $stmtSel = $koneksi->prepare("SELECT gambar FROM prakiraan_iklim WHERE id IN ($placeholders)");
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
            $stmtDel = $koneksi->prepare("DELETE FROM prakiraan_iklim WHERE id IN ($placeholders)");
            $ok = false;
            if ($stmtDel) {
                $stmtDel->bind_param($types, ...$idsToDelete);
                $ok = $stmtDel->execute();
                $stmtDel->close();
            }
            $_SESSION["flash_message"] = $ok ? count($idsToDelete) . " data prakiraan iklim berhasil dihapus." : "Gagal menghapus data terpilih.";
            $_SESSION["flash_type"] = $ok ? "success" : "error";
        } else {
            $_SESSION["flash_message"] = "Tidak ada data yang dipilih untuk dihapus.";
            $_SESSION["flash_type"] = "error";
        }
        header("Location: " . BASE_PATH . "/dashboard/prakiraan-iklim");
        exit;
    }

    // 3. Single Delete
    if ($action === "delete") {
        if ($_SESSION['role'] !== 'admin') {
            $_SESSION["flash_message"] = "Akses ditolak: Hanya peran admin yang diizinkan menghapus data.";
            $_SESSION["flash_type"] = "error";
            header("Location: " . BASE_PATH . "/dashboard/prakiraan-iklim");
            exit;
        }

        $existing = findPrakiraanIklimById($koneksi, $id);
        if (!$existing) {
            $_SESSION["flash_message"] = "Data prakiraan iklim tidak ditemukan.";
            $_SESSION["flash_type"] = "error";
        } else {
            $stmtDel = $koneksi->prepare("DELETE FROM prakiraan_iklim WHERE id = ?");
            if ($stmtDel) {
                $stmtDel->bind_param("i", $id);
                $ok = $stmtDel->execute();
                $stmtDel->close();
                if ($ok) {
                    deleteGambarFiles(decodeGambarList((string) ($existing["gambar"] ?? "")));
                    $_SESSION["flash_message"] = "Data prakiraan iklim berhasil dihapus.";
                    $_SESSION["flash_type"] = "success";
                } else {
                    $_SESSION["flash_message"] = "Gagal menghapus data dari basis data.";
                    $_SESSION["flash_type"] = "error";
                }
            }
        }
        header("Location: " . BASE_PATH . "/dashboard/prakiraan-iklim");
        exit;
    }

    // 4. Create / Edit
    $judul = cleanText((string) ($_POST["judul"] ?? ""));
    $bulan = cleanText((string) ($_POST["bulan"] ?? ""));
    $tahun = cleanText((string) ($_POST["tahun"] ?? ""));
    $status = (string) ($_POST["status"] ?? "draft");
    if (!in_array($status, ["draft", "publish"], true)) {
        $status = "draft";
    }

    $errors = [];
    if ($judul === "") $errors[] = "Judul wajib diisi.";
    if ($bulan === "" || !in_array($bulan, $monthsList, true)) $errors[] = "Bulan wajib dipilih.";
    if ($tahun === "") {
        $errors[] = "Tahun wajib diisi.";
    } elseif (!preg_match('/^\d{4}$/', $tahun)) {
        $errors[] = "Tahun tidak valid.";
    }

    $existing = $action === "edit" ? findPrakiraanIklimById($koneksi, $id) : null;
    if ($action === "edit" && !$existing) {
        $errors[] = "Data prakiraan iklim yang akan diedit tidak ditemukan.";
    }

    $gambarPaths = $existing ? decodeGambarList((string) $existing["gambar"]) : [];
    $hasNewPhotos = false;

    if (isset($_FILES["gambar"]) && is_array($_FILES["gambar"]) && isset($_FILES["gambar"]["name"]) && is_array($_FILES["gambar"]["name"])) {
        foreach ($_FILES["gambar"]["error"] as $errCode) {
            if ($errCode !== UPLOAD_ERR_NO_FILE) {
                $hasNewPhotos = true;
                break;
            }
        }
    }

    if ($action === "create" && !$hasNewPhotos) {
        $errors[] = "Minimal unggah satu gambar prakiraan iklim.";
    }

    if ($hasNewPhotos) {
        $uploaded = processUploadedGambar($_FILES["gambar"], $uploadDirFs, $uploadDirWeb, $maxImageBytes, $errors);
        if (count($uploaded) > 0) {
            if ($action === "edit" && $existing) {
                deleteGambarFiles($gambarPaths);
            }
            $gambarPaths = $uploaded;
        }
    }

    if (count($errors) > 0) {
        $_SESSION["flash_message"] = implode(" ", array_unique($errors));
        $_SESSION["flash_type"] = "error";
        header("Location: " . BASE_PATH . "/dashboard/prakiraan-iklim");
        exit;
    }

    $gambarJson = encodeGambarList($gambarPaths);

    if ($action === "edit" && $existing) {
        if ($status === "publish") {
            autoArchivePreviousPublishIklim($koneksi, $id);
        }
        $stmtUpd = $koneksi->prepare("UPDATE prakiraan_iklim SET judul = ?, bulan = ?, tahun = ?, gambar = ?, status = ? WHERE id = ?");
        if ($stmtUpd) {
            $stmtUpd->bind_param("sssssi", $judul, $bulan, $tahun, $gambarJson, $status, $id);
            $ok = $stmtUpd->execute();
            $stmtUpd->close();
            $_SESSION["flash_message"] = $ok ? "Data prakiraan iklim berhasil diperbarui." : "Gagal menyimpan perubahan ke basis data.";
            $_SESSION["flash_type"] = $ok ? "success" : "error";
        }
    } else {
        if ($status === "publish") {
            autoArchivePreviousPublishIklim($koneksi, 0);
        }
        $stmtIns = $koneksi->prepare("INSERT INTO prakiraan_iklim (judul, bulan, tahun, gambar, status) VALUES (?, ?, ?, ?, ?)");
        if ($stmtIns) {
            $stmtIns->bind_param("sssss", $judul, $bulan, $tahun, $gambarJson, $status);
            $ok = $stmtIns->execute();
            $stmtIns->close();
            $_SESSION["flash_message"] = $ok ? "Data prakiraan iklim berhasil ditambahkan." : "Gagal menambahkan data ke basis data.";
            $_SESSION["flash_type"] = $ok ? "success" : "error";
        }
    }

    header("Location: " . BASE_PATH . "/dashboard/prakiraan-iklim");
    exit;
}

/*
|--------------------------------------------------------------------------
| FILTER & PAGINATION
| Catatan: filter periode (bulan/tahun) dihitung di PHP, bukan SQL,
| supaya mendukung mode "1 bulan saja lintas beberapa tahun" maupun
| mode "rentang bulan-tahun penuh" secara fleksibel.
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
    $where .= " AND judul LIKE ?";
    $bindTypes .= "s";
    $bindValues[] = "%" . $filterSearch . "%";
}

if (in_array($filterStatus, ["publish", "arsip", "draft"], true)) {
    $where .= " AND status = ?";
    $bindTypes .= "s";
    $bindValues[] = $filterStatus;
}

$stmtAll = $koneksi->prepare("SELECT * FROM prakiraan_iklim WHERE $where ORDER BY id DESC");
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

    // Mode: rentang bulan-tahun penuh. Jika ingin melihat satu bulan tertentu,
    // pilih bulan dan tahun yang sama di kedua sisi filter.
    $idxDari = $bulanDariValid ? monthIndexOf($filterBulanDari, $monthsList) : 1;
    $idxSampai = $bulanSampaiValid ? monthIndexOf($filterBulanSampai, $monthsList) : 12;

    $periodeDari = ($tahunDari * 12) + $idxDari;
    $periodeSampai = ($tahunSampai * 12) + $idxSampai;
    if ($periodeDari > $periodeSampai) {
        [$periodeDari, $periodeSampai] = [$periodeSampai, $periodeDari];
    }

    $allFiltered = array_values(array_filter($allFiltered, function ($it) use ($periodeDari, $periodeSampai, $monthsList) {
        $tahunItem = (int) ($it["tahun"] ?? 0);
        $idxItem = monthIndexOf((string) ($it["bulan"] ?? ""), $monthsList);
        $periodeItem = ($tahunItem * 12) + $idxItem;
        return $periodeItem >= $periodeDari && $periodeItem <= $periodeSampai;
    }));
}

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

function renderIklimBadge(string $statusVal): array
{
    $statusVal = strtolower($statusVal);
    $badgeColor = "#64748b";
    $label = "Draft";
    if ($statusVal === "publish") { $badgeColor = "#22c55e"; $label = "Publish"; }
    elseif ($statusVal === "arsip") { $badgeColor = "#f97316"; $label = "Arsip"; }
    return [$badgeColor, $label];
}

function renderIklimRows(array $items, int $startNo): string
{
    if (count($items) === 0) {
        return '<tr><td colspan="7" style="text-align: center;">Belum ada data prakiraan iklim.</td></tr>';
    }

    ob_start();
    foreach ($items as $idx => $it):
        $id = (int) ($it["id"] ?? 0);
        $gambarList = decodeGambarList((string) ($it["gambar"] ?? ""));
        $fileCount = count($gambarList);
        $statusVal = strtolower((string) ($it["status"] ?? "draft"));
        [$badgeColor, $label] = renderIklimBadge($statusVal);
        $periode = trim((string) ($it["bulan"] ?? "") . " " . (string) ($it["tahun"] ?? "")) ?: "-";
        ?>
        <tr>
            <td style="text-align: center;"><input type="checkbox" class="pik-item-check phh-checkbox" value="<?php echo $id; ?>"></td>
            <td style="text-align: center;"><?php echo (int) ($startNo + $idx); ?></td>
            <td style="text-align: center;"><?php echo htmlspecialchars((string) ($it["judul"] ?? ""), ENT_QUOTES, "UTF-8"); ?></td>
            <td style="text-align: center;"><?php echo htmlspecialchars($periode, ENT_QUOTES, "UTF-8"); ?></td>
            <td style="text-align: center;"><?php echo $fileCount; ?> File</td>
            <td style="text-align: center;">
                <span class="hsp-badge" style="background: <?php echo htmlspecialchars($badgeColor, ENT_QUOTES, 'UTF-8'); ?> !important; background-color: <?php echo htmlspecialchars($badgeColor, ENT_QUOTES, 'UTF-8'); ?> !important; color: #fff;"><?php echo strtoupper($label); ?></span>
            </td>
            <td class="table-actions" style="text-align: center;">
                <div class="kebab-menu-wrap">
                    <button type="button" class="kebab-btn" aria-label="Menu Aksi">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="1.5"/><circle cx="12" cy="5" r="1.5"/><circle cx="12" cy="19" r="1.5"/></svg>
                    </button>
                    <div class="kebab-dropdown">
                        <button type="button" class="kebab-dropdown-item" data-modal-open="#modal-iklim-view-<?php echo $id; ?>">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>
                            Lihat Detail
                        </button>
                        <button type="button" class="kebab-dropdown-item" data-modal-open="#modal-iklim-edit-<?php echo $id; ?>">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 3a2.85 2.83 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5Z"/><path d="m15 5 4 4"/></svg>
                            Edit
                        </button>
                        <?php if ($_SESSION['role'] === 'admin'): ?>
                            <div class="kebab-dropdown-sep"></div>
                            <form method="post" onsubmit="return confirm('Yakin ingin menghapus data ini?');" style="margin:0;padding:0;" action="<?php echo BASE_PATH; ?>/dashboard/prakiraan-iklim">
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

function renderIklimPagination(int $page, int $totalPages, string $q, string $status, string $bulanDari, string $tahunDari, string $bulanSampai, string $tahunSampai): string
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
        return BASE_PATH . "/dashboard/prakiraan-iklim?" . http_build_query($queryParams) . "#pik-admin-table";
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
if (isset($_GET["ajax"]) && $_GET["ajax"] === "1") {
    header("Content-Type: application/json; charset=utf-8");
    echo json_encode([
        "success" => true,
        "rowsHtml" => renderIklimRows($items, $offset + 1),
        "paginationHtml" => renderIklimPagination($page, $totalPages, $filterSearch, $filterStatus, $filterBulanDari, $filterTahunDari, $filterBulanSampai, $filterTahunSampai),
        "totalData" => $totalData,
        "page" => $page,
        "totalPages" => $totalPages
    ], JSON_UNESCAPED_SLASHES);
    exit;
}

// Untuk modal view/edit, tetap butuh seluruh data (tanpa filter) agar modal selalu tersedia
$allModalItems = [];
$resAllModal = $koneksi->query("SELECT * FROM prakiraan_iklim ORDER BY id DESC");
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

    <section class="card berita-admin-card" id="pik-admin-table">
        <div class="berita-admin-top">
            <h3>Kelola Prakiraan Iklim</h3>
            <button type="button" class="btn btn-primary" data-modal-open="#modal-iklim-create">+ Tambah Data</button>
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

        .pik-periode-container {
            display: inline-flex; align-items: center; justify-content: space-between;
            background: #ffffff; border: 1px solid #d1d5db; border-radius: 9999px;
            padding: 0 12px; height: 40px; width: 300px; min-width: 300px; max-width: 300px;
            box-sizing: border-box; cursor: pointer; position: relative; user-select: none;
            transition: border-color 0.2s, box-shadow 0.2s;
        }
        .pik-periode-container:hover, .pik-periode-container.active { border-color: #2563eb; box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12); }
        .phh-cal-icon { width: 16px; height: 16px; fill: #2563eb; flex-shrink: 0; }
        .pik-periode-display {
            border: none; outline: none; background: transparent; font-size: 13px; color: #374151;
            font-family: inherit; cursor: pointer; text-align: center; flex: 1 1 auto; width: 100%;
            font-weight: 500; padding: 0 4px;
        }
        .pik-periode-display::placeholder { color: #9ca3af; font-weight: 400; }
        .phh-clear-date-btn {
            background: none; border: none; color: #9ca3af; font-size: 16px; font-weight: bold; cursor: pointer;
            padding: 0; line-height: 1; display: inline-flex; align-items: center; justify-content: center;
            border-radius: 50%; transition: color 0.15s, background-color 0.15s, opacity 0.15s, visibility 0.15s;
            width: 20px; height: 20px; flex-shrink: 0; visibility: hidden; opacity: 0;
        }
        .phh-clear-date-btn.visible { visibility: visible; opacity: 1; }
        .phh-clear-date-btn:hover { color: #ef4444; background-color: #fef2f2; }

        .pik-periode-popover {
            position: absolute; top: calc(100% + 8px); right: 0; z-index: 1050;
            background: #ffffff; border: 1px solid #e2e8f0; border-radius: 14px;
            box-shadow: 0 12px 30px rgba(0, 0, 0, 0.15); padding: 16px; width: 330px;
            display: none; animation: phhDatePopIn 0.15s ease-out;
        }
        .pik-periode-popover.show { display: block; }
        @keyframes phhDatePopIn { from { opacity: 0; transform: translateY(-6px); } to { opacity: 1; transform: translateY(0); } }
        .pik-periode-cols { display: flex; gap: 12px; }
        .pik-periode-col { flex: 1; display: flex; flex-direction: column; gap: 8px; }
        .pik-periode-col-title { font-size: 11.5px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em; color: #64748b; }
        .pik-periode-col select {
            height: 36px; border: 1px solid #d1d5db; border-radius: 8px; padding: 0 10px;
            font-size: 13px; color: #374151; outline: none; background: #fff;
        }
        .pik-periode-col select:focus { border-color: #2563eb; }
        .pik-periode-hint { margin-top: 12px; font-size: 11.5px; color: #64748b; font-style: italic; }
        .pik-periode-footer { margin-top: 14px; padding-top: 10px; border-top: 1px solid #f1f5f9; display: flex; justify-content: flex-end; gap: 8px; }
        .pik-periode-btn-apply {
            height: 34px; padding: 0 16px; background: #2563eb; color: #fff; border: none;
            border-radius: 8px; font-size: 12.5px; font-weight: 600; cursor: pointer;
        }
        .pik-periode-btn-apply:hover { background: #1d4ed8; }
        .pik-periode-btn-clear {
            height: 34px; padding: 0 16px; background: #fff; color: #475569; border: 1px solid #cbd5e1;
            border-radius: 8px; font-size: 12.5px; font-weight: 600; cursor: pointer;
        }
        .pik-periode-btn-clear:hover { background: #f1f5f9; }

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

        #pik-admin-table table {
            width: 100% !important;
            min-width: 780px !important;
        }
        #pik-admin-table th, #pik-admin-table td { text-align: center !important; vertical-align: middle !important; }
        #pik-admin-table th:nth-child(1), #pik-admin-table td:nth-child(1) { width: 40px; white-space: nowrap; }
        #pik-admin-table th:nth-child(2), #pik-admin-table td:nth-child(2) { width: 50px; white-space: nowrap; }
        #pik-admin-table th:nth-child(3), #pik-admin-table td:nth-child(3) { min-width: 220px; max-width: 320px; word-break: break-word; white-space: normal; line-height: 1.5; padding: 12px 16px; }
        #pik-admin-table th:nth-child(4), #pik-admin-table td:nth-child(4) { width: 160px; white-space: nowrap; }
        #pik-admin-table th:nth-child(5), #pik-admin-table td:nth-child(5) { width: 100px; white-space: nowrap; }
        #pik-admin-table th:nth-child(6), #pik-admin-table td:nth-child(6) { width: 110px; white-space: nowrap; }
        #pik-admin-table th:nth-child(7), #pik-admin-table td:nth-child(7) { width: 100px; white-space: nowrap; }
        #pik-admin-table td.table-actions { display: table-cell !important; vertical-align: middle !important; text-align: center !important; }

        .hsp-badge { font-size: 11px !important; font-weight: 600 !important; padding: 4px 10px !important; border-radius: 9999px !important; letter-spacing: 0.3px !important; display: inline-block !important; }
        .phh-action-btns-wrap { display: inline-flex; align-items: center; justify-content: center; gap: 6px; vertical-align: middle; }
        </style>

        <!-- Toolbar Filter -->
        <div class="request-table-toolbar">
            <form method="get" class="phh-filter-form" id="pik-filter-form" action="<?php echo BASE_PATH; ?>/dashboard/prakiraan-iklim#pik-admin-table">
                <input type="text" name="q" id="pik-search" value="<?php echo htmlspecialchars($filterSearch, ENT_QUOTES, "UTF-8"); ?>" placeholder="Masukkan judul..." class="phh-search-input">

                <div class="pik-periode-container" id="pik-periode-wrap">
                    <svg class="phh-cal-icon" viewBox="0 0 24 24"><path d="M19 4h-1V2h-2v2H8V2H6v2H5c-1.11 0-1.99.9-1.99 2L3 20c0 1.1.89 2 2 2h14c1.1 0 2-.9 2-2V6c0-1.1-.9-2-2-2zm0 16H5V10h14v10zm0-12H5V6h14v2z"/></svg>
                    <input type="text" id="pik-periode-display" class="pik-periode-display" placeholder="Semua periode" readonly>
                    <input type="hidden" name="bulan_dari" id="pik-bulan-dari" value="<?php echo htmlspecialchars($filterBulanDari, ENT_QUOTES, "UTF-8"); ?>">
                    <input type="hidden" name="tahun_dari" id="pik-tahun-dari" value="<?php echo htmlspecialchars($filterTahunDari, ENT_QUOTES, "UTF-8"); ?>">
                    <input type="hidden" name="bulan_sampai" id="pik-bulan-sampai" value="<?php echo htmlspecialchars($filterBulanSampai, ENT_QUOTES, "UTF-8"); ?>">
                    <input type="hidden" name="tahun_sampai" id="pik-tahun-sampai" value="<?php echo htmlspecialchars($filterTahunSampai, ENT_QUOTES, "UTF-8"); ?>">
                    <button type="button" id="pik-clear-periode-btn" title="Hapus Periode" class="phh-clear-date-btn <?php echo ($filterTahunDari !== "" || $filterTahunSampai !== "") ? 'visible' : ''; ?>">&times;</button>

                    <div class="pik-periode-popover" id="pik-periode-popover">
                        <div class="pik-periode-cols">
                            <div class="pik-periode-col">
                                <div class="pik-periode-col-title">Dari</div>
                                <select id="pik-select-bulan-dari">
                                    <option value="">Semua Bulan</option>
                                    <?php foreach ($monthsList as $m): ?>
                                        <option value="<?php echo $m; ?>" <?php echo $filterBulanDari === $m ? "selected" : ""; ?>><?php echo $m; ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <select id="pik-select-tahun-dari">
                                    <option value="">Tahun</option>
                                    <?php foreach ($yearOptions as $y): ?>
                                        <option value="<?php echo $y; ?>" <?php echo $filterTahunDari === (string) $y ? "selected" : ""; ?>><?php echo $y; ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="pik-periode-col">
                                <div class="pik-periode-col-title">Sampai</div>
                                <select id="pik-select-bulan-sampai">
                                    <option value="">Semua Bulan</option>
                                    <?php foreach ($monthsList as $m): ?>
                                        <option value="<?php echo $m; ?>" <?php echo $filterBulanSampai === $m ? "selected" : ""; ?>><?php echo $m; ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <select id="pik-select-tahun-sampai">
                                    <option value="">Tahun</option>
                                    <?php foreach ($yearOptions as $y): ?>
                                        <option value="<?php echo $y; ?>" <?php echo $filterTahunSampai === (string) $y ? "selected" : ""; ?>><?php echo $y; ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <p class="pik-periode-hint">Tips: pilih bulan dan tahun yang sama di kedua sisi untuk melihat 1 bulan tertentu saja.</p>
                        <div class="pik-periode-footer">
                            <button type="button" class="pik-periode-btn-clear" id="pik-periode-clear-inner">Reset</button>
                            <button type="button" class="pik-periode-btn-apply" id="pik-periode-apply">Terapkan</button>
                        </div>
                    </div>
                </div>

                <select name="status" id="pik-status-filter" class="phh-status-select">
                    <option value="semua" <?php echo $filterStatus === "semua" ? "selected" : ""; ?>>Semua Status</option>
                    <option value="publish" <?php echo $filterStatus === "publish" ? "selected" : ""; ?>>Publish</option>
                    <option value="arsip" <?php echo $filterStatus === "arsip" ? "selected" : ""; ?>>Arsip</option>
                    <option value="draft" <?php echo $filterStatus === "draft" ? "selected" : ""; ?>>Draft</option>
                </select>

                <button type="submit" class="btn phh-btn-filter-main">
                    <svg viewBox="0 0 24 24" style="width: 15px; height: 15px; fill: currentColor;"><path d="M10 18h4v-2h-4v2zM3 6v2h18V6H3zm3 7h12v-2H6v2z"/></svg>
                    Filter
                </button>

                <a href="<?php echo BASE_PATH; ?>/dashboard/prakiraan-iklim#pik-admin-table" class="btn phh-btn-reset-main" id="pik-reset-btn" title="Refresh / Reset Filter" aria-label="Reset Filter">
                    <svg viewBox="0 0 24 24" style="width: 16px; height: 16px; fill: currentColor;"><path d="M17.65 6.35A7.958 7.958 0 0 0 12 4c-4.42 0-7.99 3.58-7.99 8s3.57 8 7.99 8c3.73 0 6.84-2.55 7.73-6h-2.08A5.99 5.99 0 0 1 12 18c-3.31 0-6-2.69-6-6s2.69-6 6-6c1.66 0 3.14.69 4.22 1.78L13 11h7V4l-2.35 2.35z"/></svg>
                </a>
            </form>
        </div>

        <!-- Bulk Action Toolbar Bar -->
        <div class="phh-bulk-bar" id="pik-bulk-bar">
            <div class="phh-bulk-left">
                <div class="phh-bulk-info-badge">
                    <div>
                        <div class="phh-bulk-count-text" id="pik-bulk-count-text">0 data dipilih</div>
                        <div class="phh-bulk-subtext">Pilih beberapa data untuk melakukan aksi massal.</div>
                    </div>
                </div>
            </div>
            <div class="phh-bulk-right">
                <button type="button" class="phh-btn-bulk-reset" id="pik-bulk-reset-btn">
                    <svg viewBox="0 0 24 24" class="phh-bulk-reset-icon"><path d="M17.65 6.35A7.958 7.958 0 0 0 12 4c-4.42 0-7.99 3.58-7.99 8s3.57 8 7.99 8c3.73 0 6.84-2.55 7.73-6h-2.08A5.99 5.99 0 0 1 12 18c-3.31 0-6-2.69-6-6s2.69-6 6-6c1.66 0 3.14.69 4.22 1.78L13 11h7V4l-2.35 2.35z"/></svg>
                    <span>Reset</span>
                </button>
                <button type="button" class="phh-btn-bulk-archive" id="pik-bulk-opt-archive" data-action="bulk_archive">
                    <svg viewBox="0 0 24 24" class="phh-bulk-archive-icon"><path d="M20.54 5.23l-1.39-1.68C18.88 3.21 18.47 3 18 3H6c-.47 0-.88.21-1.16.55L3.46 5.23C3.17 5.57 3 6.02 3 6.5V19c0 1.1.9 2 2 2h14c1.1 0 2-.9 2-2V6.5c0-.48-.17-.93-.46-1.27zM12 17.5L6.5 12H10v-2h4v2h3.5L12 17.5zM5.12 5l.81-1h12.14l.81 1H5.12z"/></svg>
                    <span>Arsipkan</span>
                </button>
                <?php if ($_SESSION['role'] === 'admin'): ?>
                <button type="button" class="phh-btn-bulk-delete" id="pik-bulk-opt-delete" data-action="bulk_delete">
                    <svg viewBox="0 0 24 24" class="phh-bulk-delete-icon"><path d="M6 19c0 1.1.9 2 2 2h8c1.1 0 2-.9 2-2V7H6v12zM19 4h-3.5l-1-1h-5l-1 1H5v2h14V4z"/></svg>
                    <span>Hapus</span>
                </button>
                <?php endif; ?>
            </div>
        </div>

        <form id="pik-bulk-form" method="post" action="<?php echo BASE_PATH; ?>/dashboard/prakiraan-iklim">
            <input type="hidden" name="action" id="pik-bulk-action-input" value="">
            <div id="pik-bulk-ids-holder"></div>
            <?php echo csrf_field(); ?>
        </form>

        <div class="request-table-scroll" style="margin-top: 10px;">
            <table class="request-table">
                <thead>
                    <tr>
                        <th style="width: 40px; text-align: center;"><input type="checkbox" id="pik-header-check" class="phh-checkbox"></th>
                        <th style="width: 50px; text-align: center;">No</th>
                        <th style="text-align: center;">Judul</th>
                        <th style="text-align: center;">Bulan / Tahun</th>
                        <th style="text-align: center;">File</th>
                        <th style="text-align: center;">Status</th>
                        <th style="text-align: center;">Aksi</th>
                    </tr>
                </thead>
                <tbody id="pik-tbody">
                    <?php echo renderIklimRows($items, $offset + 1); ?>
                </tbody>
            </table>
        </div>

        <div id="pik-pagination">
            <?php echo renderIklimPagination($page, $totalPages, $filterSearch, $filterStatus, $filterBulanDari, $filterTahunDari, $filterBulanSampai, $filterTahunSampai); ?>
        </div>
    </section>
</section>

<!-- MODAL CREATE -->
<div class="modal" id="modal-iklim-create" aria-hidden="true">
    <div class="modal-backdrop" data-modal-close></div>
    <div class="modal-dialog" role="dialog" aria-modal="true" aria-label="Tambah Data Prakiraan Iklim">
        <div class="modal-header">
            <h3>Tambah Data Prakiraan Iklim</h3>
            <button type="button" class="modal-close" data-modal-close aria-label="Tutup">&times;</button>
        </div>
        <form method="post" enctype="multipart/form-data" class="modal-body form-grid" action="<?php echo BASE_PATH; ?>/dashboard/prakiraan-iklim">
            <input type="hidden" name="action" value="create">

            <label class="form-field full"><span>Judul *</span><input type="text" name="judul" required placeholder="Contoh: Prakiraan Iklim Jambi"></label>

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

            <label class="form-field full">
                <span>Status *</span>
                <select name="status" required style="width: 100%; height: 38px; border: 1px solid #d1d5db; border-radius: 6px; padding: 0 10px;">
                    <option value="publish">Publish</option>
                    <option value="draft" selected>Draft</option>
                </select>
            </label>

            <div class="form-field full">
                <span>Upload Gambar *</span>
                <input type="file" name="gambar[]" accept="image/png,image/jpeg,image/webp" multiple required style="width: 100%;">
                <small style="color: #666; font-size: 11px; margin-top: 4px; display: block;">Anda dapat memilih beberapa gambar sekaligus dalam sekali upload.</small>
            </div>

            <div class="form-actions full form-actions-right" style="grid-column: span 2; display: flex; justify-content: center; gap: 12px; margin-top: 12px; width: 100%;">
                <button type="button" class="btn" data-modal-close>Batal</button>
                <button type="submit" class="btn btn-primary">Simpan</button>
            </div>
            <?php echo csrf_field(); ?>
        </form>
    </div>
</div>

<!-- MODAL DETAIL VIEW & EDIT -->
<?php foreach ($allModalItems as $it): ?>
    <?php
    $id = (int) ($it["id"] ?? 0);
    $paths = decodeGambarList((string) ($it["gambar"] ?? ""));
    $statusVal = strtolower((string) ($it["status"] ?? "draft"));
    [$badgeColor, $label] = renderIklimBadge($statusVal);
    ?>
    <div class="modal" id="modal-iklim-view-<?php echo $id; ?>" aria-hidden="true">
        <div class="modal-backdrop" data-modal-close></div>
        <div class="modal-dialog" role="dialog" aria-modal="true" aria-label="Detail Prakiraan Iklim">
            <div class="modal-header">
                <h3>Detail Prakiraan Iklim</h3>
                <button type="button" class="modal-close" data-modal-close aria-label="Tutup">&times;</button>
            </div>
            <div class="modal-body request-detail">
                <p><strong>Judul:</strong> <?php echo htmlspecialchars((string) ($it["judul"] ?? ""), ENT_QUOTES, "UTF-8"); ?></p>
                <p><strong>Periode:</strong> <?php echo htmlspecialchars(trim((string) ($it["bulan"] ?? "") . " " . (string) ($it["tahun"] ?? "")) ?: "-", ENT_QUOTES, "UTF-8"); ?></p>
                <p><strong>Status:</strong>
                    <span class="hsp-badge" style="background: <?php echo htmlspecialchars($badgeColor, ENT_QUOTES, 'UTF-8'); ?> !important; background-color: <?php echo htmlspecialchars($badgeColor, ENT_QUOTES, 'UTF-8'); ?> !important; color: #fff;"><?php echo strtoupper($label); ?></span>
                </p>
                <p><strong>Jumlah File:</strong> <?php echo count($paths); ?> file</p>
                <?php if (count($paths) > 0): ?>
                    <div style="display: flex; flex-direction: column; gap: 15px; margin-top: 10px;">
                        <?php foreach ($paths as $idx => $p): ?>
                            <div style="border: 1px solid #e2e8f0; border-radius: 6px; padding: 10px; background-color: #f7fafc;">
                                <div style="font-size: 12px; color: #718096; margin-bottom: 8px;">Gambar ke-<?php echo $idx + 1; ?>: <?php echo htmlspecialchars(basename($p), ENT_QUOTES, "UTF-8"); ?></div>
                                <img src="<?php echo BASE_PATH . '/' . ltrim($p, '/'); ?>" alt="Gambar" style="max-width: 100%; border-radius: 4px; display: block;">
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="modal" id="modal-iklim-edit-<?php echo $id; ?>" aria-hidden="true">
        <div class="modal-backdrop" data-modal-close></div>
        <div class="modal-dialog" role="dialog" aria-modal="true" aria-label="Edit Data Prakiraan Iklim">
            <div class="modal-header">
                <h3>Edit Data Prakiraan Iklim</h3>
                <button type="button" class="modal-close" data-modal-close aria-label="Tutup">&times;</button>
            </div>
            <form method="post" enctype="multipart/form-data" class="modal-body form-grid" action="<?php echo BASE_PATH; ?>/dashboard/prakiraan-iklim">
                <input type="hidden" name="action" value="edit">
                <input type="hidden" name="id" value="<?php echo $id; ?>">

                <label class="form-field full"><span>Judul *</span><input type="text" name="judul" value="<?php echo htmlspecialchars((string) ($it["judul"] ?? ""), ENT_QUOTES, "UTF-8"); ?>" required></label>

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

                <label class="form-field full">
                    <span>Status *</span>
                    <select name="status" required style="width: 100%; height: 38px; border: 1px solid #d1d5db; border-radius: 6px; padding: 0 10px;">
                        <option value="publish" <?php echo $statusVal === "publish" ? "selected" : ""; ?>>Publish</option>
                        <option value="draft" <?php echo $statusVal === "draft" ? "selected" : ""; ?>>Draft</option>
                        <option value="arsip" <?php echo $statusVal === "arsip" ? "selected" : ""; ?>>Arsip</option>
                    </select>
                </label>

                <div class="form-field full">
                    <span>Gambar Saat Ini (<?php echo count($paths); ?> file)</span>
                    <div style="display: flex; gap: 8px; flex-wrap: wrap; margin-top: 8px; margin-bottom: 12px;">
                        <?php foreach ($paths as $p): ?>
                            <div style="width: 70px; height: 70px; border-radius: 4px; border: 1px solid #e2e8f0; overflow: hidden; background-color: #f7fafc;">
                                <img src="<?php echo BASE_PATH . '/' . ltrim($p, '/'); ?>" style="width: 100%; height: 100%; object-fit: cover;">
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <span style="font-size: 13px; color: #ef4444; font-weight: 500; display: block; margin-bottom: 8px;">Upload Gambar Baru (menggantikan gambar lama jika diisi)</span>
                    <input type="file" name="gambar[]" accept="image/png,image/jpeg,image/webp" multiple style="width: 100%;">
                    <small style="color: #666; font-size: 11px; margin-top: 4px; display: block;">Anda dapat memilih beberapa gambar sekaligus dalam sekali upload.</small>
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
    const filterForm = document.getElementById("pik-filter-form");
    const searchInput = document.getElementById("pik-search");
    const statusSelect = document.getElementById("pik-status-filter");
    const bulanDariInput = document.getElementById("pik-bulan-dari");
    const tahunDariInput = document.getElementById("pik-tahun-dari");
    const bulanSampaiInput = document.getElementById("pik-bulan-sampai");
    const tahunSampaiInput = document.getElementById("pik-tahun-sampai");
    const resetBtn = document.getElementById("pik-reset-btn");
    const tbodyEl = document.getElementById("pik-tbody");
    const paginationEl = document.getElementById("pik-pagination");
    const tableWrap = document.getElementById("pik-admin-table");

    if (filterForm && tbodyEl) {
        let activeRequestController = null;

        function applyLoadingState(isLoading) {
            if (!tableWrap) return;
            tableWrap.style.transition = "opacity .18s ease";
            tableWrap.style.opacity = isLoading ? "0.65" : "1";
        }

        async function loadFilteredData(page = 1, pushUrl = true) {
            const params = new URLSearchParams();
            params.set("ajax", "1");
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
                const response = await fetch("<?php echo BASE_PATH; ?>/dashboard/prakiraan-iklim?" + params.toString(), {
                    method: "GET",
                    headers: { "X-Requested-With": "XMLHttpRequest" },
                    signal: activeRequestController.signal
                });
                if (!response.ok) throw new Error("Gagal memuat data.");
                const result = await response.json();

                tbodyEl.innerHTML = result.rowsHtml || "";
                if (paginationEl) paginationEl.innerHTML = result.paginationHtml || "";
                if (typeof updateBulkUI === "function") updateBulkUI();

                if (pushUrl) {
                    const urlParams = new URLSearchParams();
                    if (searchInput && searchInput.value.trim() !== "") urlParams.set("q", searchInput.value.trim());
                    if (statusSelect && statusSelect.value !== "semua") urlParams.set("status", statusSelect.value);
                    if (bulanDariInput && bulanDariInput.value !== "") urlParams.set("bulan_dari", bulanDariInput.value);
                    if (tahunDariInput && tahunDariInput.value !== "") urlParams.set("tahun_dari", tahunDariInput.value);
                    if (bulanSampaiInput && bulanSampaiInput.value !== "") urlParams.set("bulan_sampai", bulanSampaiInput.value);
                    if (tahunSampaiInput && tahunSampaiInput.value !== "") urlParams.set("tahun_sampai", tahunSampaiInput.value);
                    if (page > 1) urlParams.set("page", String(page));
                    const nextUrl = "<?php echo BASE_PATH; ?>/dashboard/prakiraan-iklim" + (urlParams.toString() ? "?" + urlParams.toString() : "") + "#pik-admin-table";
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
                const clearBtn = document.getElementById("pik-clear-periode-btn");
                if (clearBtn) clearBtn.classList.remove("visible");
                const display = document.getElementById("pik-periode-display");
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
    const headerCheck = document.getElementById("pik-header-check");
    const countText = document.getElementById("pik-bulk-count-text");
    const bulkResetBtn = document.getElementById("pik-bulk-reset-btn");
    const bulkForm = document.getElementById("pik-bulk-form");
    const bulkActionInput = document.getElementById("pik-bulk-action-input");
    const idsHolder = document.getElementById("pik-bulk-ids-holder");

    const selectedBulkIds = new Set();

    function updateBulkUI() {
        const visibleChecks = Array.from(document.querySelectorAll(".pik-item-check"));
        visibleChecks.forEach(function (ch) { ch.checked = selectedBulkIds.has(String(ch.value)); });
        if (countText) countText.textContent = selectedBulkIds.size + " data dipilih";
        const isAllVisibleChecked = visibleChecks.length > 0 && visibleChecks.every(function (ch) { return selectedBulkIds.has(String(ch.value)); });
        if (headerCheck) headerCheck.checked = isAllVisibleChecked;
    }
    window.updateBulkUI = updateBulkUI;

    if (headerCheck) {
        headerCheck.addEventListener("change", function () {
            document.querySelectorAll(".pik-item-check").forEach(function (ch) {
                const val = String(ch.value);
                if (headerCheck.checked) selectedBulkIds.add(val); else selectedBulkIds.delete(val);
            });
            updateBulkUI();
        });
    }

    if (bulkResetBtn) {
        bulkResetBtn.addEventListener("click", function () { selectedBulkIds.clear(); updateBulkUI(); });
    }

    document.addEventListener("change", function (e) {
        if (e.target && e.target.classList.contains("pik-item-check")) {
            const val = String(e.target.value);
            if (e.target.checked) selectedBulkIds.add(val); else selectedBulkIds.delete(val);
            updateBulkUI();
        }
    });

    document.querySelectorAll("#pik-bulk-bar button[data-action]").forEach(function (itemBtn) {
        itemBtn.addEventListener("click", function () {
            const action = itemBtn.getAttribute("data-action");
            if (selectedBulkIds.size === 0) {
                alert("Silakan pilih minimal satu data terlebih dahulu.");
                return;
            }
            const count = selectedBulkIds.size;
            let confirmMsg = "";
            if (action === "bulk_archive") confirmMsg = "Yakin ingin mengarsipkan " + count + " data yang dipilih?";
            else if (action === "bulk_delete") confirmMsg = "Yakin ingin menghapus " + count + " data yang dipilih?";
            if (confirmMsg && !confirm(confirmMsg)) return;

            if (bulkActionInput && idsHolder && bulkForm) {
                bulkActionInput.value = action;
                idsHolder.innerHTML = "";
                selectedBulkIds.forEach(function (idVal) {
                    const input = document.createElement("input");
                    input.type = "hidden";
                    input.name = "ids[]";
                    input.value = idVal;
                    idsHolder.appendChild(input);
                });
                bulkForm.submit();
            }
        });
    });

    // Periode (bulan-tahun) picker
    (function () {
        const wrapEl = document.getElementById("pik-periode-wrap");
        const displayEl = document.getElementById("pik-periode-display");
        const popover = document.getElementById("pik-periode-popover");
        const clearBtn = document.getElementById("pik-clear-periode-btn");

        const bulanDariHidden = document.getElementById("pik-bulan-dari");
        const tahunDariHidden = document.getElementById("pik-tahun-dari");
        const bulanSampaiHidden = document.getElementById("pik-bulan-sampai");
        const tahunSampaiHidden = document.getElementById("pik-tahun-sampai");

        const selBulanDari = document.getElementById("pik-select-bulan-dari");
        const selTahunDari = document.getElementById("pik-select-tahun-dari");
        const selBulanSampai = document.getElementById("pik-select-bulan-sampai");
        const selTahunSampai = document.getElementById("pik-select-tahun-sampai");

        const applyBtn = document.getElementById("pik-periode-apply");
        const clearInnerBtn = document.getElementById("pik-periode-clear-inner");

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
            if (e.target.closest("#pik-clear-periode-btn")) return;
            if (e.target.closest(".pik-periode-popover")) return;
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
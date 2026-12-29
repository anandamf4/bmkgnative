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

$pageTitle = "Kelola Kritik & Saran - Dashboard BMKG";
require_once __DIR__ . '/../../config/koneksi.php';
require_once __DIR__ . '/../../includes/csrf.php';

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

function ensureKritikSaranTable(mysqli $koneksi): void
{
    $koneksi->query(
        "CREATE TABLE IF NOT EXISTS kritik_dan_saran (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            nama_lengkap VARCHAR(150) NOT NULL,
            email VARCHAR(150) NOT NULL,
            jenis_kelamin ENUM('Laki-laki','Perempuan') NOT NULL,
            no_hp_wa VARCHAR(30) NOT NULL,
            tanggal DATE NOT NULL,
            isi_masukan TEXT NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
}

ensureKritikSaranTable($koneksi);

// Filter (rentang tanggal) + pagination + export
$filterSearch = cleanText((string) ($_GET["q"] ?? ""));
$filterTglMulai = cleanText((string) ($_GET["tgl_mulai"] ?? ""));
$filterTglSelesai = cleanText((string) ($_GET["tgl_selesai"] ?? ""));
$page = max(1, (int) ($_GET["page"] ?? 1));
$perPage = 15;

$where = "1=1";
$bindTypes = "";
$bindValues = [];
if ($filterTglMulai !== "" && preg_match("/^\d{4}-\d{2}-\d{2}$/", $filterTglMulai)) {
    $where .= " AND tanggal >= ?";
    $bindTypes .= "s";
    $bindValues[] = $filterTglMulai;
}
if ($filterTglSelesai !== "" && preg_match("/^\d{4}-\d{2}-\d{2}$/", $filterTglSelesai)) {
    $where .= " AND tanggal <= ?";
    $bindTypes .= "s";
    $bindValues[] = $filterTglSelesai;
}
if ($filterSearch !== "") {
    $where .= " AND (nama_lengkap LIKE ? OR email LIKE ?)";
    $bindTypes .= "ss";
    $searchLike = "%" . $filterSearch . "%";
    $bindValues[] = $searchLike;
    $bindValues[] = $searchLike;
}

// Handlers POST
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!verify_csrf_token()) {
        $_SESSION["flash_message"] = "Terjadi kesalahan, silakan coba lagi.";
        $_SESSION["flash_type"] = "error";
        header("Location: " . BASE_PATH . "/dashboard/kritik-dan-saran");
        exit;
    }

    $action = (string) ($_POST["action"] ?? "edit");
    $id = (int) ($_POST["id"] ?? 0);

    // Proteksi Hapus: Hanya untuk role admin
    if ($action === "delete") {
        if ($_SESSION['role'] !== 'admin') {
            $_SESSION["flash_message"] = "Akses ditolak: Hanya role admin yang diizinkan menghapus kritik/saran.";
            $_SESSION["flash_type"] = "error";
            header("Location: " . BASE_PATH . "/dashboard/kritik-dan-saran");
            exit;
        }

        $stmt = $koneksi->prepare("DELETE FROM kritik_dan_saran WHERE id = ?");
        if ($stmt) {
            $stmt->bind_param("i", $id);
            $ok = $stmt->execute();
            $stmt->close();
            $_SESSION["flash_message"] = $ok ? "Data berhasil dihapus." : "Gagal menghapus data.";
            $_SESSION["flash_type"] = $ok ? "success" : "error";
        }
        header("Location: " . BASE_PATH . "/dashboard/kritik-dan-saran");
        exit;
    }

    // Bulk Hapus: Hanya admin
    if ($action === "bulk_delete") {
        if ($_SESSION['role'] !== 'admin') {
            $_SESSION["flash_message"] = "Anda tidak memiliki akses untuk menghapus data.";
            $_SESSION["flash_type"] = "error";
            header("Location: " . BASE_PATH . "/dashboard/kritik-dan-saran");
            exit;
        }
        $rawIds = explode(",", (string) ($_POST["ids_csv"] ?? ""));
        if (is_array($rawIds) && count($rawIds) > 0) {
            $cleanIds = array_map("intval", $rawIds);
            $cleanIds = array_values(array_filter($cleanIds, function ($v) { return $v > 0; }));
            if (count($cleanIds) > 0) {
                $placeholders = implode(",", array_fill(0, count($cleanIds), "?"));
                $stmtDel = $koneksi->prepare("DELETE FROM kritik_dan_saran WHERE id IN ($placeholders)");
                $ok = false;
                if ($stmtDel) {
                    $types = str_repeat("i", count($cleanIds));
                    $stmtDel->bind_param($types, ...$cleanIds);
                    $ok = $stmtDel->execute();
                    $stmtDel->close();
                }
                $_SESSION["flash_message"] = $ok ? count($cleanIds) . " data berhasil dihapus." : "Gagal menghapus data.";
                $_SESSION["flash_type"] = $ok ? "success" : "error";
            }
        }
        header("Location: " . BASE_PATH . "/dashboard/kritik-dan-saran");
        exit;
    }

    // Aksi Edit (Admin & TU)
    $nama = cleanText((string) ($_POST["nama_lengkap"] ?? ""));
    $email = cleanText((string) ($_POST["email"] ?? ""));
    $jenisKelamin = cleanText((string) ($_POST["jenis_kelamin"] ?? ""));
    $noHpWa = cleanText((string) ($_POST["no_hp_wa"] ?? ""));
    $isiMasukan = cleanMultiline((string) ($_POST["isi_masukan"] ?? ""));

    $errors = [];
    if ($nama === "") $errors[] = "Nama Lengkap wajib diisi.";
    if ($email === "" || !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = "Email wajib valid.";
    if (!in_array($jenisKelamin, ["Laki-laki", "Perempuan"], true)) $errors[] = "Jenis Kelamin wajib dipilih.";
    if ($noHpWa === "") $errors[] = "No. Handphone / Whatsapp wajib diisi.";
    if ($isiMasukan === "") $errors[] = "Saran / Kritik / Masukan wajib diisi.";

    if (count($errors) > 0) {
        $_SESSION["flash_message"] = implode(" ", $errors);
        $_SESSION["flash_type"] = "error";
    } else {
        $stmt = $koneksi->prepare("UPDATE kritik_dan_saran SET nama_lengkap=?, email=?, jenis_kelamin=?, no_hp_wa=?, isi_masukan=? WHERE id=?");
        if ($stmt) {
            $stmt->bind_param("sssssi", $nama, $email, $jenisKelamin, $noHpWa, $isiMasukan, $id);
            $ok = $stmt->execute();
            $stmt->close();
            $_SESSION["flash_message"] = $ok ? "Data berhasil diperbarui." : "Gagal memperbarui data.";
            $_SESSION["flash_type"] = $ok ? "success" : "error";
        }
    }
    header("Location: " . BASE_PATH . "/dashboard/kritik-dan-saran");
    exit;
}

// Handler Export
if (isset($_GET["export"]) && (int) $_GET["export"] === 1) {
    $stmt = $koneksi->prepare("SELECT nama_lengkap, email, jenis_kelamin, no_hp_wa, tanggal, isi_masukan FROM kritik_dan_saran WHERE $where ORDER BY id DESC");
    if ($stmt) {
        if ($bindTypes !== "") $stmt->bind_param($bindTypes, ...$bindValues);
        $stmt->execute();
        $res = $stmt->get_result();
        header("Content-Type: application/vnd.ms-excel; charset=utf-8");
        header("Content-Disposition: attachment; filename=kritik-saran-" . date("Ymd-His") . ".csv");
        $out = fopen("php://output", "w");
        fputcsv($out, ["No", "Nama Lengkap", "Email", "Jenis Kelamin", "No. Handphone / Whatsapp", "Tanggal", "Saran/Kritik/Masukan"]);
        $no = 1;
        if ($res instanceof mysqli_result) {
            while ($row = $res->fetch_assoc()) {
                fputcsv($out, [
                    $no++,
                    $row["nama_lengkap"] ?? "",
                    $row["email"] ?? "",
                    $row["jenis_kelamin"] ?? "",
                    $row["no_hp_wa"] ?? "",
                    $row["tanggal"] ?? "",
                    $row["isi_masukan"] ?? "",
                ]);
            }
            $res->free();
        }
        fclose($out);
        $stmt->close();
        exit;
    }
}

$stmtCount = $koneksi->prepare("SELECT COUNT(*) AS total FROM kritik_dan_saran WHERE $where");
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

// Semua ID yang cocok dengan filter (lintas halaman), untuk "pilih semua"
$allIds = [];
$stmtIds = $koneksi->prepare("SELECT id FROM kritik_dan_saran WHERE $where");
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

$items = [];
$stmtData = $koneksi->prepare("SELECT * FROM kritik_dan_saran WHERE $where ORDER BY id DESC LIMIT ? OFFSET ?");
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

function renderKritikSaranRows(array $items, int $offset): string
{
    ob_start();
    $isAdmin = ($_SESSION['role'] ?? '') === 'admin';
    if (count($items) === 0) {
        $colspan = $isAdmin ? 6 : 5;
        echo '<tr><td colspan="' . $colspan . '" style="text-align: center;">Belum ada kritik dan saran yang masuk.</td></tr>';
    } else {
        foreach ($items as $idx => $it) {
            $id = (int) ($it["id"] ?? 0);
            ?>
            <tr>
                <?php if ($isAdmin): ?>
                <td style="text-align:center;"><input type="checkbox" class="ks-item-check ks-checkbox" value="<?php echo $id; ?>"></td>
                <?php endif; ?>
                <td style="text-align:center;"><?php echo (int) ($offset + $idx + 1); ?></td>
                <td style="text-align:center;"><?php echo htmlspecialchars((string) ($it["nama_lengkap"] ?? ""), ENT_QUOTES, "UTF-8"); ?></td>
                <td style="text-align:center;"><?php echo htmlspecialchars((string) ($it["email"] ?? ""), ENT_QUOTES, "UTF-8"); ?></td>
                <td style="text-align:center;"><?php echo htmlspecialchars((string) ($it["tanggal"] ?? ""), ENT_QUOTES, "UTF-8"); ?></td>
                <td class="table-actions" style="text-align:center;">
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
                            <?php if ($isAdmin): ?>
                                <div class="kebab-dropdown-sep"></div>
                                <form method="post" onsubmit="return confirm('Yakin ingin menghapus data ini?');" style="margin:0;padding:0;">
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

function renderKritikSaranPagination(int $totalPages, int $page, string $filterSearch, string $filterTglMulai, string $filterTglSelesai): string
{
    if ($totalPages <= 1) {
        return "";
    }
    ob_start();
    ?>
    <div class="pagination">
        <?php for ($p = 1; $p <= $totalPages; $p++): ?>
            <a class="<?php echo $p === $page ? "active" : ""; ?>" href="<?php echo BASE_PATH; ?>/dashboard/kritik-dan-saran?page=<?php echo $p; ?>&q=<?php echo urlencode($filterSearch); ?>&tgl_mulai=<?php echo urlencode($filterTglMulai); ?>&tgl_selesai=<?php echo urlencode($filterTglSelesai); ?>#kritik-saran-table">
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
        "rowsHtml" => renderKritikSaranRows($items, $offset),
        "paginationHtml" => renderKritikSaranPagination($totalPages, $page, $filterSearch, $filterTglMulai, $filterTglSelesai),
        "totalData" => $totalData,
        "allIds" => $allIds,
    ]);
    exit;
}

include __DIR__ . '/../../includes/header.php';
$isAdminUser = ($_SESSION['role'] ?? '') === 'admin';
?>

<section class="container" style="padding-top: 10px; padding-bottom: 24px;">
    <a href="<?php echo BASE_PATH; ?>/dashboard" style="display: inline-block; margin-bottom: 20px; text-decoration: none; color: #0056b3; font-weight: 600;">&larr; Kembali ke Dashboard</a>

    <section class="card request-table-wrap" id="kritik-saran-table">
        <div class="berita-admin-top" style="margin-bottom:15px;">
            <h3>Kelola Kritik & Saran</h3>
            <p>Daftar kritik dan saran yang dikirim oleh pengunjung web.</p>
        </div>

        <?php if ($message): ?>
            <div class="alert alert-<?php echo htmlspecialchars($messageType, ENT_QUOTES, "UTF-8"); ?>" style="margin-bottom:15px;">
                <?php echo htmlspecialchars($message, ENT_QUOTES, "UTF-8"); ?>
            </div>
        <?php endif; ?>

        <!-- Style Toolbar Filter & Bulk Action (mengikuti Kegiatan Terkini) -->
        <style>
        .ks-request-table-toolbar {
            width: 100%;
            margin-top: 4px;
            margin-bottom: 15px;
        }
        .ks-filter-form {
            display: flex;
            align-items: center;
            width: 100%;
            gap: 12px;
            flex-wrap: wrap;
        }
        .ks-search-input {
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
        .ks-search-input::placeholder { color: #9ca3af; }
        .ks-search-input:focus {
            border-color: #2563eb;
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.1);
        }
        .ks-date-range-container {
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
        .ks-date-range-container:hover,
        .ks-date-range-container.active {
            border-color: #2563eb;
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12);
        }
        .ks-cal-icon { width: 16px; height: 16px; fill: #2563eb; flex-shrink: 0; }
        .ks-date-range-input {
            border: none; outline: none; background: transparent;
            font-size: 13px; color: #374151; font-family: inherit;
            cursor: text; text-align: center; flex: 1 1 auto; width: 100%;
            font-weight: 500; padding: 0 4px;
        }
        .ks-date-range-input::placeholder { color: #9ca3af; font-weight: 400; }
        .ks-clear-date-btn {
            background: none; border: none; color: #9ca3af; font-size: 16px; font-weight: bold;
            cursor: pointer; padding: 0; line-height: 1; display: inline-flex; align-items: center;
            justify-content: center; border-radius: 50%; transition: color 0.15s, background-color 0.15s, opacity 0.15s, visibility 0.15s;
            width: 20px; height: 20px; flex-shrink: 0; visibility: hidden; opacity: 0;
        }
        .ks-clear-date-btn.visible { visibility: visible; opacity: 1; }
        .ks-clear-date-btn:hover { color: #ef4444; background-color: #fef2f2; }

        .ks-datepicker-popover {
            position: absolute; top: calc(100% + 8px); left: 0; z-index: 1050;
            background: #ffffff; border: 1px solid #e2e8f0; border-radius: 14px;
            box-shadow: 0 12px 30px rgba(0, 0, 0, 0.15); padding: 14px; width: 275px;
            display: none; animation: ksDatePopIn 0.15s ease-out;
        }
        .ks-datepicker-popover.show { display: block; }
        @keyframes ksDatePopIn { from { opacity: 0; transform: translateY(-6px); } to { opacity: 1; transform: translateY(0); } }
        .ks-dp-header { display: flex; align-items: center; justify-content: space-between; margin-bottom: 10px; }
        .ks-dp-month-title {
            font-size: 13.5px; font-weight: 700; color: #1e293b;
            display: flex; align-items: center; gap: 4px;
        }
        .ks-dp-select {
            background: #f8fafc; border: 1px solid #cbd5e1; border-radius: 6px;
            padding: 3px 6px; font-size: 12.5px; font-weight: 600; color: #1e293b;
            outline: none; cursor: pointer; transition: all 0.15s ease;
        }
        .ks-dp-select:hover, .ks-dp-select:focus { border-color: #2563eb; background: #ffffff; }
        .ks-dp-nav-btn {
            background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 6px; width: 28px; height: 28px;
            display: inline-flex; align-items: center; justify-content: center; cursor: pointer;
            color: #475569; font-weight: 700; font-size: 14px; transition: all 0.15s;
        }
        .ks-dp-nav-btn:hover { background: #2563eb; color: #ffffff; border-color: #2563eb; }
        .ks-dp-weekdays {
            display: grid; grid-template-columns: repeat(7, 1fr); gap: 2px; text-align: center;
            font-size: 11px; font-weight: 700; color: #94a3b8; margin-bottom: 6px; text-transform: uppercase;
        }
        .ks-dp-days { display: grid; grid-template-columns: repeat(7, 1fr); gap: 2px; }
        .ks-dp-day {
            aspect-ratio: 1; display: flex; align-items: center; justify-content: center; font-size: 12px;
            font-weight: 500; color: #334155; border-radius: 6px; cursor: pointer; transition: all 0.12s ease; user-select: none;
        }
        .ks-dp-day:hover:not(.empty) { background: #dbeafe; color: #1e40af; }
        .ks-dp-day.empty { cursor: default; }
        .ks-dp-day.start-range, .ks-dp-day.end-range { background: #2563eb !important; color: #ffffff !important; font-weight: 700; }
        .ks-dp-day.in-range { background: #eff6ff !important; color: #1e40af !important; border-radius: 0; }
        .ks-dp-footer {
            margin-top: 10px; padding-top: 8px; border-top: 1px solid #f1f5f9;
            display: flex; align-items: center; justify-content: space-between; font-size: 11.5px;
        }
        .ks-dp-hint { color: #64748b; font-style: italic; }
        .ks-dp-today-btn { color: #2563eb; font-weight: 600; cursor: pointer; background: none; border: none; padding: 0; }
        .ks-dp-today-btn:hover { text-decoration: underline; }

        .ks-btn-filter-main {
            height: 40px; padding: 0 20px; background: #2563eb; color: #ffffff !important; border: none;
            border-radius: 9999px; font-size: 13.5px; font-weight: 600; display: inline-flex; align-items: center;
            gap: 6px; cursor: pointer; transition: background-color 0.2s;
        }
        .ks-btn-filter-main:hover { background: #1d4ed8; }
        .ks-btn-reset-main {
            display: inline-flex; align-items: center; justify-content: center; width: 40px; height: 40px;
            background: #ffffff; border: 1px solid #d1d5db; border-radius: 10px; color: #374151 !important;
            text-decoration: none; transition: background-color 0.2s, border-color 0.2s;
        }
        .ks-btn-reset-main:hover { background: #f3f4f6; border-color: #9ca3af; }
        .ks-btn-export-main {
            height: 40px; padding: 0 18px; background: #2b8b4b; color: #ffffff !important; border: 1px solid #2b8b4b;
            border-radius: 9999px; font-size: 13.5px; font-weight: 600; display: inline-flex; align-items: center;
            gap: 6px; cursor: pointer; transition: background-color 0.2s; text-decoration: none; white-space: nowrap;
        }
        .ks-btn-export-main:hover { background: #257642; border-color: #257642; }

        .ks-bulk-bar {
            display: flex; align-items: center; justify-content: space-between; background: #f0f7ff;
            border: 1.5px solid #d0e3ff; border-radius: 12px; padding: 12px 18px; margin-bottom: 20px;
        }
        .ks-bulk-left { display: flex; align-items: center; }
        .ks-checkbox { width: 18px; height: 18px; accent-color: #2563eb; cursor: pointer; border-radius: 4px; }
        .ks-bulk-count-text { font-size: 14px; font-weight: 700; color: #1e293b; line-height: 1.2; }
        .ks-bulk-subtext { font-size: 11.5px; color: #64748b; margin-top: 2px; }
        .ks-bulk-right { display: flex; align-items: center; gap: 10px; }
        .ks-btn-bulk-reset {
            display: inline-flex; align-items: center; gap: 6px; background: #ffffff; border: 1px solid #cbd5e1;
            border-radius: 10px; padding: 8px 14px; font-size: 13px; font-weight: 600; color: #475569;
            cursor: pointer; transition: all 0.2s ease; box-shadow: 0 1px 3px rgba(0, 0, 0, 0.05); line-height: 1; height: 38px;
        }
        .ks-btn-bulk-reset:hover { background: #f1f5f9; border-color: #94a3b8; color: #1e293b; }
        .ks-bulk-reset-icon { width: 15px; height: 15px; fill: #475569; }
        .ks-btn-bulk-delete {
            display: inline-flex; align-items: center; gap: 6px; background: #c34444; border: 1px solid #c34444;
            border-radius: 10px; padding: 8px 14px; font-size: 13px; font-weight: 600; color: #ffffff;
            cursor: pointer; transition: all 0.2s ease; box-shadow: 0 1px 3px rgba(195, 68, 68, 0.2); line-height: 1; height: 38px;
        }
        .ks-btn-bulk-delete:hover { background: #a83838; border-color: #a83838; }
        .ks-bulk-delete-icon { width: 15px; height: 15px; fill: #ffffff; }
        #kritik-saran-table table { width: 100% !important; min-width: 760px !important; }
        #kritik-saran-table th, #kritik-saran-table td { text-align: center !important; vertical-align: middle !important; }
        #kritik-saran-table th:nth-child(3), #kritik-saran-table td:nth-child(3) { min-width: 180px; }
        #kritik-saran-table th:nth-child(4), #kritik-saran-table td:nth-child(4) { min-width: 180px; }
        .ks-action-btns-wrap { display: inline-flex; align-items: center; justify-content: center; gap: 6px; vertical-align: middle; }
        </style>

        <div class="ks-request-table-toolbar">
            <form method="get" class="ks-filter-form" id="kritik-saran-filter-form" action="<?php echo BASE_PATH; ?>/dashboard/kritik-dan-saran#kritik-saran-table">
                <input type="text" name="q" id="kritik-saran-search" value="<?php echo htmlspecialchars($filterSearch, ENT_QUOTES, "UTF-8"); ?>" placeholder="Cari nama lengkap atau email..." class="ks-search-input">

                <div class="ks-date-range-container" id="ks-date-range-wrap">
                    <svg class="ks-cal-icon" viewBox="0 0 24 24"><path d="M19 4h-1V2h-2v2H8V2H6v2H5c-1.11 0-1.99.9-1.99 2L3 20c0 1.1.89 2 2 2h14c1.1 0 2-.9 2-2V6c0-1.1-.9-2-2-2zm0 16H5V10h14v10zm0-12H5V6h14v2z"/></svg>
                    <input type="text" id="ks-date-range-display" class="ks-date-range-input" placeholder="dd/mm/yyyy → dd/mm/yyyy">
                    <input type="hidden" name="tgl_mulai" id="ks-tgl-mulai" value="<?php echo htmlspecialchars($filterTglMulai, ENT_QUOTES, "UTF-8"); ?>">
                    <input type="hidden" name="tgl_selesai" id="ks-tgl-selesai" value="<?php echo htmlspecialchars($filterTglSelesai, ENT_QUOTES, "UTF-8"); ?>">
                    <button type="button" id="ks-clear-date-btn" title="Hapus Tanggal" class="ks-clear-date-btn <?php echo ($filterTglMulai !== "" || $filterTglSelesai !== "") ? 'visible' : ''; ?>">&times;</button>

                    <div class="ks-datepicker-popover" id="ks-dp-popover">
                        <div class="ks-dp-header">
                            <button type="button" class="ks-dp-nav-btn" id="ks-dp-prev">&lsaquo;</button>
                            <div class="ks-dp-month-title" id="ks-dp-title">
                                <select id="ks-dp-month-select" class="ks-dp-select" aria-label="Pilih Bulan"></select>
                                <select id="ks-dp-year-select" class="ks-dp-select" aria-label="Pilih Tahun"></select>
                            </div>
                            <button type="button" class="ks-dp-nav-btn" id="ks-dp-next">&rsaquo;</button>
                        </div>
                        <div class="ks-dp-weekdays"><div>Min</div><div>Sen</div><div>Sel</div><div>Rab</div><div>Kam</div><div>Jum</div><div>Sab</div></div>
                        <div class="ks-dp-days" id="ks-dp-days-grid"></div>
                        <div class="ks-dp-footer">
                            <span class="ks-dp-hint" id="ks-dp-hint">Pilih rentang tanggal</span>
                            <button type="button" class="ks-dp-today-btn" id="ks-dp-today">Hari Ini</button>
                        </div>
                    </div>
                </div>

                <div class="dashboard-filter-actions">
                <button type="submit" class="btn ks-btn-filter-main">
                    <svg viewBox="0 0 24 24" style="width: 15px; height: 15px; fill: currentColor;"><path d="M10 18h4v-2h-4v2zM3 6v2h18V6H3zm3 7h12v-2H6v2z"/></svg>
                    Filter
                </button>

                <a href="<?php echo BASE_PATH; ?>/dashboard/kritik-dan-saran#kritik-saran-table" class="btn ks-btn-reset-main" id="kritik-saran-reset" title="Reset Filter" aria-label="Reset Filter">
                    <svg viewBox="0 0 24 24" style="width: 16px; height: 16px; fill: currentColor;"><path d="M17.65 6.35A7.958 7.958 0 0 0 12 4c-4.42 0-7.99 3.58-7.99 8s3.57 8 7.99 8c3.73 0 6.84-2.55 7.73-6h-2.08A5.99 5.99 0 0 1 12 18c-3.31 0-6-2.69-6-6s2.69-6 6-6c1.66 0 3.14.69 4.22 1.78L13 11h7V4l-2.35 2.35z"/></svg>
                </a>

                <a id="kritik-saran-export-btn" class="btn ks-btn-export-main"
                   href="<?php echo BASE_PATH; ?>/dashboard/kritik-dan-saran?export=1&q=<?php echo urlencode($filterSearch); ?>&tgl_mulai=<?php echo urlencode($filterTglMulai); ?>&tgl_selesai=<?php echo urlencode($filterTglSelesai); ?>"
                   style="display:inline-flex;align-items:center;gap:6px;">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:14px;height:14px;"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" x2="12" y1="15" y2="3"/></svg>
                    Ekspor
                </a>
                </div>
            </form>
        </div>

        <?php if ($isAdminUser): ?>
        <!-- Bulk Action Bar -->
        <div class="ks-bulk-bar" id="ks-bulk-bar">
            <div class="ks-bulk-left">
                <div>
                    <div class="ks-bulk-count-text" id="ks-bulk-count-text">0 data dipilih</div>
                    <div class="ks-bulk-subtext">Pilih beberapa data untuk melakukan aksi massal.</div>
                </div>
            </div>
            <div class="ks-bulk-right">
                <button type="button" class="ks-btn-bulk-reset" id="ks-bulk-reset-btn">
                    <svg viewBox="0 0 24 24" class="ks-bulk-reset-icon"><path d="M17.65 6.35A7.958 7.958 0 0 0 12 4c-4.42 0-7.99 3.58-7.99 8s3.57 8 7.99 8c3.73 0 6.84-2.55 7.73-6h-2.08A5.99 5.99 0 0 1 12 18c-3.31 0-6-2.69-6-6s2.69-6 6-6c1.66 0 3.14.69 4.22 1.78L13 11h7V4l-2.35 2.35z"/></svg>
                    <span>Reset</span>
                </button>
                <button type="button" class="ks-btn-bulk-delete" id="ks-bulk-opt-delete" data-action="bulk_delete">
                    <svg viewBox="0 0 24 24" class="ks-bulk-delete-icon"><path d="M6 19c0 1.1.9 2 2 2h8c1.1 0 2-.9 2-2V7H6v12zM19 4h-3.5l-1-1h-5l-1 1H5v2h14V4z"/></svg>
                    <span>Hapus</span>
                </button>
            </div>
        </div>

        <!-- Form tersembunyi untuk submit Bulk Action -->
        <form id="ks-bulk-form" method="post" action="<?php echo BASE_PATH; ?>/dashboard/kritik-dan-saran">
            <input type="hidden" name="action" id="ks-bulk-action-input" value="">
            <div id="ks-bulk-ids-holder"></div>
            <?php echo csrf_field(); ?>
        </form>
        <?php endif; ?>

        <div class="request-table-scroll">
            <table class="request-table">
                <thead>
                    <tr>
                        <?php if ($isAdminUser): ?>
                        <th style="width: 40px; text-align: center;"><input type="checkbox" id="ks-header-check" class="ks-checkbox" title="Pilih semua data (semua halaman)" aria-label="Pilih semua data di semua halaman"></th>
                        <?php endif; ?>
                        <th style="text-align: center;">No</th>
                        <th style="text-align: center;">Nama Lengkap</th>
                        <th style="text-align: center;">Email</th>
                        <th style="text-align: center;">Tanggal</th>
                        <th style="text-align: center;">Aksi</th>
                    </tr>
                </thead>
                <tbody id="kritik-saran-tbody"><?php echo renderKritikSaranRows($items, $offset); ?></tbody>
            </table>
        </div>

        <div id="kritik-saran-pagination"><?php echo renderKritikSaranPagination($totalPages, $page, $filterSearch, $filterTglMulai, $filterTglSelesai); ?></div>
    </section>
</section>

<!-- Modals View & Edit -->
<?php foreach ($items as $it): ?>
    <?php $id = (int) ($it["id"] ?? 0); ?>
    <div class="modal" id="modal-view-<?php echo $id; ?>" aria-hidden="true">
        <div class="modal-backdrop" data-modal-close></div>
        <div class="modal-dialog" role="dialog" aria-modal="true" aria-label="Detail Kritik Saran">
            <div class="modal-header">
                <h3>Detail Kritik dan Saran</h3>
                <button type="button" class="modal-close" data-modal-close aria-label="Tutup">&times;</button>
            </div>
            <div class="modal-body request-detail">
                <p><strong>Nama Lengkap:</strong> <?php echo htmlspecialchars((string) ($it["nama_lengkap"] ?? ""), ENT_QUOTES, "UTF-8"); ?></p>
                <p><strong>Email:</strong> <?php echo htmlspecialchars((string) ($it["email"] ?? ""), ENT_QUOTES, "UTF-8"); ?></p>
                <p><strong>Jenis Kelamin:</strong> <?php echo htmlspecialchars((string) ($it["jenis_kelamin"] ?? ""), ENT_QUOTES, "UTF-8"); ?></p>
                <p><strong>No. Handphone / Whatsapp:</strong> <?php echo htmlspecialchars((string) ($it["no_hp_wa"] ?? ""), ENT_QUOTES, "UTF-8"); ?></p>
                <p><strong>Tanggal:</strong> <?php echo htmlspecialchars((string) ($it["tanggal"] ?? ""), ENT_QUOTES, "UTF-8"); ?></p>
                <p><strong>Saran / Kritik / Masukan:</strong><br><?php echo nl2br(htmlspecialchars((string) ($it["isi_masukan"] ?? ""), ENT_QUOTES, "UTF-8")); ?></p>
            </div>
        </div>
    </div>

    <div class="modal" id="modal-edit-<?php echo $id; ?>" aria-hidden="true">
        <div class="modal-backdrop" data-modal-close></div>
        <div class="modal-dialog" role="dialog" aria-modal="true" aria-label="Edit Kritik Saran">
            <div class="modal-header">
                <h3>Edit Kritik dan Saran</h3>
                <button type="button" class="modal-close" data-modal-close aria-label="Tutup">&times;</button>
            </div>
            <form method="post" class="modal-body form-grid" action="<?php echo BASE_PATH; ?>/dashboard/kritik-dan-saran">
                <input type="hidden" name="action" value="edit">
                <input type="hidden" name="id" value="<?php echo $id; ?>">
                <label class="form-field">
                    <span>Nama Lengkap <strong class="required-mark">*</strong></span>
                    <input type="text" name="nama_lengkap" value="<?php echo htmlspecialchars((string) ($it["nama_lengkap"] ?? ""), ENT_QUOTES, "UTF-8"); ?>" required>
                </label>
                <label class="form-field">
                    <span>Email <strong class="required-mark">*</strong></span>
                    <input type="email" name="email" value="<?php echo htmlspecialchars((string) ($it["email"] ?? ""), ENT_QUOTES, "UTF-8"); ?>" required>
                </label>
                <div class="form-field">
                    <span>Jenis Kelamin <strong class="required-mark">*</strong></span>
                    <div class="gender-options">
                        <label><input type="radio" name="jenis_kelamin" value="Laki-laki" <?php echo (($it["jenis_kelamin"] ?? "") === "Laki-laki") ? "checked" : ""; ?> required> Laki - Laki</label>
                        <label><input type="radio" name="jenis_kelamin" value="Perempuan" <?php echo (($it["jenis_kelamin"] ?? "") === "Perempuan") ? "checked" : ""; ?> required> Perempuan</label>
                    </div>
                </div>
                <label class="form-field">
                    <span>No. Handphone / Whatsapp <strong class="required-mark">*</strong></span>
                    <input type="text" name="no_hp_wa" value="<?php echo htmlspecialchars((string) ($it["no_hp_wa"] ?? ""), ENT_QUOTES, "UTF-8"); ?>" required>
                </label>
                <label class="form-field full">
                    <span>Tanggal (tidak bisa diubah)</span>
                    <input type="date" value="<?php echo htmlspecialchars((string) ($it["tanggal"] ?? ""), ENT_QUOTES, "UTF-8"); ?>" readonly disabled>
                </label>
                <label class="form-field full">
                    <span>Saran / Kritik / Masukan <strong class="required-mark">*</strong></span>
                    <textarea name="isi_masukan" rows="4" required><?php echo htmlspecialchars((string) ($it["isi_masukan"] ?? ""), ENT_QUOTES, "UTF-8"); ?></textarea>
                </label>
                <div class="form-actions full" style="grid-column: 1 / -1; width: 100%; display:flex; justify-content:center; align-items:center; gap:12px; margin-top:8px;">
                    <button type="button" class="btn" data-modal-close>Batal</button>
                    <button type="submit" class="btn btn-primary">Update</button>
                </div>
                <?php echo csrf_field(); ?>
            </form>
        </div>
    </div>
<?php endforeach; ?>

<script>
document.addEventListener("DOMContentLoaded", function () {
    const filterForm = document.getElementById("kritik-saran-filter-form");
    const searchInput = document.getElementById("kritik-saran-search");
    const tableWrap = document.getElementById("kritik-saran-table");
    const tbodyEl = document.getElementById("kritik-saran-tbody");
    const paginationEl = document.getElementById("kritik-saran-pagination");
    const exportBtn = document.getElementById("kritik-saran-export-btn");
    const tglMulaiEl = document.getElementById("ks-tgl-mulai");
    const tglSelesaiEl = document.getElementById("ks-tgl-selesai");
    const resetBtn = document.getElementById("kritik-saran-reset");

    if (!filterForm || !searchInput || !tableWrap || !tbodyEl || !paginationEl) return;

    let activeRequestController = null;

    function applyLoadingState(isLoading) {
        if (isLoading) {
            tableWrap.style.opacity = "0.65";
            tableWrap.style.transition = "opacity .18s ease";
            searchInput.setAttribute("aria-busy", "true");
        } else {
            tableWrap.style.opacity = "1";
            searchInput.removeAttribute("aria-busy");
        }
    }

    function updateExportLink() {
        if (!exportBtn) return;
        const exportParams = new URLSearchParams();
        exportParams.set("export", "1");
        exportParams.set("q", searchInput.value.trim());
        exportParams.set("tgl_mulai", tglMulaiEl ? tglMulaiEl.value : "");
        exportParams.set("tgl_selesai", tglSelesaiEl ? tglSelesaiEl.value : "");
        exportBtn.setAttribute("href", "<?php echo BASE_PATH; ?>/dashboard/kritik-dan-saran?" + exportParams.toString());
    }

    async function loadFilteredData(page = 1, pushUrl = true) {
        const params = new URLSearchParams();
        params.set("ajax", "1");
        params.set("q", searchInput.value.trim());
        params.set("tgl_mulai", tglMulaiEl ? tglMulaiEl.value : "");
        params.set("tgl_selesai", tglSelesaiEl ? tglSelesaiEl.value : "");
        params.set("page", String(page));

        if (activeRequestController) {
            activeRequestController.abort();
        }
        activeRequestController = new AbortController();
        applyLoadingState(true);

        try {
            const response = await fetch("<?php echo BASE_PATH; ?>/dashboard/kritik-dan-saran?" + params.toString(), {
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
            updateBulkUI();
            paginationEl.innerHTML = result.paginationHtml || "";
            if (typeof updateBulkUI === "function") updateBulkUI();

            if (pushUrl) {
                const urlParams = new URLSearchParams();
                if (searchInput.value.trim() !== "") urlParams.set("q", searchInput.value.trim());
                if (tglMulaiEl && tglMulaiEl.value !== "") urlParams.set("tgl_mulai", tglMulaiEl.value);
                if (tglSelesaiEl && tglSelesaiEl.value !== "") urlParams.set("tgl_selesai", tglSelesaiEl.value);
                if (page > 1) urlParams.set("page", String(page));
                const nextUrl = "<?php echo BASE_PATH; ?>/dashboard/kritik-dan-saran" + (urlParams.toString() ? "?" + urlParams.toString() : "") + "#kritik-saran-table";
                window.history.replaceState({}, "", nextUrl);
            }
            updateExportLink();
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
            searchInput.value = "";
            const clearDateBtn = document.getElementById("ks-clear-date-btn");
            if (clearDateBtn) clearDateBtn.click();
            loadFilteredData(1, true);
        });
    }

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

    updateExportLink();

    // Bulk Action Controller (admin only, elements may not exist for role 'tu')
    const headerCheck = document.getElementById("ks-header-check");
    const countText = document.getElementById("ks-bulk-count-text");
    const bulkResetBtn = document.getElementById("ks-bulk-reset-btn");
    const bulkForm = document.getElementById("ks-bulk-form");
    const bulkActionInput = document.getElementById("ks-bulk-action-input");
    const idsHolder = document.getElementById("ks-bulk-ids-holder");

    const selectedBulkIds = new Set();
    let allMatchingIds = <?php echo json_encode($allIds); ?>;

    function updateBulkUI() {
        const visibleChecks = Array.from(document.querySelectorAll(".ks-item-check"));
        visibleChecks.forEach(function (ch) {
            ch.checked = selectedBulkIds.has(String(ch.value));
        });
        const totalCount = selectedBulkIds.size;
        if (countText) countText.textContent = totalCount + " dari " + allMatchingIds.length + " data dipilih";
        if (headerCheck) {
            const isAll = allMatchingIds.length > 0 && allMatchingIds.every(function (id) { return selectedBulkIds.has(id); });
            headerCheck.checked = isAll;
            headerCheck.indeterminate = !isAll && selectedBulkIds.size > 0;
        }
    }
    window.updateBulkUI = updateBulkUI;

    function toggleAll(checked) {
        allMatchingIds.forEach(function (id) { if (checked) selectedBulkIds.add(id); else selectedBulkIds.delete(id); });
        updateBulkUI();
    }

    function resetBulkSelection() {
        selectedBulkIds.clear();
        updateBulkUI();
    }

    if (headerCheck) {
        headerCheck.addEventListener("change", function () { toggleAll(headerCheck.checked); });
    }
    if (bulkResetBtn) {
        bulkResetBtn.addEventListener("click", function () { resetBulkSelection(); });
    }
    document.addEventListener("change", function (e) {
        if (e.target && e.target.classList.contains("ks-item-check")) {
            const val = String(e.target.value);
            if (e.target.checked) selectedBulkIds.add(val); else selectedBulkIds.delete(val);
            updateBulkUI();
        }
    });

    const bulkBar = document.getElementById("ks-bulk-bar");
    if (bulkBar) {
        bulkBar.querySelectorAll("button[data-action]").forEach(function (itemBtn) {
            itemBtn.addEventListener("click", function () {
                const action = itemBtn.getAttribute("data-action");
                if (selectedBulkIds.size === 0) {
                    alert("Silakan pilih minimal satu data terlebih dahulu.");
                    return;
                }
                const count = selectedBulkIds.size;
                const confirmMsg = "Yakin ingin menghapus " + count + " data yang dipilih?";
                if (!(action === "bulk_delete" ? (prompt(confirmMsg + " Ketik HAPUS untuk melanjutkan.") || "").trim().toUpperCase() === "HAPUS" : confirm(confirmMsg))) return;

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
    }

    // Custom Single-Calendar Range Datepicker
    (function () {
        const wrapEl = document.getElementById("ks-date-range-wrap");
        const displayEl = document.getElementById("ks-date-range-display");
        const tglMulaiInput = document.getElementById("ks-tgl-mulai");
        const tglSelesaiInput = document.getElementById("ks-tgl-selesai");
        const clearBtn = document.getElementById("ks-clear-date-btn");
        const popover = document.getElementById("ks-dp-popover");
        const titleEl = document.getElementById("ks-dp-title");
        const monthSelect = document.getElementById("ks-dp-month-select");
        const yearSelect = document.getElementById("ks-dp-year-select");
        const daysGrid = document.getElementById("ks-dp-days-grid");
        const prevBtn = document.getElementById("ks-dp-prev");
        const nextBtn = document.getElementById("ks-dp-next");
        const todayBtn = document.getElementById("ks-dp-today");
        const hintEl = document.getElementById("ks-dp-hint");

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
                emptyCell.className = "ks-dp-day empty";
                daysGrid.appendChild(emptyCell);
            }

            for (let d = 1; d <= daysInMonth; d++) {
                const mStr = String(viewMonth + 1).padStart(2, '0');
                const dStr = String(d).padStart(2, '0');
                const curYmd = `${viewYear}-${mStr}-${dStr}`;

                const dayCell = document.createElement("div");
                dayCell.className = "ks-dp-day";
                dayCell.textContent = String(d);
                dayCell.dataset.ymd = curYmd;

                if (startDateStr && curYmd === startDateStr) dayCell.classList.add("start-range");
                if (endDateStr && curYmd === endDateStr) dayCell.classList.add("end-range");
                if (startDateStr && endDateStr && curYmd > startDateStr && curYmd < endDateStr) dayCell.classList.add("in-range");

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
                        daysGrid.querySelectorAll(".ks-dp-day[data-ymd]").forEach(function (cell) {
                            const y = cell.dataset.ymd;
                            if (y > startDateStr && y < hoverYmd) cell.classList.add("in-range");
                            else if (y !== startDateStr && y !== endDateStr) cell.classList.remove("in-range");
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
            if (!popover.classList.contains("show")) openPopover();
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
            if (e.target.closest("#ks-clear-date-btn")) return;
            e.stopPropagation();
            if (!popover.classList.contains("show")) openPopover();
        });

        if (prevBtn) {
            prevBtn.addEventListener("click", function (e) {
                e.stopPropagation();
                viewMonth--;
                if (viewMonth < 0) { viewMonth = 11; viewYear--; }
                renderCalendar();
            });
        }
        if (nextBtn) {
            nextBtn.addEventListener("click", function (e) {
                e.stopPropagation();
                viewMonth++;
                if (viewMonth > 11) { viewMonth = 0; viewYear++; }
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
            if (popover && !wrapEl.contains(e.target)) closePopover();
        });
    })();
});
</script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
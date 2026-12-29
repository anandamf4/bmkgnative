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

$pageTitle = "Kelola Hotspot - Dashboard BMKG";
require_once __DIR__ . '/../../config/koneksi.php';
require_once __DIR__ . '/../../includes/csrf.php';

$uploadDirFs = __DIR__ . "/../../public/assets/uploads/hotspot";
$uploadDirWeb = "assets/uploads/hotspot";
$maxFileBytes = 10 * 1024 * 1024;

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

function normalizeHotspotHeader(string $header): string
{
    $header = strtoupper(trim($header));
    $header = preg_replace("/\\s+/", " ", $header);
    $header = str_replace(["/", "(", ")"], " ", $header);
    $header = preg_replace("/\\s+/", " ", $header);
    return trim($header);
}

function mapHotspotHeader(string $header): string
{
    $h = normalizeHotspotHeader($header);
    if ($h === "NO" || $h === "NOMOR") {
        return "no";
    }
    if ($h === "BUJUR" || $h === "LONGITUDE" || $h === "LON") {
        return "bujur";
    }
    if ($h === "LINTANG" || $h === "LATITUDE" || $h === "LAT") {
        return "lintang";
    }
    if (str_contains($h, "TINGKAT") && str_contains($h, "KEPERCAYA")) {
        return "tingkat_kepercayaan";
    }
    if (str_contains($h, "KABUPATEN") || str_contains($h, "KOTA")) {
        return "kabupaten_kota";
    }
    if ($h === "KECAMATAN") {
        return "kecamatan";
    }
    if ($h === "SATELIT") {
        return "satelit";
    }
    if ($h === "TANGGAL") {
        return "tanggal";
    }
    if (str_starts_with($h, "WAKTU")) {
        return "waktu";
    }
    if ($h === "KETERANGAN") {
        return "keterangan";
    }
    return "";
}

function convertExcelSerialDate($value): string
{
    $raw = trim((string) $value);
    if ($raw === "") {
        return "";
    }
    if (preg_match("/^\\d{4}-\\d{2}-\\d{2}$/", $raw)) {
        return $raw;
    }
    if (preg_match("/^\\d{1,2}[\\/\\-]\\d{1,2}[\\/\\-]\\d{2,4}$/", $raw)) {
        return $raw;
    }
    if (is_numeric($raw)) {
        $serial = (float) $raw;
        if ($serial > 20000 && $serial < 80000) {
            $base = new DateTime("1899-12-30");
            $base->modify("+" . (int) floor($serial) . " days");
            return $base->format("d/m/Y");
        }
    }
    return $raw;
}

function convertExcelSerialTime($value): string
{
    $raw = trim((string) $value);
    if ($raw === "") {
        return "";
    }
    if (preg_match("/^\\d{1,2}:\\d{2}/", $raw)) {
        return $raw . " WIB";
    }
    if (is_numeric($raw)) {
        $fraction = (float) $raw;
        if ($fraction >= 0 && $fraction < 1) {
            $totalMinutes = (int) round($fraction * 24 * 60);
            $hours = intdiv($totalMinutes, 60);
            $minutes = $totalMinutes % 60;
            return sprintf("%02d:%02d WIB", $hours, $minutes);
        }
    }
    return $raw;
}

function normalizeTingkatKepercayaan(string $value): string
{
    $value = strtoupper(cleanText($value));
    if (str_contains($value, "RENDAH") || $value === "LOW") {
        return "RENDAH";
    }
    if (str_contains($value, "TINGGI") || $value === "HIGH") {
        return "TINGGI";
    }
    if (str_contains($value, "SEDANG") || $value === "MEDIUM" || $value === "MED") {
        return "SEDANG";
    }
    return $value !== "" ? $value : "SEDANG";
}

function tingkatKepercayaanColor(string $tingkat): string
{
    $tingkat = normalizeTingkatKepercayaan($tingkat);
    if ($tingkat === "RENDAH") {
        return "#22c55e";
    }
    if ($tingkat === "TINGGI") {
        return "#ef4444";
    }
    return "#eab308";
}

function parseHotspotRowsFromCsv(string $filePath): array
{
    $handle = fopen($filePath, "r");
    if ($handle === false) {
        throw new RuntimeException("Gagal membaca file CSV.");
    }

    $headerMap = [];
    $rows = [];
    $lineNo = 0;

    while (($data = fgetcsv($handle)) !== false) {
        $lineNo++;
        if (!is_array($data) || count($data) === 0) {
            continue;
        }

        if ($lineNo === 1) {
            foreach ($data as $idx => $col) {
                $col = preg_replace("/^\\xEF\\xBB\\xBF/", "", (string) $col);
                $key = mapHotspotHeader((string) $col);
                if ($key !== "") {
                    $headerMap[$idx] = $key;
                }
            }
            if (!in_array("bujur", $headerMap, true) || !in_array("lintang", $headerMap, true)) {
                fclose($handle);
                throw new RuntimeException("Kolom BUJUR dan LINTANG wajib ada di file.");
            }
            continue;
        }

        $row = [
            "no" => 0,
            "bujur" => "",
            "lintang" => "",
            "tingkat_kepercayaan" => "SEDANG",
            "kabupaten_kota" => "",
            "kecamatan" => "",
            "satelit" => "",
            "tanggal" => "",
            "waktu" => "",
            "keterangan" => "",
        ];

        foreach ($headerMap as $idx => $key) {
            $row[$key] = trim((string) ($data[$idx] ?? ""));
        }

        if ($row["bujur"] === "" && $row["lintang"] === "") {
            continue;
        }

        if (!is_numeric($row["bujur"]) || !is_numeric($row["lintang"])) {
            continue;
        }

        $row["no"] = is_numeric($row["no"]) ? (int) $row["no"] : count($rows) + 1;
        $row["tingkat_kepercayaan"] = normalizeTingkatKepercayaan($row["tingkat_kepercayaan"]);
        $row["tanggal"] = convertExcelSerialDate($row["tanggal"]);
        $row["waktu"] = convertExcelSerialTime($row["waktu"]);
        $rows[] = $row;
    }

    fclose($handle);

    if (count($rows) === 0) {
        throw new RuntimeException("Tidak ada titik koordinat valid dalam file.");
    }

    return $rows;
}

function xlsxColumnLettersToIndex(string $letters): int
{
    $letters = strtoupper($letters);
    $index = 0;
    $len = strlen($letters);
    for ($i = 0; $i < $len; $i++) {
        $index = $index * 26 + (ord($letters[$i]) - 64);
    }
    return $index - 1;
}

function parseHotspotRowsFromXlsx(string $filePath): array
{
    if (!class_exists("ZipArchive")) {
        throw new RuntimeException("Ekstensi ZipArchive tidak tersedia untuk membaca Excel.");
    }

    $zip = new ZipArchive();
    if ($zip->open($filePath) !== true) {
        throw new RuntimeException("Gagal membaca file Excel.");
    }

    $sharedStrings = [];
    $sharedXml = $zip->getFromName("xl/sharedStrings.xml");
    if ($sharedXml !== false) {
        $xml = @simplexml_load_string($sharedXml);
        if ($xml instanceof SimpleXMLElement) {
            foreach ($xml->si as $si) {
                if (isset($si->t)) {
                    $sharedStrings[] = (string) $si->t;
                } else {
                    $parts = [];
                    foreach ($si->r as $run) {
                        $parts[] = (string) ($run->t ?? "");
                    }
                    $sharedStrings[] = implode("", $parts);
                }
            }
        }
    }

    $sheetXml = $zip->getFromName("xl/worksheets/sheet1.xml");
    $zip->close();
    if ($sheetXml === false) {
        throw new RuntimeException("Sheet pertama tidak ditemukan di file Excel.");
    }

    $sheet = @simplexml_load_string($sheetXml);
    if (!$sheet instanceof SimpleXMLElement) {
        throw new RuntimeException("Format sheet Excel tidak valid.");
    }

    $sheet->registerXPathNamespace("m", "http://schemas.openxmlformats.org/spreadsheetml/2006/main");
    $cells = $sheet->xpath("//m:sheetData/m:row/m:c");
    if (!is_array($cells)) {
        throw new RuntimeException("Data Excel kosong.");
    }

    $matrix = [];
    foreach ($cells as $cell) {
        $ref = (string) ($cell["r"] ?? "");
        if (!preg_match("/^([A-Z]+)(\\d+)$/", $ref, $m)) {
            continue;
        }
        $col = xlsxColumnLettersToIndex($m[1]);
        $row = (int) $m[2] - 1;
        $type = (string) ($cell["t"] ?? "");
        $value = (string) ($cell->v ?? "");
        if ($type === "s" && is_numeric($value)) {
            $value = (string) ($sharedStrings[(int) $value] ?? "");
        }
        $matrix[$row][$col] = $value;
    }

    if (count($matrix) === 0) {
        throw new RuntimeException("Data Excel kosong.");
    }

    ksort($matrix);
    $tmpPath = tempnam(sys_get_temp_dir(), "hotspot-xlsx-");
    if ($tmpPath === false) {
        throw new RuntimeException("Gagal membuat file sementara.");
    }
    $csvPath = $tmpPath . ".csv";
    @unlink($tmpPath);

    $fp = fopen($csvPath, "w");
    if ($fp === false) {
        throw new RuntimeException("Gagal memproses file Excel.");
    }

    foreach ($matrix as $rowValues) {
        ksort($rowValues);
        $maxCol = max(array_keys($rowValues));
        $line = [];
        for ($c = 0; $c <= $maxCol; $c++) {
            $line[] = (string) ($rowValues[$c] ?? "");
        }
        fputcsv($fp, $line);
    }
    fclose($fp);

    try {
        $rows = parseHotspotRowsFromCsv($csvPath);
    } finally {
        @unlink($csvPath);
    }

    return $rows;
}

function parseHotspotFile(string $filePath): array
{
    $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
    if ($ext === "csv") {
        return parseHotspotRowsFromCsv($filePath);
    }
    if ($ext === "xlsx") {
        return parseHotspotRowsFromXlsx($filePath);
    }
    throw new RuntimeException("Format file harus CSV atau XLSX.");
}

function ensureHotspotTables(mysqli $koneksi): void
{
    $koneksi->query(
        "CREATE TABLE IF NOT EXISTS hotspot_dataset (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            judul VARCHAR(220) NOT NULL,
            file VARCHAR(255) NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $res = $koneksi->query("SHOW COLUMNS FROM hotspot_dataset LIKE 'tanggal'");
    if ($res instanceof mysqli_result && $res->num_rows === 0) {
        $koneksi->query("ALTER TABLE hotspot_dataset ADD COLUMN tanggal DATE NULL AFTER file");
    }
    if ($res instanceof mysqli_result) $res->free();

    $res = $koneksi->query("SHOW COLUMNS FROM hotspot_dataset LIKE 'jam'");
    if ($res instanceof mysqli_result && $res->num_rows === 0) {
        $koneksi->query("ALTER TABLE hotspot_dataset ADD COLUMN jam VARCHAR(20) NOT NULL DEFAULT 'pagi' AFTER tanggal");
    }
    if ($res instanceof mysqli_result) $res->free();

    $res = $koneksi->query("SHOW COLUMNS FROM hotspot_dataset LIKE 'status'");
    if ($res instanceof mysqli_result && $res->num_rows === 0) {
        $koneksi->query("ALTER TABLE hotspot_dataset ADD COLUMN status VARCHAR(20) NOT NULL DEFAULT 'draft' AFTER jam");
    }
    if ($res instanceof mysqli_result) $res->free();

    $koneksi->query(
        "CREATE TABLE IF NOT EXISTS hotspot_point (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            dataset_id INT UNSIGNED NOT NULL,
            point_no INT UNSIGNED NOT NULL DEFAULT 0,
            bujur DECIMAL(10,6) NOT NULL,
            lintang DECIMAL(10,6) NOT NULL,
            tingkat_kepercayaan VARCHAR(50) NOT NULL,
            kabupaten_kota VARCHAR(120) NOT NULL DEFAULT '',
            kecamatan VARCHAR(120) NOT NULL DEFAULT '',
            satelit VARCHAR(50) NOT NULL DEFAULT '',
            tanggal VARCHAR(50) NOT NULL DEFAULT '',
            waktu VARCHAR(50) NOT NULL DEFAULT '',
            keterangan TEXT NULL,
            KEY idx_hotspot_point_dataset (dataset_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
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

function deleteHotspotPoints(mysqli $koneksi, int $datasetId): void
{
    $stmt = $koneksi->prepare("DELETE FROM hotspot_point WHERE dataset_id = ?");
    if ($stmt) {
        $stmt->bind_param("i", $datasetId);
        $stmt->execute();
        $stmt->close();
    }
}

function insertHotspotPoints(mysqli $koneksi, int $datasetId, array $rows): bool
{
    $stmt = $koneksi->prepare(
        "INSERT INTO hotspot_point
        (dataset_id, point_no, bujur, lintang, tingkat_kepercayaan, kabupaten_kota, kecamatan, satelit, tanggal, waktu, keterangan)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
    );
    if (!$stmt) {
        return false;
    }

    foreach ($rows as $row) {
        $no = (int) ($row["no"] ?? 0);
        $bujur = (float) ($row["bujur"] ?? 0);
        $lintang = (float) ($row["lintang"] ?? 0);
        $tingkat = (string) ($row["tingkat_kepercayaan"] ?? "SEDANG");
        $kab = (string) ($row["kabupaten_kota"] ?? "");
        $kec = (string) ($row["kecamatan"] ?? "");
        $sat = (string) ($row["satelit"] ?? "");
        $tgl = (string) ($row["tanggal"] ?? "");
        $wkt = (string) ($row["waktu"] ?? "");
        $ket = (string) ($row["keterangan"] ?? "");
        $stmt->bind_param("iiddsssssss", $datasetId, $no, $bujur, $lintang, $tingkat, $kab, $kec, $sat, $tgl, $wkt, $ket);
        if (!$stmt->execute()) {
            $stmt->close();
            return false;
        }
    }

    $stmt->close();
    return true;
}

function processHotspotUpload(array $file, string $uploadDirFs, string $uploadDirWeb, int $maxBytes, array &$errors): string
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
        $errors[] = "Ukuran file maksimal 10MB.";
        return "";
    }

    $tmp = (string) ($file["tmp_name"] ?? "");
    $name = (string) ($file["name"] ?? "");
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    if (!in_array($ext, ["csv", "xlsx"], true)) {
        $errors[] = "File harus berformat CSV atau XLSX.";
        return "";
    }

    $fileName = "hotspot-" . date("YmdHis") . "-" . bin2hex(random_bytes(4)) . "." . $ext;
    $targetFs = $uploadDirFs . "/" . $fileName;
    if (!@move_uploaded_file($tmp, $targetFs)) {
        $errors[] = "Gagal menyimpan file.";
        return "";
    }

    try {
        parseHotspotFile($targetFs);
    } catch (Throwable $e) {
        @unlink($targetFs);
        logApplicationFailure($e);
        $errors[] = "Isi file hotspot tidak valid atau tidak dapat dibaca.";
        return "";
    }

    return $uploadDirWeb . "/" . $fileName;
}

function fetchHotspotPoints(mysqli $koneksi, int $datasetId): array
{
    $points = [];
    $stmt = $koneksi->prepare(
        "SELECT point_no, bujur, lintang, tingkat_kepercayaan, kabupaten_kota, kecamatan, satelit, tanggal, waktu, keterangan
         FROM hotspot_point WHERE dataset_id = ? ORDER BY point_no ASC, id ASC"
    );
    if (!$stmt) {
        return $points;
    }
    $stmt->bind_param("i", $datasetId);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($res instanceof mysqli_result) {
        while ($row = $res->fetch_assoc()) {
            $points[] = $row;
        }
        $res->free();
    }
    $stmt->close();
    return $points;
}

function pointsToMapJson(array $points): array
{
    $out = [];
    foreach ($points as $p) {
        $tingkat = normalizeTingkatKepercayaan((string) ($p["tingkat_kepercayaan"] ?? "SEDANG"));
        $out[] = [
            "bujur" => (float) ($p["bujur"] ?? 0),
            "lintang" => (float) ($p["lintang"] ?? 0),
            "tingkat" => $tingkat,
            "color" => tingkatKepercayaanColor($tingkat),
            "kabupaten" => (string) ($p["kabupaten_kota"] ?? ""),
            "kecamatan" => (string) ($p["kecamatan"] ?? ""),
            "keterangan" => (string) ($p["keterangan"] ?? ""),
        ];
    }
    return $out;
}

function formatTanggalIndo(?string $dateStr): string
{
    if (empty($dateStr)) return '-';
    $timestamp = strtotime($dateStr);
    if (!$timestamp) return $dateStr;
    $months = [
        1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
        'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'
    ];
    $day = date('d', $timestamp);
    $month = $months[(int)date('m', $timestamp)];
    $year = date('Y', $timestamp);
    return "$day $month $year";
}

ensureHotspotTables($koneksi);

// Handlers POST
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!verify_csrf_token()) {
        $_SESSION["flash_message"] = "Terjadi kesalahan, silakan coba lagi.";
        $_SESSION["flash_type"] = "error";
        header("Location: " . BASE_PATH . "/dashboard/hotspot");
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
            $stmtArch = $koneksi->prepare("UPDATE hotspot_dataset SET status = 'arsip' WHERE id IN ($placeholders)");
            $ok = false;
            if ($stmtArch) {
                $types = str_repeat("i", count($idsToArchive));
                $stmtArch->bind_param($types, ...$idsToArchive);
                $ok = $stmtArch->execute();
                $stmtArch->close();
            }
            $_SESSION["flash_message"] = $ok ? count($idsToArchive) . " data hotspot berhasil diarsipkan." : "Gagal mengarsipkan data terpilih.";
            $_SESSION["flash_type"] = $ok ? "success" : "error";
        } else {
            $_SESSION["flash_message"] = "Tidak ada data yang dipilih untuk diarsipkan.";
            $_SESSION["flash_type"] = "error";
        }
        header("Location: " . BASE_PATH . "/dashboard/hotspot");
        exit;
    }

    // Bulk Delete
    if ($action === "bulk_delete") {
        if ($_SESSION['role'] !== 'admin') {
            $_SESSION["flash_message"] = "Akses ditolak: Hanya role admin yang diizinkan menghapus data hotspot.";
            $_SESSION["flash_type"] = "error";
            header("Location: " . BASE_PATH . "/dashboard/hotspot");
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
            $stmtSel = $koneksi->prepare("SELECT id, file FROM hotspot_dataset WHERE id IN ($placeholders)");
            if ($stmtSel) {
                $stmtSel->bind_param($types, ...$idsToDelete);
                $stmtSel->execute();
                $resGet = $stmtSel->get_result();
                if ($resGet instanceof mysqli_result) {
                    while ($rowGet = $resGet->fetch_assoc()) {
                        deleteHotspotPoints($koneksi, (int) ($rowGet["id"] ?? 0));
                        deleteUploadedFile((string) ($rowGet["file"] ?? ""));
                    }
                    $resGet->free();
                }
                $stmtSel->close();
            }
            $stmtDel = $koneksi->prepare("DELETE FROM hotspot_dataset WHERE id IN ($placeholders)");
            $ok = false;
            if ($stmtDel) {
                $stmtDel->bind_param($types, ...$idsToDelete);
                $ok = $stmtDel->execute();
                $stmtDel->close();
            }
            $_SESSION["flash_message"] = $ok ? count($idsToDelete) . " data hotspot berhasil dihapus." : "Gagal menghapus data terpilih.";
            $_SESSION["flash_type"] = $ok ? "success" : "error";
        } else {
            $_SESSION["flash_message"] = "Tidak ada data yang dipilih untuk dihapus.";
            $_SESSION["flash_type"] = "error";
        }
        header("Location: " . BASE_PATH . "/dashboard/hotspot");
        exit;
    }

    // Proteksi Hapus: Hanya untuk role admin
    if ($action === "delete") {
        if ($_SESSION['role'] !== 'admin') {
            $_SESSION["flash_message"] = "Akses ditolak: Hanya role admin yang diizinkan menghapus data hotspot.";
            $_SESSION["flash_type"] = "error";
            header("Location: " . BASE_PATH . "/dashboard/hotspot");
            exit;
        }

        $stmtGet = $koneksi->prepare("SELECT file FROM hotspot_dataset WHERE id = ? LIMIT 1");
        if ($stmtGet) {
            $stmtGet->bind_param("i", $id);
            $stmtGet->execute();
            $resGet = $stmtGet->get_result();
            $rowGet = ($resGet instanceof mysqli_result) ? $resGet->fetch_assoc() : null;
            if ($resGet instanceof mysqli_result) {
                $resGet->free();
            }
            $stmtGet->close();

            deleteHotspotPoints($koneksi, $id);
            $stmtDel = $koneksi->prepare("DELETE FROM hotspot_dataset WHERE id = ?");
            if ($stmtDel) {
                $stmtDel->bind_param("i", $id);
                $ok = $stmtDel->execute();
                $stmtDel->close();
                if ($ok && is_array($rowGet)) {
                    deleteUploadedFile((string) ($rowGet["file"] ?? ""));
                }
                $_SESSION["flash_message"] = $ok ? "Data hotspot berhasil dihapus." : "Gagal menghapus data.";
                $_SESSION["flash_type"] = $ok ? "success" : "error";
            }
        }
        header("Location: " . BASE_PATH . "/dashboard/hotspot");
        exit;
    }

    // Aksi Create / Edit
    $judul = cleanText((string) ($_POST["judul"] ?? ""));
    $tanggal = cleanText((string) ($_POST["tanggal"] ?? ""));
    $jam = cleanText((string) ($_POST["jam"] ?? "pagi"));

    // Status can be set either from status input or status_btn button
    $status = cleanText((string) ($_POST["status_btn"] ?? ""));
    if ($status === "") {
        $status = cleanText((string) ($_POST["status"] ?? "draft"));
    }

    $errors = [];
    if ($judul === "") {
        $errors[] = "Judul wajib diisi.";
    }
    if ($tanggal === "") {
        $errors[] = "Tanggal wajib diisi.";
    }
    if (!in_array($jam, ["pagi", "sore"], true)) {
        $jam = "pagi";
    }
    if (!in_array($status, ["publish", "draft", "arsip", "terjadwal"], true)) {
        $status = "draft";
    }

    $filePath = "";
    $oldFilePath = "";

    if ($action === "edit") {
        $stmtCurrent = $koneksi->prepare("SELECT file FROM hotspot_dataset WHERE id = ? LIMIT 1");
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
        $newUpload = processHotspotUpload($_FILES["file"], $uploadDirFs, $uploadDirWeb, $maxFileBytes, $errors);
        if ($newUpload !== "") {
            $filePath = $newUpload;
        }
    }

    if ($action === "create" && $filePath === "") {
        $errors[] = "File CSV/Excel wajib diupload.";
    }

    if (count($errors) > 0) {
        if ($newUpload !== "") {
            deleteUploadedFile($newUpload);
        }
        $_SESSION["flash_message"] = implode(" ", array_unique($errors));
        $_SESSION["flash_type"] = "error";
        header("Location: " . BASE_PATH . "/dashboard/hotspot");
        exit;
    }

    if ($action === "edit") {
        $stmt = $koneksi->prepare("UPDATE hotspot_dataset SET judul=?, file=?, tanggal=?, jam=?, status=? WHERE id=?");
        if ($stmt) {
            $stmt->bind_param("sssssi", $judul, $filePath, $tanggal, $jam, $status, $id);
            $ok = $stmt->execute();
            $stmt->close();

            if ($ok) {
                if ($status === 'publish') {
                    $stmtPub = $koneksi->prepare("UPDATE hotspot_dataset SET status = 'arsip' WHERE status = 'publish' AND id != ?");
                    if ($stmtPub) {
                        $stmtPub->bind_param("i", $id);
                        $stmtPub->execute();
                        $stmtPub->close();
                    }
                }
                if ($newUpload !== "") {
                    deleteHotspotPoints($koneksi, $id);
                    try {
                        $rows = parseHotspotFile(__DIR__ . "/../../public/" . ltrim($filePath, "/"));
                        insertHotspotPoints($koneksi, $id, $rows);
                    } catch (Throwable $e) {
                        logApplicationFailure($e);
                        $_SESSION["flash_message"] = "Data diperbarui, tetapi isi file hotspot tidak dapat diproses.";
                        $_SESSION["flash_type"] = "error";
                        header("Location: " . BASE_PATH . "/dashboard/hotspot");
                        exit;
                    }
                    if ($oldFilePath !== "" && $oldFilePath !== $newUpload) {
                        deleteUploadedFile($oldFilePath);
                    }
                }
            }

            $_SESSION["flash_message"] = $ok ? "Data hotspot berhasil diperbarui." : "Gagal memperbarui data.";
            $_SESSION["flash_type"] = $ok ? "success" : "error";
        }
    } else {
        $stmt = $koneksi->prepare("INSERT INTO hotspot_dataset (judul, file, tanggal, jam, status) VALUES (?, ?, ?, ?, ?)");
        if ($stmt) {
            $stmt->bind_param("sssss", $judul, $filePath, $tanggal, $jam, $status);
            $ok = $stmt->execute();
            $datasetId = (int) $koneksi->insert_id;
            $stmt->close();

            if ($ok && $datasetId > 0) {
                if ($status === 'publish') {
                    $stmtPub = $koneksi->prepare("UPDATE hotspot_dataset SET status = 'arsip' WHERE status = 'publish' AND id != ?");
                    if ($stmtPub) {
                        $stmtPub->bind_param("i", $datasetId);
                        $stmtPub->execute();
                        $stmtPub->close();
                    }
                }
                try {
                    $rows = parseHotspotFile(__DIR__ . "/../../public/" . ltrim($filePath, "/"));
                    if (!insertHotspotPoints($koneksi, $datasetId, $rows)) {
                        throw new RuntimeException("Gagal menyimpan titik koordinat.");
                    }
                } catch (Throwable $e) {
                    logApplicationFailure($e);
                    deleteHotspotPoints($koneksi, $datasetId);
                    $stmtDelFall = $koneksi->prepare("DELETE FROM hotspot_dataset WHERE id = ?");
                    if ($stmtDelFall) {
                        $stmtDelFall->bind_param("i", $datasetId);
                        $stmtDelFall->execute();
                        $stmtDelFall->close();
                    }
                    deleteUploadedFile($filePath);
                    $_SESSION["flash_message"] = "Isi file hotspot tidak valid atau tidak dapat diproses.";
                    $_SESSION["flash_type"] = "error";
                    header("Location: " . BASE_PATH . "/dashboard/hotspot");
                    exit;
                }
            }

            $_SESSION["flash_message"] = $ok ? "Data hotspot berhasil disimpan." : "Gagal menyimpan data.";
            $_SESSION["flash_type"] = $ok ? "success" : "error";
        }
    }

    header("Location: " . BASE_PATH . "/dashboard/hotspot");
    exit;
}

// Data Fetch & Filtering
$filterSearch = cleanText((string) ($_GET["q"] ?? ""));
$filterTglMulai = cleanText((string) ($_GET["tgl_mulai"] ?? ""));
$filterTglSelesai = cleanText((string) ($_GET["tgl_selesai"] ?? ""));
$filterStatus = cleanText((string) ($_GET["status"] ?? "semua"));
$filterJam = cleanText((string) ($_GET["jam"] ?? "semua"));

$whereClauses = [];
$whereParams = [];
$whereTypes = "";

if ($filterSearch !== "") {
    $whereClauses[] = "judul LIKE ?";
    $whereParams[] = "%" . $filterSearch . "%";
    $whereTypes .= "s";
}

if ($filterTglMulai !== "" && preg_match("/^\\d{4}-\\d{2}-\\d{2}$/", $filterTglMulai)) {
    $whereClauses[] = "tanggal >= ?";
    $whereParams[] = $filterTglMulai;
    $whereTypes .= "s";
}

if ($filterTglSelesai !== "" && preg_match("/^\\d{4}-\\d{2}-\\d{2}$/", $filterTglSelesai)) {
    $whereClauses[] = "tanggal <= ?";
    $whereParams[] = $filterTglSelesai;
    $whereTypes .= "s";
}

if ($filterStatus !== "" && in_array($filterStatus, ["publish", "arsip", "draft", "terjadwal"], true)) {
    $whereClauses[] = "status = ?";
    $whereParams[] = $filterStatus;
    $whereTypes .= "s";
}

if ($filterJam !== "" && in_array($filterJam, ["pagi", "sore"], true)) {
    $whereClauses[] = "jam = ?";
    $whereParams[] = $filterJam;
    $whereTypes .= "s";
}

$whereSql = "";
if (count($whereClauses) > 0) {
    $whereSql = " WHERE " . implode(" AND ", $whereClauses);
}

// Hitung total data
$countSql = "SELECT COUNT(*) AS total FROM hotspot_dataset" . $whereSql;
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

$dataSql = "SELECT * FROM hotspot_dataset" . $whereSql . " ORDER BY id DESC LIMIT ? OFFSET ?";
$dataTypes = $whereTypes . "ii";
$dataParams = array_merge($whereParams, [$perPage, $offset]);

$stmtData = $koneksi->prepare($dataSql);
if ($stmtData && $dataTypes !== "") {
    $stmtData->bind_param($dataTypes, ...$dataParams);
}

// Semua ID yang cocok dengan filter (lintas halaman), untuk "pilih semua"
$allIds = [];
$stmtIds = $koneksi->prepare("SELECT id FROM hotspot_dataset" . $whereSql);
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

// Data untuk peta (dataset aktif publish, atau terbaru bila tidak ada publish) - diambil dari SEMUA data, bukan hasil filter
$allItemsForMap = [];
$resAllItems = $koneksi->query("SELECT * FROM hotspot_dataset ORDER BY id DESC");
if ($resAllItems instanceof mysqli_result) {
    while ($row = $resAllItems->fetch_assoc()) {
        $allItemsForMap[] = $row;
    }
    $resAllItems->free();
}

$activeDataset = null;
foreach ($allItemsForMap as $it) {
    if (($it["status"] ?? "") === "publish") {
        $activeDataset = $it;
        break;
    }
}
if (!$activeDataset && count($allItemsForMap) > 0) {
    $activeDataset = $allItemsForMap[0];
}

$activeDatasetId = is_array($activeDataset) ? (int) ($activeDataset["id"] ?? 0) : 0;
$activeJudul = is_array($activeDataset) ? (string) ($activeDataset["judul"] ?? "") : "";
$mapPoints = $activeDatasetId > 0 ? pointsToMapJson(fetchHotspotPoints($koneksi, $activeDatasetId)) : [];

$pointsByDataset = [];
foreach ($items as $it) {
    $dsId = (int) ($it["id"] ?? 0);
    $pointsByDataset[$dsId] = fetchHotspotPoints($koneksi, $dsId);
}

function renderHspRows(array $items, int $startNo): string
{
    if (count($items) === 0) {
        return '<tr><td colspan="8" style="text-align: center;">Belum ada data hotspot.</td></tr>';
    }

    ob_start();
    foreach ($items as $idx => $it):
        $id = (int) ($it["id"] ?? 0);
        $filePath = (string) ($it["file"] ?? "");
        $tglText = formatTanggalIndo((string) ($it["tanggal"] ?? ""));
        $jamText = ucfirst((string) ($it["jam"] ?? "pagi"));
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
            <td style="text-align: center;"><input type="checkbox" class="hsp-item-check phh-checkbox" value="<?php echo $id; ?>"></td>
            <td style="text-align: center;"><?php echo (int) ($startNo + $idx); ?></td>
            <td style="text-align: center;"><?php echo htmlspecialchars((string) ($it["judul"] ?? ""), ENT_QUOTES, "UTF-8"); ?></td>
            <td style="text-align: center;"><?php echo htmlspecialchars($tglText, ENT_QUOTES, "UTF-8"); ?></td>
            <td style="text-align: center;"><?php echo htmlspecialchars($jamText, ENT_QUOTES, "UTF-8"); ?></td>
            <td style="text-align: center;">
                <?php if ($filePath !== ""): ?>
                    <?php $fileWeb = BASE_PATH . "/" . ltrim($filePath, '/'); ?>
                    <a class="file-icon-link" href="<?php echo htmlspecialchars($fileWeb, ENT_QUOTES, "UTF-8"); ?>" target="_blank" rel="noopener noreferrer" aria-label="Unduh file" style="display:inline-flex;align-items:center;color:#2563eb;">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:16px;height:16px;"><path d="M14.5 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7.5L14.5 2z"/><polyline points="14 2 14 8 20 8"/></svg>
                    </a>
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
                            <form method="post" onsubmit="return confirm('Yakin ingin menghapus data ini?');" style="margin:0;padding:0;" action="<?php echo BASE_PATH; ?>/dashboard/hotspot">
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

function renderHspPagination(int $page, int $totalPages, string $filterSearch, string $filterTglMulai, string $filterTglSelesai, string $filterStatus, string $filterJam): string
{
    if ($totalPages <= 1) {
        return "";
    }

    $queryParams = [];
    if ($filterSearch !== "") $queryParams["q"] = $filterSearch;
    if ($filterTglMulai !== "") $queryParams["tgl_mulai"] = $filterTglMulai;
    if ($filterTglSelesai !== "") $queryParams["tgl_selesai"] = $filterTglSelesai;
    if ($filterStatus !== "semua") $queryParams["status"] = $filterStatus;
    if ($filterJam !== "semua") $queryParams["jam"] = $filterJam;

    $buildUrl = function ($p) use ($queryParams) {
        $queryParams["page"] = $p;
        return BASE_PATH . "/dashboard/hotspot?" . http_build_query($queryParams) . "#hsp-admin-table";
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
    $rowsHtml = renderHspRows($items, $offset + 1);
    $paginationHtml = renderHspPagination($page, $totalPages, $filterSearch, $filterTglMulai, $filterTglSelesai, $filterStatus, $filterJam);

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

<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">

<section class="container" style="padding-top: 10px; padding-bottom: 24px;">
    <a href="<?php echo BASE_PATH; ?>/dashboard" style="display: inline-block; margin-bottom: 20px; text-decoration: none; color: #0056b3; font-weight: 600;">&larr; Kembali ke Dashboard</a>

    <section class="hsp-page" style="margin-top: 0;">
        <div class="hsp-card">
            <?php if ($activeJudul !== ""): ?>
                <p class="hsp-active-label">Data aktif: <strong><?php echo htmlspecialchars($activeJudul, ENT_QUOTES, "UTF-8"); ?></strong></p>
            <?php endif; ?>

            <div id="hotspot-map" class="hsp-map" aria-label="Peta Hotspot"></div>

            <div class="hsp-legend">
                <span class="hsp-legend-item"><span class="hsp-dot" style="background:#22c55e"></span> Rendah</span>
                <span class="hsp-legend-item"><span class="hsp-dot" style="background:#eab308"></span> Sedang</span>
                <span class="hsp-legend-item"><span class="hsp-dot" style="background:#ef4444"></span> Tinggi</span>
            </div>
        </div>
    </section>

    <section class="card berita-admin-card" id="hsp-admin-table" style="margin-top: 30px;">
        <div class="berita-admin-top">
            <h3>Kelola Data Hotspot</h3>
            <button type="button" class="btn btn-primary" data-modal-open="#modal-create-hsp">+ Tambah Data</button>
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
        #hsp-jam-filter {
            min-width: 130px;
            flex: 0 0 auto;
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

        #hsp-admin-table table {
            width: 100% !important;
            min-width: 780px !important;
        }
        #hsp-admin-table th,
        #hsp-admin-table td {
            text-align: center !important;
            vertical-align: middle !important;
        }
        #hsp-admin-table th:nth-child(1), #hsp-admin-table td:nth-child(1) { width: 40px; white-space: nowrap; text-align: center !important; }
        #hsp-admin-table th:nth-child(2), #hsp-admin-table td:nth-child(2) { width: 50px; white-space: nowrap; text-align: center !important; }
        #hsp-admin-table th:nth-child(3), #hsp-admin-table td:nth-child(3) { min-width: 220px; max-width: 320px; word-break: break-word; white-space: normal; line-height: 1.5; padding: 12px 16px; text-align: center !important; }
        #hsp-admin-table th:nth-child(4), #hsp-admin-table td:nth-child(4) { width: 140px; white-space: nowrap; text-align: center !important; }
        #hsp-admin-table th:nth-child(5), #hsp-admin-table td:nth-child(5) { width: 100px; white-space: nowrap; text-align: center !important; }
        #hsp-admin-table th:nth-child(6), #hsp-admin-table td:nth-child(6) { width: 80px; white-space: nowrap; text-align: center !important; }
        #hsp-admin-table th:nth-child(7), #hsp-admin-table td:nth-child(7) { width: 110px; white-space: nowrap; text-align: center !important; }
        #hsp-admin-table th:nth-child(8), #hsp-admin-table td:nth-child(8) { width: 100px; white-space: nowrap; text-align: center !important; }
        #hsp-admin-table td.table-actions {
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
            <form method="get" class="phh-filter-form" id="hsp-filter-form" action="<?php echo BASE_PATH; ?>/dashboard/hotspot#hsp-admin-table">
                <input type="text" name="q" id="hsp-search" value="<?php echo htmlspecialchars($filterSearch, ENT_QUOTES, "UTF-8"); ?>" placeholder="Masukkan judul..." class="phh-search-input">

                <div class="phh-date-range-container" id="hsp-date-range-wrap">
                    <svg class="phh-cal-icon" viewBox="0 0 24 24"><path d="M19 4h-1V2h-2v2H8V2H6v2H5c-1.11 0-1.99.9-1.99 2L3 20c0 1.1.89 2 2 2h14c1.1 0 2-.9 2-2V6c0-1.1-.9-2-2-2zm0 16H5V10h14v10zm0-12H5V6h14v2z"/></svg>
                    <input type="text" id="hsp-date-range-display" class="phh-date-range-input" placeholder="dd/mm/yyyy → dd/mm/yyyy">
                    <input type="hidden" name="tgl_mulai" id="hsp-tgl-mulai" value="<?php echo htmlspecialchars($filterTglMulai, ENT_QUOTES, "UTF-8"); ?>">
                    <input type="hidden" name="tgl_selesai" id="hsp-tgl-selesai" value="<?php echo htmlspecialchars($filterTglSelesai, ENT_QUOTES, "UTF-8"); ?>">
                    <button type="button" id="hsp-clear-date-btn" title="Hapus Tanggal" class="phh-clear-date-btn <?php echo ($filterTglMulai !== "" || $filterTglSelesai !== "") ? 'visible' : ''; ?>">&times;</button>
                    
                    <div class="phh-datepicker-popover" id="hsp-dp-popover">
                        <div class="phh-dp-header">
                            <button type="button" class="phh-dp-nav-btn" id="hsp-dp-prev">&lsaquo;</button>
                            <div class="phh-dp-month-title" id="hsp-dp-title">
                                <select id="hsp-dp-month-select" class="phh-dp-select" aria-label="Pilih Bulan"></select>
                                <select id="hsp-dp-year-select" class="phh-dp-select" aria-label="Pilih Tahun"></select>
                            </div>
                            <button type="button" class="phh-dp-nav-btn" id="hsp-dp-next">&rsaquo;</button>
                        </div>
                        <div class="phh-dp-weekdays">
                            <div>Min</div><div>Sen</div><div>Sel</div><div>Rab</div><div>Kam</div><div>Jum</div><div>Sab</div>
                        </div>
                        <div class="phh-dp-days" id="hsp-dp-days-grid"></div>
                        <div class="phh-dp-footer">
                            <span class="phh-dp-hint" id="hsp-dp-hint">Pilih rentang tanggal</span>
                            <button type="button" class="phh-dp-today-btn" id="hsp-dp-today">Hari Ini</button>
                        </div>
                    </div>
                </div>

                <select name="status" id="hsp-status-filter" class="phh-status-select">
                    <option value="semua" <?php echo $filterStatus === "semua" ? "selected" : ""; ?>>Semua Status</option>
                    <option value="publish" <?php echo $filterStatus === "publish" ? "selected" : ""; ?>>Publish</option>
                    <option value="terjadwal" <?php echo $filterStatus === "terjadwal" ? "selected" : ""; ?>>Terjadwal</option>
                    <option value="arsip" <?php echo $filterStatus === "arsip" ? "selected" : ""; ?>>Arsip</option>
                    <option value="draft" <?php echo $filterStatus === "draft" ? "selected" : ""; ?>>Draft</option>
                </select>

                <select name="jam" id="hsp-jam-filter" class="phh-status-select">
                    <option value="semua" <?php echo $filterJam === "semua" ? "selected" : ""; ?>>Semua Jam</option>
                    <option value="pagi" <?php echo $filterJam === "pagi" ? "selected" : ""; ?>>Pagi</option>
                    <option value="sore" <?php echo $filterJam === "sore" ? "selected" : ""; ?>>Sore</option>
                </select>

                <div class="dashboard-filter-actions">
                <button type="submit" class="btn phh-btn-filter-main">
                    <svg viewBox="0 0 24 24" style="width: 15px; height: 15px; fill: currentColor;"><path d="M10 18h4v-2h-4v2zM3 6v2h18V6H3zm3 7h12v-2H6v2z"/></svg>
                    Filter
                </button>

                <a href="<?php echo BASE_PATH; ?>/dashboard/hotspot#hsp-admin-table" class="btn phh-btn-reset-main" id="hsp-reset-btn" title="Refresh / Reset Filter" aria-label="Reset Filter">
                    <svg viewBox="0 0 24 24" style="width: 16px; height: 16px; fill: currentColor;"><path d="M17.65 6.35A7.958 7.958 0 0 0 12 4c-4.42 0-7.99 3.58-7.99 8s3.57 8 7.99 8c3.73 0 6.84-2.55 7.73-6h-2.08A5.99 5.99 0 0 1 12 18c-3.31 0-6-2.69-6-6s2.69-6 6-6c1.66 0 3.14.69 4.22 1.78L13 11h7V4l-2.35 2.35z"/></svg>
                </a>
                </div>
            </form>
        </div>

        <!-- Bulk Action Toolbar Bar -->
        <div class="phh-bulk-bar" id="hsp-bulk-bar">
            <div class="phh-bulk-left">
                <div class="phh-bulk-info-badge">
                    <div>
                        <div class="phh-bulk-count-text" id="hsp-bulk-count-text">0 data dipilih</div>
                        <div class="phh-bulk-subtext">Pilih beberapa data untuk melakukan aksi massal.</div>
                    </div>
                </div>
            </div>

            <div class="phh-bulk-right">
                <button type="button" class="phh-btn-bulk-reset" id="hsp-bulk-reset-btn">
                    <svg viewBox="0 0 24 24" class="phh-bulk-reset-icon"><path d="M17.65 6.35A7.958 7.958 0 0 0 12 4c-4.42 0-7.99 3.58-7.99 8s3.57 8 7.99 8c3.73 0 6.84-2.55 7.73-6h-2.08A5.99 5.99 0 0 1 12 18c-3.31 0-6-2.69-6-6s2.69-6 6-6c1.66 0 3.14.69 4.22 1.78L13 11h7V4l-2.35 2.35z"/></svg>
                    <span>Reset</span>
                </button>

                <button type="button" class="phh-btn-bulk-archive" id="hsp-bulk-opt-archive" data-action="bulk_archive">
                    <svg viewBox="0 0 24 24" class="phh-bulk-archive-icon"><path d="M20.54 5.23l-1.39-1.68C18.88 3.21 18.47 3 18 3H6c-.47 0-.88.21-1.16.55L3.46 5.23C3.17 5.57 3 6.02 3 6.5V19c0 1.1.9 2 2 2h14c1.1 0 2-.9 2-2V6.5c0-.48-.17-.93-.46-1.27zM12 17.5L6.5 12H10v-2h4v2h3.5L12 17.5zM5.12 5l.81-1h12.14l.81 1H5.12z"/></svg>
                    <span>Arsipkan</span>
                </button>

                <?php if ($_SESSION['role'] === 'admin'): ?>
                <button type="button" class="phh-btn-bulk-delete" id="hsp-bulk-opt-delete" data-action="bulk_delete">
                    <svg viewBox="0 0 24 24" class="phh-bulk-delete-icon"><path d="M6 19c0 1.1.9 2 2 2h8c1.1 0 2-.9 2-2V7H6v12zM19 4h-3.5l-1-1h-5l-1 1H5v2h14V4z"/></svg>
                    <span>Hapus</span>
                </button>
                <?php endif; ?>
            </div>
        </div>

        <!-- Form tersembunyi untuk submit Bulk Action -->
        <form id="hsp-bulk-form" method="post" action="<?php echo BASE_PATH; ?>/dashboard/hotspot">
            <input type="hidden" name="action" id="hsp-bulk-action-input" value="">
            <div id="hsp-bulk-ids-holder"></div>
            <?php echo csrf_field(); ?>
        </form>

        <div class="request-table-scroll" style="margin-top: 10px;">
            <table class="request-table hotspot-admin-table">
                <thead>
                    <tr>
                        <th style="width: 40px; text-align: center;"><input type="checkbox" id="hsp-header-check" class="phh-checkbox" title="Pilih semua data (semua halaman)" aria-label="Pilih semua data di semua halaman"></th>
                        <th style="text-align: center;">No</th>
                        <th style="text-align: center;">Judul</th>
                        <th style="text-align: center;">Tanggal</th>
                        <th style="text-align: center;">Jam</th>
                        <th style="text-align: center;">File</th>
                        <th style="text-align: center;">Status</th>
                        <th style="text-align: center;">Aksi</th>
                    </tr>
                </thead>
                <tbody id="hsp-tbody">
                    <?php echo renderHspRows($items, $offset + 1); ?>
                </tbody>
            </table>
        </div>

        <div id="hsp-pagination">
            <?php echo renderHspPagination($page, $totalPages, $filterSearch, $filterTglMulai, $filterTglSelesai, $filterStatus, $filterJam); ?>
        </div>
    </section>
</section>

<!-- Modal Create -->
<div class="modal" id="modal-create-hsp" aria-hidden="true">
    <div class="modal-backdrop" data-modal-close></div>
    <div class="modal-dialog" role="dialog" aria-modal="true" aria-label="Tambah Hotspot">
        <div class="modal-header">
            <h3>Tambah Data Hotspot</h3>
            <button type="button" class="modal-close" data-modal-close aria-label="Tutup">&times;</button>
        </div>
        <form method="post" enctype="multipart/form-data" class="modal-body form-grid hsp-form" action="<?php echo BASE_PATH; ?>/dashboard/hotspot" id="form-create-hsp">
            <input type="hidden" name="action" value="create">
            <label class="form-field full"><span>Judul *</span><input type="text" name="judul" required></label>
            <label class="form-field full"><span>Tanggal *</span><input type="date" name="tanggal" value="<?php echo date('Y-m-d'); ?>" required></label>

            <label class="form-field full">
                <span>Jam *</span>
                <select name="jam" required class="form-control" style="width: 100%; padding: 8px; border: 1px solid #dfe6f1; border-radius: 6px;">
                    <option value="pagi">Pagi (00:00 - 23:59)</option>
                    <option value="sore">Sore (00:00 - 16:00)</option>
                </select>
            </label>

            <label class="form-field full">
                <span>File CSV/Excel *</span>
                <input type="file" name="file" accept=".csv,.xlsx,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" required>
                <small class="form-hint">Kolom wajib: BUJUR, LINTANG. Kolom lain mengikuti format contoh CSV.</small>
            </label>

            <label class="form-field full">
                <span>Status *</span>
                <select name="status" id="create-status-select" class="form-control" style="width: 100%; padding: 8px; border: 1px solid #dfe6f1; border-radius: 6px;">
                    <option value="publish" selected>Publish</option>
                    <option value="terjadwal">Terjadwal</option>
                    <option value="draft">Draft</option>
                </select>
            </label>
            <div class="form-actions full"   style="grid-column: span 2; display: flex; justify-content: center; gap: 12px; margin-top: 12px; width: 100%;">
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
    $pointRows = $pointsByDataset[$id] ?? [];
    ?>
    <div class="modal" id="modal-view-<?php echo $id; ?>" aria-hidden="true">
        <div class="modal-backdrop" data-modal-close></div>
        <div class="modal-dialog modal-dialog-wide" role="dialog" aria-modal="true" aria-label="Detail Hotspot">
            <div class="modal-header">
                <h3>Detail Data Hotspot</h3>
                <button type="button" class="modal-close" data-modal-close aria-label="Tutup">&times;</button>
            </div>
            <div class="modal-body request-detail">
                <p><strong>Judul:</strong> <?php echo htmlspecialchars((string) ($it["judul"] ?? ""), ENT_QUOTES, "UTF-8"); ?></p>
                <?php if ($filePath !== ""): ?>
                    <?php
                    $fileWeb = BASE_PATH . "/" . ltrim($filePath, '/');
                    ?>
                    <p><strong>File:</strong> <a href="<?php echo htmlspecialchars($fileWeb, ENT_QUOTES, "UTF-8"); ?>" target="_blank" rel="noopener noreferrer">Unduh file</a></p>
                <?php endif; ?>
                <p><strong>Jumlah Titik:</strong> <?php echo count($pointRows); ?></p>

                <?php if (count($pointRows) > 0): ?>
                    <div class="hsp-view-table-wrap" style="max-height: 400px; overflow-y: auto; margin-top: 15px; border: 1px solid #ddd; border-radius: 4px;">
                        <table class="request-table hsp-view-table" style="width: 100%; border-collapse: collapse;">
                            <thead>
                                <tr>
                                    <th>No</th>
                                    <th>Bujur</th>
                                    <th>Lintang</th>
                                    <th>Tingkat Kepercayaan</th>
                                    <th>Kabupaten / Kota</th>
                                    <th>Kecamatan</th>
                                    <th>Satelit</th>
                                    <th>Tanggal</th>
                                    <th>Waktu</th>
                                    <th>Keterangan</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($pointRows as $pr): ?>
                                    <?php $tingkat = normalizeTingkatKepercayaan((string) ($pr["tingkat_kepercayaan"] ?? "")); ?>
                                    <tr>
                                        <td><?php echo (int) ($pr["point_no"] ?? 0); ?></td>
                                        <td><?php echo htmlspecialchars((string) ($pr["bujur"] ?? ""), ENT_QUOTES, "UTF-8"); ?></td>
                                        <td><?php echo htmlspecialchars((string) ($pr["lintang"] ?? ""), ENT_QUOTES, "UTF-8"); ?></td>
                                        <td><span class="hsp-badge" style="background:<?php echo htmlspecialchars(tingkatKepercayaanColor($tingkat), ENT_QUOTES, "UTF-8"); ?>; padding: 2px 6px; border-radius: 4px; color: #fff; font-size: 11px;"><?php echo htmlspecialchars($tingkat, ENT_QUOTES, "UTF-8"); ?></span></td>
                                        <td><?php echo htmlspecialchars((string) ($pr["kabupaten_kota"] ?? ""), ENT_QUOTES, "UTF-8"); ?></td>
                                        <td><?php echo htmlspecialchars((string) ($pr["kecamatan"] ?? ""), ENT_QUOTES, "UTF-8"); ?></td>
                                        <td><?php echo htmlspecialchars((string) ($pr["satelit"] ?? ""), ENT_QUOTES, "UTF-8"); ?></td>
                                        <td><?php echo htmlspecialchars((string) ($pr["tanggal"] ?? ""), ENT_QUOTES, "UTF-8"); ?></td>
                                        <td><?php echo htmlspecialchars((string) ($pr["waktu"] ?? ""), ENT_QUOTES, "UTF-8"); ?></td>
                                        <td><?php echo htmlspecialchars((string) ($pr["keterangan"] ?? ""), ENT_QUOTES, "UTF-8"); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <p style="margin-top: 15px;">Belum ada titik koordinat.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="modal" id="modal-edit-<?php echo $id; ?>" aria-hidden="true">
        <div class="modal-backdrop" data-modal-close></div>
        <div class="modal-dialog" role="dialog" aria-modal="true" aria-label="Edit Hotspot">
            <div class="modal-header">
                <h3>Edit Data Hotspot</h3>
                <button type="button" class="modal-close" data-modal-close aria-label="Tutup">&times;</button>
            </div>
            <form method="post" enctype="multipart/form-data" class="modal-body form-grid hsp-form" action="<?php echo BASE_PATH; ?>/dashboard/hotspot" id="form-edit-hsp-<?php echo $id; ?>">
                <input type="hidden" name="action" value="edit">
                <input type="hidden" name="id" value="<?php echo $id; ?>">
                <label class="form-field full"><span>Judul *</span><input type="text" name="judul" value="<?php echo htmlspecialchars((string) ($it["judul"] ?? ""), ENT_QUOTES, "UTF-8"); ?>" required></label>
                <label class="form-field full"><span>Tanggal *</span><input type="date" name="tanggal" value="<?php echo htmlspecialchars((string) ($it["tanggal"] ?? ""), ENT_QUOTES, "UTF-8"); ?>" required></label>

                <label class="form-field full">
                    <span>Jam *</span>
                    <select name="jam" required class="form-control" style="width: 100%; padding: 8px; border: 1px solid #dfe6f1; border-radius: 6px;">
                        <option value="pagi" <?php echo (($it["jam"] ?? "") === "pagi") ? 'selected' : ''; ?>>Pagi (00:00 - 23:59)</option>
                        <option value="sore" <?php echo (($it["jam"] ?? "") === "sore") ? 'selected' : ''; ?>>Sore (00:00 - 16:00)</option>
                    </select>
                </label>

                <label class="form-field full">
                    <span>File Saat Ini</span>
                    <?php if ($filePath !== ""): ?>
                        <?php
                        $fileWeb = BASE_PATH . "/" . ltrim($filePath, '/');
                        ?>
                        <p class="hsp-current-file"><a href="<?php echo htmlspecialchars($fileWeb, ENT_QUOTES, "UTF-8"); ?>" target="_blank" rel="noopener noreferrer">Unduh file saat ini</a></p>
                    <?php else: ?>
                        <p>Belum ada file.</p>
                    <?php endif; ?>
                </label>
                <label class="form-field full">
                    <span>Upload File Baru (CSV/Excel)</span>
                    <input type="file" name="file" accept=".csv,.xlsx,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet">
                    <small class="form-hint">Kosongkan jika tidak ingin mengganti file.</small>
                </label>

                <label class="form-field full">
                    <span>Status *</span>
                    <select name="status" id="edit-status-select-<?php echo $id; ?>" class="form-control" style="width: 100%; padding: 8px; border: 1px solid #dfe6f1; border-radius: 6px;">
                        <option value="publish" <?php echo (($it["status"] ?? "") === "publish") ? 'selected' : ''; ?>>Publish</option>
                        <option value="terjadwal" <?php echo (($it["status"] ?? "") === "terjadwal") ? 'selected' : ''; ?>>Terjadwal</option>
                        <option value="draft" <?php echo (($it["status"] ?? "") === "draft") ? 'selected' : ''; ?>>Draft</option>
                        <option value="arsip" <?php echo (($it["status"] ?? "") === "arsip") ? 'selected' : ''; ?>>Arsip</option>
                    </select>
                </label>

                <div class="form-actions full"  style="grid-column: span 2; display: flex; justify-content: center; gap: 12px; margin-top: 12px; width: 100%;">
                    <button type="button" class="btn" data-modal-close>Batal</button>
                    <button type="submit" class="btn btn-primary">Simpan</button>
                </div>
                <?php echo csrf_field(); ?>
            </form>
        </div>
    </div>
<?php endforeach; ?>

<script>
window.HOTSPOT_MAP = {
    points: <?php echo json_encode($mapPoints, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>,
    center: [-1.61, 103.61],
    zoom: 8
};
</script>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
<script src="<?php echo BASE_PATH; ?>/assets/js/hotspot.js?v=<?php echo (int) @filemtime(__DIR__ . '/../../public/assets/js/hotspot.js'); ?>"></script>

<script>
document.addEventListener("DOMContentLoaded", function () {
    const filterForm = document.getElementById("hsp-filter-form");
    const searchInput = document.getElementById("hsp-search");
    const tglMulaiInput = document.getElementById("hsp-tgl-mulai");
    const tglSelesaiInput = document.getElementById("hsp-tgl-selesai");
    const statusSelect = document.getElementById("hsp-status-filter");
    const jamSelect = document.getElementById("hsp-jam-filter");
    const resetBtn = document.getElementById("hsp-reset-btn");
    const tbodyEl = document.getElementById("hsp-tbody");
    const paginationEl = document.getElementById("hsp-pagination");
    const tableWrap = document.getElementById("hsp-admin-table");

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
            if (jamSelect) params.set("jam", jamSelect.value);
            params.set("page", String(page));

            if (activeRequestController) {
                activeRequestController.abort();
            }
            activeRequestController = new AbortController();
            applyLoadingState(true);

            try {
                const response = await fetch("<?php echo BASE_PATH; ?>/dashboard/hotspot?" + params.toString(), {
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
                    if (jamSelect && jamSelect.value !== "semua") urlParams.set("jam", jamSelect.value);
                    if (page > 1) urlParams.set("page", String(page));
                    const nextUrl = "<?php echo BASE_PATH; ?>/dashboard/hotspot" + (urlParams.toString() ? "?" + urlParams.toString() : "") + "#hsp-admin-table";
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
                if (jamSelect) jamSelect.value = "semua";
                const clearDateBtn = document.getElementById("hsp-clear-date-btn");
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

    // Bulk Action Controller Logic
    const headerCheck = document.getElementById("hsp-header-check");
    const countText = document.getElementById("hsp-bulk-count-text");
    const bulkResetBtn = document.getElementById("hsp-bulk-reset-btn");
    const bulkForm = document.getElementById("hsp-bulk-form");
    const bulkActionInput = document.getElementById("hsp-bulk-action-input");
    const idsHolder = document.getElementById("hsp-bulk-ids-holder");

    const selectedBulkIds = new Set();
    let allMatchingIds = <?php echo json_encode($allIds); ?>;

    function updateBulkUI() {
        const visibleChecks = Array.from(document.querySelectorAll(".hsp-item-check"));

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
        if (e.target && e.target.classList.contains("hsp-item-check")) {
            const val = String(e.target.value);
            if (e.target.checked) {
                selectedBulkIds.add(val);
            } else {
                selectedBulkIds.delete(val);
            }
            updateBulkUI();
        }
    });

    document.querySelectorAll("#hsp-bulk-bar button[data-action]").forEach(function (itemBtn) {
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
        const wrapEl = document.getElementById("hsp-date-range-wrap");
        const displayEl = document.getElementById("hsp-date-range-display");
        const tglMulaiInput = document.getElementById("hsp-tgl-mulai");
        const tglSelesaiInput = document.getElementById("hsp-tgl-selesai");
        const clearBtn = document.getElementById("hsp-clear-date-btn");
        const popover = document.getElementById("hsp-dp-popover");
        const monthSelect = document.getElementById("hsp-dp-month-select");
        const yearSelect = document.getElementById("hsp-dp-year-select");
        const daysGrid = document.getElementById("hsp-dp-days-grid");
        const prevBtn = document.getElementById("hsp-dp-prev");
        const nextBtn = document.getElementById("hsp-dp-next");
        const todayBtn = document.getElementById("hsp-dp-today");
        const hintEl = document.getElementById("hsp-dp-hint");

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
            if (e.target.closest("#hsp-clear-date-btn")) return;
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
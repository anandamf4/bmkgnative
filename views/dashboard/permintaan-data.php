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

$pageTitle = "Kelola Permintaan Data - Dashboard BMKG";
require_once __DIR__ . '/../../config/koneksi.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/permintaan-data-ticket-security.php';

$uploadDirFs = __DIR__ . "/../../public/assets/uploads/permintaan-data";
$uploadDirWeb = "assets/uploads/permintaan-data";
$maxPdfBytes = 20 * 1024 * 1024;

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

function ensurePermintaanDataTable(mysqli $koneksi): void
{
    $koneksi->query(
        "CREATE TABLE IF NOT EXISTS permintaan_data (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            nama_lengkap VARCHAR(150) NOT NULL,
            email VARCHAR(150) NOT NULL,
            file_ktp VARCHAR(255) NULL DEFAULT NULL,
            no_hp_wa VARCHAR(30) NOT NULL,
            tanggal_permintaan_data DATE NOT NULL,
            kebutuhan_data TEXT NOT NULL,
            kegiatan_pemanfaatan VARCHAR(120) NOT NULL DEFAULT '',
            surat_permohonan VARCHAR(255) NOT NULL DEFAULT '',
            status VARCHAR(20) NOT NULL DEFAULT 'belum selesai',
            instansi VARCHAR(255) NOT NULL DEFAULT '',
            jabatan VARCHAR(150) NOT NULL DEFAULT '',
            alamat TEXT NOT NULL,
            periode_waktu VARCHAR(255) NOT NULL DEFAULT '',
            lokasi_wilayah VARCHAR(255) NOT NULL DEFAULT '',
            cara_pengambilan VARCHAR(50) NOT NULL DEFAULT '',
            nomor_tiket VARCHAR(50) NULL DEFAULT NULL,
            status_permintaan VARCHAR(50) NOT NULL DEFAULT 'Diterima',
            bukti_pembayaran VARCHAR(255) NULL DEFAULT NULL,
            bukti_kuesioner VARCHAR(255) NULL DEFAULT NULL,
            file_instruksi VARCHAR(255) NULL DEFAULT NULL,
            file_data VARCHAR(255) NULL DEFAULT NULL,
            tarif_nol_rupiah TINYINT(1) NOT NULL DEFAULT 0,
            surat_tarif_nol_rupiah VARCHAR(255) NULL DEFAULT NULL,
            surat_pernyataan_nol_rupiah VARCHAR(255) NULL DEFAULT NULL,
            tenggat_hasil_penelitian DATE NULL DEFAULT NULL,
            file_hasil_penelitian VARCHAR(255) NULL DEFAULT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY (nomor_tiket)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $koneksi->query(
        "CREATE TABLE IF NOT EXISTS permintaan_dokumen (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            nama_dokumen VARCHAR(255) NOT NULL,
            deskripsi VARCHAR(255) NOT NULL DEFAULT '',
            file_path VARCHAR(255) NOT NULL,
            tipe_file VARCHAR(20) NOT NULL DEFAULT '',
            ukuran_file VARCHAR(30) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $koneksi->query(
        "CREATE TABLE IF NOT EXISTS permintaan_data_pengaturan (
            id TINYINT UNSIGNED PRIMARY KEY,
            nomor_contact_person VARCHAR(30) NOT NULL DEFAULT ''
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $koneksi->query("INSERT IGNORE INTO permintaan_data_pengaturan (id, nomor_contact_person) VALUES (1, '')");

    // Pastikan kolom baru dan modifikasi kolom lama
    $koneksi->query("ALTER TABLE permintaan_data MODIFY COLUMN kegiatan_pemanfaatan VARCHAR(120) NOT NULL DEFAULT ''");
    $koneksi->query("ALTER TABLE permintaan_data MODIFY COLUMN surat_permohonan VARCHAR(255) NOT NULL DEFAULT ''");

    $cols = [
        'instansi' => "VARCHAR(255) NOT NULL DEFAULT ''",
        'jabatan' => "VARCHAR(150) NOT NULL DEFAULT ''",
        'file_ktp' => "VARCHAR(255) NULL DEFAULT NULL",
        'alamat' => "TEXT NOT NULL",
        'periode_waktu' => "VARCHAR(255) NOT NULL DEFAULT ''",
        'lokasi_wilayah' => "VARCHAR(255) NOT NULL DEFAULT ''",
        'cara_pengambilan' => "VARCHAR(50) NOT NULL DEFAULT ''",
        'nomor_tiket' => "VARCHAR(50) NULL DEFAULT NULL UNIQUE",
        'status_permintaan' => "VARCHAR(50) NOT NULL DEFAULT 'Diterima'",
        'bukti_pembayaran' => "VARCHAR(255) NULL DEFAULT NULL",
        'bukti_kuesioner' => "VARCHAR(255) NULL DEFAULT NULL",
        'file_instruksi' => "VARCHAR(255) NULL DEFAULT NULL",
        'file_data' => "VARCHAR(255) NULL DEFAULT NULL",
        'proposal' => "VARCHAR(255) NULL DEFAULT NULL",
        'tarif_nol_rupiah' => "TINYINT(1) NOT NULL DEFAULT 0",
        'surat_tarif_nol_rupiah' => "VARCHAR(255) NULL DEFAULT NULL",
        'surat_pernyataan_nol_rupiah' => "VARCHAR(255) NULL DEFAULT NULL",
        'tenggat_hasil_penelitian' => "DATE NULL DEFAULT NULL",
        'file_hasil_penelitian' => "VARCHAR(255) NULL DEFAULT NULL"
    ];
    foreach ($cols as $colName => $colDef) {
        if (!array_key_exists($colName, $cols)) {
            continue;
        }
        $check = $koneksi->query("SHOW COLUMNS FROM permintaan_data LIKE '$colName'");
        if ($check instanceof mysqli_result && $check->num_rows === 0) {
            $koneksi->query("ALTER TABLE permintaan_data ADD COLUMN $colName $colDef");
        }
        if ($check instanceof mysqli_result) {
            $check->free();
        }
    }

    $koneksi->query("UPDATE permintaan_data SET status_permintaan = 'Diproses' WHERE status_permintaan = 'Proses'");

    // Generate ticket numbers for old rows if they don't have one
    $oldRows = $koneksi->query("SELECT id, tanggal_permintaan_data FROM permintaan_data WHERE nomor_tiket IS NULL");
    if ($oldRows instanceof mysqli_result) {
        while ($row = $oldRows->fetch_assoc()) {
            $id = $row['id'];
            $ticket = generatePermintaanTicketNumber((string) $row['tanggal_permintaan_data']);
            $stmtUp = $koneksi->prepare("UPDATE permintaan_data SET nomor_tiket = ?, status_permintaan = 'Diterima' WHERE id = ?");
            if ($stmtUp) {
                $stmtUp->bind_param("si", $ticket, $id);
                $stmtUp->execute();
                $stmtUp->close();
            }
        }
        $oldRows->free();
    }
}

function normalizePermintaanStatus(string $value): string
{
    $value = strtolower(cleanText($value));
    if ($value === "selesai") {
        return "selesai";
    }
    return "belum selesai";
}

function formatPermintaanStatusLabel(string $status): string
{
    return normalizePermintaanStatus($status) === "selesai" ? "Selesai" : "Belum Selesai";
}

function formatTanggalIndoPD(string $date): string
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

function statusPermintaanBadgeColor(string $status): string
{
    switch ($status) {
        case "Diterima":
            return "#64748b";
        case "Verifikasi":
            return "#0ea5e9";
        case "Diproses":
        case "Proses":
            return "#2563eb";
        case "Konfirmasi Pembayaran PNBP":
            return "#f97316";
        case "Pengisian Kuesioner":
            return "#a855f7";
        case "Terima Data":
        case "Terima Data & Unggah Hasil":
            return "#0f766e";
        case "Terima Data & Selesai":
        case "Upload Hasil Penelitian & Selesai":
        case "Selesai":
            return "#22c55e";
        default:
            return "#64748b";
    }
}

function normalizePermintaanWorkflowStatus(string $status, bool $isZeroRate): string
{
    if ($status === "Proses") {
        return "Diproses";
    }
    if (!$isZeroRate) {
        return $status;
    }
    if ($status === "Terima Data") {
        return "Terima Data & Unggah Hasil";
    }
    if ($status === "Upload Hasil Penelitian & Selesai" || $status === "Terima Data & Selesai") {
        return "Selesai";
    }
    return $status;
}

function resolvePermintaanKtpFilePath(string $fileName): ?string
{
    $fileName = basename($fileName);
    if (!preg_match('/^ktp-\d{14}-[a-f0-9]{8}\.(pdf|jpg|jpeg|png|webp)$/', $fileName)) {
        return null;
    }
    return __DIR__ . "/../../storage/permintaan-data-ktp/" . $fileName;
}

ensurePermintaanDataTable($koneksi);

if (isset($_GET["download_ktp"])) {
    $ktpId = filter_var($_GET["download_ktp"], FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
    if ($ktpId === false || $ktpId === null) {
        http_response_code(400);
        exit("ID permintaan tidak valid.");
    }

    $stmtKtp = $koneksi->prepare("SELECT file_ktp FROM permintaan_data WHERE id = ? LIMIT 1");
    if (!$stmtKtp) {
        http_response_code(500);
        exit("Gagal menyiapkan pengunduhan KTP.");
    }
    $stmtKtp->bind_param("i", $ktpId);
    if (!$stmtKtp->execute()) {
        $stmtKtp->close();
        http_response_code(500);
        exit("Gagal mengambil data KTP.");
    }
    $ktpResult = $stmtKtp->get_result();
    $ktpRow = $ktpResult instanceof mysqli_result ? $ktpResult->fetch_assoc() : null;
    if ($ktpResult instanceof mysqli_result) {
        $ktpResult->free();
    }
    $stmtKtp->close();

    $ktpPath = is_array($ktpRow) ? resolvePermintaanKtpFilePath((string) ($ktpRow["file_ktp"] ?? "")) : null;
    if ($ktpPath === null || !is_file($ktpPath) || !is_readable($ktpPath)) {
        http_response_code(404);
        exit("File KTP tidak ditemukan.");
    }

    $extension = strtolower(pathinfo($ktpPath, PATHINFO_EXTENSION));
    $contentTypes = [
        "pdf" => "application/pdf",
        "jpg" => "image/jpeg",
        "jpeg" => "image/jpeg",
        "png" => "image/png",
        "webp" => "image/webp",
    ];
    header("Content-Type: " . $contentTypes[$extension]);
    header('Content-Disposition: inline; filename="KTP-' . (int) $ktpId . '.' . $extension . '"');
    header("Content-Length: " . filesize($ktpPath));
    header("X-Content-Type-Options: nosniff");
    header("Cache-Control: private, no-store, max-age=0");
    header("Pragma: no-cache");
    readfile($ktpPath);
    exit;
}

$contactPersonNumber = '';
$contactPersonResult = $koneksi->query("SELECT nomor_contact_person FROM permintaan_data_pengaturan WHERE id = 1 LIMIT 1");
if ($contactPersonResult instanceof mysqli_result) {
    $contactPersonRow = $contactPersonResult->fetch_assoc();
    $contactPersonNumber = (string) ($contactPersonRow['nomor_contact_person'] ?? '');
    $contactPersonResult->free();
}

// Ambil dokumen referensi untuk dashboard & publik
$docsRes = $koneksi->query("SELECT * FROM permintaan_dokumen ORDER BY id DESC");
$documents = [];
if ($docsRes instanceof mysqli_result) {
    while ($r = $docsRes->fetch_assoc()) {
        $documents[] = $r;
    }
    $docsRes->free();
}

// Filter + pagination + export (Diposisikan di atas agar Export handler bekerja)
$filterSearch = cleanText((string) ($_GET["q"] ?? ""));
$filterTglMulai = cleanText((string) ($_GET["tgl_mulai"] ?? ""));
$filterTglSelesai = cleanText((string) ($_GET["tgl_selesai"] ?? ""));
$filterStatusPermintaan = cleanText((string) ($_GET["status_permintaan"] ?? "semua"));
$openRequestId = filter_var($_GET["open_id"] ?? null, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
$page = max(1, (int) ($_GET["page"] ?? 1));
$perPage = 15;

$allowedStatusFilter = ['Diterima', 'Verifikasi', 'Diproses', 'Konfirmasi Pembayaran PNBP', 'Pengisian Kuesioner', 'Terima Data & Unggah Hasil', 'Terima Data & Selesai', 'Selesai'];

$where = "1=1";
$bindTypes = "";
$bindValues = [];
if ($filterTglMulai !== "" && preg_match("/^\d{4}-\d{2}-\d{2}$/", $filterTglMulai)) {
    $where .= " AND tanggal_permintaan_data >= ?";
    $bindTypes .= "s";
    $bindValues[] = $filterTglMulai;
}
if ($filterTglSelesai !== "" && preg_match("/^\d{4}-\d{2}-\d{2}$/", $filterTglSelesai)) {
    $where .= " AND tanggal_permintaan_data <= ?";
    $bindTypes .= "s";
    $bindValues[] = $filterTglSelesai;
}
if (in_array($filterStatusPermintaan, $allowedStatusFilter, true)) {
    if ($filterStatusPermintaan === "Terima Data & Unggah Hasil") {
        $where .= " AND status_permintaan IN (?, ?)";
        $bindTypes .= "ss";
        $bindValues[] = $filterStatusPermintaan;
        $bindValues[] = "Terima Data";
    } elseif ($filterStatusPermintaan === "Selesai") {
        $where .= " AND status_permintaan IN (?, ?, ?)";
        $bindTypes .= "sss";
        $bindValues[] = $filterStatusPermintaan;
        $bindValues[] = "Upload Hasil Penelitian & Selesai";
        $bindValues[] = "Terima Data & Selesai";
    } else {
        $where .= " AND status_permintaan = ?";
        $bindTypes .= "s";
        $bindValues[] = $filterStatusPermintaan;
    }
}
if ($filterSearch !== "") {
    $where .= " AND (nama_lengkap LIKE ? OR email LIKE ? OR no_hp_wa LIKE ? OR instansi LIKE ? OR jabatan LIKE ? OR nomor_tiket LIKE ?)";
    $bindTypes .= "ssssss";
    $like = "%" . $filterSearch . "%";
    $bindValues[] = $like;
    $bindValues[] = $like;
    $bindValues[] = $like;
    $bindValues[] = $like;
    $bindValues[] = $like;
    $bindValues[] = $like;
}
if ($openRequestId !== false && $openRequestId !== null) {
    $where .= " AND id = ?";
    $bindTypes .= "i";
    $bindValues[] = $openRequestId;
}

// Handlers POST
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!verify_csrf_token()) {
        $_SESSION["flash_message"] = "Terjadi kesalahan, silakan coba lagi.";
        $_SESSION["flash_type"] = "error";
        header("Location: " . BASE_PATH . "/dashboard/permintaan-data");
        exit;
    }

    $action = (string) ($_POST["action"] ?? "edit");
    $id = (int) ($_POST["id"] ?? 0);

    if ($action === "save_contact_person") {
        $contactPersonNumber = cleanText((string) ($_POST["nomor_contact_person"] ?? ""));
        $digitsOnly = preg_replace('/\D/', '', $contactPersonNumber);
        $validNumber = $contactPersonNumber === ''
            || (preg_match('/^[0-9+().\-\s]+$/', $contactPersonNumber)
                && is_string($digitsOnly)
                && strlen($digitsOnly) >= 6
                && strlen($digitsOnly) <= 20
                && strlen($contactPersonNumber) <= 30);

        if (!$validNumber) {
            $_SESSION["flash_message"] = "Nomor contact person harus berisi 6–20 angka dan hanya boleh menggunakan spasi, tanda +, tanda kurung, titik, atau tanda hubung.";
            $_SESSION["flash_type"] = "error";
        } else {
            $stmtContact = $koneksi->prepare(
                "INSERT INTO permintaan_data_pengaturan (id, nomor_contact_person) VALUES (1, ?)
                 ON DUPLICATE KEY UPDATE nomor_contact_person = VALUES(nomor_contact_person)"
            );
            if ($stmtContact) {
                $stmtContact->bind_param("s", $contactPersonNumber);
                $contactSaved = $stmtContact->execute();
                $stmtContact->close();
                $_SESSION["flash_message"] = $contactSaved
                    ? "Nomor contact person berhasil diperbarui."
                    : "Gagal menyimpan nomor contact person.";
                $_SESSION["flash_type"] = $contactSaved ? "success" : "error";
            } else {
                $_SESSION["flash_message"] = "Gagal menyiapkan penyimpanan nomor contact person.";
                $_SESSION["flash_type"] = "error";
            }
        }
        header("Location: " . BASE_PATH . "/dashboard/permintaan-data");
        exit;
    }

    if ($action === "add_document") {
        $namaDokumen = cleanText((string) ($_POST["nama_dokumen"] ?? ""));
        $deskripsi = cleanText((string) ($_POST["deskripsi"] ?? ""));

        $errors = [];
        if ($namaDokumen === "") $errors[] = "Nama dokumen wajib diisi.";

        $filePath = "";
        $tipeFile = "";
        $ukuranStr = "";

        $hasFile = isset($_FILES["dokumen_file"]) && is_array($_FILES["dokumen_file"]) && (($_FILES["dokumen_file"]["error"] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE);
        if (!$hasFile) {
            $errors[] = "File dokumen wajib diunggah.";
        } else {
            if ($_FILES["dokumen_file"]["error"] !== UPLOAD_ERR_OK) {
                $errors[] = "Gagal mengunggah file. Error code: " . $_FILES["dokumen_file"]["error"];
            } else {
                $tmpPath = $_FILES["dokumen_file"]["tmp_name"];
                $origName = $_FILES["dokumen_file"]["name"];
                $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
                $sizeBytes = $_FILES["dokumen_file"]["size"];

                if ($sizeBytes > 1024 * 1024) {
                    $ukuranStr = round($sizeBytes / (1024 * 1024), 1) . " MB";
                } else {
                    $ukuranStr = round($sizeBytes / 1024, 0) . " KB";
                }

                $tipeFile = strtoupper($ext);
                $uploadDirDocs = __DIR__ . "/../../public/assets/uploads/dokumen-permintaan";
                if (!is_dir($uploadDirDocs)) {
                    @mkdir($uploadDirDocs, 0775, true);
                }

                $newFileName = "doc-" . date("YmdHis") . "-" . bin2hex(random_bytes(4)) . "." . $ext;
                $targetFs = $uploadDirDocs . "/" . $newFileName;

                if (@move_uploaded_file($tmpPath, $targetFs)) {
                    $filePath = "assets/uploads/dokumen-permintaan/" . $newFileName;
                } else {
                    $errors[] = "Gagal menyimpan berkas ke server.";
                }
            }
        }

        if (count($errors) > 0) {
            $_SESSION["flash_message"] = implode(" ", $errors);
            $_SESSION["flash_type"] = "error";
        } else {
            $stmt = $koneksi->prepare("INSERT INTO permintaan_dokumen (nama_dokumen, deskripsi, file_path, tipe_file, ukuran_file) VALUES (?, ?, ?, ?, ?)");
            if ($stmt) {
                $stmt->bind_param("sssss", $namaDokumen, $deskripsi, $filePath, $tipeFile, $ukuranStr);
                $ok = $stmt->execute();
                $stmt->close();
                $_SESSION["flash_message"] = $ok ? "Dokumen berhasil ditambahkan." : "Gagal menyimpan data dokumen.";
                $_SESSION["flash_type"] = $ok ? "success" : "error";
            }
        }
        header("Location: " . BASE_PATH . "/dashboard/permintaan-data");
        exit;
    }

    if ($action === "delete_document") {
        $docId = (int) ($_POST["doc_id"] ?? 0);
        $stmtGet = $koneksi->prepare("SELECT file_path FROM permintaan_dokumen WHERE id = ? LIMIT 1");
        if ($stmtGet) {
            $stmtGet->bind_param("i", $docId);
            $stmtGet->execute();
            $res = $stmtGet->get_result();
            $row = $res ? $res->fetch_assoc() : null;
            if ($res) $res->free();
            $stmtGet->close();

            if ($row) {
                $path = __DIR__ . "/../../public/" . ltrim($row["file_path"], "/");
                if (is_file($path)) @unlink($path);

                $stmtDel = $koneksi->prepare("DELETE FROM permintaan_dokumen WHERE id = ?");
                if ($stmtDel) {
                    $stmtDel->bind_param("i", $docId);
                    $ok = $stmtDel->execute();
                    $stmtDel->close();
                    $_SESSION["flash_message"] = $ok ? "Dokumen berhasil dihapus." : "Gagal menghapus dokumen.";
                    $_SESSION["flash_type"] = $ok ? "success" : "error";
                }
            }
        }
        header("Location: " . BASE_PATH . "/dashboard/permintaan-data");
        exit;
    }

    // Proteksi Hapus: Hanya untuk role admin
    if ($action === "delete") {
        if ($_SESSION['role'] !== 'admin') {
            $_SESSION["flash_message"] = "Akses ditolak: Hanya role admin yang diizinkan menghapus permintaan.";
            $_SESSION["flash_type"] = "error";
            header("Location: " . BASE_PATH . "/dashboard/permintaan-data");
            exit;
        }

        $stmtGet = $koneksi->prepare("SELECT surat_permohonan, file_ktp FROM permintaan_data WHERE id = ? LIMIT 1");
        if ($stmtGet) {
            $stmtGet->bind_param("i", $id);
            $stmtGet->execute();
            $result = $stmtGet->get_result();
            $row = ($result instanceof mysqli_result) ? $result->fetch_assoc() : null;
            if ($result instanceof mysqli_result) $result->free();
            $stmtGet->close();

            $stmtDel = $koneksi->prepare("DELETE FROM permintaan_data WHERE id = ?");
            if ($stmtDel) {
                $stmtDel->bind_param("i", $id);
                $ok = $stmtDel->execute();
                $stmtDel->close();
                if ($ok) {
                    logActivity($koneksi, "Menghapus data permintaan", "Permintaan Data", "Menghapus data permintaan ID " . $id);
                    $filePath = __DIR__ . "/../../public/" . ltrim((string) ($row["surat_permohonan"] ?? ""), "/");
                    if (is_file($filePath)) @unlink($filePath);
                    $ktpPath = resolvePermintaanKtpFilePath((string) ($row["file_ktp"] ?? ""));
                    if ($ktpPath !== null && is_file($ktpPath)) unlink($ktpPath);
                    $_SESSION["flash_message"] = "Data berhasil dihapus.";
                    $_SESSION["flash_type"] = "success";
                } else {
                    $_SESSION["flash_message"] = "Gagal menghapus data.";
                    $_SESSION["flash_type"] = "error";
                }
            }
        }
        header("Location: " . BASE_PATH . "/dashboard/permintaan-data");
        exit;
    }

    // Bulk Hapus: Hanya admin
    if ($action === "bulk_delete") {
        if ($_SESSION["role"] !== "admin") {
            $_SESSION["flash_message"] = "Anda tidak memiliki akses untuk menghapus data.";
            $_SESSION["flash_type"] = "error";
            header("Location: " . BASE_PATH . "/dashboard/permintaan-data");
            exit;
        }
        $rawIds = $_POST["ids"] ?? [];
        if (is_array($rawIds) && count($rawIds) > 0) {
            $cleanIds = array_map("intval", $rawIds);
            $cleanIds = array_values(array_filter($cleanIds, function ($v) { return $v > 0; }));
            if (count($cleanIds) > 0) {
                $placeholders = implode(",", array_fill(0, count($cleanIds), "?"));
                $types = str_repeat("i", count($cleanIds));
                $stmtSel = $koneksi->prepare("SELECT surat_permohonan, file_ktp FROM permintaan_data WHERE id IN ($placeholders)");
                if ($stmtSel) {
                    $stmtSel->bind_param($types, ...$cleanIds);
                    $stmtSel->execute();
                    $resFile = $stmtSel->get_result();
                    if ($resFile instanceof mysqli_result) {
                        while ($rowFile = $resFile->fetch_assoc()) {
                            $fp = (string) ($rowFile["surat_permohonan"] ?? "");
                            if ($fp !== "") {
                                $fs = __DIR__ . "/../../public/" . ltrim($fp, "/");
                                if (is_file($fs)) @unlink($fs);
                            }
                            $ktpPath = resolvePermintaanKtpFilePath((string) ($rowFile["file_ktp"] ?? ""));
                            if ($ktpPath !== null && is_file($ktpPath)) unlink($ktpPath);
                        }
                        $resFile->free();
                    }
                    $stmtSel->close();
                }
                $stmtDel = $koneksi->prepare("DELETE FROM permintaan_data WHERE id IN ($placeholders)");
                $ok = false;
                if ($stmtDel) {
                    $stmtDel->bind_param($types, ...$cleanIds);
                    $ok = $stmtDel->execute();
                    $stmtDel->close();
                }
                $_SESSION["flash_message"] = $ok ? count($cleanIds) . " data permintaan berhasil dihapus." : "Gagal menghapus data.";
                $_SESSION["flash_type"] = $ok ? "success" : "error";
            }
        }
        header("Location: " . BASE_PATH . "/dashboard/permintaan-data");
        exit;
    }

    if ($action === "delete_uploaded_evidence") {
        if (($_SESSION["role"] ?? "") !== "admin") {
            $_SESSION["flash_message"] = "Akses ditolak: hanya admin yang dapat menghapus bukti unggahan.";
            $_SESSION["flash_type"] = "error";
            header("Location: " . BASE_PATH . "/dashboard/permintaan-data");
            exit;
        }

        $evidenceFields = [
            "bukti_pembayaran" => ["label" => "Bukti Pembayaran PNBP", "directory" => "bukti-pembayaran"],
            "bukti_kuesioner" => ["label" => "Bukti Kuesioner", "directory" => "bukti-kuesioner"],
            "file_hasil_penelitian" => ["label" => "Hasil Penelitian", "directory" => "hasil-penelitian"],
        ];
        $evidenceField = (string) ($_POST["evidence_field"] ?? "");
        $evidence = $evidenceFields[$evidenceField] ?? null;
        $evidenceRow = null;

        if ($id < 1 || $evidence === null) {
            $_SESSION["flash_message"] = "Jenis bukti unggahan tidak valid.";
            $_SESSION["flash_type"] = "error";
            header("Location: " . BASE_PATH . "/dashboard/permintaan-data");
            exit;
        }

        $stmtEvidence = $koneksi->prepare("SELECT nomor_tiket, tarif_nol_rupiah, status_permintaan, `$evidenceField` AS evidence_path FROM permintaan_data WHERE id = ? LIMIT 1");
        if ($stmtEvidence) {
            $stmtEvidence->bind_param("i", $id);
            $stmtEvidence->execute();
            $resultEvidence = $stmtEvidence->get_result();
            $evidenceRow = $resultEvidence instanceof mysqli_result ? $resultEvidence->fetch_assoc() : null;
            if ($resultEvidence instanceof mysqli_result) $resultEvidence->free();
            $stmtEvidence->close();
        }

        $storedEvidencePath = trim((string) ($evidenceRow["evidence_path"] ?? ""));
        if (!$evidenceRow || $storedEvidencePath === "") {
            $_SESSION["flash_message"] = $evidenceRow ? "Bukti tersebut sudah tidak tersedia." : "Data permintaan tidak ditemukan.";
            $_SESSION["flash_type"] = "error";
            header("Location: " . BASE_PATH . "/dashboard/permintaan-data");
            exit;
        }

        $isZeroRateEvidence = (int) ($evidenceRow["tarif_nol_rupiah"] ?? 0) === 1;
        if (($evidenceField === "bukti_pembayaran" && $isZeroRateEvidence)
            || ($evidenceField === "file_hasil_penelitian" && !$isZeroRateEvidence)) {
            $_SESSION["flash_message"] = "Jenis bukti tersebut tidak berlaku untuk permintaan ini.";
            $_SESSION["flash_type"] = "error";
            header("Location: " . BASE_PATH . "/dashboard/permintaan-data");
            exit;
        }
        $currentEvidenceStatus = (string) ($evidenceRow["status_permintaan"] ?? "");
        $nextEvidenceStatus = "";
        if ($evidenceField === "file_hasil_penelitian" && $isZeroRateEvidence
            && in_array($currentEvidenceStatus, ["Selesai", "Upload Hasil Penelitian & Selesai", "Terima Data & Selesai"], true)) {
            $nextEvidenceStatus = "Terima Data & Unggah Hasil";
        } elseif ($evidenceField === "bukti_kuesioner" && $isZeroRateEvidence
            && in_array($currentEvidenceStatus, ["Terima Data & Unggah Hasil", "Terima Data", "Selesai", "Upload Hasil Penelitian & Selesai", "Terima Data & Selesai"], true)) {
            $nextEvidenceStatus = "Pengisian Kuesioner";
        } elseif ($evidenceField === "bukti_pembayaran" && !$isZeroRateEvidence
            && !in_array($currentEvidenceStatus, ["Diterima", "Verifikasi", "Diproses", "Proses", "Konfirmasi Pembayaran PNBP"], true)) {
            $nextEvidenceStatus = "Konfirmasi Pembayaran PNBP";
        }

        $statusUpdate = $nextEvidenceStatus !== ""
            ? ", status_permintaan = ?, status = 'belum selesai'"
            : "";
        $stmtClearEvidence = $koneksi->prepare("UPDATE permintaan_data SET `$evidenceField` = NULL" . $statusUpdate . " WHERE id = ?");
        $clearSucceeded = false;
        if ($stmtClearEvidence) {
            if ($nextEvidenceStatus !== "") {
                $stmtClearEvidence->bind_param("si", $nextEvidenceStatus, $id);
            } else {
                $stmtClearEvidence->bind_param("i", $id);
            }
            $clearSucceeded = $stmtClearEvidence->execute() && $stmtClearEvidence->affected_rows === 1;
            $stmtClearEvidence->close();
        }

        if (!$clearSucceeded) {
            $_SESSION["flash_message"] = "Gagal menghapus bukti dari data permintaan.";
            $_SESSION["flash_type"] = "error";
            header("Location: " . BASE_PATH . "/dashboard/permintaan-data");
            exit;
        }

        $expectedPrefix = "assets/uploads/" . $evidence["directory"] . "/";
        $expectedDirectory = realpath(__DIR__ . "/../../public/assets/uploads/" . $evidence["directory"]);
        $fileName = basename($storedEvidencePath);
        $storedPathMatchesDirectory = str_starts_with($storedEvidencePath, $expectedPrefix)
            && $fileName !== ""
            && $fileName === substr($storedEvidencePath, strlen($expectedPrefix));
        $fileWasRemoved = false;
        if ($storedPathMatchesDirectory && $expectedDirectory !== false) {
            $candidatePath = $expectedDirectory . DIRECTORY_SEPARATOR . $fileName;
            $filePath = realpath($candidatePath);
            if ($filePath === false) {
                $fileWasRemoved = !file_exists($candidatePath) && !is_link($candidatePath);
            } elseif (str_starts_with($filePath, $expectedDirectory . DIRECTORY_SEPARATOR) && is_file($filePath)) {
                $fileWasRemoved = unlink($filePath);
            }
        }

        logActivity($koneksi, "Menghapus bukti unggahan permintaan", "Permintaan Data", "Menghapus " . $evidence["label"] . " untuk permintaan ID " . $id);
        $_SESSION["flash_message"] = $fileWasRemoved
            ? $evidence["label"] . " berhasil dihapus."
            : $evidence["label"] . " telah dilepas dari permintaan, tetapi berkasnya gagal dihapus dari penyimpanan.";
        $_SESSION["flash_type"] = $fileWasRemoved ? "success" : "error";
        header("Location: " . BASE_PATH . "/dashboard/permintaan-data");
        exit;
    }

    // Aksi Update Status Langsung (Khusus Admin)
    if ($action === "update_status") {
        if ($_SESSION['role'] !== 'admin') {
            $_SESSION["flash_message"] = "Akses ditolak: Hanya admin yang dapat mengubah status secara langsung.";
            $_SESSION["flash_type"] = "error";
            header("Location: " . BASE_PATH . "/dashboard/permintaan-data");
            exit;
        }
        $newStatus = cleanText((string) ($_POST["status_permintaan"] ?? ""));
        $stmtStatusCheck = $koneksi->prepare("SELECT tarif_nol_rupiah, file_data, tenggat_hasil_penelitian, bukti_kuesioner, file_hasil_penelitian FROM permintaan_data WHERE id = ? LIMIT 1");
        $statusRecord = null;
        if ($stmtStatusCheck) {
            $stmtStatusCheck->bind_param("i", $id);
            $stmtStatusCheck->execute();
            $statusResult = $stmtStatusCheck->get_result();
            $statusRecord = $statusResult ? $statusResult->fetch_assoc() : null;
            if ($statusResult) $statusResult->free();
            $stmtStatusCheck->close();
        }
        $isZeroRateStatus = (int) ($statusRecord["tarif_nol_rupiah"] ?? 0) === 1;
        $allowedStatuses = $isZeroRateStatus
            ? ['Diterima', 'Verifikasi', 'Diproses', 'Pengisian Kuesioner', 'Terima Data & Unggah Hasil', 'Selesai']
            : ['Diterima', 'Verifikasi', 'Diproses', 'Konfirmasi Pembayaran PNBP', 'Pengisian Kuesioner', 'Selesai'];
        $requiresDataPackage = $isZeroRateStatus && in_array($newStatus, ['Pengisian Kuesioner', 'Terima Data & Unggah Hasil', 'Selesai'], true);
        $requiresQuestionnaire = $isZeroRateStatus && in_array($newStatus, ['Terima Data & Unggah Hasil', 'Selesai'], true);
        $requiresResearch = $isZeroRateStatus && $newStatus === 'Selesai';
        $missingRequiredFiles = $requiresDataPackage && (trim((string) ($statusRecord["file_data"] ?? "")) === "" || trim((string) ($statusRecord["tenggat_hasil_penelitian"] ?? "")) === "")
            || $requiresQuestionnaire && trim((string) ($statusRecord["bukti_kuesioner"] ?? "")) === ""
            || $requiresResearch && trim((string) ($statusRecord["file_hasil_penelitian"] ?? "")) === "";
        if (!$statusRecord || !in_array($newStatus, $allowedStatuses, true) || $missingRequiredFiles) {
            $_SESSION["flash_message"] = $missingRequiredFiles
                ? "Status tidak dapat diubah karena berkas data, tenggat, bukti kuesioner, atau hasil penelitian yang diwajibkan belum tersedia."
                : "Status tidak valid.";
            $_SESSION["flash_type"] = "error";
            header("Location: " . BASE_PATH . "/dashboard/permintaan-data");
            exit;
        }
        if ($isZeroRateStatus && $newStatus === 'Selesai') {
            $stmtUs = $koneksi->prepare("UPDATE permintaan_data SET status_permintaan = ?, status = 'selesai' WHERE id = ?");
        } else {
            $stmtUs = $koneksi->prepare("UPDATE permintaan_data SET status_permintaan = ? WHERE id = ?");
        }
        if (!$stmtUs) {
            $_SESSION["flash_message"] = "Status tidak valid.";
            $_SESSION["flash_type"] = "error";
            header("Location: " . BASE_PATH . "/dashboard/permintaan-data");
            exit;
        }
        $stmtUs->bind_param("si", $newStatus, $id);
        $ok = $stmtUs->execute();
        $stmtUs->close();
        if ($ok) {
            logActivity($koneksi, "Memperbarui status permintaan", "Permintaan Data", "Status permintaan ID " . $id . " diubah menjadi '" . $newStatus . "'");
        }
        $_SESSION["flash_message"] = $ok ? "Status permintaan berhasil diubah menjadi '$newStatus'." : "Gagal mengubah status.";
        $_SESSION["flash_type"] = $ok ? "success" : "error";
        header("Location: " . BASE_PATH . "/dashboard/permintaan-data");
        exit;
    }

    // Aksi Edit (Admin & TU) - State Machine Alur Bertahap
    // Ambil status saat ini
    $currentStatus = "Diterima";
    $caraPengambilanSaatIni = "";
    $isZeroRateSaatIni = false;
    $stmtCur = $koneksi->prepare("SELECT status_permintaan, cara_pengambilan, tarif_nol_rupiah FROM permintaan_data WHERE id = ? LIMIT 1");
    if ($stmtCur) {
        $stmtCur->bind_param("i", $id);
        $stmtCur->execute();
        $resCur = $stmtCur->get_result();
        $rowCur = $resCur ? $resCur->fetch_assoc() : null;
        if ($rowCur) {
            $currentStatus = (string) ($rowCur["status_permintaan"] ?? "Diterima");
            $caraPengambilanSaatIni = (string) ($rowCur["cara_pengambilan"] ?? "");
            $isZeroRateSaatIni = (int) ($rowCur["tarif_nol_rupiah"] ?? 0) === 1;
        }
        $stmtCur->close();
    }

    $errors = [];
    $ok = false;

    if ($currentStatus === "Diterima") {
        $stmt = $koneksi->prepare("UPDATE permintaan_data SET status_permintaan = 'Verifikasi' WHERE id = ?");
        if ($stmt) {
            $stmt->bind_param("i", $id);
            $ok = $stmt->execute();
            $stmt->close();
        }
    } elseif ($currentStatus === "Verifikasi") {
        $stmt = $koneksi->prepare("UPDATE permintaan_data SET status_permintaan = 'Diproses' WHERE id = ?");
        if ($stmt) {
            $stmt->bind_param("i", $id);
            $ok = $stmt->execute();
            $stmt->close();
        }
    } elseif ($currentStatus === "Diproses" || $currentStatus === "Proses") {
        if ($isZeroRateSaatIni) {
            $deadline = cleanText((string) ($_POST["tenggat_hasil_penelitian"] ?? ""));
            $deadlineParts = explode("-", $deadline);
            $validDeadline = preg_match('/^\d{4}-\d{2}-\d{2}$/', $deadline) === 1
                && count($deadlineParts) === 3
                && checkdate((int) $deadlineParts[1], (int) $deadlineParts[2], (int) $deadlineParts[0])
                && $deadline >= date("Y-m-d");
            if (!$validDeadline) {
                $errors[] = "Tanggal tenggat wajib diisi dengan tanggal hari ini atau tanggal mendatang berdasarkan Surat Pernyataan.";
            }

            $fileDataPath = "";
            $hasFile = isset($_FILES["file_data"]) && is_array($_FILES["file_data"]) && ($_FILES["file_data"]["error"] !== UPLOAD_ERR_NO_FILE);
            if (!$hasFile) {
                $errors[] = "Berkas data yang akan diserahkan wajib diunggah.";
            } elseif ($_FILES["file_data"]["error"] !== UPLOAD_ERR_OK) {
                $errors[] = "Gagal mengunggah berkas data. Kode error: " . $_FILES["file_data"]["error"];
            } else {
                $tmpPath = $_FILES["file_data"]["tmp_name"];
                $origName = $_FILES["file_data"]["name"];
                $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
                $allowed = ["pdf", "jpg", "jpeg", "png", "xls", "xlsx", "doc", "docx", "zip", "rar", "csv", "txt"];
                if (!in_array($ext, $allowed, true)) {
                    $errors[] = "Format berkas data tidak diperbolehkan.";
                } else {
                    $newFileName = "data-" . date("YmdHis") . "-" . bin2hex(random_bytes(4)) . "." . $ext;
                    $uploadDir = __DIR__ . "/../../public/assets/uploads/file-data";
                    if (!is_dir($uploadDir)) {
                        @mkdir($uploadDir, 0775, true);
                    }
                    $targetFs = $uploadDir . "/" . $newFileName;
                    if (@move_uploaded_file($tmpPath, $targetFs)) {
                        $fileDataPath = "assets/uploads/file-data/" . $newFileName;
                    } else {
                        $errors[] = "Gagal menyimpan berkas data di server.";
                    }
                }
            }

            if (count($errors) === 0) {
                $stmt = $koneksi->prepare("UPDATE permintaan_data SET status_permintaan = 'Pengisian Kuesioner', file_data = ?, tenggat_hasil_penelitian = ? WHERE id = ?");
                if ($stmt) {
                    $stmt->bind_param("ssi", $fileDataPath, $deadline, $id);
                    $ok = $stmt->execute();
                    $stmt->close();
                }
            }
            if (!$ok && $fileDataPath !== "") {
                $savedDataFile = __DIR__ . "/../../public/" . ltrim($fileDataPath, "/");
                if (is_file($savedDataFile)) {
                    unlink($savedDataFile);
                }
            }
        } else {
            $fileInstruksiPath = "";
            $hasFile = isset($_FILES["file_instruksi"]) && is_array($_FILES["file_instruksi"]) && ($_FILES["file_instruksi"]["error"] !== UPLOAD_ERR_NO_FILE);
            if (!$hasFile) {
                $errors[] = "File gambar instruksi wajib diunggah.";
            } else {
                if ($_FILES["file_instruksi"]["error"] !== UPLOAD_ERR_OK) {
                    $errors[] = "Gagal mengunggah file. Kode error: " . $_FILES["file_instruksi"]["error"];
                } else {
                    $tmpPath = $_FILES["file_instruksi"]["tmp_name"];
                    $origName = $_FILES["file_instruksi"]["name"];
                    $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
                    $allowed = ["jpg", "jpeg", "png"];
                    if (!in_array($ext, $allowed, true)) {
                        $errors[] = "File harus berupa Gambar (JPG/PNG).";
                    } else {
                        $newFileName = "instruksi-" . date("YmdHis") . "-" . bin2hex(random_bytes(4)) . "." . $ext;
                        $uploadDir = __DIR__ . "/../../public/assets/uploads/instruksi";
                        if (!is_dir($uploadDir)) {
                            @mkdir($uploadDir, 0775, true);
                        }
                        $targetFs = $uploadDir . "/" . $newFileName;
                        if (@move_uploaded_file($tmpPath, $targetFs)) {
                            $fileInstruksiPath = "assets/uploads/instruksi/" . $newFileName;
                        } else {
                            $errors[] = "Gagal menyimpan berkas di server.";
                        }
                    }
                }
            }

            if (count($errors) === 0) {
                $stmt = $koneksi->prepare("UPDATE permintaan_data SET status_permintaan = 'Konfirmasi Pembayaran PNBP', file_instruksi = ? WHERE id = ?");
                if ($stmt) {
                    $stmt->bind_param("si", $fileInstruksiPath, $id);
                    $ok = $stmt->execute();
                    $stmt->close();
                }
            }
        }
    } elseif ($currentStatus === "Konfirmasi Pembayaran PNBP") {
        if ($caraPengambilanSaatIni === "Mengambil Langsung") {
            $stmt = $koneksi->prepare("UPDATE permintaan_data SET status_permintaan = 'Pengisian Kuesioner' WHERE id = ?");
            if ($stmt) {
                $stmt->bind_param("i", $id);
                $ok = $stmt->execute();
                $stmt->close();
            }
        } else {
            $fileDataPath = "";
            $hasFile = isset($_FILES["file_data"]) && is_array($_FILES["file_data"]) && ($_FILES["file_data"]["error"] !== UPLOAD_ERR_NO_FILE);
            if (!$hasFile) {
                $errors[] = "File data yang diminta wajib diunggah.";
            } else {
                if ($_FILES["file_data"]["error"] !== UPLOAD_ERR_OK) {
                    $errors[] = "Gagal mengunggah file. Kode error: " . $_FILES["file_data"]["error"];
                } else {
                    $tmpPath = $_FILES["file_data"]["tmp_name"];
                    $origName = $_FILES["file_data"]["name"];
                    $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
                    $allowed = ["pdf", "jpg", "jpeg", "png", "xls", "xlsx", "doc", "docx", "zip", "rar", "csv", "txt"];
                    if (!in_array($ext, $allowed, true)) {
                        $errors[] = "Format file tidak diperbolehkan.";
                    } else {
                        $newFileName = "data-" . date("YmdHis") . "-" . bin2hex(random_bytes(4)) . "." . $ext;
                        $uploadDir = __DIR__ . "/../../public/assets/uploads/file-data";
                        if (!is_dir($uploadDir)) {
                            @mkdir($uploadDir, 0775, true);
                        }
                        $targetFs = $uploadDir . "/" . $newFileName;
                        if (@move_uploaded_file($tmpPath, $targetFs)) {
                            $fileDataPath = "assets/uploads/file-data/" . $newFileName;
                        } else {
                            $errors[] = "Gagal menyimpan berkas di server.";
                        }
                    }
                }
            }

            if (count($errors) === 0) {
                $stmt = $koneksi->prepare("UPDATE permintaan_data SET status_permintaan = 'Pengisian Kuesioner', file_data = ? WHERE id = ?");
                if ($stmt) {
                    $stmt->bind_param("si", $fileDataPath, $id);
                    $ok = $stmt->execute();
                    $stmt->close();
                }
            }
        }
    } else {
        $errors[] = "Tidak ada aksi perubahan yang dapat dilakukan untuk status saat ini.";
    }

    if (count($errors) > 0) {
        $_SESSION["flash_message"] = implode(" ", $errors);
        $_SESSION["flash_type"] = "error";
    } else {
        $_SESSION["flash_message"] = $ok ? "Status permintaan data berhasil diperbarui." : "Gagal memperbarui status.";
        $_SESSION["flash_type"] = $ok ? "success" : "error";
    }
    header("Location: " . BASE_PATH . "/dashboard/permintaan-data");
    exit;
}

// Handler Export
if (isset($_GET["export"]) && (int) $_GET["export"] === 1) {
    $sqlExport = "SELECT nama_lengkap, email, file_ktp, no_hp_wa, tanggal_permintaan_data, kebutuhan_data, surat_permohonan, status, status_permintaan, instansi, jabatan, alamat, periode_waktu, lokasi_wilayah, cara_pengambilan FROM permintaan_data WHERE $where ORDER BY id DESC";
    $stmtExport = $koneksi->prepare($sqlExport);
    if ($stmtExport) {
        if ($bindTypes !== "") {
            $stmtExport->bind_param($bindTypes, ...$bindValues);
        }
        $stmtExport->execute();
        $result = $stmtExport->get_result();

        header("Content-Type: application/vnd.ms-excel; charset=utf-8");
        header("Content-Disposition: attachment; filename=permintaan-data-" . date("Ymd-His") . ".csv");

        $out = fopen("php://output", "w");
        fputcsv($out, [
            "No",
            "Nama",
            "Nama Instansi/Perusahaan",
            "Status/Jabatan",
            "Alamat",
            "No. Handphone",
            "Email",
            "Upload Kartu Tanda Penduduk (KTP)",
            "Rincian Informasi/Jasa yang Diperlukan",
            "Periode/Tanggal/Jam",
            "Lokasi/Wilayah",
            "Cara Pengambilan Informasi",
            "Tanggal Pengajuan",
            "Status Permintaan",
            "Status",
            "Surat Permohonan"
        ]);
        $no = 1;
        if ($result instanceof mysqli_result) {
            while ($row = $result->fetch_assoc()) {
                fputcsv($out, [
                    $no++,
                    $row["nama_lengkap"] ?? "",
                    $row["instansi"] ?? "",
                    $row["jabatan"] ?? "",
                    $row["alamat"] ?? "",
                    $row["no_hp_wa"] ?? "",
                    $row["email"] ?? "",
                    $row["file_ktp"] ?? "",
                    $row["kebutuhan_data"] ?? "",
                    $row["periode_waktu"] ?? "",
                    $row["lokasi_wilayah"] ?? "",
                    $row["cara_pengambilan"] ?? "",
                    $row["tanggal_permintaan_data"] ?? "",
                    $row["status_permintaan"] ?? "",
                    formatPermintaanStatusLabel((string) ($row["status"] ?? "belum selesai")),
                    $row["surat_permohonan"] ?? "",
                ]);
            }
            $result->free();
        }
        fclose($out);
        $stmtExport->close();
        exit;
    }
}

$sqlCount = "SELECT COUNT(*) AS total FROM permintaan_data WHERE $where";
$stmtCount = $koneksi->prepare($sqlCount);
$totalData = 0;
if ($stmtCount) {
    if ($bindTypes !== "") {
        $stmtCount->bind_param($bindTypes, ...$bindValues);
    }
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

$sqlData = "SELECT * FROM permintaan_data WHERE $where ORDER BY id DESC LIMIT ? OFFSET ?";
$stmtData = $koneksi->prepare($sqlData);
$items = [];
if ($stmtData) {
    $types = $bindTypes . "ii";
    $values = array_merge($bindValues, [$perPage, $offset]);
    $stmtData->bind_param($types, ...$values);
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

function renderPermintaanDataRows(array $items, int $offset): string
{
    ob_start();
    if (count($items) === 0) {
        echo '<tr><td colspan="7" style="text-align:center;">Belum ada data permintaan.</td></tr>';
    } else {
        foreach ($items as $idx => $it) {
            $id = (int) ($it["id"] ?? 0);
            $isZeroRate = (int) ($it["tarif_nol_rupiah"] ?? 0) === 1;
            $statusPermintaan = normalizePermintaanWorkflowStatus((string) ($it["status_permintaan"] ?? "Diterima"), $isZeroRate);
            $badgeColor = statusPermintaanBadgeColor($statusPermintaan);
            $pdfFile = (string) ($it["surat_permohonan"] ?? "");
            if ($pdfFile !== "" && strpos($pdfFile, 'http') === false) {
                $pdfFile = BASE_PATH . "/" . ltrim($pdfFile, '/');
            }
            $isAdmin = ($_SESSION['role'] ?? '') === 'admin';
            ?>
            <tr>
                <?php if ($isAdmin): ?>
                <td class="pd-col-check" style="text-align:center;"><input type="checkbox" class="pd-item-check pd-checkbox" value="<?php echo $id; ?>"></td>
                <?php endif; ?>
                <td class="pd-col-no" style="text-align: center;"><?php echo (int) ($offset + $idx + 1); ?></td>
                <td class="pd-col-nama" style="text-align: left;">
                    <div style="font-weight: 600; color: #1e293b;"><?php echo htmlspecialchars((string) ($it["nama_lengkap"] ?? ""), ENT_QUOTES, "UTF-8"); ?></div>
                    <div style="font-size: 11px; color: #64748b; margin-top: 2px;"><?php echo htmlspecialchars((string) ($it["nomor_tiket"] ?? ""), ENT_QUOTES, "UTF-8"); ?></div>
                    <span style="display: inline-block; margin-top: 4px; padding: 2px 7px; border-radius: 999px; background: <?php echo $isZeroRate ? '#dcfce7' : '#dbeafe'; ?>; color: <?php echo $isZeroRate ? '#166534' : '#1e40af'; ?>; font-size: 10px; font-weight: 800;"><?php echo $isZeroRate ? 'NOL RUPIAH' : 'PNBP'; ?></span>
                </td>
                <td class="pd-col-instansi" style="text-align: center;"><?php echo htmlspecialchars((string) ($it["instansi"] ?? ""), ENT_QUOTES, "UTF-8"); ?></td>
                <td class="pd-col-tanggal" style="text-align: center;"><?php echo htmlspecialchars(formatTanggalIndoPD((string) ($it["tanggal_permintaan_data"] ?? "")), ENT_QUOTES, "UTF-8"); ?></td>
                <td class="pd-col-status" style="text-align: center;">
                    <span class="hsp-badge" style="background: <?php echo htmlspecialchars($badgeColor, ENT_QUOTES, 'UTF-8'); ?> !important; background-color: <?php echo htmlspecialchars($badgeColor, ENT_QUOTES, 'UTF-8'); ?> !important; color: white; padding: 4px 10px; border-radius: 9999px; font-size: 0.72rem; font-weight: 700; text-transform: uppercase; display: inline-block; white-space: nowrap;">
                        <?php echo htmlspecialchars($statusPermintaan, ENT_QUOTES, "UTF-8"); ?>
                    </span>
                </td>
                <td class="pd-col-aksi table-actions" style="text-align: center;">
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
                                Respons Status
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
            echo renderPermintaanDataModals($it);
        }
    }
    return (string) ob_get_clean();
}

function renderPermintaanDataPagination(int $totalPages, int $page, string $filterSearch, string $filterTglMulai, string $filterTglSelesai, string $filterStatusPermintaan): string
{
    if ($totalPages <= 1) return "";
    ob_start();
    ?>
    <div class="pagination">
        <?php for ($p = 1; $p <= $totalPages; $p++): ?>
            <a
                class="<?php echo $p === $page ? "active" : ""; ?>"
                href="<?php echo BASE_PATH; ?>/dashboard/permintaan-data?page=<?php echo $p; ?>&q=<?php echo urlencode($filterSearch); ?>&tgl_mulai=<?php echo urlencode($filterTglMulai); ?>&tgl_selesai=<?php echo urlencode($filterTglSelesai); ?>&status_permintaan=<?php echo urlencode($filterStatusPermintaan); ?>#permintaan-data-table">
                <?php echo $p; ?>
            </a>
        <?php endfor; ?>
    </div>
    <?php
    return (string) ob_get_clean();
}

function renderPermintaanDataIdentityBox(array $it, string $ktpDownloadUrl, string $ktpFileName): string
{
    ob_start();
    ?>
    <section style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px; font-size: 12px; border: 1px solid #eee; border-radius: 6px; padding: 15px; background: #fafafa;">
        <h4 style="grid-column: 1 / -1; margin: 0; font-size: 14px; color: #002244;">Identitas Pemohon</h4>
        <div><strong>Nama Lengkap:</strong> <?php echo htmlspecialchars((string) ($it["nama_lengkap"] ?? ""), ENT_QUOTES, "UTF-8"); ?></div>
        <div><strong>Email:</strong> <?php echo htmlspecialchars((string) ($it["email"] ?? ""), ENT_QUOTES, "UTF-8"); ?></div>
        <div><strong>Instansi/Perusahaan:</strong> <?php echo htmlspecialchars((string) ($it["instansi"] ?? ""), ENT_QUOTES, "UTF-8"); ?></div>
        <div><strong>Status/Jabatan:</strong> <?php echo htmlspecialchars((string) ($it["jabatan"] ?? ""), ENT_QUOTES, "UTF-8"); ?></div>
        <div><strong>No. HP/WA:</strong> <?php echo htmlspecialchars((string) ($it["no_hp_wa"] ?? ""), ENT_QUOTES, "UTF-8"); ?></div>
        <div style="grid-column: 1 / -1;"><strong>Alamat:</strong> <?php echo nl2br(htmlspecialchars((string) ($it["alamat"] ?? ""), ENT_QUOTES, "UTF-8")); ?></div>
        <div style="grid-column: 1 / -1;">
            <strong>Kartu Tanda Penduduk (KTP):</strong><br>
            <?php if ($ktpFileName !== ""): ?>
                <a href="<?php echo htmlspecialchars($ktpDownloadUrl, ENT_QUOTES, "UTF-8"); ?>" target="_blank" rel="noopener noreferrer" style="color: #0056b3; text-decoration: none; font-weight: bold; display: inline-block; margin-top: 4px;">📄 Buka KTP</a>
            <?php else: ?>
                <span style="color: #888; display: inline-block; margin-top: 4px;">Belum diunggah</span>
            <?php endif; ?>
        </div>
    </section>
    <?php
    return (string) ob_get_clean();
}

function renderAdminDeleteEvidenceButton(int $requestId, string $field, string $label): string
{
    ob_start();
    ?>
    <form method="post" action="<?php echo BASE_PATH; ?>/dashboard/permintaan-data" onsubmit="return confirm('Yakin ingin menghapus <?php echo htmlspecialchars($label, ENT_QUOTES, "UTF-8"); ?>? Status permintaan dapat kembali ke tahap sebelumnya.');" style="display: inline-block; margin: 5px 0 0;">
        <input type="hidden" name="action" value="delete_uploaded_evidence">
        <input type="hidden" name="id" value="<?php echo $requestId; ?>">
        <input type="hidden" name="evidence_field" value="<?php echo htmlspecialchars($field, ENT_QUOTES, "UTF-8"); ?>">
        <button type="submit" style="padding: 4px 9px; border: 1px solid #fecaca; border-radius: 4px; background: #fff; color: #b91c1c; font-size: 11px; font-weight: 700; cursor: pointer;">Hapus Bukti</button>
        <?php echo csrf_field(); ?>
    </form>
    <?php
    return (string) ob_get_clean();
}

function renderPermintaanDataDetailsBox(array $it, string $pdfFile, bool $showAdminDeleteButtons = false): string
{
    $requestId = (int) ($it["id"] ?? 0);
    $canDeleteEvidence = $showAdminDeleteButtons && ($_SESSION["role"] ?? "") === "admin";
    $proposalFile = trim((string) ($it["proposal"] ?? ""));
    $paymentFile = trim((string) ($it["bukti_pembayaran"] ?? ""));
    $questionnaireFile = trim((string) ($it["bukti_kuesioner"] ?? ""));
    $zeroRateRequest = (int) ($it["tarif_nol_rupiah"] ?? 0) === 1;
    $penyerahanData = trim((string) ($it["cara_pengambilan"] ?? ""));
    if ($penyerahanData === "") {
        $penyerahanData = "Diunggah melalui Website";
    }
    ob_start();
    ?>
    <section style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px; font-size: 12px; border: 1px solid #eee; border-radius: 6px; padding: 15px; background: #fafafa;">
        <h4 style="grid-column: 1 / -1; margin: 0; font-size: 14px; color: #002244;">Detail Permintaan Data</h4>
        <div style="grid-column: 1 / -1;"><strong>Jenis Tarif:</strong> <span style="display: inline-block; padding: 3px 9px; border-radius: 999px; background: <?php echo $zeroRateRequest ? '#dcfce7' : '#dbeafe'; ?>; color: <?php echo $zeroRateRequest ? '#166534' : '#1e40af'; ?>; font-size: 11px; font-weight: 800;"><?php echo $zeroRateRequest ? 'Nol Rupiah' : 'PNBP'; ?></span></div>
        <div style="grid-column: 1 / -1;"><strong>Penyerahan Data:</strong> <?php echo htmlspecialchars($penyerahanData, ENT_QUOTES, "UTF-8"); ?></div>
        <div style="grid-column: 1 / -1;"><strong>Rincian Informasi yang diperlukan:</strong><br><?php echo nl2br(htmlspecialchars((string) ($it["kebutuhan_data"] ?? ""), ENT_QUOTES, "UTF-8")); ?></div>
        <div><strong>Periode/Waktu:</strong> <?php echo htmlspecialchars((string) ($it["periode_waktu"] ?? ""), ENT_QUOTES, "UTF-8"); ?></div>
        <div><strong>Lokasi/Wilayah:</strong> <?php echo htmlspecialchars((string) ($it["lokasi_wilayah"] ?? ""), ENT_QUOTES, "UTF-8"); ?></div>
        <div>
            <strong>Surat Permohonan:</strong><br>
            <?php if ($pdfFile !== ""): ?>
                <a href="<?php echo htmlspecialchars($pdfFile, ENT_QUOTES, "UTF-8"); ?>" target="_blank" style="color: #0056b3; text-decoration: none; font-weight: bold; display: inline-block; margin-top: 4px;">📄 Buka Surat Permohonan</a>
            <?php else: ?>
                <span style="color: #888;">Belum tersedia</span>
            <?php endif; ?>
        </div>
        <div>
            <strong>Proposal:</strong><br>
            <?php if ($proposalFile !== ""): ?>
                <a href="<?php echo htmlspecialchars(BASE_PATH . "/" . ltrim($proposalFile, '/'), ENT_QUOTES, "UTF-8"); ?>" target="_blank" style="color: #0056b3; text-decoration: none; font-weight: bold; display: inline-block; margin-top: 4px;">📄 Buka Proposal</a>
            <?php else: ?>
                <span style="color: #888;">Tidak ada</span>
            <?php endif; ?>
        </div>
        <?php if ($zeroRateRequest): ?>
            <?php foreach ([
                "Surat Permohonan Tarif Nol Rupiah" => trim((string) ($it["surat_tarif_nol_rupiah"] ?? "")),
                "Surat Pernyataan" => trim((string) ($it["surat_pernyataan_nol_rupiah"] ?? ""))
            ] as $label => $file): ?>
                <div>
                    <strong><?php echo htmlspecialchars($label, ENT_QUOTES, "UTF-8"); ?>:</strong><br>
                    <?php if ($file !== ""): ?>
                        <a href="<?php echo htmlspecialchars(BASE_PATH . "/" . ltrim($file, '/'), ENT_QUOTES, "UTF-8"); ?>" target="_blank" rel="noopener noreferrer" style="color: #0056b3; text-decoration: none; font-weight: bold; display: inline-block; margin-top: 4px;">📄 Buka Dokumen</a>
                    <?php else: ?>
                        <span style="color: #888;">Belum tersedia</span>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
            <div><strong>Tenggat Hasil Penelitian:</strong><br><?php echo htmlspecialchars(formatTanggalIndoPD((string) ($it["tenggat_hasil_penelitian"] ?? "")) ?: "Belum ditentukan", ENT_QUOTES, "UTF-8"); ?></div>
            <div>
                <strong>Hasil Penelitian:</strong><br>
                <?php if (!empty($it["file_hasil_penelitian"])): ?>
                    <a href="<?php echo htmlspecialchars(BASE_PATH . "/" . ltrim((string) $it["file_hasil_penelitian"], '/'), ENT_QUOTES, "UTF-8"); ?>" target="_blank" rel="noopener noreferrer" style="color: #0056b3; text-decoration: none; font-weight: bold; display: inline-block; margin-top: 4px;">📄 Buka Hasil Penelitian</a>
                    <?php if ($canDeleteEvidence): ?>
                        <?php echo renderAdminDeleteEvidenceButton($requestId, "file_hasil_penelitian", "hasil penelitian"); ?>
                    <?php endif; ?>
                <?php else: ?>
                    <span style="color: #888;">Belum diunggah</span>
                <?php endif; ?>
            </div>
        <?php endif; ?>
        <?php if (!empty($it["file_data"])): ?>
            <div>
                <strong>Berkas Data Permintaan:</strong><br>
                <a href="<?php echo htmlspecialchars(BASE_PATH . "/" . ltrim((string) $it["file_data"], '/'), ENT_QUOTES, "UTF-8"); ?>" target="_blank" rel="noopener noreferrer" style="color: #0056b3; text-decoration: none; font-weight: bold; display: inline-block; margin-top: 4px;">📄 Buka Berkas Data</a>
            </div>
        <?php endif; ?>
        <div>
            <strong>Bukti Pembayaran PNBP:</strong><br>
            <?php if ($zeroRateRequest): ?>
                <span style="color: #64748b;">Tidak berlaku untuk tarif nol rupiah</span>
            <?php elseif ($paymentFile !== ""): ?>
                <a href="<?php echo htmlspecialchars(BASE_PATH . "/" . ltrim($paymentFile, '/'), ENT_QUOTES, "UTF-8"); ?>" target="_blank" style="color: #0056b3; text-decoration: none; font-weight: bold; display: inline-block; margin-top: 4px;">📄 Buka Bukti Pembayaran</a>
                <?php if ($canDeleteEvidence): ?>
                    <?php echo renderAdminDeleteEvidenceButton($requestId, "bukti_pembayaran", "bukti pembayaran PNBP"); ?>
                <?php endif; ?>
            <?php else: ?>
                <span style="color: #888;">Belum diunggah</span>
            <?php endif; ?>
        </div>
        <div>
            <strong>Bukti Isi Kuesioner:</strong><br>
            <?php if ($questionnaireFile !== ""): ?>
                <a href="<?php echo htmlspecialchars(BASE_PATH . "/" . ltrim($questionnaireFile, '/'), ENT_QUOTES, "UTF-8"); ?>" target="_blank" style="color: #0056b3; text-decoration: none; font-weight: bold; display: inline-block; margin-top: 4px;">📄 Buka Bukti Kuesioner</a>
                <?php if ($canDeleteEvidence): ?>
                    <?php echo renderAdminDeleteEvidenceButton($requestId, "bukti_kuesioner", "bukti kuesioner"); ?>
                <?php endif; ?>
            <?php else: ?>
                <span style="color: #888;">Belum diunggah</span>
            <?php endif; ?>
        </div>
    </section>
    <?php
    return (string) ob_get_clean();
}

function renderPermintaanDataModals(array $it): string
{
    $id = (int) ($it["id"] ?? 0);
    $ktpFileName = trim((string) ($it["file_ktp"] ?? ""));
    $ktpDownloadUrl = BASE_PATH . "/dashboard/permintaan-data?download_ktp=" . $id;
    $pdfFile = (string) ($it["surat_permohonan"] ?? "");
    if ($pdfFile !== "" && strpos($pdfFile, 'http') === false) {
        $pdfFile = BASE_PATH . "/" . ltrim($pdfFile, '/');
    }
    $isDirectPickup = (string) ($it["cara_pengambilan"] ?? "") === "Mengambil Langsung";
    $isZeroRate = (int) ($it["tarif_nol_rupiah"] ?? 0) === 1;
    $statusPermintaan = normalizePermintaanWorkflowStatus((string) ($it["status_permintaan"] ?? "Diterima"), $isZeroRate);
    ob_start();
    ?>
    <!-- Modals View & Edit -->
    <div class="modal" id="modal-view-<?php echo $id; ?>" aria-hidden="true">
        <div class="modal-backdrop" data-modal-close></div>
        <div class="modal-dialog" role="dialog" aria-modal="true" aria-label="Detail E-Tiket Permintaan Data" style="max-width: 650px; display: flex; flex-direction: column; max-height: 90vh;">
            <div class="modal-header" style="padding: 18px 36px; flex-shrink: 0;">
                <h3>E-Tiket Permintaan Data</h3>
                <button type="button" class="modal-close" data-modal-close aria-label="Tutup">&times;</button>
            </div>
            <div class="modal-body request-detail" style="padding: 24px 36px; display: flex; flex-direction: column; gap: 16px; overflow-y: auto; flex: 1;">
                <!-- E-Ticket Card Visual -->
                <div style="border: 2px dashed #0056b3; border-radius: 8px; background: #f0f7ff; padding: 16px 20px; margin: 0 4px; position: relative;">
                    <div style="font-size: 11px; font-weight: 700; color: #0056b3; letter-spacing: 0.5px; text-transform: uppercase; margin-bottom: 5px;">E-Ticket Nomor</div>
                    <h3 style="margin: 0 0 10px 0; font-size: 22px; font-weight: 800; color: #002244;"><?php echo htmlspecialchars((string) ($it["nomor_tiket"] ?? ""), ENT_QUOTES, "UTF-8"); ?></h3>
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px; font-size: 12px; border-top: 1px dashed #b2d7ff; padding-top: 10px;">
                        <div>
                            <span style="color: #555;">Tanggal Pengajuan:</span>
                            <strong style="display: block; color: #333; margin-top: 2px;"><?php echo htmlspecialchars((string) ($it["tanggal_permintaan_data"] ?? ""), ENT_QUOTES, "UTF-8"); ?></strong>
                        </div>
                        <div>
                            <span style="color: #555;">Status Permintaan:</span>
                            <strong style="display: block; color: #0056b3; margin-top: 2px;"><?php echo htmlspecialchars($statusPermintaan, ENT_QUOTES, "UTF-8"); ?></strong>
                        </div>
                    </div>
                </div>

                <?php echo renderPermintaanDataIdentityBox($it, $ktpDownloadUrl, $ktpFileName); ?>
                <?php echo renderPermintaanDataDetailsBox($it, $pdfFile, true); ?>
            </div>
        </div>
    </div>
    <div class="modal" id="modal-edit-<?php echo $id; ?>" aria-hidden="true">
        <div class="modal-backdrop" data-modal-close></div>
        <div class="modal-dialog" role="dialog" aria-modal="true" aria-label="Respons Status Permintaan Data" style="max-width: 650px; display: flex; flex-direction: column; max-height: 90vh;">
            <div class="modal-header" style="padding: 18px 36px; flex-shrink: 0; border-bottom: 1px solid #eee;">
                <h3>Respons Status Permintaan Data</h3>
                <button type="button" class="modal-close" data-modal-close aria-label="Tutup">&times;</button>
            </div>
            <div class="modal-body request-detail" style="padding: 24px 36px; display: flex; flex-direction: column; gap: 16px; overflow-y: auto; flex: 1;">
                <form id="edit-main-form-<?php echo $id; ?>" method="post" enctype="multipart/form-data" action="<?php echo BASE_PATH; ?>/dashboard/permintaan-data" style="display: flex; flex-direction: column; gap: 16px; margin: 0; padding: 0;">
                    <input type="hidden" name="action" value="edit">
                    <input type="hidden" name="id" value="<?php echo $id; ?>">

                    <!-- E-Ticket Card Visual -->
                    <div style="border: 2px dashed #0056b3; border-radius: 8px; background: #f0f7ff; padding: 16px 20px;">
                        <div style="font-size: 11px; font-weight: 700; color: #0056b3; letter-spacing: 0.5px; text-transform: uppercase; margin-bottom: 5px;">E-Ticket Nomor</div>
                        <h3 style="margin: 0 0 10px 0; font-size: 22px; font-weight: 800; color: #002244;"><?php echo htmlspecialchars((string) ($it["nomor_tiket"] ?? ""), ENT_QUOTES, "UTF-8"); ?></h3>
                        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px; font-size: 12px; border-top: 1px dashed #b2d7ff; padding-top: 10px;">
                            <div>
                                <span style="color: #555;">Tanggal Pengajuan:</span>
                                <strong style="display: block; color: #333; margin-top: 2px;"><?php echo htmlspecialchars((string) ($it["tanggal_permintaan_data"] ?? ""), ENT_QUOTES, "UTF-8"); ?></strong>
                            </div>
                            <div>
                                <span style="color: #555;">Status Saat Ini:</span>
                                <strong style="display: block; color: #0056b3; margin-top: 2px;"><?php echo htmlspecialchars($statusPermintaan, ENT_QUOTES, "UTF-8"); ?></strong>
                            </div>
                            <div style="grid-column: 1 / -1;">
                                <span style="color: #555;">Jenis Tarif:</span>
                                <strong style="display: block; color: <?php echo $isZeroRate ? '#166534' : '#1e40af'; ?>; margin-top: 2px;"><?php echo $isZeroRate ? 'Nol Rupiah' : 'PNBP'; ?></strong>
                            </div>
                        </div>
                    </div>

                    <?php if ($statusPermintaan === "Diterima"): ?>
                        <div style="background-color: #eff6ff; border: 1px solid #bfdbfe; border-radius: 6px; padding: 12px 15px; font-size: 12px; line-height: 1.4; color: #1e3a8a;">
                            <strong>Informasi:</strong> Permintaan data baru masuk. Silakan verifikasi kelengkapan informasi pemohon di bawah ini.
                        </div>
                    <?php elseif ($statusPermintaan === "Verifikasi"): ?>
                        <div style="background-color: #fef3c7; border: 1px solid #fde68a; border-radius: 6px; padding: 12px 15px; font-size: 12px; line-height: 1.4; color: #78350f;">
                            <strong>Informasi:</strong> Permintaan data telah diverifikasi. Langkah berikutnya adalah memproses permohonan ke tahap persiapan data.
                        </div>
                    <?php endif; ?>

                    <?php echo renderPermintaanDataIdentityBox($it, $ktpDownloadUrl, $ktpFileName); ?>
                    <?php echo renderPermintaanDataDetailsBox($it, $pdfFile); ?>

                    <!-- Tampilan Dinamis Berdasarkan Tahapan Status Saat Ini -->
                    <?php if ($statusPermintaan === "Diterima"): ?>
                    <?php elseif ($statusPermintaan === "Verifikasi"): ?>
                    <?php elseif ($statusPermintaan === "Diproses" || $statusPermintaan === "Proses"): ?>
                        <?php if ($isZeroRate): ?>
                            <div style="background-color: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 6px; padding: 12px 15px; font-size: 12px; line-height: 1.5; color: #166534;">
                                <strong>Permintaan Tarif Nol Rupiah:</strong> Unggah berkas data yang akan diberikan kepada pemohon dan tetapkan tenggat unggah hasil penelitian sesuai Surat Pernyataan. Tahap PNBP akan dilewati.
                            </div>
                            <div style="background: #fafafa; border: 1px solid #eee; border-radius: 6px; padding: 15px; display: flex; flex-direction: column; gap: 12px;">
                                <label class="form-field" style="display: flex; flex-direction: column; gap: 6px;">
                                    <span style="font-weight: 700; font-size: 13px; color: #333;">Berkas Data Permintaan <strong class="required-mark">*</strong></span>
                                    <input type="file" name="file_data" accept=".pdf,.jpg,.jpeg,.png,.xls,.xlsx,.doc,.docx,.zip,.rar,.csv,.txt" required style="padding: 6px; border: 1px solid #ddd; border-radius: 4px; font-size: 12px; background: #fff;">
                                    <small style="color: #666; font-size: 11px;">Berkas akan tersedia untuk diunduh pemohon setelah pengisian kuesioner selesai.</small>
                                </label>
                                <label class="form-field" style="display: flex; flex-direction: column; gap: 6px;">
                                    <span style="font-weight: 700; font-size: 13px; color: #333;">Tenggat Unggah Hasil Penelitian <strong class="required-mark">*</strong></span>
                                    <input type="date" name="tenggat_hasil_penelitian" min="<?php echo date('Y-m-d'); ?>" value="<?php echo htmlspecialchars((string) ($it["tenggat_hasil_penelitian"] ?? ""), ENT_QUOTES, "UTF-8"); ?>" required style="padding: 6px; border: 1px solid #ddd; border-radius: 4px; font-size: 12px; background: #fff;">
                                    <small style="color: #666; font-size: 11px;">Tentukan sesuai tenggat yang tercantum pada Surat Pernyataan pemohon.</small>
                                </label>
                            </div>
                        <?php else: ?>
                        <!-- Tahap 3: Diproses (Upload Gambar Instruksi) -->
                        <div style="background-color: #eff6ff; border: 1px solid #bfdbfe; border-radius: 6px; padding: 12px 15px; font-size: 12px; line-height: 1.4; color: #1e3a8a;">
                            <strong>Informasi:</strong> Silakan unggah berkas gambar tagihan tarif PNBP / instruksi pembayaran agar pemohon dapat melakukan pembayaran PNBP di halaman publik. Berkas data nantinya diserahkan melalui website.
                        </div>

                        <div style="background: #fafafa; border: 1px solid #eee; border-radius: 6px; padding: 15px;">
                            <label class="form-field" style="display: flex; flex-direction: column; gap: 6px;">
                                <span style="font-weight: 700; font-size: 13px; color: #333;">Berkas Gambar Instruksi Pembayaran (JPG/PNG) <strong class="required-mark">*</strong></span>
                                <input type="file" name="file_instruksi" accept="image/jpeg, image/png" required style="padding: 6px; border: 1px solid #ddd; border-radius: 4px; font-size: 12px; background: #fff;">
                            </label>
                        </div>
                        <?php endif; ?>

                    <?php elseif ($statusPermintaan === "Konfirmasi Pembayaran PNBP"): ?>
                        <!-- Tahap 4: Konfirmasi Pembayaran PNBP (Cek Bukti + Upload Berkas Data) -->
                        <div style="background-color: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 6px; padding: 12px 15px; display: flex; flex-direction: column; gap: 10px;">
                            <h4 style="margin: 0; font-size: 13px; font-weight: 700; color: #166534;">Bukti Pembayaran Pemohon</h4>
                            <?php if (isset($it["bukti_pembayaran"]) && $it["bukti_pembayaran"] !== ""): ?>
                                <div style="font-size: 12px; color: #15803d; line-height: 1.4;">Pemohon telah mengunggah bukti pembayaran PNBP. Silakan periksa berkas bukti di bawah ini.</div>
                                <a href="<?php echo htmlspecialchars(BASE_PATH . "/" . ltrim($it["bukti_pembayaran"], '/'), ENT_QUOTES, 'UTF-8'); ?>" target="_blank" class="btn" style="align-self: flex-start; display: inline-flex; align-items: center; gap: 6px; padding: 6px 14px; font-size: 12px; font-weight: 700; border: 1px solid #166534; color: #166534; background: #fff; text-decoration: none; border-radius: 4px;">👁️ Buka Bukti Pembayaran</a>
                            <?php else: ?>
                                <div style="font-size: 12px; color: #ef4444; font-weight: 600;">[Peringatan] Pemohon belum mengunggah bukti pembayaran PNBP di halaman publik.</div>
                            <?php endif; ?>
                        </div>

                        <?php if ($isDirectPickup): ?>
                            <div style="background-color: #eff6ff; border: 1px solid #bfdbfe; border-radius: 6px; padding: 12px 15px; font-size: 12px; line-height: 1.5; color: #1e3a8a;">
                                <strong>Pengambilan langsung:</strong> Berkas data tidak perlu diunggah di sini. Setelah bukti pembayaran dikonfirmasi, lanjutkan ke tahap kuesioner; pemohon akan mengambil data di kantor setelah proses selesai.
                            </div>
                        <?php else: ?>
                            <div style="background: #fafafa; border: 1px solid #eee; border-radius: 6px; padding: 15px;">
                                <label class="form-field" style="display: flex; flex-direction: column; gap: 6px;">
                                    <span style="font-weight: 700; font-size: 13px; color: #333;">Unggah Berkas Data Permintaan (PDF/Excel/Zip/Gambar) <strong class="required-mark">*</strong></span>
                                    <input type="file" name="file_data" required style="padding: 6px; border: 1px solid #ddd; border-radius: 4px; font-size: 12px; background: #fff;">
                                    <small style="color: #666; font-size: 11px; display: block; margin-top: 2px;">Berkas ini akan tersedia untuk diunduh pemohon melalui halaman cek status setelah pengisian kuesioner selesai.</small>
                                </label>
                            </div>
                        <?php endif; ?>

                    <?php elseif ($statusPermintaan === "Pengisian Kuesioner"): ?>
                        <!-- Tahap 5: Pengisian Kuesioner (Hanya Memantau) -->
                        <div style="background-color: #eff6ff; border: 1px solid #bfdbfe; border-radius: 6px; padding: 15px; display: flex; flex-direction: column; gap: 10px;">
                            <h4 style="margin: 0; font-size: 13px; font-weight: 700; color: #1e40af;">Pemantauan Kuesioner IKM</h4>
                            <p style="font-size: 12px; color: #1e3a8a; margin: 0; line-height: 1.4;">Menunggu pemohon menyelesaikan pengisian kuesioner Indeks Kepuasan Masyarakat (IKM) dan mengunggah buktinya di halaman publik.</p>

                            <div style="font-size: 12px; border-top: 1px solid #bfdbfe; padding-top: 10px; display: flex; flex-direction: column; gap: 6px;">
                                <?php if (!empty($it["file_data"])): ?>
                                    <div><strong>Berkas Data Permintaan (yang Anda unggah):</strong> <a href="<?php echo htmlspecialchars(BASE_PATH . "/" . ltrim($it["file_data"], '/'), ENT_QUOTES, 'UTF-8'); ?>" target="_blank" style="color: #0284c7; text-decoration: none; font-weight: bold;">👁️ Buka File</a></div>
                                <?php elseif ($isDirectPickup): ?>
                                    <div>Data akan diambil langsung oleh pemohon di kantor setelah proses selesai.</div>
                                <?php endif; ?>
                                <div><strong>Bukti Kuesioner Pemohon:</strong>
                                    <?php if (isset($it["bukti_kuesioner"]) && $it["bukti_kuesioner"] !== ""): ?>
                                        <a href="<?php echo htmlspecialchars(BASE_PATH . "/" . ltrim($it["bukti_kuesioner"], '/'), ENT_QUOTES, 'UTF-8'); ?>" target="_blank" style="color: #22c55e; font-weight: bold; text-decoration: none;">📄 Ada (Buka Bukti)</a>
                                    <?php else: ?>
                                        <span style="color: #ef4444; font-weight: bold;">Belum diunggah</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>

                    <?php elseif ($statusPermintaan === "Terima Data & Unggah Hasil" && $isZeroRate): ?>
                        <div style="background-color: #eff6ff; border: 1px solid #bfdbfe; border-radius: 6px; padding: 15px; display: flex; flex-direction: column; gap: 8px;">
                            <h4 style="margin: 0; font-size: 13px; font-weight: 700; color: #1e40af;">Terima Data &amp; Unggah Hasil</h4>
                            <p style="font-size: 12px; color: #1e3a8a; margin: 0; line-height: 1.5;">Pemohon dapat mengunduh berkas data dan wajib mengunggah softfile hasil penelitian melalui halaman cek status sebelum tenggat.</p>
                            <?php if (!empty($it["file_data"])): ?>
                                <a href="<?php echo htmlspecialchars(BASE_PATH . "/" . ltrim((string) $it["file_data"], '/'), ENT_QUOTES, "UTF-8"); ?>" target="_blank" rel="noopener noreferrer" style="color: #1d4ed8; font-size: 12px; font-weight: 700;">Buka berkas data yang diserahkan</a>
                            <?php endif; ?>
                            <div style="font-size: 12px;"><strong>Tenggat unggah:</strong> <?php echo htmlspecialchars(formatTanggalIndoPD((string) ($it["tenggat_hasil_penelitian"] ?? "")) ?: "Belum ditentukan", ENT_QUOTES, "UTF-8"); ?></div>
                            <?php if (!empty($it["file_hasil_penelitian"])): ?>
                                <a href="<?php echo htmlspecialchars(BASE_PATH . "/" . ltrim((string) $it["file_hasil_penelitian"], '/'), ENT_QUOTES, "UTF-8"); ?>" target="_blank" rel="noopener noreferrer" style="color: #166534; font-size: 12px; font-weight: 700;">Buka hasil penelitian yang diunggah</a>
                            <?php endif; ?>
                        </div>
                    <?php elseif ($statusPermintaan === "Selesai" && $isZeroRate): ?>
                        <div style="background-color: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 6px; padding: 15px; display: flex; flex-direction: column; gap: 8px;">
                            <h4 style="margin: 0; font-size: 13px; font-weight: 700; color: #166534;">Tahapan Tarif Nol Rupiah Selesai</h4>
                            <p style="font-size: 12px; color: #15803d; margin: 0; line-height: 1.5;">Pemohon telah mengunggah hasil penelitian. Tenggat yang ditetapkan: <strong><?php echo htmlspecialchars(formatTanggalIndoPD((string) ($it["tenggat_hasil_penelitian"] ?? "")) ?: "Belum ditentukan", ENT_QUOTES, "UTF-8"); ?></strong>.</p>
                            <?php if (!empty($it["file_hasil_penelitian"])): ?>
                                <a href="<?php echo htmlspecialchars(BASE_PATH . "/" . ltrim((string) $it["file_hasil_penelitian"], '/'), ENT_QUOTES, "UTF-8"); ?>" target="_blank" rel="noopener noreferrer" style="color: #166534; font-size: 12px; font-weight: 700;">Buka hasil penelitian yang diunggah</a>
                            <?php endif; ?>
                        </div>
                    <?php else: ?>
                        <!-- Tahap Final: Terima Data & Selesai -->
                        <div style="background-color: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 6px; padding: 15px; display: flex; flex-direction: column; gap: 8px;">
                            <h4 style="margin: 0; font-size: 13px; font-weight: 700; color: #166534;">Tahapan Selesai</h4>
                            <?php if ($isDirectPickup): ?>
                                <p style="font-size: 12px; color: #15803d; margin: 0; line-height: 1.4;">Proses permintaan telah selesai. Pemohon akan mengambil data secara langsung di kantor administrasi.</p>
                            <?php else: ?>
                                <p style="font-size: 12px; color: #15803d; margin: 0; line-height: 1.4;">Permintaan data ini telah selesai diproses sepenuhnya. Berkas data telah diserahkan kepada pemohon.</p>
                                <div style="font-size: 12px; border-top: 1px solid #bbf7d0; padding-top: 8px; display: flex; flex-direction: column; gap: 6px;">
                                    <div><strong>File Data Permintaan:</strong> <a href="<?php echo htmlspecialchars(BASE_PATH . "/" . ltrim($it["file_data"] ?? "", '/'), ENT_QUOTES, 'UTF-8'); ?>" target="_blank" style="color: #166534; text-decoration: none; font-weight: bold;">👁️ Buka File</a></div>
                                    <div><strong>Bukti Kuesioner Pemohon:</strong> <a href="<?php echo htmlspecialchars(BASE_PATH . "/" . ltrim($it["bukti_kuesioner"] ?? "", '/'), ENT_QUOTES, 'UTF-8'); ?>" target="_blank" style="color: #166534; text-decoration: none; font-weight: bold;">📄 Buka Bukti</a></div>
                                </div>
                            <?php endif; ?>
                        </div>

                    <?php endif; ?>
                    <?php echo csrf_field(); ?>
                </form><!-- end main form -->

                <?php if ($_SESSION['role'] === 'admin'): ?>
                <!-- Form Ubah Status (Khusus Admin) -->
                <div style="background: #fffbeb; border: 1px solid #fde68a; border-radius: 6px; padding: 14px 15px; display: flex; flex-direction: column; gap: 10px;">
                    <div style="font-size: 12px; font-weight: 700; color: #92400e; display: flex; align-items: center; gap: 6px;">
                        <span>🔧</span> <span>Ubah Status Permintaan (Admin)</span>
                    </div>
                    <form method="post" action="<?php echo BASE_PATH; ?>/dashboard/permintaan-data" style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap; margin: 0; padding: 0;">
                        <input type="hidden" name="action" value="update_status">
                        <input type="hidden" name="id" value="<?php echo $id; ?>">
                        <label style="font-size: 12px; font-weight: 600; color: #78350f; white-space: nowrap;">Status:</label>
                        <select name="status_permintaan" style="flex: 1; min-width: 180px; padding: 7px 10px; border: 1px solid #fcd34d; border-radius: 6px; font-size: 12px; background: #fff; color: #333; cursor: pointer;">
                            <?php
                            $statusOptions = $isZeroRate
                                ? ['Diterima', 'Verifikasi', 'Diproses', 'Pengisian Kuesioner', 'Terima Data & Unggah Hasil', 'Selesai']
                                : ['Diterima', 'Verifikasi', 'Diproses', 'Konfirmasi Pembayaran PNBP', 'Pengisian Kuesioner', 'Selesai'];
                            foreach ($statusOptions as $opt):
                                $selected = ($statusPermintaan === $opt) ? 'selected' : '';
                            ?>
                                <option value="<?php echo htmlspecialchars($opt, ENT_QUOTES, 'UTF-8'); ?>" <?php echo $selected; ?>>
                                    <?php echo htmlspecialchars($opt, ENT_QUOTES, 'UTF-8'); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <button type="submit" style="padding: 7px 16px; background: #d97706; color: #fff; border: none; border-radius: 6px; font-size: 12px; font-weight: 700; cursor: pointer; white-space: nowrap;" onclick="return confirm('Yakin ingin mengubah status permintaan ini?');">
                            Simpan Status
                        </button>
                        <?php echo csrf_field(); ?>
                    </form>
                </div>
                <?php endif; ?>
            </div><!-- end modal-body scroll area -->

            <!-- Tombol Aksi Footer (Fixed Pin at Bottom) -->
            <div class="form-actions" style="display: flex; justify-content: center; align-items: center; gap: 12px; border-top: 1px solid #eee; padding: 16px 36px; background: #ffffff; flex-shrink: 0;">
                <button type="button" class="btn" data-modal-close style="border-radius: 6px; padding: 8px 24px; font-size: 13px; font-weight: 600;">Batal</button>
                <?php if ($statusPermintaan === "Diterima"): ?>
                    <button type="submit" form="edit-main-form-<?php echo $id; ?>" class="btn btn-primary" style="padding: 8px 24px; font-size: 13px; font-weight: bold; border-radius: 6px; background-color: #0056b3;">Verifikasi</button>
                <?php elseif ($statusPermintaan === "Verifikasi"): ?>
                    <button type="submit" form="edit-main-form-<?php echo $id; ?>" class="btn btn-primary" style="padding: 8px 24px; font-size: 13px; font-weight: bold; border-radius: 6px; background-color: #22c55e; border-color: #22c55e;">Proses</button>
                <?php elseif ($statusPermintaan === "Diproses" || $statusPermintaan === "Proses"): ?>
                    <button type="submit" form="edit-main-form-<?php echo $id; ?>" class="btn btn-primary" style="padding: 8px 24px; font-size: 13px; font-weight: bold; border-radius: 6px; background-color: #0056b3;"><?php echo $isZeroRate ? 'Kirim Berkas Data & Tenggat' : 'Kirim PNBP'; ?></button>
                <?php elseif ($statusPermintaan === "Konfirmasi Pembayaran PNBP"): ?>
                    <button type="submit" form="edit-main-form-<?php echo $id; ?>" class="btn btn-primary" style="padding: 8px 24px; font-size: 13px; font-weight: bold; border-radius: 6px; background-color: #0056b3;">Konfirmasi</button>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <?php
    return (string) ob_get_clean();
}

if (isset($_GET["ajax"]) && (int) $_GET["ajax"] === 1) {
    header("Content-Type: application/json; charset=utf-8");
    echo json_encode([
        "rowsHtml" => renderPermintaanDataRows($items, $offset),
        "paginationHtml" => renderPermintaanDataPagination($totalPages, $page, $filterSearch, $filterTglMulai, $filterTglSelesai, $filterStatusPermintaan),
        "totalData" => $totalData,
    ]);
    exit;
}

include __DIR__ . '/../../includes/header.php';
?>

<section class="container" style="padding-top: 10px; padding-bottom: 24px;">
    <a href="<?php echo BASE_PATH; ?>/dashboard" style="display: inline-block; margin-bottom: 20px; text-decoration: none; color: #0056b3; font-weight: 600;">&larr; Kembali ke Dashboard</a>

    <?php if ($message): ?>
        <div class="alert alert-<?php echo htmlspecialchars($messageType, ENT_QUOTES, "UTF-8"); ?>" style="margin-bottom: 15px;">
            <?php echo htmlspecialchars($message, ENT_QUOTES, "UTF-8"); ?>
        </div>
    <?php endif; ?>

    <!-- Kelola Dokumen Referensi & Unduhan -->
    <section class="card" style="margin-bottom: 25px;">
        <div class="berita-admin-top" style="margin-bottom:15px; border-bottom: 1px solid #eee; padding-bottom: 10px;">
            <h3>Kelola Dokumen Referensi & Unduhan</h3>
        </div>
        <div class="pd-doc-manage-grid">
            <!-- Form Tambah Dokumen -->
            <form method="post" enctype="multipart/form-data" class="pd-doc-manage-form">
                <input type="hidden" name="action" value="add_document">
                <label class="form-field" style="display: flex; flex-direction: column; gap: 5px;">
                    <span style="font-weight: 600; font-size: 13px;">Nama Dokumen <strong class="required-mark">*</strong></span>
                    <input type="text" name="nama_dokumen" placeholder="Contoh: Formulir Permintaan Data" required style="padding: 8px; border: 1px solid #ddd; border-radius: 4px;">
                </label>
                <label class="form-field" style="display: flex; flex-direction: column; gap: 5px;">
                    <span style="font-weight: 600; font-size: 13px;">Deskripsi Singkat</span>
                    <input type="text" name="deskripsi" placeholder="Contoh: Formulir resmi permintaan data BMKG" style="padding: 8px; border: 1px solid #ddd; border-radius: 4px;">
                </label>
                <label class="form-field" style="display: flex; flex-direction: column; gap: 5px;">
                    <span style="font-weight: 600; font-size: 13px;">File Dokumen (PDF/Gambar/Doc/Xls/dll) <strong class="required-mark">*</strong></span>
                    <input type="file" name="dokumen_file" required style="padding: 5px; border: 1px solid #ddd; border-radius: 4px;">
                </label>
                <button type="submit" class="btn btn-primary" style="align-self: flex-start; padding: 8px 16px;">Tambah Dokumen</button>
                <?php echo csrf_field(); ?>
            </form>

            <!-- Daftar Dokumen -->
            <div style="display: flex; flex-direction: column; gap: 12px; max-height: 320px; overflow-y: auto; padding-right: 5px;">
                <h4 style="margin: 0 0 10px 0; font-size: 14px; font-weight: 600;">Daftar Dokumen Saat Ini:</h4>
                <?php if (count($documents) === 0): ?>
                    <p style="color: #666; font-style: italic; font-size: 13px;">Belum ada dokumen yang diunggah.</p>
                <?php else: ?>
                    <?php foreach ($documents as $doc): ?>
                        <?php
                        $fileUrl = BASE_PATH . "/" . ltrim($doc['file_path'], '/');
                        ?>
                        <div style="display: flex; align-items: center; justify-content: space-between; padding: 10px; border: 1px solid #eee; border-radius: 6px; background-color: #fafafa;">
                            <div style="display: flex; align-items: center; gap: 10px;">
                                <div style="font-weight: bold; background: #0056b3; color: white; padding: 4px 8px; border-radius: 4px; font-size: 11px;">
                                    <?php echo htmlspecialchars($doc['tipe_file']); ?>
                                </div>
                                <div>
                                    <div style="font-weight: 600; font-size: 13px; color: #333;"><?php echo htmlspecialchars($doc['nama_dokumen']); ?></div>
                                    <div style="font-size: 11px; color: #666;">
                                        <?php echo htmlspecialchars($doc['deskripsi']); ?> &bull;
                                        <span style="font-weight: 500;"><?php echo htmlspecialchars($doc['ukuran_file']); ?></span>
                                    </div>
                                </div>
                            </div>
                            <div style="display: flex; align-items: center; gap: 10px;">
                                <a href="<?php echo htmlspecialchars($fileUrl); ?>" target="_blank" class="btn" style="padding: 4px 8px; font-size: 11px; text-decoration: none; border: 1px solid #0056b3; color: #0056b3;">Buka</a>
                                <form method="post" onsubmit="return confirm('Hapus dokumen ini?');" style="margin: 0;">
                                    <input type="hidden" name="action" value="delete_document">
                                    <input type="hidden" name="doc_id" value="<?php echo (int) $doc['id']; ?>">
                                    <button type="submit" class="btn btn-primary" style="background-color: #dc3545; border-color: #dc3545; padding: 4px 8px; font-size: 11px;">Hapus</button>
                                    <?php echo csrf_field(); ?>
                                </form>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
        <div style="margin-top: 15px; padding: 10px 12px; border: 1px solid #e2e8f0; border-radius: 6px; background: #f8fafc; color: #64748b; font-size: 12px; line-height: 1.5;">
            Tambahkan atau hapus dokumen referensi (PDF, Gambar, dll) yang akan ditampilkan di kolom bawah halaman publik.
        </div>
    </section>

    <section class="card" style="margin-bottom: 25px;">
        <div class="berita-admin-top" style="margin-bottom: 15px; border-bottom: 1px solid #eee; padding-bottom: 10px;">
            <h3>Contact Person Permintaan Data</h3>
        </div>
        <form method="post" style="display: flex; align-items: flex-end; gap: 12px; flex-wrap: wrap; max-width: 680px;">
            <input type="hidden" name="action" value="save_contact_person">
            <label class="form-field" style="display: flex; flex: 1; flex-direction: column; gap: 5px; min-width: 240px;">
                <span style="font-weight: 600; font-size: 13px;">Nomor telepon / WhatsApp</span>
                <input type="tel" name="nomor_contact_person" value="<?php echo htmlspecialchars($contactPersonNumber, ENT_QUOTES, 'UTF-8'); ?>" maxlength="30" placeholder="Contoh: 081234567890" autocomplete="tel" style="height: 40px; box-sizing: border-box; padding: 9px 10px; border: 1px solid #cbd5e1; border-radius: 6px;">
            </label>
            <button type="submit" class="btn btn-primary" style="height: 40px; min-height: 40px; box-sizing: border-box; display: inline-flex; align-items: center; justify-content: center; padding: 0 16px;">Simpan Nomor</button>
            <?php echo csrf_field(); ?>
        </form>
        <div style="max-width: 680px; margin-top: 15px; padding: 10px 12px; border: 1px solid #e2e8f0; border-radius: 6px; background: #f8fafc; color: #64748b; font-size: 12px; line-height: 1.5;">
            Nomor ini akan disampaikan kepada pemohon setelah permintaan data berhasil terkirim.
        </div>
    </section>

    <section class="card request-table-wrap" id="permintaan-data-table">
        <div class="berita-admin-top" style="margin-bottom:15px;">
            <h3>Kelola Permintaan Data</h3>
            <p>Verifikasi status dan permohonan data yang diajukan pemohon.</p>
        </div>

        <!-- Style Toolbar Filter, Bulk Action, & Tabel yang dirapikan -->
        <style>
        .pd-request-table-toolbar {
            width: 100%;
            margin-top: 20px;
            margin-bottom: 15px;
        }
        .pd-filter-form {
            display: flex;
            align-items: center;
            width: 100%;
            gap: 12px;
            flex-wrap: wrap;
        }
        .pd-search-input {
            flex: 1;
            min-width: 200px;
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
        .pd-search-input::placeholder { color: #9ca3af; }
        .pd-search-input:focus {
            border-color: #2563eb;
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.1);
        }
        .pd-date-range-container {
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
        .pd-date-range-container:hover,
        .pd-date-range-container.active {
            border-color: #2563eb;
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12);
        }
        .pd-cal-icon { width: 16px; height: 16px; fill: #2563eb; flex-shrink: 0; }
        .pd-date-range-input {
            border: none; outline: none; background: transparent;
            font-size: 13px; color: #374151; font-family: inherit;
            cursor: text; text-align: center; flex: 1 1 auto; width: 100%;
            font-weight: 500; padding: 0 4px;
        }
        .pd-date-range-input::placeholder { color: #9ca3af; font-weight: 400; }
        .pd-clear-date-btn {
            background: none; border: none; color: #9ca3af; font-size: 16px; font-weight: bold;
            cursor: pointer; padding: 0; line-height: 1; display: inline-flex; align-items: center;
            justify-content: center; border-radius: 50%; transition: color 0.15s, background-color 0.15s, opacity 0.15s, visibility 0.15s;
            width: 20px; height: 20px; flex-shrink: 0; visibility: hidden; opacity: 0;
        }
        .pd-clear-date-btn.visible { visibility: visible; opacity: 1; }
        .pd-clear-date-btn:hover { color: #ef4444; background-color: #fef2f2; }

        .pd-datepicker-popover {
            position: absolute; top: calc(100% + 8px); left: 0; z-index: 1050;
            background: #ffffff; border: 1px solid #e2e8f0; border-radius: 14px;
            box-shadow: 0 12px 30px rgba(0, 0, 0, 0.15); padding: 14px; width: 275px;
            display: none; animation: pdDatePopIn 0.15s ease-out;
        }
        .pd-datepicker-popover.show { display: block; }
        @keyframes pdDatePopIn { from { opacity: 0; transform: translateY(-6px); } to { opacity: 1; transform: translateY(0); } }
        .pd-dp-header { display: flex; align-items: center; justify-content: space-between; margin-bottom: 10px; }
        .pd-dp-month-title {
            font-size: 13.5px; font-weight: 700; color: #1e293b;
            display: flex; align-items: center; gap: 4px;
        }
        .pd-dp-select {
            background: #f8fafc; border: 1px solid #cbd5e1; border-radius: 6px;
            padding: 3px 6px; font-size: 12.5px; font-weight: 600; color: #1e293b;
            outline: none; cursor: pointer; transition: all 0.15s ease;
        }
        .pd-dp-select:hover, .pd-dp-select:focus { border-color: #2563eb; background: #ffffff; }
        .pd-dp-nav-btn {
            background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 6px; width: 28px; height: 28px;
            display: inline-flex; align-items: center; justify-content: center; cursor: pointer;
            color: #475569; font-weight: 700; font-size: 14px; transition: all 0.15s;
        }
        .pd-dp-nav-btn:hover { background: #2563eb; color: #ffffff; border-color: #2563eb; }
        .pd-dp-weekdays {
            display: grid; grid-template-columns: repeat(7, 1fr); gap: 2px; text-align: center;
            font-size: 11px; font-weight: 700; color: #94a3b8; margin-bottom: 6px; text-transform: uppercase;
        }
        .pd-dp-days { display: grid; grid-template-columns: repeat(7, 1fr); gap: 2px; }
        .pd-dp-day {
            aspect-ratio: 1; display: flex; align-items: center; justify-content: center; font-size: 12px;
            font-weight: 500; color: #334155; border-radius: 6px; cursor: pointer; transition: all 0.12s ease; user-select: none;
        }
        .pd-dp-day:hover:not(.empty) { background: #dbeafe; color: #1e40af; }
        .pd-dp-day.empty { cursor: default; }
        .pd-dp-day.start-range, .pd-dp-day.end-range { background: #2563eb !important; color: #ffffff !important; font-weight: 700; }
        .pd-dp-day.in-range { background: #eff6ff !important; color: #1e40af !important; border-radius: 0; }
        .pd-dp-footer {
            margin-top: 10px; padding-top: 8px; border-top: 1px solid #f1f5f9;
            display: flex; align-items: center; justify-content: space-between; font-size: 11.5px;
        }
        .pd-dp-hint { color: #64748b; font-style: italic; }
        .pd-dp-today-btn { color: #2563eb; font-weight: 600; cursor: pointer; background: none; border: none; padding: 0; }
        .pd-dp-today-btn:hover { text-decoration: underline; }

        .pd-status-select {
            height: 40px; padding: 0 38px 0 16px; border: 1px solid #d1d5db; border-radius: 9999px;
            background-color: #ffffff; font-size: 13.5px; color: #374151; outline: none; cursor: pointer;
            appearance: none; -webkit-appearance: none; -moz-appearance: none;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 24 24' fill='%236b7280'%3E%3Cpath d='M7 10l5 5 5-5z'/%3E%3C/svg%3E");
            background-repeat: no-repeat; background-position: right 14px center; background-size: 14px;
            transition: border-color 0.2s, box-shadow 0.2s;
        }
        .pd-status-select:focus, .pd-status-select:hover { border-color: #2563eb; }
        .pd-btn-filter-main {
            height: 40px; padding: 0 20px; background: #2563eb; color: #ffffff !important; border: none;
            border-radius: 9999px; font-size: 13.5px; font-weight: 600; display: inline-flex; align-items: center;
            gap: 6px; cursor: pointer; transition: background-color 0.2s;
        }
        .pd-btn-filter-main:hover { background: #1d4ed8; }
        .pd-btn-reset-main {
            display: inline-flex; align-items: center; justify-content: center; width: 40px; height: 40px;
            background: #ffffff; border: 1px solid #d1d5db; border-radius: 10px; color: #374151 !important;
            text-decoration: none; transition: background-color 0.2s, border-color 0.2s;
        }
        .pd-btn-reset-main:hover { background: #f3f4f6; border-color: #9ca3af; }
        .pd-btn-export-main {
            height: 40px; padding: 0 18px; background: #2b8b4b; color: #ffffff !important; border: 1px solid #2b8b4b;
            border-radius: 9999px; font-size: 13.5px; font-weight: 600; display: inline-flex; align-items: center;
            gap: 6px; cursor: pointer; transition: background-color 0.2s; text-decoration: none; white-space: nowrap;
        }
        .pd-btn-export-main:hover { background: #257642; border-color: #257642; }

        .pd-bulk-bar {
            display: flex; align-items: center; justify-content: space-between; background: #f0f7ff;
            border: 1.5px solid #d0e3ff; border-radius: 12px; padding: 12px 18px; margin-bottom: 20px;
        }
        .pd-bulk-left { display: flex; align-items: center; }
        .pd-bulk-info-badge { display: flex; align-items: center; user-select: none; }
        .pd-checkbox { width: 18px; height: 18px; accent-color: #2563eb; cursor: pointer; border-radius: 4px; }
        .pd-bulk-count-text { font-size: 14px; font-weight: 700; color: #1e293b; line-height: 1.2; }
        .pd-bulk-subtext { font-size: 11.5px; color: #64748b; margin-top: 2px; }
        .pd-bulk-right { display: flex; align-items: center; gap: 10px; }
        .pd-btn-bulk-reset {
            display: inline-flex; align-items: center; gap: 6px; background: #ffffff; border: 1px solid #cbd5e1;
            border-radius: 10px; padding: 8px 14px; font-size: 13px; font-weight: 600; color: #475569;
            cursor: pointer; transition: all 0.2s ease; box-shadow: 0 1px 3px rgba(0, 0, 0, 0.05); line-height: 1; height: 38px;
        }
        .pd-btn-bulk-reset:hover { background: #f1f5f9; border-color: #94a3b8; color: #1e293b; }
        .pd-bulk-reset-icon { width: 15px; height: 15px; fill: #475569; }
        .pd-btn-bulk-delete {
            display: inline-flex; align-items: center; gap: 6px; background: #c34444; border: 1px solid #c34444;
            border-radius: 10px; padding: 8px 14px; font-size: 13px; font-weight: 600; color: #ffffff;
            cursor: pointer; transition: all 0.2s ease; box-shadow: 0 1px 3px rgba(195, 68, 68, 0.2); line-height: 1; height: 38px;
        }
        .pd-btn-bulk-delete:hover { background: #a83838; border-color: #a83838; }
        .pd-bulk-delete-icon { width: 15px; height: 15px; fill: #ffffff; }

        #permintaan-data-table table { width: 100% !important; min-width: 850px !important; }
        #permintaan-data-table .request-table th,
        #permintaan-data-table .request-table td { text-align: center !important; vertical-align: middle !important; }
        #permintaan-data-table .request-table .pd-col-check { width: 40px; white-space: nowrap; text-align: center !important; }
        #permintaan-data-table .request-table .pd-col-no { width: 50px; white-space: nowrap; text-align: center !important; }
        #permintaan-data-table .request-table .pd-col-nama { text-align: left !important; min-width: 200px; }
        #permintaan-data-table .request-table .pd-col-instansi { min-width: 160px; text-align: center !important; }
        #permintaan-data-table .request-table .pd-col-tanggal { width: 150px; white-space: nowrap; text-align: center !important; }
        #permintaan-data-table .request-table .pd-col-status { width: 170px; white-space: nowrap; text-align: center !important; }
        #permintaan-data-table .request-table .pd-col-aksi { width: 100px; white-space: nowrap; text-align: center !important; }
        .pd-action-btns-wrap { display: inline-flex; align-items: center; justify-content: center; gap: 6px; vertical-align: middle; }
        </style>

        <div class="pd-request-table-toolbar">
            <form method="get" class="pd-filter-form" id="permintaan-data-filter-form" action="<?php echo BASE_PATH; ?>/dashboard/permintaan-data#permintaan-data-table">
                <input type="text" name="q" id="permintaan-data-search" value="<?php echo htmlspecialchars($filterSearch, ENT_QUOTES, "UTF-8"); ?>" placeholder="Cari no. tiket, nama, email, no. hp, instansi..." class="pd-search-input">

                <div class="pd-date-range-container" id="pd-date-range-wrap">
                    <svg class="pd-cal-icon" viewBox="0 0 24 24"><path d="M19 4h-1V2h-2v2H8V2H6v2H5c-1.11 0-1.99.9-1.99 2L3 20c0 1.1.89 2 2 2h14c1.1 0 2-.9 2-2V6c0-1.1-.9-2-2-2zm0 16H5V10h14v10zm0-12H5V6h14v2z"/></svg>
                    <input type="text" id="pd-date-range-display" class="pd-date-range-input" placeholder="dd/mm/yyyy → dd/mm/yyyy">
                    <input type="hidden" name="tgl_mulai" id="pd-tgl-mulai" value="<?php echo htmlspecialchars($filterTglMulai, ENT_QUOTES, "UTF-8"); ?>">
                    <input type="hidden" name="tgl_selesai" id="pd-tgl-selesai" value="<?php echo htmlspecialchars($filterTglSelesai, ENT_QUOTES, "UTF-8"); ?>">
                    <button type="button" id="pd-clear-date-btn" title="Hapus Tanggal" class="pd-clear-date-btn <?php echo ($filterTglMulai !== "" || $filterTglSelesai !== "") ? 'visible' : ''; ?>">&times;</button>

                    <div class="pd-datepicker-popover" id="pd-dp-popover">
                        <div class="pd-dp-header">
                            <button type="button" class="pd-dp-nav-btn" id="pd-dp-prev">&lsaquo;</button>
                            <div class="pd-dp-month-title" id="pd-dp-title">
                                <select id="pd-dp-month-select" class="pd-dp-select" aria-label="Pilih Bulan"></select>
                                <select id="pd-dp-year-select" class="pd-dp-select" aria-label="Pilih Tahun"></select>
                            </div>
                            <button type="button" class="pd-dp-nav-btn" id="pd-dp-next">&rsaquo;</button>
                        </div>
                        <div class="pd-dp-weekdays"><div>Min</div><div>Sen</div><div>Sel</div><div>Rab</div><div>Kam</div><div>Jum</div><div>Sab</div></div>
                        <div class="pd-dp-days" id="pd-dp-days-grid"></div>
                        <div class="pd-dp-footer">
                            <span class="pd-dp-hint" id="pd-dp-hint">Pilih rentang tanggal</span>
                            <button type="button" class="pd-dp-today-btn" id="pd-dp-today">Hari Ini</button>
                        </div>
                    </div>
                </div>

                <select name="status_permintaan" id="permintaan-data-status" class="pd-status-select">
                    <option value="semua" <?php echo $filterStatusPermintaan === "semua" ? "selected" : ""; ?>>Semua Status</option>
                    <?php foreach ($allowedStatusFilter as $opt): ?>
                        <option value="<?php echo htmlspecialchars($opt, ENT_QUOTES, "UTF-8"); ?>" <?php echo $filterStatusPermintaan === $opt ? "selected" : ""; ?>><?php echo htmlspecialchars($opt, ENT_QUOTES, "UTF-8"); ?></option>
                    <?php endforeach; ?>
                </select>

                <div class="dashboard-filter-actions">
                <button type="submit" class="btn pd-btn-filter-main">
                    <svg viewBox="0 0 24 24" style="width: 15px; height: 15px; fill: currentColor;"><path d="M10 18h4v-2h-4v2zM3 6v2h18V6H3zm3 7h12v-2H6v2z"/></svg>
                    Filter
                </button>

                <a href="<?php echo BASE_PATH; ?>/dashboard/permintaan-data#permintaan-data-table" class="btn pd-btn-reset-main" id="permintaan-data-reset" title="Refresh / Reset Filter" aria-label="Reset Filter">
                    <svg viewBox="0 0 24 24" style="width: 16px; height: 16px; fill: currentColor;"><path d="M17.65 6.35A7.958 7.958 0 0 0 12 4c-4.42 0-7.99 3.58-7.99 8s3.57 8 7.99 8c3.73 0 6.84-2.55 7.73-6h-2.08A5.99 5.99 0 0 1 12 18c-3.31 0-6-2.69-6-6s2.69-6 6-6c1.66 0 3.14.69 4.22 1.78L13 11h7V4l-2.35 2.35z"/></svg>
                </a>

                <a id="permintaan-data-export-btn" class="btn pd-btn-export-main"
                   href="<?php echo BASE_PATH; ?>/dashboard/permintaan-data?export=1&q=<?php echo urlencode($filterSearch); ?>&tgl_mulai=<?php echo urlencode($filterTglMulai); ?>&tgl_selesai=<?php echo urlencode($filterTglSelesai); ?>&status_permintaan=<?php echo urlencode($filterStatusPermintaan); ?>"
                   style="display:inline-flex;align-items:center;gap:6px;">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:14px;height:14px;"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" x2="12" y1="15" y2="3"/></svg>
                    Ekspor
                </a>
                </div>
            </form>
        </div>

        <?php if ($_SESSION['role'] === 'admin'): ?>
        <!-- Bulk Action Bar -->
        <div class="pd-bulk-bar" id="pd-bulk-bar">
            <div class="pd-bulk-left">
                <div class="pd-bulk-info-badge">
                    <div>
                        <div class="pd-bulk-count-text" id="pd-bulk-count-text">0 data dipilih</div>
                        <div class="pd-bulk-subtext">Pilih beberapa data untuk melakukan aksi massal.</div>
                    </div>
                </div>
            </div>
            <div class="pd-bulk-right">
                <button type="button" class="pd-btn-bulk-reset" id="pd-bulk-reset-btn">
                    <svg viewBox="0 0 24 24" class="pd-bulk-reset-icon"><path d="M17.65 6.35A7.958 7.958 0 0 0 12 4c-4.42 0-7.99 3.58-7.99 8s3.57 8 7.99 8c3.73 0 6.84-2.55 7.73-6h-2.08A5.99 5.99 0 0 1 12 18c-3.31 0-6-2.69-6-6s2.69-6 6-6c1.66 0 3.14.69 4.22 1.78L13 11h7V4l-2.35 2.35z"/></svg>
                    <span>Reset</span>
                </button>
                <button type="button" class="pd-btn-bulk-delete" id="pd-bulk-opt-delete" data-action="bulk_delete">
                    <svg viewBox="0 0 24 24" class="pd-bulk-delete-icon"><path d="M6 19c0 1.1.9 2 2 2h8c1.1 0 2-.9 2-2V7H6v12zM19 4h-3.5l-1-1h-5l-1 1H5v2h14V4z"/></svg>
                    <span>Hapus</span>
                </button>
            </div>
        </div>

        <!-- Form tersembunyi untuk submit Bulk Action -->
        <form id="pd-bulk-form" method="post" action="<?php echo BASE_PATH; ?>/dashboard/permintaan-data">
            <input type="hidden" name="action" id="pd-bulk-action-input" value="">
            <div id="pd-bulk-ids-holder"></div>
            <?php echo csrf_field(); ?>
        </form>
        <?php endif; ?>

        <div class="request-table-scroll">
            <table class="request-table">
                <thead>
                    <tr>
                        <?php if ($_SESSION['role'] === 'admin'): ?>
                        <th class="pd-col-check" style="width: 40px; text-align: center;"><input type="checkbox" id="pd-header-check" class="pd-checkbox"></th>
                        <?php endif; ?>
                        <th class="pd-col-no">No</th>
                        <th class="pd-col-nama">Nama / No. Tiket</th>
                        <th class="pd-col-instansi">Instansi/Perusahaan</th>
                        <th class="pd-col-tanggal">Tanggal Pengajuan</th>
                        <th class="pd-col-status">Status Permintaan</th>
                        <th class="pd-col-aksi">Aksi</th>
                    </tr>
                </thead>
                <tbody id="permintaan-data-tbody"><?php echo renderPermintaanDataRows($items, $offset); ?></tbody>
            </table>
        </div>

        <div id="permintaan-data-pagination"><?php echo renderPermintaanDataPagination($totalPages, $page, $filterSearch, $filterTglMulai, $filterTglSelesai, $filterStatusPermintaan); ?></div>
    </section>
</section>



<script>
document.addEventListener("DOMContentLoaded", function () {
    const filterForm = document.getElementById("permintaan-data-filter-form");
    const searchInput = document.getElementById("permintaan-data-search");
    const tableWrap = document.getElementById("permintaan-data-table");
    const tbodyEl = document.getElementById("permintaan-data-tbody");
    const paginationEl = document.getElementById("permintaan-data-pagination");
    const exportBtn = document.getElementById("permintaan-data-export-btn");
    const statusSelect = document.getElementById("permintaan-data-status");
    const tglMulaiEl = document.getElementById("pd-tgl-mulai");
    const tglSelesaiEl = document.getElementById("pd-tgl-selesai");
    const resetBtn = document.getElementById("permintaan-data-reset");

    if (filterForm && searchInput && tableWrap && tbodyEl && paginationEl) {
        let searchDebounce;
        let activeRequestController = null;

        function applyLoadingState(isLoading) {
            tableWrap.style.transition = "opacity .18s ease";
            tableWrap.style.opacity = isLoading ? "0.65" : "1";
        }

        function updateExportLink() {
            if (!exportBtn) return;
            const exportParams = new URLSearchParams();
            exportParams.set("export", "1");
            exportParams.set("q", searchInput.value.trim());
            exportParams.set("tgl_mulai", tglMulaiEl ? tglMulaiEl.value : "");
            exportParams.set("tgl_selesai", tglSelesaiEl ? tglSelesaiEl.value : "");
            exportParams.set("status_permintaan", statusSelect ? statusSelect.value : "semua");
            exportBtn.setAttribute("href", "<?php echo BASE_PATH; ?>/dashboard/permintaan-data?" + exportParams.toString());
        }

        async function loadFilteredData(page = 1, pushUrl = true) {
            const params = new URLSearchParams();
            params.set("ajax", "1");
            params.set("q", searchInput.value.trim());
            params.set("tgl_mulai", tglMulaiEl ? tglMulaiEl.value : "");
            params.set("tgl_selesai", tglSelesaiEl ? tglSelesaiEl.value : "");
            params.set("status_permintaan", statusSelect ? statusSelect.value : "semua");
            params.set("page", String(page));

            if (activeRequestController) activeRequestController.abort();
            activeRequestController = new AbortController();
            applyLoadingState(true);

            try {
                const response = await fetch("<?php echo BASE_PATH; ?>/dashboard/permintaan-data?" + params.toString(), {
                    method: "GET",
                    headers: { "X-Requested-With": "XMLHttpRequest" },
                    signal: activeRequestController.signal
                });
                if (!response.ok) throw new Error("Gagal memuat data.");
                const result = await response.json();

                tbodyEl.innerHTML = result.rowsHtml || "";
                paginationEl.innerHTML = result.paginationHtml || "";
                if (typeof updateBulkUI === "function") updateBulkUI();

                if (pushUrl) {
                    const urlParams = new URLSearchParams();
                    if (searchInput.value.trim() !== "") urlParams.set("q", searchInput.value.trim());
                    if (tglMulaiEl && tglMulaiEl.value !== "") urlParams.set("tgl_mulai", tglMulaiEl.value);
                    if (tglSelesaiEl && tglSelesaiEl.value !== "") urlParams.set("tgl_selesai", tglSelesaiEl.value);
                    if (statusSelect && statusSelect.value !== "semua") urlParams.set("status_permintaan", statusSelect.value);
                    if (page > 1) urlParams.set("page", String(page));
                    const nextUrl = "<?php echo BASE_PATH; ?>/dashboard/permintaan-data" + (urlParams.toString() ? "?" + urlParams.toString() : "") + "#permintaan-data-table";
                    window.history.replaceState({}, "", nextUrl);
                }
                updateExportLink();
            } catch (err) {
                if (err.name !== "AbortError") console.error(err);
            } finally {
                applyLoadingState(false);
            }
        }

        searchInput.addEventListener("input", function () {
            updateExportLink();
        });

        filterForm.addEventListener("submit", function (event) {
            event.preventDefault();
            loadFilteredData(1, true);
        });

        if (statusSelect) statusSelect.addEventListener("change", function () { updateExportLink(); });

        if (resetBtn) {
            resetBtn.addEventListener("click", function (event) {
                event.preventDefault();
                searchInput.value = "";
                if (statusSelect) statusSelect.value = "semua";
                const clearDateBtn = document.getElementById("pd-clear-date-btn");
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
    }

    // Bulk Action Controller
    const headerCheck = document.getElementById("pd-header-check");
    const countText = document.getElementById("pd-bulk-count-text");
    const bulkResetBtn = document.getElementById("pd-bulk-reset-btn");
    const bulkForm = document.getElementById("pd-bulk-form");
    const bulkActionInput = document.getElementById("pd-bulk-action-input");
    const idsHolder = document.getElementById("pd-bulk-ids-holder");

    const selectedBulkIds = new Set();

    function updateBulkUI() {
        const visibleChecks = Array.from(document.querySelectorAll(".pd-item-check"));
        visibleChecks.forEach(function (ch) {
            ch.checked = selectedBulkIds.has(String(ch.value));
        });
        const totalCount = selectedBulkIds.size;
        if (countText) countText.textContent = totalCount + " data dipilih";
        const isAllVisibleChecked = visibleChecks.length > 0 && visibleChecks.every(function (ch) {
            return selectedBulkIds.has(String(ch.value));
        });
        if (headerCheck) headerCheck.checked = isAllVisibleChecked;
    }
    window.updateBulkUI = updateBulkUI;

    function toggleAllVisible(checked) {
        document.querySelectorAll(".pd-item-check").forEach(function (ch) {
            const val = String(ch.value);
            if (checked) selectedBulkIds.add(val); else selectedBulkIds.delete(val);
        });
        updateBulkUI();
    }

    function resetBulkSelection() {
        selectedBulkIds.clear();
        updateBulkUI();
    }
    window.resetBulkSelection = resetBulkSelection;

    if (headerCheck) {
        headerCheck.addEventListener("change", function () { toggleAllVisible(headerCheck.checked); });
    }
    if (bulkResetBtn) {
        bulkResetBtn.addEventListener("click", function () { resetBulkSelection(); });
    }
    document.addEventListener("change", function (e) {
        if (e.target && e.target.classList.contains("pd-item-check")) {
            const val = String(e.target.value);
            if (e.target.checked) selectedBulkIds.add(val); else selectedBulkIds.delete(val);
            updateBulkUI();
        }
    });

    document.querySelectorAll("#pd-bulk-bar button[data-action]").forEach(function (itemBtn) {
        itemBtn.addEventListener("click", function () {
            const action = itemBtn.getAttribute("data-action");
            if (selectedBulkIds.size === 0) {
                alert("Silakan pilih minimal satu data terlebih dahulu.");
                return;
            }
            const count = selectedBulkIds.size;
            let confirmMsg = "";
            if (action === "bulk_delete") {
                confirmMsg = "Yakin ingin menghapus " + count + " data permintaan yang dipilih? Tindakan ini tidak dapat dibatalkan.";
            }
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

    // Custom Single-Calendar Range Datepicker
    (function () {
        const wrapEl = document.getElementById("pd-date-range-wrap");
        const displayEl = document.getElementById("pd-date-range-display");
        const tglMulaiInput = document.getElementById("pd-tgl-mulai");
        const tglSelesaiInput = document.getElementById("pd-tgl-selesai");
        const clearBtn = document.getElementById("pd-clear-date-btn");
        const popover = document.getElementById("pd-dp-popover");
        const titleEl = document.getElementById("pd-dp-title");
        const monthSelect = document.getElementById("pd-dp-month-select");
        const yearSelect = document.getElementById("pd-dp-year-select");
        const daysGrid = document.getElementById("pd-dp-days-grid");
        const prevBtn = document.getElementById("pd-dp-prev");
        const nextBtn = document.getElementById("pd-dp-next");
        const todayBtn = document.getElementById("pd-dp-today");
        const hintEl = document.getElementById("pd-dp-hint");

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
                emptyCell.className = "pd-dp-day empty";
                daysGrid.appendChild(emptyCell);
            }

            for (let d = 1; d <= daysInMonth; d++) {
                const mStr = String(viewMonth + 1).padStart(2, '0');
                const dStr = String(d).padStart(2, '0');
                const curYmd = `${viewYear}-${mStr}-${dStr}`;

                const dayCell = document.createElement("div");
                dayCell.className = "pd-dp-day";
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
                        daysGrid.querySelectorAll(".pd-dp-day[data-ymd]").forEach(function (cell) {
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
            if (e.target.closest("#pd-clear-date-btn")) return;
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

<script>
    (() => {
        const modalHash = window.location.hash;
        if (!/^#modal-edit-\d+$/.test(modalHash)) return;

        const modal = document.getElementById(modalHash.slice(1));
        if (!modal) return;

        modal.classList.add("is-open");
        modal.setAttribute("aria-hidden", "false");
        document.body.classList.add("modal-open");
    })();
</script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
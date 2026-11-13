<?php
$pageTitle = "Permintaan Data - Website Informasi BMKG";
require_once __DIR__ . '/../../config/koneksi.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/ikm.php';
require_once __DIR__ . '/../../includes/permintaan-data-ticket-security.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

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

function storePermintaanKtp(array $upload, string $uploadDirectory, int $maxBytes, array &$errors): string
{
    $errorCode = (int) ($upload["error"] ?? UPLOAD_ERR_NO_FILE);
    if ($errorCode !== UPLOAD_ERR_OK) {
        $errors[] = $errorCode === UPLOAD_ERR_NO_FILE
            ? "Upload Kartu Tanda Penduduk (KTP) wajib diisi."
            : "Upload KTP gagal. Silakan coba kembali.";
        return "";
    }
    if ((int) ($upload["size"] ?? 0) > $maxBytes) {
        $errors[] = "Ukuran file KTP terlalu besar. Maksimal 20MB.";
        return "";
    }

    $tmpPath = (string) ($upload["tmp_name"] ?? "");
    $extension = strtolower(pathinfo((string) ($upload["name"] ?? ""), PATHINFO_EXTENSION));
    $mimeExtensions = [
        "application/pdf" => ["pdf"],
        "image/jpeg" => ["jpg", "jpeg"],
        "image/png" => ["png"],
        "image/webp" => ["webp"],
    ];
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    if ($finfo === false) {
        $errors[] = "Tipe file KTP tidak dapat diperiksa.";
        return "";
    }
    $mime = finfo_file($finfo, $tmpPath);
    finfo_close($finfo);

    if (!is_string($mime) || !isset($mimeExtensions[$mime]) || !in_array($extension, $mimeExtensions[$mime], true)) {
        $errors[] = "KTP harus berformat PDF, JPG, PNG, atau WEBP.";
        return "";
    }

    if (!is_dir($uploadDirectory) && !mkdir($uploadDirectory, 0770, true) && !is_dir($uploadDirectory)) {
        $errors[] = "Folder penyimpanan KTP tidak dapat disiapkan.";
        return "";
    }

    $fileName = "ktp-" . date("YmdHis") . "-" . bin2hex(random_bytes(4)) . "." . $extension;
    if (!move_uploaded_file($tmpPath, $uploadDirectory . DIRECTORY_SEPARATOR . $fileName)) {
        $errors[] = "Gagal menyimpan file KTP.";
        return "";
    }

    return $fileName;
}

function cleanMultiline(string $value): string
{
    $value = trim($value);
    $value = preg_replace("/\\r\\n?/", "\n", $value);
    $value = preg_replace("/\\n{3,}/", "\n\n", $value);
    return is_string($value) ? $value : "";
}

function formatTanggalIndoPublic(string $date): string
{
    if (!preg_match("/^\\d{4}-\\d{2}-\\d{2}$/", $date)) {
        return $date;
    }
    $months = [
        "01" => "Januari", "02" => "Februari", "03" => "Maret", "04" => "April",
        "05" => "Mei", "06" => "Juni", "07" => "Juli", "08" => "Agustus",
        "09" => "September", "10" => "Oktober", "11" => "November", "12" => "Desember",
    ];
    [$year, $month, $day] = explode("-", $date);
    return (int) $day . " " . ($months[$month] ?? $month) . " " . $year;
}

function formatTanggalUnggahHasilPenelitian(string $filePath): string
{
    $fileName = basename($filePath);
    if (preg_match('/^hasil-penelitian-(\d{14})-[a-f0-9]{8}\.pdf$/i', $fileName, $matches) !== 1) {
        return "Tanggal unggah tidak tersedia";
    }

    $uploadedAt = DateTimeImmutable::createFromFormat("!YmdHis", $matches[1]);
    if ($uploadedAt === false || $uploadedAt->format("YmdHis") !== $matches[1]) {
        return "Tanggal unggah tidak tersedia";
    }

    return formatTanggalIndoPublic($uploadedAt->format("Y-m-d"));
}

function storePermintaanPdfUpload(array $upload, string $uploadDirectory, string $filePrefix, int $maxBytes, bool $required, array &$errors, string $requiredMessage, string $relativeDirectory = "assets/uploads/permintaan-data"): string
{
    $errorCode = (int) ($upload["error"] ?? UPLOAD_ERR_NO_FILE);
    if ($errorCode === UPLOAD_ERR_NO_FILE && !$required) {
        return "";
    }
    if ($errorCode !== UPLOAD_ERR_OK) {
        $errors[] = $errorCode === UPLOAD_ERR_NO_FILE ? $requiredMessage : "Upload dokumen PDF gagal. Silakan coba kembali.";
        return "";
    }
    if ((int) ($upload["size"] ?? 0) > $maxBytes) {
        $errors[] = "Ukuran dokumen PDF terlalu besar. Maksimal 20MB.";
        return "";
    }

    $tmpPath = (string) ($upload["tmp_name"] ?? "");
    $extension = strtolower(pathinfo((string) ($upload["name"] ?? ""), PATHINFO_EXTENSION));
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    if ($finfo === false) {
        $errors[] = "Tipe dokumen PDF tidak dapat diperiksa.";
        return "";
    }
    $mime = finfo_file($finfo, $tmpPath);
    finfo_close($finfo);
    if ($extension !== "pdf" || $mime !== "application/pdf") {
        $errors[] = "Dokumen harus berformat PDF.";
        return "";
    }

    if (!is_dir($uploadDirectory) && !mkdir($uploadDirectory, 0770, true) && !is_dir($uploadDirectory)) {
        $errors[] = "Folder penyimpanan dokumen tidak dapat disiapkan.";
        return "";
    }
    $fileName = $filePrefix . "-" . date("YmdHis") . "-" . bin2hex(random_bytes(4)) . ".pdf";
    if (!move_uploaded_file($tmpPath, $uploadDirectory . DIRECTORY_SEPARATOR . $fileName)) {
        $errors[] = "Gagal menyimpan dokumen PDF.";
        return "";
    }
    return trim($relativeDirectory, "/") . "/" . $fileName;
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

ensurePermintaanDataTable($koneksi);

$contactPersonNumber = '';
$contactPersonResult = $koneksi->query("SELECT nomor_contact_person FROM permintaan_data_pengaturan WHERE id = 1 LIMIT 1");
if ($contactPersonResult instanceof mysqli_result) {
    $contactPersonRow = $contactPersonResult->fetch_assoc();
    $contactPersonNumber = trim((string) ($contactPersonRow['nomor_contact_person'] ?? ''));
    $contactPersonResult->free();
}
$contactPersonWhatsapp = preg_replace('/\D/', '', $contactPersonNumber);
if (is_string($contactPersonWhatsapp) && str_starts_with($contactPersonWhatsapp, '0')) {
    $contactPersonWhatsapp = '62' . substr($contactPersonWhatsapp, 1);
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    // Verifikasi CSRF token sebelum memproses action apapun
    if (!verify_csrf_token()) {
        $_SESSION["flash_message"] = "Terjadi kesalahan, silakan coba lagi.";
        $_SESSION["flash_type"] = "error";
        header("Location: " . BASE_PATH . "/permintaan-data");
        exit;
    }

    $action = (string) ($_POST["action"] ?? "create");
    $ticketProtectedActions = ["check_ticket", "upload_bukti_pembayaran", "upload_bukti_kuesioner", "upload_hasil_penelitian"];
    if (in_array($action, $ticketProtectedActions, true)) {
        $retryAfter = consumePermintaanTicketAttempt($koneksi);
        if ($retryAfter > 0) {
            $retryMinutes = (int) ceil($retryAfter / 60);
            $_SESSION["flash_message"] = "Batas percobaan pengecekan tiket tercapai. Silakan coba lagi dalam {$retryMinutes} menit.";
            $_SESSION["flash_type"] = "error";
            header("Location: " . BASE_PATH . "/permintaan-data?tab=cek-tiket");
            exit;
        }
    }

    if ($action === "create") {
        $nama = cleanText((string) ($_POST["nama_lengkap"] ?? ""));
        $instansi = cleanText((string) ($_POST["instansi"] ?? ""));
        $jabatan = cleanText((string) ($_POST["jabatan"] ?? ""));
        $alamat = cleanMultiline((string) ($_POST["alamat"] ?? ""));
        $noHpWa = cleanText((string) ($_POST["no_hp_wa"] ?? ""));
        $email = cleanText((string) ($_POST["email"] ?? ""));
        $kebutuhanData = cleanMultiline((string) ($_POST["kebutuhan_data"] ?? ""));
        $periodeWaktu = cleanText((string) ($_POST["periode_waktu"] ?? ""));
        $lokasiWilayah = cleanText((string) ($_POST["lokasi_wilayah"] ?? ""));
        $caraPengambilan = "Diunggah melalui Website";
        $tarifNolRupiah = (string) ($_POST["tarif_nol_rupiah"] ?? "") === "1" ? 1 : 0;
        $tanggalPermintaan = date("Y-m-d");

        $errors = [];
        if ($nama === "") $errors[] = "Nama wajib diisi.";
        if ($instansi === "") $errors[] = "Nama Instansi/Perusahaan wajib diisi.";
        if ($jabatan === "") $errors[] = "Status/Jabatan wajib diisi.";
        if ($alamat === "") $errors[] = "Alamat wajib diisi.";
        if ($noHpWa === "") $errors[] = "No. Handphone wajib diisi.";
        if ($email === "" || !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = "Email wajib diisi dengan format valid.";
        if ($kebutuhanData === "") $errors[] = "Rincian Informasi/jasa yang diperlukan wajib diisi.";
        if ($periodeWaktu === "") $errors[] = "Periode/tanggal/jam wajib diisi.";
        if ($lokasiWilayah === "") $errors[] = "Lokasi/Wilayah wajib diisi.";

        $suratPath = "";
        $fileKtp = "";
        $hasNewFile = isset($_FILES["surat_permohonan"]) && is_array($_FILES["surat_permohonan"]) && (($_FILES["surat_permohonan"]["error"] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE);
        if (!$hasNewFile) {
            $errors[] = "Upload Surat Permohonan (PDF) wajib diisi.";
        } else {
            if (($_FILES["surat_permohonan"]["error"] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
                $errors[] = "Upload surat gagal. Kode error: " . (int) ($_FILES["surat_permohonan"]["error"] ?? 0);
            } elseif (($_FILES["surat_permohonan"]["size"] ?? 0) > $maxPdfBytes) {
                $errors[] = "Ukuran surat terlalu besar. Maksimal 20MB.";
            } else {
                $tmpPath = (string) ($_FILES["surat_permohonan"]["tmp_name"] ?? "");
                $originalName = (string) ($_FILES["surat_permohonan"]["name"] ?? "");
                $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
                $mime = (string) (mime_content_type($tmpPath) ?: "");
                if ($ext !== "pdf" || $mime !== "application/pdf") {
                    $errors[] = "Surat permohonan harus berformat PDF.";
                } else {
                    $fileName = "permintaan-data-" . date("YmdHis") . "-" . bin2hex(random_bytes(4)) . ".pdf";
                    $targetFs = $uploadDirFs . "/" . $fileName;
                    if (@move_uploaded_file($tmpPath, $targetFs)) {
                        $suratPath = $uploadDirWeb . "/" . $fileName;
                    } else {
                        $errors[] = "Gagal menyimpan file surat.";
                    }
                }
            }
        }

        $proposalPath = "";
        $hasProposalFile = isset($_FILES["proposal"]) && is_array($_FILES["proposal"]) && (($_FILES["proposal"]["error"] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE);
        if ($tarifNolRupiah === 1 && !$hasProposalFile) {
            $errors[] = "Proposal wajib diunggah untuk permintaan tarif nol rupiah.";
        }
        if ($hasProposalFile) {
            if (($_FILES["proposal"]["error"] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
                $errors[] = "Upload proposal gagal. Kode error: " . (int) ($_FILES["proposal"]["error"] ?? 0);
            } elseif (($_FILES["proposal"]["size"] ?? 0) > $maxPdfBytes) {
                $errors[] = "Ukuran proposal terlalu besar. Maksimal 20MB.";
            } else {
                $tmpPropPath = (string) ($_FILES["proposal"]["tmp_name"] ?? "");
                $propOrigName = (string) ($_FILES["proposal"]["name"] ?? "");
                $propExt = strtolower(pathinfo($propOrigName, PATHINFO_EXTENSION));
                $allowedPropExts = ["pdf", "doc", "docx", "jpg", "jpeg", "png"];
                if (!in_array($propExt, $allowedPropExts, true)) {
                    $errors[] = "Proposal harus berformat PDF, Word (DOC/DOCX), atau Gambar (JPG/PNG).";
                } else {
                    $propFileName = "proposal-" . date("YmdHis") . "-" . bin2hex(random_bytes(4)) . "." . $propExt;
                    $propTargetFs = $uploadDirFs . "/" . $propFileName;
                    if (@move_uploaded_file($tmpPropPath, $propTargetFs)) {
                        $proposalPath = $uploadDirWeb . "/" . $propFileName;
                    } else {
                        $errors[] = "Gagal menyimpan file proposal.";
                    }
                }
            }
        }

        $suratTarifNolPath = "";
        $suratPernyataanNolPath = "";
        if ($tarifNolRupiah === 1) {
            $suratTarifNolPath = storePermintaanPdfUpload(
                is_array($_FILES["surat_tarif_nol_rupiah"] ?? null) ? $_FILES["surat_tarif_nol_rupiah"] : [],
                $uploadDirFs,
                "surat-tarif-nol-rupiah",
                $maxPdfBytes,
                true,
                $errors,
                "Surat Permohonan Tarif Nol Rupiah wajib diunggah."
            );
            $suratPernyataanNolPath = storePermintaanPdfUpload(
                is_array($_FILES["surat_pernyataan_nol_rupiah"] ?? null) ? $_FILES["surat_pernyataan_nol_rupiah"] : [],
                $uploadDirFs,
                "surat-pernyataan-nol-rupiah",
                $maxPdfBytes,
                true,
                $errors,
                "Surat Pernyataan wajib diunggah."
            );
        }

        $ktpUploadDirectory = __DIR__ . "/../../storage/permintaan-data-ktp";
        $fileKtp = storePermintaanKtp(
            is_array($_FILES["file_ktp"] ?? null) ? $_FILES["file_ktp"] : [],
            $ktpUploadDirectory,
            $maxPdfBytes,
            $errors
        );

        if (count($errors) > 0) {
            foreach ([$suratPath, $proposalPath, $suratTarifNolPath, $suratPernyataanNolPath] as $uploadedPath) {
                if ($uploadedPath !== "") {
                    $uploadedFile = __DIR__ . "/../../public/" . ltrim($uploadedPath, "/");
                    if (is_file($uploadedFile)) {
                        unlink($uploadedFile);
                    }
                }
            }
            if ($fileKtp !== "" && is_file($ktpUploadDirectory . DIRECTORY_SEPARATOR . $fileKtp)) {
                unlink($ktpUploadDirectory . DIRECTORY_SEPARATOR . $fileKtp);
            }
            $_SESSION["flash_message"] = implode(" ", $errors);
            $_SESSION["flash_type"] = "error";
            header("Location: " . BASE_PATH . "/permintaan-data");
            exit;
        } else {
            $stmt = $koneksi->prepare("INSERT INTO permintaan_data (nama_lengkap, email, file_ktp, no_hp_wa, kebutuhan_data, surat_permohonan, proposal, status, instansi, jabatan, alamat, periode_waktu, lokasi_wilayah, cara_pengambilan, nomor_tiket, status_permintaan, tanggal_permintaan_data, tarif_nol_rupiah, surat_tarif_nol_rupiah, surat_pernyataan_nol_rupiah) VALUES (?, ?, ?, ?, ?, ?, ?, 'belum selesai', ?, ?, ?, ?, ?, ?, ?, 'Diterima', ?, ?, ?, ?)");
            if ($stmt) {
                $nomorTiket = '';
                $ok = false;
                for ($ticketAttempt = 0; $ticketAttempt < 5; $ticketAttempt++) {
                    $nomorTiket = generatePermintaanTicketNumber($tanggalPermintaan);
                    $stmt->bind_param("sssssssssssssssiss", $nama, $email, $fileKtp, $noHpWa, $kebutuhanData, $suratPath, $proposalPath, $instansi, $jabatan, $alamat, $periodeWaktu, $lokasiWilayah, $caraPengambilan, $nomorTiket, $tanggalPermintaan, $tarifNolRupiah, $suratTarifNolPath, $suratPernyataanNolPath);
                    $ok = $stmt->execute();
                    if ($ok || $stmt->errno !== 1062) {
                        break;
                    }
                }
                $stmt->close();
                if ($ok) {
                    $_SESSION["success_ticket"] = $nomorTiket;
                    header("Location: " . BASE_PATH . "/permintaan-data?success=1");
                    exit;
                } else {
                    foreach ([$suratPath, $proposalPath, $suratTarifNolPath, $suratPernyataanNolPath] as $uploadedPath) {
                        if ($uploadedPath !== "") {
                            $uploadedFile = __DIR__ . "/../../public/" . ltrim($uploadedPath, "/");
                            if (is_file($uploadedFile)) {
                                unlink($uploadedFile);
                            }
                        }
                    }
                    if ($fileKtp !== "" && is_file($ktpUploadDirectory . DIRECTORY_SEPARATOR . $fileKtp)) {
                        unlink($ktpUploadDirectory . DIRECTORY_SEPARATOR . $fileKtp);
                    }
                    $_SESSION["flash_message"] = "Gagal menyimpan permintaan data.";
                    $_SESSION["flash_type"] = "error";
                }
            } else {
                foreach ([$suratPath, $proposalPath, $suratTarifNolPath, $suratPernyataanNolPath] as $uploadedPath) {
                    if ($uploadedPath !== "") {
                        $uploadedFile = __DIR__ . "/../../public/" . ltrim($uploadedPath, "/");
                        if (is_file($uploadedFile)) {
                            unlink($uploadedFile);
                        }
                    }
                }
                if ($fileKtp !== "" && is_file($ktpUploadDirectory . DIRECTORY_SEPARATOR . $fileKtp)) {
                    unlink($ktpUploadDirectory . DIRECTORY_SEPARATOR . $fileKtp);
                }
                $_SESSION["flash_message"] = "Gagal menyiapkan penyimpanan permintaan data.";
                $_SESSION["flash_type"] = "error";
            }
        }
        header("Location: " . BASE_PATH . "/permintaan-data");
        exit;
    }

    if ($action === "upload_bukti_pembayaran") {
        $tiketNo = cleanText((string) ($_POST["nomor_tiket"] ?? ""));
        
        $errors = [];
        $filePath = "";
        
        $hasFile = isset($_FILES["bukti_pembayaran"]) && is_array($_FILES["bukti_pembayaran"]) && ($_FILES["bukti_pembayaran"]["error"] !== UPLOAD_ERR_NO_FILE);
        if (!$hasFile) {
            $errors[] = "File bukti pembayaran wajib diunggah.";
        } else {
            if ($_FILES["bukti_pembayaran"]["error"] !== UPLOAD_ERR_OK) {
                $errors[] = "Gagal mengunggah file. Error code: " . $_FILES["bukti_pembayaran"]["error"];
            } else {
                $tmpPath = $_FILES["bukti_pembayaran"]["tmp_name"];
                $origName = $_FILES["bukti_pembayaran"]["name"];
                $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
                $allowed = ["pdf", "jpg", "jpeg", "png"];
                if (!in_array($ext, $allowed, true)) {
                    $errors[] = "File harus berformat PDF atau Gambar (JPG/PNG).";
                } else {
                    $newFileName = "pembayaran-" . date("YmdHis") . "-" . bin2hex(random_bytes(4)) . "." . $ext;
                    $uploadDirBukti = __DIR__ . "/../../public/assets/uploads/bukti-pembayaran";
                    if (!is_dir($uploadDirBukti)) {
                        @mkdir($uploadDirBukti, 0775, true);
                    }
                    $targetFs = $uploadDirBukti . "/" . $newFileName;
                    if (@move_uploaded_file($tmpPath, $targetFs)) {
                        $filePath = "assets/uploads/bukti-pembayaran/" . $newFileName;
                    } else {
                        $errors[] = "Gagal menyimpan berkas di server.";
                    }
                }
            }
        }

        if (count($errors) > 0) {
            $_SESSION["flash_message"] = implode(" ", $errors);
            $_SESSION["flash_type"] = "error";
        } else {
            $stmt = $koneksi->prepare("UPDATE permintaan_data SET bukti_pembayaran = ? WHERE nomor_tiket = ?");
            if ($stmt) {
                $stmt->bind_param("ss", $filePath, $tiketNo);
                $ok = $stmt->execute();
                $stmt->close();
                $_SESSION["flash_message"] = $ok ? "Bukti pembayaran berhasil diunggah." : "Gagal menyimpan bukti pembayaran.";
                $_SESSION["flash_type"] = $ok ? "success" : "error";
            }
        }
        $_SESSION["searched_ticket_no"] = $tiketNo;
        header("Location: " . BASE_PATH . "/permintaan-data?tab=cek-tiket");
        exit;
    }

    if ($action === "upload_bukti_kuesioner") {
        $tiketNo = cleanText((string) ($_POST["nomor_tiket"] ?? ""));
        
        $errors = [];
        $filePath = "";
        
        $hasFile = isset($_FILES["bukti_kuesioner"]) && is_array($_FILES["bukti_kuesioner"]) && ($_FILES["bukti_kuesioner"]["error"] !== UPLOAD_ERR_NO_FILE);
        if (!$hasFile) {
            $errors[] = "File bukti kuesioner wajib diunggah.";
        } else {
            if ($_FILES["bukti_kuesioner"]["error"] !== UPLOAD_ERR_OK) {
                $errors[] = "Gagal mengunggah file. Error code: " . $_FILES["bukti_kuesioner"]["error"];
            } else {
                $tmpPath = $_FILES["bukti_kuesioner"]["tmp_name"];
                $origName = $_FILES["bukti_kuesioner"]["name"];
                $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
                $allowed = ["pdf", "jpg", "jpeg", "png"];
                if (!in_array($ext, $allowed, true)) {
                    $errors[] = "File harus berformat PDF atau Gambar (JPG/PNG).";
                } else {
                    $newFileName = "kuesioner-" . date("YmdHis") . "-" . bin2hex(random_bytes(4)) . "." . $ext;
                    $uploadDirBukti = __DIR__ . "/../../public/assets/uploads/bukti-kuesioner";
                    if (!is_dir($uploadDirBukti)) {
                        @mkdir($uploadDirBukti, 0775, true);
                    }
                    $targetFs = $uploadDirBukti . "/" . $newFileName;
                    if (@move_uploaded_file($tmpPath, $targetFs)) {
                        $filePath = "assets/uploads/bukti-kuesioner/" . $newFileName;
                    } else {
                        $errors[] = "Gagal menyimpan berkas di server.";
                    }
                }
            }
        }

        if (count($errors) > 0) {
            $_SESSION["flash_message"] = implode(" ", $errors);
            $_SESSION["flash_type"] = "error";
        } else {
            $isZeroRate = false;
            $ticketStatus = "";
            $stmtTicket = $koneksi->prepare("SELECT tarif_nol_rupiah, status_permintaan, file_data, tenggat_hasil_penelitian FROM permintaan_data WHERE nomor_tiket = ? LIMIT 1");
            if ($stmtTicket) {
                $stmtTicket->bind_param("s", $tiketNo);
                $stmtTicket->execute();
                $ticketResult = $stmtTicket->get_result();
                $ticketRow = $ticketResult ? $ticketResult->fetch_assoc() : null;
                if ($ticketRow) {
                    $isZeroRate = (int) ($ticketRow["tarif_nol_rupiah"] ?? 0) === 1;
                    $ticketStatus = (string) ($ticketRow["status_permintaan"] ?? "");
                }
                if ($ticketResult) $ticketResult->free();
                $stmtTicket->close();
            }
            $ok = false;
            if ($ticketStatus !== "Pengisian Kuesioner") {
                $errors[] = "Permintaan ini belum berada pada tahap pengisian kuesioner.";
            } elseif ($isZeroRate && (trim((string) ($ticketRow["file_data"] ?? "")) === "" || trim((string) ($ticketRow["tenggat_hasil_penelitian"] ?? "")) === "")) {
                $errors[] = "Berkas data dan tenggat hasil penelitian belum tersedia. Silakan hubungi petugas.";
            } else {
                $nextStatus = $isZeroRate ? "Terima Data & Unggah Hasil" : "Terima data & Selesai";
                $requestStatus = $isZeroRate ? "belum selesai" : "selesai";
                $stmt = $koneksi->prepare("UPDATE permintaan_data SET bukti_kuesioner = ?, status_permintaan = ?, status = ? WHERE nomor_tiket = ? AND status_permintaan = 'Pengisian Kuesioner'");
                if ($stmt) {
                    $stmt->bind_param("ssss", $filePath, $nextStatus, $requestStatus, $tiketNo);
                    $ok = $stmt->execute() && $stmt->affected_rows === 1;
                    $stmt->close();
                }
                if (!$ok) {
                    $errors[] = "Gagal menyimpan bukti kuesioner. Silakan coba kembali.";
                }
            }
            if (count($errors) > 0 && $filePath !== "") {
                $savedFile = __DIR__ . "/../../public/" . ltrim($filePath, "/");
                if (is_file($savedFile)) unlink($savedFile);
            }
            $_SESSION["flash_message"] = count($errors) > 0
                ? implode(" ", $errors)
                : ($isZeroRate
                    ? "Bukti kuesioner berhasil diunggah. Data Anda kini dapat diunduh; setelah itu unggah hasil penelitian sebelum tanggal tenggat."
                    : "Bukti kuesioner berhasil diunggah. Proses permintaan data Anda telah selesai.");
            $_SESSION["flash_type"] = count($errors) > 0 ? "error" : "success";
        }
        $_SESSION["searched_ticket_no"] = $tiketNo;
        header("Location: " . BASE_PATH . "/permintaan-data?tab=cek-tiket");
        exit;
    }

    if ($action === "upload_hasil_penelitian") {
        $tiketNo = cleanText((string) ($_POST["nomor_tiket"] ?? ""));
        $errors = [];
        $isZeroRate = false;
        $ticketStatus = "";
        $deadline = "";
        $stmtTicket = $koneksi->prepare("SELECT tarif_nol_rupiah, status_permintaan, tenggat_hasil_penelitian, file_data, bukti_kuesioner FROM permintaan_data WHERE nomor_tiket = ? LIMIT 1");
        if ($stmtTicket) {
            $stmtTicket->bind_param("s", $tiketNo);
            $stmtTicket->execute();
            $ticketResult = $stmtTicket->get_result();
            $ticketRow = $ticketResult ? $ticketResult->fetch_assoc() : null;
            if ($ticketRow) {
                $isZeroRate = (int) ($ticketRow["tarif_nol_rupiah"] ?? 0) === 1;
                $ticketStatus = (string) ($ticketRow["status_permintaan"] ?? "");
                $deadline = (string) ($ticketRow["tenggat_hasil_penelitian"] ?? "");
            }
            if ($ticketResult) $ticketResult->free();
            $stmtTicket->close();
        }

        if (!$isZeroRate || !in_array($ticketStatus, ["Terima Data & Unggah Hasil", "Terima Data"], true)) {
            $errors[] = "Unggah hasil penelitian hanya tersedia untuk permintaan tarif nol rupiah pada tahap Terima Data & Unggah Hasil.";
        } elseif (trim((string) ($ticketRow["file_data"] ?? "")) === "" || trim((string) ($ticketRow["bukti_kuesioner"] ?? "")) === "" || $deadline === "") {
            $errors[] = "Berkas data, bukti kuesioner, dan tenggat hasil penelitian harus tersedia sebelum hasil penelitian diunggah.";
        }

        $filePath = "";
        if (count($errors) === 0) {
            $filePath = storePermintaanPdfUpload(
                is_array($_FILES["file_hasil_penelitian"] ?? null) ? $_FILES["file_hasil_penelitian"] : [],
                __DIR__ . "/../../public/assets/uploads/hasil-penelitian",
                "hasil-penelitian",
                $maxPdfBytes,
                true,
                $errors,
                "File hasil penelitian wajib diunggah.",
                "assets/uploads/hasil-penelitian"
            );
        }

        $ok = false;
        if (count($errors) === 0) {
            $stmt = $koneksi->prepare("UPDATE permintaan_data SET file_hasil_penelitian = ?, status_permintaan = 'Selesai', status = 'selesai' WHERE nomor_tiket = ? AND tarif_nol_rupiah = 1 AND status_permintaan = ?");
            if ($stmt) {
                $stmt->bind_param("sss", $filePath, $tiketNo, $ticketStatus);
                $ok = $stmt->execute() && $stmt->affected_rows === 1;
                $stmt->close();
            }
            if (!$ok) {
                $errors[] = "Gagal menyimpan hasil penelitian. Silakan coba kembali.";
                if ($filePath !== "") {
                    $savedFile = __DIR__ . "/../../public/" . ltrim($filePath, "/");
                    if (is_file($savedFile)) unlink($savedFile);
                }
            }
        }

        $isLate = $deadline !== "" && $deadline < date("Y-m-d");
        $_SESSION["flash_message"] = count($errors) > 0
            ? implode(" ", $errors)
            : ($isLate
                ? "Hasil penelitian berhasil diunggah setelah tenggat. Permintaan data telah selesai."
                : "Hasil penelitian berhasil diunggah. Permintaan data telah selesai.");
        $_SESSION["flash_type"] = count($errors) > 0 ? "error" : "success";
        $_SESSION["searched_ticket_no"] = $tiketNo;
        header("Location: " . BASE_PATH . "/permintaan-data?tab=cek-tiket");
        exit;
    }

    if ($action === "check_ticket") {
        $tiketNo = cleanText((string) ($_POST["ticket_no"] ?? ""));
        $_SESSION["searched_ticket_no"] = $tiketNo;
        header("Location: " . BASE_PATH . "/permintaan-data?tab=cek-tiket");
        exit;
    }
}

// Ambil dokumen referensi
$docsRes = $koneksi->query("SELECT * FROM permintaan_dokumen ORDER BY id DESC");
$documents = [];
if ($docsRes instanceof mysqli_result) {
    while ($r = $docsRes->fetch_assoc()) {
        $documents[] = $r;
    }
    $docsRes->free();
}

ensureIkmLinkTable($koneksi);
$ikmLinks = getIkmLinks($koneksi);

// Cari tiket jika di-request
$searchedTicket = null;
$searchedTicketNo = cleanText((string) ($_SESSION["searched_ticket_no"] ?? ""));
if ($searchedTicketNo !== "") {
    $stmtFind = $koneksi->prepare("SELECT * FROM permintaan_data WHERE nomor_tiket = ? LIMIT 1");
    if ($stmtFind) {
        $stmtFind->bind_param("s", $searchedTicketNo);
        $stmtFind->execute();
        $resFind = $stmtFind->get_result();
        $searchedTicket = $resFind ? $resFind->fetch_assoc() : null;
        if ($resFind) $resFind->free();
        $stmtFind->close();
    }
}

// Success ticket details
$successTicket = null;
if (isset($_GET['success']) && $_GET['success'] === '1' && isset($_SESSION['success_ticket'])) {
    $successTicketNo = $_SESSION['success_ticket'];
    $stmtSuccess = $koneksi->prepare("SELECT * FROM permintaan_data WHERE nomor_tiket = ? LIMIT 1");
    if ($stmtSuccess) {
        $stmtSuccess->bind_param("s", $successTicketNo);
        $stmtSuccess->execute();
        $resSuccess = $stmtSuccess->get_result();
        $successTicket = $resSuccess ? $resSuccess->fetch_assoc() : null;
        if ($resSuccess) $resSuccess->free();
        $stmtSuccess->close();
    }
}
$successTicketIsZeroRate = is_array($successTicket) && (int) ($successTicket["tarif_nol_rupiah"] ?? 0) === 1;

include __DIR__ . '/../../includes/header.php';
?>

<section class="request-header" style="text-align: center; margin-bottom: 25px;">
    <h2 style="font-size: 24px; font-weight: 700; color: #002244; margin-bottom: 10px;">Permintaan Data</h2>
    <p style="color: #666; font-size: 14px; max-width: 800px; margin: 0 auto; line-height: 1.6;">Silakan ajukan permintaan data kepada BMKG. Setelah permintaan dikirim, Anda akan mendapatkan e-ticket untuk memantau status permintaan data.</p>
</section>

<?php if ($message): ?>
    <section class="card" style="margin-bottom: 20px;">
        <div class="alert alert-<?php echo htmlspecialchars($messageType, ENT_QUOTES, "UTF-8"); ?>">
            <?php echo htmlspecialchars($message, ENT_QUOTES, "UTF-8"); ?>
        </div>
    </section>
<?php endif; ?>

<?php if ($successTicket !== null): ?>
    <!-- TAMPILAN SUKSES PENGAJUAN (GAMBAR 3) -->
    <div class="card" style="margin-bottom: 30px; padding: 25px; border-radius: 12px; border: 1px solid #e2e8f0; background: #fff;">
        <div style="display: flex; align-items: center; gap: 15px; background-color: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 8px; padding: 15px 20px; margin-bottom: 25px;">
            <div style="width: 40px; height: 40px; border-radius: 50%; background-color: #22c55e; display: flex; align-items: center; justify-content: center; color: white; flex-shrink: 0;">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" style="width:20px;height:20px;"><polyline points="20 6 9 17 4 12"/></svg>
            </div>
            <div>
                <h3 style="margin: 0; color: #166534; font-size: 16px; font-weight: 700;">Permintaan Data Berhasil Diajukan!</h3>
                <p style="margin: 3px 0 0 0; color: #15803d; font-size: 13px;"><?php echo $successTicketIsZeroRate
                    ? 'Permohonan Tarif Nol Rupiah Anda telah kami terima. Simpan e-ticket ini untuk memantau proses verifikasi, penyerahan data, dan kewajiban unggah hasil penelitian.'
                    : 'Terima kasih, permintaan data Anda telah kami terima dan sedang diproses. Gunakan e-ticket di bawah ini untuk memantau status permintaan.'; ?></p>
            </div>
        </div>

        <div style="display: grid; grid-template-columns: 1.5fr 1fr; gap: 25px; margin-bottom: 25px;">
            <!-- E-Ticket Card (Printable Area) -->
            <div id="ticket-print-area" style="border: 2px dashed <?php echo $successTicketIsZeroRate ? '#34d399' : '#86efac'; ?>; border-radius: 12px; background: <?php echo $successTicketIsZeroRate ? 'linear-gradient(135deg, #ecfdf5 0%, #f0fdfa 58%, #eff6ff 100%)' : '#f0fdf4'; ?>; padding: 25px; position: relative; overflow: hidden; display: flex; flex-direction: column; justify-content: space-between; min-height: 200px; box-shadow: <?php echo $successTicketIsZeroRate ? '0 8px 24px rgba(16, 185, 129, 0.10)' : 'none'; ?>;">
                <!-- Decorative Ticket Notches -->
                <div style="position: absolute; left: -10px; top: 50%; transform: translateY(-50%); width: 20px; height: 20px; border-radius: 50%; background: #fff; border-right: 1px solid <?php echo $successTicketIsZeroRate ? '#34d399' : '#86efac'; ?>;"></div>
                <div style="position: absolute; right: -10px; top: 50%; transform: translateY(-50%); width: 20px; height: 20px; border-radius: 50%; background: #fff; border-left: 1px solid <?php echo $successTicketIsZeroRate ? '#34d399' : '#86efac'; ?>;"></div>
                
                <div>
                    <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 15px;">
                        <svg viewBox="0 0 24 24" fill="none" stroke="#166534" stroke-width="2" style="width:22px;height:22px;"><path d="M2 9a3 3 0 0 1 0 6v2a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-2a3 3 0 0 1 0-6V7a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2Z"/><path d="M13 5v2"/><path d="M13 17v2"/><path d="M13 11v2"/></svg>
                        <span style="font-size: 12px; font-weight: bold; color: #166534; letter-spacing: 1px;">E-TICKET PERMINTAAN DATA</span>
                        <span style="display: inline-flex; padding: 4px 9px; border: 1px solid <?php echo $successTicketIsZeroRate ? '#86efac' : '#bfdbfe'; ?>; border-radius: 999px; background: <?php echo $successTicketIsZeroRate ? '#dcfce7' : '#dbeafe'; ?>; color: <?php echo $successTicketIsZeroRate ? '#166534' : '#1e40af'; ?>; font-size: 9px; font-weight: 800; letter-spacing: .4px; white-space: nowrap;"><?php echo $successTicketIsZeroRate ? 'TARIF NOL RUPIAH' : 'TARIF PNBP'; ?></span>
                    </div>
                    <h2 style="font-size: 28px; font-weight: 800; color: #14532d; margin: 0 0 10px 0; letter-spacing: 0.5px;"><?php echo htmlspecialchars($successTicket['nomor_tiket'], ENT_QUOTES, 'UTF-8'); ?></h2>
                    <p style="margin: 0; color: #166534; font-size: 13px;"><?php echo $successTicketIsZeroRate
                        ? 'Simpan nomor tiket ini. Tidak ada tahap pembayaran PNBP pada permohonan ini.'
                        : 'Gunakan e-ticket ini untuk mengecek status permintaan data Anda.'; ?></p>
                </div>

                <div style="display: flex; gap: 40px; border-top: 1px dashed <?php echo $successTicketIsZeroRate ? '#a7f3d0' : '#bbf7d0'; ?>; padding-top: 15px; margin-top: 20px;">
                    <div>
                        <div style="font-size: 11px; color: #166534; font-weight: 600; text-transform: uppercase;">Tanggal Pengajuan</div>
                        <div style="font-size: 13px; font-weight: 700; color: #14532d; margin-top: 2px;"><?php echo htmlspecialchars(date("d F Y", strtotime($successTicket['tanggal_permintaan_data'])), ENT_QUOTES, 'UTF-8'); ?></div>
                    </div>
                    <div>
                        <div style="font-size: 11px; color: #166534; font-weight: 600; text-transform: uppercase;">Pemohon</div>
                        <div style="font-size: 13px; font-weight: 700; color: #14532d; margin-top: 2px;"><?php echo htmlspecialchars($successTicket['nama_lengkap'], ENT_QUOTES, 'UTF-8'); ?></div>
                    </div>
                </div>
            </div>

            <!-- Apa Selanjutnya Info -->
            <div style="display: flex; flex-direction: column; gap: 15px;">
                <div style="border: 1px solid #e2e8f0; border-radius: 8px; padding: 15px; background: #f8fafc;">
                    <h4 style="margin: 0 0 8px 0; color: #0f172a; font-size: 14px; font-weight: 700; display: flex; align-items: center; gap: 8px;">
                        <svg viewBox="0 0 24 24" fill="none" stroke="#0284c7" stroke-width="2" style="width:15px;height:15px;"><circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/></svg> Apa selanjutnya?
                    </h4>
                    <p style="margin: 0; color: #475569; font-size: 12px; line-height: 1.5;"><?php echo $successTicketIsZeroRate
                        ? 'Petugas akan memeriksa kelengkapan berkas dan memproses permohonan tanpa tahap pembayaran PNBP. Pantau perubahan status secara berkala menggunakan e-ticket ini.'
                        : 'Permintaan data Anda akan kami proses sesuai dengan ketentuan yang berlaku. Anda akan menerima notifikasi melalui email setelah terdapat pembaruan status permintaan.'; ?></p>
                </div>
                <div style="border: 1px solid #e2e8f0; border-radius: 8px; padding: 15px; background: #f8fafc;">
                    <h4 style="margin: 0 0 8px 0; color: #0f172a; font-size: 14px; font-weight: 700; display: flex; align-items: center; gap: 8px;">
                        <svg viewBox="0 0 24 24" fill="none" stroke="#0284c7" stroke-width="2" style="width:15px;height:15px;"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.35-4.35"/></svg> Cara mengecek status
                    </h4>
                    <p style="margin: 0; color: #475569; font-size: 12px; line-height: 1.5;"><?php echo $successTicketIsZeroRate
                        ? 'Gunakan nomor ini pada menu <strong>"Cek E-Tiket Permintaan"</strong>. Setelah data diterima, unggah softfile hasil penelitian sesuai tenggat yang ditetapkan petugas.'
                        : 'Gunakan e-ticket di samping pada menu <strong>"Cek E-Tiket Permintaan"</strong> untuk melihat status terbaru permintaan data Anda.'; ?></p>
                </div>
            </div>
        </div>

        <div style="display: flex; flex-direction: column; gap: 12px; margin: 12px 0;">
        <div style="display: flex; align-items: flex-start; gap: 12px; padding: 14px 16px; margin: 0; border: 1px solid #bfdbfe; border-radius: 8px; background: #eff6ff;">
            <div style="display: flex; flex: 0 0 34px; height: 34px; align-items: center; justify-content: center; border-radius: 8px; background: #dbeafe; color: #1d4ed8;">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" style="width: 18px; height: 18px;"><rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 8h18M7 12h4m-4 4h8"/></svg>
            </div>
            <div>
                <strong style="display: block; margin-bottom: 4px; color: #1e3a8a; font-size: 13px;">Penyerahan Data melalui Website</strong>
                <span style="color: #475569; font-size: 12px; line-height: 1.5;"><?php echo $successTicketIsZeroRate
                    ? 'Setelah kuesioner diisi dan data tersedia, unduh berkas melalui halaman cek status. Hasil penelitian wajib diunggah setelah data diterima.'
                    : 'Berkas data dapat diunduh melalui halaman cek status setelah proses permintaan selesai.'; ?></span>
            </div>
        </div>
        <?php if ($contactPersonNumber !== ''): ?>
            <div style="display: flex; align-items: center; gap: 12px; padding: 15px 18px; margin: 0; border: 1px solid #bfdbfe; border-radius: 8px; background: #eff6ff;">
                <div style="display: flex; flex-shrink: 0; align-items: center; justify-content: center; width: 38px; height: 38px; border-radius: 50%; background: #dbeafe; color: #1d4ed8;">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width: 19px; height: 19px;"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.8 19.8 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.12 4.2 2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.12.9.33 1.78.63 2.63a2 2 0 0 1-.45 2.11L8 9.75a16 16 0 0 0 6 6l1.29-1.29a2 2 0 0 1 2.11-.45c.85.3 1.73.51 2.63.63A2 2 0 0 1 22 16.92Z"/></svg>
                </div>
                <div>
                    <strong style="display: block; color: #1e3a8a; font-size: 13px;">Butuh bantuan terkait permintaan data?</strong>
                    <span style="color: #475569; font-size: 12px;">Hubungi contact person kami: </span>
                    <a href="https://wa.me/<?php echo htmlspecialchars((string) $contactPersonWhatsapp, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener noreferrer" style="color: #1d4ed8; font-size: 13px; font-weight: 700; text-decoration: none;"><?php echo htmlspecialchars($contactPersonNumber, ENT_QUOTES, 'UTF-8'); ?></a>
                </div>
            </div>
        <?php endif; ?>
        </div>

        <!-- Ringkasan Permintaan -->
        <div style="border: 1px solid #e2e8f0; border-radius: 8px; padding: 20px; background: #fff; margin-bottom: 25px;">
            <h4 style="margin: 0 0 15px 0; font-size: 14px; font-weight: 700; color: #334155; text-transform: uppercase; letter-spacing: 0.5px; border-bottom: 1px solid #f1f5f9; padding-bottom: 10px;">Ringkasan Permintaan</h4>
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 15px 30px; font-size: 13px;">
                <div>
                    <span style="color: #64748b; display: block; margin-bottom: 4px;">Kebutuhan Data</span>
                    <strong style="color: #1e293b;"><?php echo nl2br(htmlspecialchars($successTicket['kebutuhan_data'], ENT_QUOTES, 'UTF-8')); ?></strong>
                </div>
                <div>
                    <span style="color: #64748b; display: block; margin-bottom: 4px;">Email</span>
                    <strong style="color: #1e293b;"><?php echo htmlspecialchars($successTicket['email'], ENT_QUOTES, 'UTF-8'); ?></strong>
                </div>
                <div>
                    <span style="color: #64748b; display: block; margin-bottom: 4px;">Nama Instansi/Perusahaan</span>
                    <strong style="color: #1e293b;"><?php echo htmlspecialchars($successTicket['instansi'], ENT_QUOTES, 'UTF-8'); ?></strong>
                </div>
                <div>
                    <span style="color: #64748b; display: block; margin-bottom: 4px;">Lampiran Surat Permohonan</span>
                    <strong style="color: #1e293b;">
                        <?php if ($successTicket['surat_permohonan'] !== ""): ?>
                            <a href="<?php echo htmlspecialchars(BASE_PATH . "/" . ltrim($successTicket['surat_permohonan'], '/'), ENT_QUOTES, 'UTF-8'); ?>" target="_blank" style="color: #0284c7; text-decoration: none; display:inline-flex;align-items:center;gap:5px;"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:13px;height:13px;"><path d="M14.5 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7.5L14.5 2z"/><polyline points="14 2 14 8 20 8"/></svg><?php echo htmlspecialchars(basename($successTicket['surat_permohonan']), ENT_QUOTES, 'UTF-8'); ?></a>
                        <?php else: ?>
                            -
                        <?php endif; ?>
                    </strong>
                </div>
                <div>
                    <span style="color: #64748b; display: block; margin-bottom: 4px;">Proposal</span>
                    <strong style="color: #1e293b;">
                        <?php if (isset($successTicket['proposal']) && $successTicket['proposal'] !== null && $successTicket['proposal'] !== ""): ?>
                            <a href="<?php echo htmlspecialchars(BASE_PATH . "/" . ltrim($successTicket['proposal'], '/'), ENT_QUOTES, 'UTF-8'); ?>" target="_blank" style="color: #0284c7; text-decoration: none; display:inline-flex;align-items:center;gap:5px;"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:13px;height:13px;"><path d="M14.5 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7.5L14.5 2z"/><polyline points="14 2 14 8 20 8"/></svg><?php echo htmlspecialchars(basename($successTicket['proposal']), ENT_QUOTES, 'UTF-8'); ?></a>
                        <?php else: ?>
                            -
                        <?php endif; ?>
                    </strong>
                </div>
                <div>
                    <span style="color: #64748b; display: block; margin-bottom: 4px;">Tanggal Permintaan</span>
                    <strong style="color: #1e293b;"><?php echo htmlspecialchars(date("d F Y", strtotime($successTicket['tanggal_permintaan_data'])), ENT_QUOTES, 'UTF-8'); ?></strong>
                </div>
                <div>
                    <span style="color: #64748b; display: block; margin-bottom: 4px;">Status Saat Ini</span>
                    <span style="display: inline-block; background-color: #eff6ff; color: #1d4ed8; padding: 4px 10px; border-radius: 9999px; font-weight: 700; font-size: 11px;"><?php echo htmlspecialchars($successTicket['status_permintaan'], ENT_QUOTES, 'UTF-8'); ?></span>
                </div>
                <div>
                    <span style="color: #64748b; display: block; margin-bottom: 4px;">No. Handphone / Whatsapp</span>
                    <strong style="color: #1e293b;"><?php echo htmlspecialchars($successTicket['no_hp_wa'], ENT_QUOTES, 'UTF-8'); ?></strong>
                </div>
            </div>
        </div>

        <!-- Action Buttons -->
        <div style="display: flex; justify-content: flex-end; gap: 15px; border-top: 1px solid #e2e8f0; padding-top: 20px;">
            <a href="<?php echo BASE_PATH; ?>/exports/pdf/permintaan-data?tiket=<?php echo urlencode($successTicket['nomor_tiket']); ?>" class="btn" style="border: 1px solid #0056b3; color: #0056b3; font-weight: 600; padding: 10px 20px; display: flex; align-items: center; gap: 8px; text-decoration: none;">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:15px;height:15px;"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" x2="12" y1="15" y2="3"/></svg>
                Unduh E-Ticket (PDF)
            </a>
            <a href="<?php echo BASE_PATH; ?>/permintaan-data" class="btn btn-primary" style="text-decoration: none; padding: 10px 20px; font-weight: 600; display: flex; align-items: center; gap: 8px;">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:15px;height:15px;"><path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/></svg>
                Kembali ke Form
            </a>
        </div>
    </div>
<?php else: ?>
    <!-- MAIN INTERFACE: TABS & LEFT-RIGHT COLUMN LAYOUT -->
    <?php
    $activeTab = (isset($_GET['tab']) && $_GET['tab'] === 'cek-tiket') ? 'cek-tiket' : 'form';
    ?>
    <div class="pd-layout-single" style="gap: 10px;">
        <!-- Tabs Header Buttons -->
        <div style="display: flex; border-bottom: 2px solid #e2e8f0; margin-bottom: 0; gap: 5px;">
            <button type="button" id="tab-btn-form" onclick="switchTab('form')" style="flex: 1; padding: 12px 20px; font-size: 14px; font-weight: 700; border: none; background: none; border-bottom: 3px solid <?php echo $activeTab === 'form' ? '#0056b3' : 'transparent'; ?>; color: <?php echo $activeTab === 'form' ? '#0056b3' : '#64748b'; ?>; cursor: pointer; display: flex; align-items: center; justify-content: center; gap: 8px; transition: all 0.2s ease;">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:16px;height:16px;"><path d="M14.5 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7.5L14.5 2z"/><polyline points="14 2 14 8 20 8"/><line x1="16" x2="8" y1="13" y2="13"/><line x1="16" x2="8" y1="17" y2="17"/></svg>
                Form Permintaan Data
            </button>
            <button type="button" id="tab-btn-cek-tiket" onclick="switchTab('cek-tiket')" style="flex: 1; padding: 12px 20px; font-size: 14px; font-weight: 700; border: none; background: none; border-bottom: 3px solid <?php echo $activeTab === 'cek-tiket' ? '#0056b3' : 'transparent'; ?>; color: <?php echo $activeTab === 'cek-tiket' ? '#0056b3' : '#64748b'; ?>; cursor: pointer; display: flex; align-items: center; justify-content: center; gap: 8px; transition: all 0.2s ease;">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:16px;height:16px;"><path d="M2 9a3 3 0 0 1 0 6v2a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-2a3 3 0 0 1 0-6V7a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2Z"/><path d="M13 5v2"/><path d="M13 17v2"/><path d="M13 11v2"/></svg>
                Cek E-Ticket Permintaan
            </button>
        </div>

        <!-- KONTEN TAB (full width) -->
        <div>

            <!-- Tab 1 Content: Form Permintaan Data -->
            <div id="tab-content-form" style="display: <?php echo $activeTab === 'form' ? 'block' : 'none'; ?>;">
                <form method="post" enctype="multipart/form-data" class="card request-form" action="<?php echo BASE_PATH; ?>/permintaan-data" style="margin-top: 0; gap: 10px;">
                    <input type="hidden" name="action" value="create">
                    <div class="request-block">
                        <h3>Informasi Pemohon</h3>
                        <div class="request-grid">
                            <label class="form-field">
                                <span>Nama <strong class="required-mark">*</strong></span>
                                <input type="text" name="nama_lengkap" placeholder="Masukkan nama lengkap" required>
                            </label>
                            <label class="form-field">
                                <span>Nama Instansi/Perusahaan <strong class="required-mark">*</strong></span>
                                <input type="text" name="instansi" placeholder="Masukkan nama instansi/perusahaan" required>
                            </label>
                            <label class="form-field">
                                <span>Status/Jabatan <strong class="required-mark">*</strong></span>
                                <input type="text" name="jabatan" placeholder="Masukkan jabatan/status" required>
                            </label>
                            <label class="form-field">
                                <span>No. Handphone <strong class="required-mark">*</strong></span>
                                <input type="text" name="no_hp_wa" placeholder="Masukkan nomor handphone" required>
                            </label>
                            <label class="form-field">
                                <span>Email <strong class="required-mark">*</strong></span>
                                <input type="text" name="email" placeholder="Masukkan email" required>
                            </label>
                            <label class="form-field">
                                <span>Upload Kartu Tanda Penduduk (KTP) <strong class="required-mark">*</strong></span>
                                <input type="file" name="file_ktp" accept=".pdf,.jpg,.jpeg,.png,.webp,application/pdf,image/jpeg,image/png,image/webp" required>
                                <small style="color: #666; font-weight: normal;">PDF, JPG, PNG, atau WEBP (maks. 20MB)</small>
                            </label>
                            <label class="form-field full">
                                <span>Alamat <strong class="required-mark">*</strong></span>
                                <textarea name="alamat" rows="3" placeholder="Masukkan alamat lengkap pemohon" required></textarea>
                            </label>
                        </div>
                    </div>

                    <div class="request-block" style="margin-top: 10px;">
                        <h3>Detail Permintaan Data</h3>
                        <div class="request-grid">
                            <label class="form-field full">
                                <span>Rincian Informasi/jasa yang diperlukan <strong class="required-mark">*</strong></span>
                                <textarea name="kebutuhan_data" rows="4" placeholder="Sebutkan rincian informasi atau jasa yang Anda butuhkan..." required></textarea>
                            </label>
                            <label class="form-field">
                                <span>Periode/tanggal/jam <strong class="required-mark">*</strong></span>
                                <input type="text" name="periode_waktu" placeholder="Contoh: 1 Januari 2026 s.d 10 Januari 2026" required>
                            </label>
                            <label class="form-field">
                                <span>Lokasi/Wilayah <strong class="required-mark">*</strong></span>
                                <input type="text" name="lokasi_wilayah" placeholder="Contoh: Kota Jambi" required>
                            </label>
                            <label class="form-field">
                                <span>Upload Surat Permohonan (PDF) <strong class="required-mark">*</strong></span>
                                <input type="file" name="surat_permohonan" accept="application/pdf" required>
                            </label>
                            <label class="form-field">
                                <span>Upload Proposal <small id="proposal-required-label" style="color: #666; font-weight: normal;">(opsional)</small></span>
                                <input type="file" id="proposal-upload" name="proposal" accept="application/pdf,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document,image/*">
                            </label>
                        </div>
                    </div>

                    <label style="display: flex; align-items: flex-start; gap: 10px; padding: 14px 16px; border: 1px solid #cbd5e1; border-radius: 8px; background: #f8fafc; cursor: pointer;">
                        <input type="checkbox" id="tarif-nol-rupiah-toggle" name="tarif_nol_rupiah" value="1" style="width: 17px; height: 17px; margin-top: 2px; flex: 0 0 auto;">
                        <span>
                            <strong style="display: block; color: #1e293b; font-size: 13px;">Permohonan Tarif Nol Rupiah</strong>
                            <small style="display: block; margin-top: 3px; color: #64748b; font-size: 12px; line-height: 1.5;">Centang jika pengajuan Anda merupakan permohonan tarif nol rupiah. Permohonan ini hanya berlaku untuk data dengan rentang waktu paling lama 5 tahun. Proposal, Surat Permohonan Tarif Nol Rupiah, dan Surat Pernyataan wajib dilampirkan.</small>
                        </span>
                    </label>
                    <div id="tarif-nol-rupiah-documents" class="request-block" style="display: none; margin-top: 0; border-color: #bfdbfe; background: #f8fbff;">
                        <h3 style="margin-top: 0;">Dokumen Persyaratan Tarif Nol Rupiah</h3>
                        <div class="request-grid">
                            <label class="form-field">
                                <span>Surat Permohonan Tarif Nol Rupiah (PDF) <strong class="required-mark">*</strong></span>
                                <input type="file" id="surat-tarif-nol-upload" name="surat_tarif_nol_rupiah" accept="application/pdf,.pdf">
                                <small style="color: #64748b;">PDF, maksimal 20MB.</small>
                            </label>
                            <label class="form-field">
                                <span>Surat Pernyataan (PDF) <strong class="required-mark">*</strong></span>
                                <input type="file" id="surat-pernyataan-nol-upload" name="surat_pernyataan_nol_rupiah" accept="application/pdf,.pdf">
                                <small style="color: #64748b;">PDF, maksimal 20MB.</small>
                            </label>
                        </div>
                    </div>

                    <div class="request-submit">
                        <div class="request-note">Pastikan semua field bertanda * sudah diisi dengan benar sebelum mengirimkan permintaan.</div>
                        <button type="submit" class="btn btn-primary">KIRIM PERMINTAAN</button>
                    </div>
                    <?php echo csrf_field(); ?>
                </form>
            </div>

            <!-- Tab 2 Content: Cek E-Tiket Permintaan -->
            <div id="tab-content-cek-tiket" style="display: <?php echo $activeTab === 'cek-tiket' ? 'block' : 'none'; ?>;">
                <!-- Panel Pencarian Tiket -->
                <div class="card" style="padding: 20px; border-radius: 8px; margin-top: 0; margin-bottom: 10px;">
                    <h4 style="margin: 0 0 10px 0; font-size: 14px; font-weight: 700; color: #002244; display: flex; align-items: center; gap: 8px;">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:15px;height:15px;"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.35-4.35"/></svg> Cek Status Permintaan Data
                    </h4>
                    <p style="font-size: 12px; color: #666; margin: 0 0 15px 0; line-height: 1.4;">Masukkan e-ticket yang Anda dapatkan saat mengajukan permintaan data.</p>
                    <form method="post" action="<?php echo BASE_PATH; ?>/permintaan-data" style="display: flex; gap: 10px; align-items: stretch; margin-bottom: 15px;">
                        <input type="hidden" name="action" value="check_ticket">
                        <div style="flex: 1;">
                            <input type="text" name="ticket_no" required value="<?php echo htmlspecialchars($searchedTicketNo, ENT_QUOTES, 'UTF-8'); ?>" style="padding: 10px 12px; font-size: 13px; width: 100%; border: 1px solid #cbd5e1; border-radius: 6px;">
                        </div>
                        <button type="submit" class="btn btn-primary" style="padding: 10px 24px; font-size: 13px; font-weight: bold; border-radius: 6px; white-space: nowrap;">Cek Status</button>
                        <?php echo csrf_field(); ?>
                    </form>

                    <div style="background-color: #eff6ff; border: 1px solid #dbeafe; border-radius: 6px; padding: 10px 15px; font-size: 11px; line-height: 1.4; color: #1e40af;">
                        <strong>Informasi:</strong> E-ticket dapat ditemukan di email setelah permintaan data berhasil dikirimkan. Pastikan Anda memasukkan e-ticket yang benar.
                    </div>
                </div>

                <!-- Panel Hasil Pelacakan -->
                <div class="card" style="padding: 20px; border-radius: 8px; margin-top: 0; min-height: 250px;">
                        <?php if ($searchedTicketNo === ""): ?>
                            <!-- Belum Melakukan Pencarian -->
                            <div style="display: flex; flex-direction: column; align-items: center; justify-content: center; padding: 50px 10px; text-align: center; color: #94a3b8;">
                                <svg viewBox="0 0 24 24" fill="none" stroke="#cbd5e1" stroke-width="1.5" style="width:52px;height:52px;margin-bottom:15px;"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.35-4.35"/></svg>
                                <h4 style="margin: 0 0 5px 0; font-size: 14px; font-weight: 700; color: #64748b;">Menunggu Pencarian</h4>
                                <p style="margin: 0; font-size: 12px;">Masukkan nomor tiket Permohonan Anda di atas untuk melacak status permintaan data Anda.</p>
                            </div>
                        <?php elseif ($searchedTicket === null): ?>
                            <!-- Tiket Tidak Ditemukan -->
                            <div style="display: flex; flex-direction: column; align-items: center; justify-content: center; padding: 50px 10px; text-align: center;">
                                <svg viewBox="0 0 24 24" fill="none" stroke="#ef4444" stroke-width="1.5" style="width:52px;height:52px;margin-bottom:15px;"><circle cx="12" cy="12" r="10"/><path d="m15 9-6 6"/><path d="m9 9 6 6"/></svg>
                                <h4 style="margin: 0 0 5px 0; font-size: 14px; font-weight: 700; color: #b91c1c;">Tiket Tidak Ditemukan</h4>
                                <p style="margin: 0; font-size: 12px; color: #666; max-width: 300px; line-height: 1.4;">Maaf, tiket dengan kode <strong>"<?php echo htmlspecialchars($searchedTicketNo, ENT_QUOTES, 'UTF-8'); ?>"</strong> tidak terdaftar dalam database kami. Pastikan format penulisan benar.</p>
                            </div>
                        <?php else: ?>
                            <!-- Tiket Ditemukan (Gambar 2) -->
                            <div style="display: flex; align-items: center; gap: 10px; background-color: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 6px; padding: 10px 15px; margin-bottom: 20px;">
                                <svg viewBox="0 0 24 24" fill="none" stroke="#22c55e" stroke-width="2.5" style="width:20px;height:20px;flex-shrink:0;"><polyline points="20 6 9 17 4 12"/></svg>
                                <div>
                                    <strong style="color: #166534; font-size: 13px;">Permintaan Ditemukan</strong>
                                    <span style="color: #15803d; font-size: 12px; display: block; margin-top: 1px;">Berikut adalah status terbaru permintaan data Anda.</span>
                                </div>
                            </div>

                            <!-- Header E-Ticket Info -->
                            <?php $ticketIsZeroRate = (int) ($searchedTicket['tarif_nol_rupiah'] ?? 0) === 1; ?>
                            <div style="background: <?php echo $ticketIsZeroRate ? 'linear-gradient(135deg, #ecfdf5 0%, #f0fdfa 58%, #eff6ff 100%)' : '#f8fafc'; ?>; border: 1px solid <?php echo $ticketIsZeroRate ? '#a7f3d0' : '#e2e8f0'; ?>; border-radius: 8px; padding: 15px; margin-bottom: 16px; box-shadow: <?php echo $ticketIsZeroRate ? '0 5px 16px rgba(16, 185, 129, 0.08)' : 'none'; ?>;">
                                <div style="font-size: 11px; font-weight: 600; color: #0284c7; letter-spacing: 0.5px; text-transform: uppercase;">E-Ticket</div>
                                <h3 style="margin: 2px 0 10px 0; font-size: 20px; font-weight: 800; color: #0f172a;"><?php echo htmlspecialchars($searchedTicket['nomor_tiket'], ENT_QUOTES, 'UTF-8'); ?></h3>
                                <div style="display: inline-flex; align-items: center; padding: 4px 10px; margin-bottom: 12px; border: 1px solid <?php echo $ticketIsZeroRate ? '#86efac' : '#bfdbfe'; ?>; border-radius: 999px; background: <?php echo $ticketIsZeroRate ? '#dcfce7' : '#dbeafe'; ?>; color: <?php echo $ticketIsZeroRate ? '#166534' : '#1e40af'; ?>; font-size: 10px; font-weight: 800; letter-spacing: .35px;">
                                    <?php echo $ticketIsZeroRate ? 'TARIF NOL RUPIAH' : 'TARIF PNBP'; ?>
                                </div>
                                <?php if ($ticketIsZeroRate): ?>
                                    <p style="margin: -5px 0 12px; color: #166534; font-size: 11px; font-weight: 600;">Permohonan ini diproses tanpa tahap pembayaran PNBP.</p>
                                <?php endif; ?>
                                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px; font-size: 12px;">
                                    <div>
                                        <span style="color: #64748b;">Tanggal Pengajuan:</span>
                                        <strong style="display: block; color: #334155; margin-top: 2px;"><?php echo htmlspecialchars(date("d F Y", strtotime($searchedTicket['tanggal_permintaan_data'])), ENT_QUOTES, 'UTF-8'); ?></strong>
                                    </div>
                                    <div>
                                        <span style="color: #64748b;">Pemohon:</span>
                                        <strong style="display: block; color: #334155; margin-top: 2px;"><?php echo htmlspecialchars($searchedTicket['nama_lengkap'], ENT_QUOTES, 'UTF-8'); ?></strong>
                                    </div>
                                </div>
                            </div>

                            <!-- Timeline Progress Tracker 6 Langkah -->
                            <?php
                            $isZeroRate = (int) ($searchedTicket['tarif_nol_rupiah'] ?? 0) === 1;
                            $allSteps = $isZeroRate
                                ? ["Diterima", "Verifikasi", "Diproses", "Pengisian Kuesioner", "Terima Data & Unggah Hasil", "Selesai"]
                                : ["Diterima", "Verifikasi", "Diproses", "Konfirmasi Pembayaran PNBP", "Pengisian Kuesioner", "Terima data & Selesai"];
                            $currentStatus = (string) $searchedTicket['status_permintaan'];
                            if ($currentStatus === "Proses") {
                                $currentStatus = "Diproses";
                            }
                            if ($isZeroRate) {
                                if ($currentStatus === "Terima Data") {
                                    $currentStatus = "Terima Data & Unggah Hasil";
                                } elseif ($currentStatus === "Upload Hasil Penelitian & Selesai" || $currentStatus === "Terima Data & Selesai") {
                                    $currentStatus = "Selesai";
                                }
                            }
                            $currentIndex = array_search($currentStatus, $allSteps, true);
                            if ($currentIndex === false) {
                                $currentIndex = 0; // fallback
                            }
                            ?>
                            <div style="margin-bottom: 20px; border: 1px solid #e2e8f0; padding: 20px 20px; border-radius: 10px; background-color: #f8fafc; overflow-x: auto;">
                                <h4 style="margin: 0 0 25px 0; font-size: 13px; font-weight: 700; color: #334155; text-transform: uppercase; letter-spacing: 0.5px;">Status Permintaan</h4>
                                
                                <div style="display: flex; align-items: flex-start; justify-content: space-between; position: relative; padding: 0 10px; min-width: <?php echo $isZeroRate ? '680px' : '650px'; ?>;">
                                    <!-- Horizontal line behind steps -->
                                    <div style="position: absolute; top: 12px; left: 5%; right: 5%; height: 3px; background-color: #cbd5e1; z-index: 1;"></div>
                                    <!-- Active progress indicator line -->
                                    <div style="position: absolute; top: 12px; left: 5%; width: <?php echo ($currentIndex / (count($allSteps) - 1)) * 90; ?>%; height: 3px; background-color: #22c55e; z-index: 1; transition: width 0.3s ease;"></div>
                                    
                                    <?php foreach ($allSteps as $idx => $stepName): ?>
                                        <?php
                                        $isCompleted = $idx <= $currentIndex;
                                        $isActive = $idx === $currentIndex;
                                        $circleBg = $isCompleted ? "#22c55e" : "#fff";
                                        $circleBorder = $isCompleted ? "#22c55e" : "#cbd5e1";
                                        $circleColor = $isCompleted ? "#fff" : "#94a3b8";
                                        ?>
                                        <div style="position: relative; z-index: 2; display: flex; flex-direction: column; align-items: center; flex: 1; text-align: center; min-width: 80px;">
                                            <!-- Circle Bullet -->
                                            <div style="width: 26px; height: 26px; border-radius: 50%; background-color: <?php echo $circleBg; ?>; border: 3px solid <?php echo $circleBorder; ?>; display: flex; align-items: center; justify-content: center; font-size: 11px; font-weight: bold; color: <?php echo $circleColor; ?>; transition: all 0.3s ease; box-shadow: 0 0 0 4px #fff;">
                                                <?php if ($idx < $currentIndex): ?>
                                                    ✓
                                                <?php else: ?>
                                                    <?php echo $idx + 1; ?>
                                                <?php endif; ?>
                                            </div>
                                            
                                            <!-- Step Text -->
                                            <span style="font-size: 11px; font-weight: <?php echo $isActive ? '700' : '600'; ?>; color: <?php echo $isActive ? '#166534' : ($isCompleted ? '#334155' : '#94a3b8'); ?>; margin-top: 8px; line-height: 1.3; display: block; max-width: 90px; word-wrap: break-word;">
                                                <?php echo $stepName; ?>
                                            </span>
                                            <?php if ($isActive): ?>
                                                <span style="display: inline-block; background-color: #f0fdf4; border: 1px solid #bbf7d0; color: #166534; font-size: 9px; padding: 2px 6px; border-radius: 4px; font-weight: bold; margin-top: 4px; white-space: nowrap;">Aktif</span>
                                            <?php endif; ?>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>

                            <!-- FORM UPLOADS & ACTIONS PENDING ACTIVE STATUS -->
                            <?php if ($currentStatus === "Konfirmasi Pembayaran PNBP"): ?>
                                <!-- Konfirmasi Pembayaran PNBP (Form upload bukti bayar) -->
                                <div style="background-color: #fefbeb; border: 1px solid #fef08a; border-radius: 8px; padding: 20px; margin-bottom: 16px;">
                                    <h4 style="margin: 0 0 10px 0; color: #854d0e; font-size: 14px; font-weight: 700;">Upload Bukti Pembayaran PNBP</h4>
                                    
                                    <?php if (isset($searchedTicket['file_instruksi']) && $searchedTicket['file_instruksi'] !== null && $searchedTicket['file_instruksi'] !== ""): ?>
                                        <div style="background: #fff; border: 1px solid #fde68a; padding: 15px; border-radius: 6px; margin-bottom: 20px; text-align: center;">
                            <span style="color: #78350f; display: flex; align-items: center; gap: 6px; margin-bottom: 10px; font-size: 12px; font-weight: 700;"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:13px;height:13px;"><rect width="14" height="20" x="5" y="2" rx="2"/><path d="M9 7h6M9 11h4"/></svg> Informasi Tagihan &amp; Instruksi Pembayaran:</span>
                                            <img src="<?php echo htmlspecialchars(BASE_PATH . "/" . ltrim($searchedTicket['file_instruksi'], '/'), ENT_QUOTES, 'UTF-8'); ?>" alt="Instruksi Pembayaran PNBP" style="max-width: 100%; max-height: 350px; border-radius: 4px; border: 1px solid #e2e8f0; object-fit: contain; box-shadow: 0 2px 8px rgba(0,0,0,0.05);">
                                        </div>
                                    <?php endif; ?>

                                    <p style="font-size: 12px; color: #713f12; margin: 0 0 15px 0; line-height: 1.4;">Harap selesaikan pembayaran tarif PNBP Anda dan unggah berkas bukti pembayaran di bawah ini (Format PDF atau Gambar, Maks. 5MB).</p>
                                    
                                    <?php if ($searchedTicket['bukti_pembayaran'] !== null && $searchedTicket['bukti_pembayaran'] !== ""): ?>
                                        <div style="background: #fff; border: 1px solid #fef08a; padding: 10px; border-radius: 6px; margin-bottom: 15px; font-size: 12px;">
                                            <span style="color: #666; display: block; margin-bottom: 4px;">Bukti yang telah diunggah sebelumnya:</span>
                                            <a href="<?php echo htmlspecialchars(BASE_PATH . "/" . ltrim($searchedTicket['bukti_pembayaran'], '/'), ENT_QUOTES, 'UTF-8'); ?>" target="_blank" style="color: #0284c7; text-decoration: none; font-weight: bold; display:inline-flex;align-items:center;gap:5px;"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:13px;height:13px;"><path d="M14.5 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7.5L14.5 2z"/><polyline points="14 2 14 8 20 8"/></svg>Lihat Bukti Pembayaran</a>
                                        </div>
                                    <?php endif; ?>

                                    <form method="post" enctype="multipart/form-data" action="<?php echo BASE_PATH; ?>/permintaan-data">
                                        <input type="hidden" name="action" value="upload_bukti_pembayaran">
                                        <input type="hidden" name="nomor_tiket" value="<?php echo htmlspecialchars($searchedTicket['nomor_tiket'], ENT_QUOTES, 'UTF-8'); ?>">
                                        <div style="display: flex; flex-direction: column; gap: 8px;">
                                            <input type="file" name="bukti_pembayaran" accept="application/pdf,image/*" required style="font-size: 12px; padding: 5px; border: 1px solid #ddd; background: #fff; border-radius: 4px; width: 100%;">
                                            <button type="submit" class="btn btn-primary" style="padding: 8px 16px; font-size: 12px; align-self: flex-start;">Unggah Bukti Pembayaran</button>
                                        </div>
                                        <?php echo csrf_field(); ?>
                                    </form>
                                </div>
                            <?php elseif ($currentStatus === "Pengisian Kuesioner"): ?>
                                <!-- Pengisian Kuesioner (Menampilkan box survei kepuasan kustom & Form upload bukti kuesioner) -->
                                <div style="background-color: #eff6ff; border: 1px solid #dbeafe; border-radius: 8px; padding: 20px; margin-bottom: 16px;">
                                    <h4 style="margin: 0 0 15px 0; color: #1e40af; font-size: 14px; font-weight: 700;">Isi Survei Kepuasan Masyarakat</h4>
                                    <p style="font-size: 12px; color: #1e40af; margin: 0 0 15px 0; line-height: 1.4;">Sebelum mengambil data Anda, silakan mengisi Survei Kepuasan Masyarakat di bawah ini terlebih dahulu dan unggah bukti pengisiannya.</p>
                                    
                                    <div class="ikm-request-survey-list">
                                        <?php foreach ($ikmLinks as $link): ?>
                                            <article class="ikm-request-survey">
                                                <h3><?php echo htmlspecialchars((string) $link["judul"], ENT_QUOTES, "UTF-8"); ?></h3>
                                                <a href="<?php echo htmlspecialchars((string) $link["link_url"], ENT_QUOTES, "UTF-8"); ?>" target="_blank" rel="noopener noreferrer">Mulai Survei</a>
                                            </article>
                                        <?php endforeach; ?>
                                        <?php if (!$ikmLinks): ?>
                                            <p class="ikm-request-empty">Belum ada survei yang tersedia.</p>
                                        <?php endif; ?>
                                    </div>
 
                                    <!-- Upload Bukti Pengisian -->
                                    <div style="border-top: 1px dashed #bfdbfe; padding-top: 15px;">
                                        <h5 style="margin: 0 0 8px 0; font-size: 12px; font-weight: 700; color: #1e40af;">Unggah Bukti Pengisian Kuesioner</h5>
                                        
                                        <?php if ($searchedTicket['bukti_kuesioner'] !== null && $searchedTicket['bukti_kuesioner'] !== ""): ?>
                                            <div style="background: #fff; border: 1px solid #bfdbfe; padding: 10px; border-radius: 6px; margin-bottom: 12px; font-size: 12px;">
                                                <span style="color: #666; display: block; margin-bottom: 4px;">Bukti yang telah diunggah sebelumnya:</span>
                                                <a href="<?php echo htmlspecialchars(BASE_PATH . "/" . ltrim($searchedTicket['bukti_kuesioner'], '/'), ENT_QUOTES, 'UTF-8'); ?>" target="_blank" style="color: #0284c7; text-decoration: none; font-weight: bold; display:inline-flex;align-items:center;gap:5px;"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:13px;height:13px;"><path d="M14.5 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7.5L14.5 2z"/><polyline points="14 2 14 8 20 8"/></svg>Lihat Bukti Kuesioner</a>
                                            </div>
                                        <?php endif; ?>
 
                                        <form method="post" enctype="multipart/form-data" action="<?php echo BASE_PATH; ?>/permintaan-data">
                                            <input type="hidden" name="action" value="upload_bukti_kuesioner">
                                            <input type="hidden" name="nomor_tiket" value="<?php echo htmlspecialchars($searchedTicket['nomor_tiket'], ENT_QUOTES, 'UTF-8'); ?>">
                                            <div style="display: flex; flex-direction: column; gap: 8px;">
                                                <input type="file" name="bukti_kuesioner" accept="application/pdf,image/*" required style="font-size: 12px; padding: 5px; border: 1px solid #ddd; background: #fff; border-radius: 4px; width: 100%;">
                                                <button type="submit" class="btn btn-primary" style="padding: 8px 16px; font-size: 12px; align-self: flex-start; background-color: #2563eb;">Unggah Bukti Kuesioner</button>
                                            </div>
                                            <?php echo csrf_field(); ?>
                                        </form>
                                    </div>
                                </div>
                            <?php elseif ($currentStatus === "Terima Data & Unggah Hasil" && $isZeroRate): ?>
                                <?php
                                $researchDeadline = trim((string) ($searchedTicket["tenggat_hasil_penelitian"] ?? ""));
                                $researchDeadlineLabel = $researchDeadline !== "" ? formatTanggalIndoPublic($researchDeadline) : "Belum ditentukan";
                                $researchDeadlinePassed = $researchDeadline !== "" && $researchDeadline < date("Y-m-d");
                                ?>
                                <div style="background: linear-gradient(135deg, #eff6ff 0%, #f0fdf4 100%); border: 1px solid #bfdbfe; border-radius: 10px; padding: 20px; margin-bottom: 16px;">
                                    <h4 style="margin: 0 0 8px; color: #1e3a8a; font-size: 15px; font-weight: 800;">Terima Data &amp; Unggah Hasil</h4>
                                    <p style="margin: 0 0 14px; color: #334155; font-size: 12px; line-height: 1.55;">Terima kasih telah mengisi kuesioner. Silakan unduh berkas data, lalu unggah softfile hasil pemanfaatan data (misalnya skripsi, tesis, atau disertasi) dalam format PDF sebelum tenggat berikut.</p>
                                    <div style="padding: 11px 13px; margin-bottom: 14px; border: 1px solid <?php echo $researchDeadlinePassed ? '#fdba74' : '#bfdbfe'; ?>; border-radius: 7px; background: <?php echo $researchDeadlinePassed ? '#fff7ed' : '#fff'; ?>; color: <?php echo $researchDeadlinePassed ? '#9a3412' : '#1e40af'; ?>; font-size: 12px; line-height: 1.5;">
                                        <strong>Tenggat unggah hasil penelitian: <?php echo htmlspecialchars($researchDeadlineLabel, ENT_QUOTES, 'UTF-8'); ?></strong>
                                        <?php if ($researchDeadlinePassed): ?>
                                            <span style="display: block; margin-top: 3px;">Tenggat telah terlewati. Unggahan tetap dapat dilakukan; harap segera mengunggah hasil penelitian.</span>
                                        <?php else: ?>
                                            <span style="display: block; margin-top: 3px;">Mohon unggah hasil penelitian sebelum tanggal tersebut.</span>
                                        <?php endif; ?>
                                    </div>
                                    <?php if (!empty($searchedTicket["file_data"])): ?>
                                        <a href="<?php echo htmlspecialchars(BASE_PATH . "/" . ltrim($searchedTicket["file_data"], '/'), ENT_QUOTES, 'UTF-8'); ?>" download style="display: inline-flex; align-items: center; gap: 7px; padding: 8px 14px; margin-bottom: 18px; border-radius: 6px; background: #2563eb; color: #fff; text-decoration: none; font-size: 12px; font-weight: 700;">
                                            Unduh Berkas Data
                                        </a>
                                    <?php endif; ?>
                                    <form method="post" enctype="multipart/form-data" action="<?php echo BASE_PATH; ?>/permintaan-data" style="display: flex; flex-direction: column; gap: 8px; border-top: 1px solid #bfdbfe; padding-top: 15px;">
                                        <input type="hidden" name="action" value="upload_hasil_penelitian">
                                        <input type="hidden" name="nomor_tiket" value="<?php echo htmlspecialchars($searchedTicket['nomor_tiket'], ENT_QUOTES, 'UTF-8'); ?>">
                                        <label for="file-hasil-penelitian" style="font-size: 12px; font-weight: 700; color: #1e3a8a;">Unggah Hasil Penelitian (PDF, maks. 20MB) <strong style="color: #dc2626;">*</strong></label>
                                        <input id="file-hasil-penelitian" type="file" name="file_hasil_penelitian" accept="application/pdf,.pdf" required style="font-size: 12px; padding: 7px; border: 1px solid #cbd5e1; background: #fff; border-radius: 5px;">
                                        <button type="submit" class="btn btn-primary" style="padding: 8px 16px; font-size: 12px; align-self: flex-start;">Unggah Hasil Penelitian &amp; Selesaikan Permintaan</button>
                                        <?php echo csrf_field(); ?>
                                    </form>
                                </div>
                            <?php elseif ($currentStatus === "Selesai" && $isZeroRate): ?>
                                <?php
                                $researchDeadline = trim((string) ($searchedTicket["tenggat_hasil_penelitian"] ?? ""));
                                $researchDeadlineLabel = $researchDeadline !== "" ? formatTanggalIndoPublic($researchDeadline) : "Belum ditentukan";
                                ?>
                                <div style="background-color: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 8px; padding: 20px; margin-bottom: 16px;">
                                    <h4 style="margin: 0 0 8px; color: #166534; font-size: 15px; font-weight: 800;">Permintaan Tarif Nol Rupiah Selesai</h4>
                                    <p style="margin: 0 0 12px; color: #15803d; font-size: 12px; line-height: 1.5;">Hasil penelitian Anda telah diunggah dan seluruh tahapan permintaan data telah selesai.</p>
                                    <div style="padding: 10px 12px; margin-bottom: 12px; border: 1px solid #bbf7d0; border-radius: 6px; background: #fff; color: #166534; font-size: 12px;">
                                        Anda telah mengunggah hasil penelitian pada: <strong><?php echo htmlspecialchars(formatTanggalUnggahHasilPenelitian((string) $searchedTicket["file_hasil_penelitian"]), ENT_QUOTES, 'UTF-8'); ?></strong>
                                    </div>
                                    <?php if (!empty($searchedTicket["file_hasil_penelitian"])): ?>
                                        <a href="<?php echo htmlspecialchars(BASE_PATH . "/" . ltrim($searchedTicket["file_hasil_penelitian"], '/'), ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener noreferrer" aria-label="Buka PDF hasil penelitian yang diunggah" style="display: inline-flex; align-items: center; gap: 10px; padding: 11px 14px; border: 1px solid #bfdbfe; border-radius: 8px; background: #eff6ff; color: #1d4ed8; font-size: 12px; font-weight: 700; text-decoration: none; box-shadow: 0 1px 3px rgba(15, 23, 42, 0.06);">
                                            <span aria-hidden="true" style="display: inline-flex; align-items: center; justify-content: center; width: 32px; height: 36px; border-radius: 5px; background: #fee2e2; color: #b91c1c; font-size: 10px; font-weight: 800; letter-spacing: .3px;">PDF</span>
                                            <span style="display: flex; flex-direction: column; gap: 2px; text-align: left;">
                                                <span>Lihat hasil penelitian yang diunggah</span>
                                                <span style="font-size: 10px; font-weight: 500; color: #64748b;">Klik untuk membuka dokumen PDF</span>
                                            </span>
                                            <span aria-hidden="true" style="margin-left: 4px; font-size: 16px;">↗</span>
                                        </a>
                                    <?php endif; ?>
                                </div>
                            <?php elseif ($currentStatus === "Terima data & Selesai"): ?>
                                <?php if ((string) ($searchedTicket['cara_pengambilan'] ?? '') === "Mengambil Langsung"): ?>
                                    <div style="background: linear-gradient(135deg, #ecfdf5 0%, #eff6ff 100%); border: 1px solid #a7f3d0; border-radius: 12px; padding: 22px; margin-bottom: 16px; box-shadow: 0 8px 20px rgba(15, 23, 42, 0.06);">
                                        <div style="display: flex; align-items: flex-start; gap: 14px; margin-bottom: 18px;">
                                            <div style="display: flex; align-items: center; justify-content: center; flex: 0 0 42px; height: 42px; border-radius: 12px; background: #d1fae5; color: #047857;">
                                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" style="width: 22px; height: 22px;"><path d="M20 10c0 5-8 12-8 12S4 15 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="2.5"/></svg>
                                            </div>
                                            <div>
                                                <span style="display: inline-block; padding: 4px 9px; margin-bottom: 7px; border-radius: 999px; background: #d1fae5; color: #047857; font-size: 10px; font-weight: 800; letter-spacing: .5px; text-transform: uppercase;">Proses Selesai</span>
                                                <h4 style="margin: 0; color: #14532d; font-size: 17px; font-weight: 800;">Data Siap Diambil</h4>
                                            </div>
                                        </div>
                                        <p style="font-size: 13px; color: #334155; margin: 0 0 16px; line-height: 1.65;">Terima kasih telah mengisi kuesioner. Silakan datang ke <strong>Kantor Administrasi Stasiun Meteorologi Kelas I Sultan Thaha Jambi</strong> untuk mengambil data permintaan Anda. Mohon tunjukkan e-ticket anda kepada petugas.</p>
                                        <a href="https://maps.app.goo.gl/kLNwQ1Hk8PNTFHpZA" target="_blank" rel="noopener noreferrer" style="display: inline-flex; align-items: center; justify-content: center; gap: 8px; padding: 10px 16px; border-radius: 7px; background: #047857; color: #fff; text-decoration: none; font-size: 12px; font-weight: 700; box-shadow: 0 3px 8px rgba(4, 120, 87, .2);">
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width: 16px; height: 16px;"><path d="M12 21s-7-5.2-7-11a7 7 0 1 1 14 0c0 5.8-7 11-7 11Z"/><circle cx="12" cy="10" r="2.5"/></svg>
                                            Lihat Alamat Kantor di Google Maps
                                        </a>
                                    </div>
                                <?php else: ?>
                                <!-- Terima data & Selesai (Menampilkan link download berkas data) -->
                                <div style="background-color: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 8px; padding: 20px; margin-bottom: 16px; display: flex; flex-direction: column; gap: 12px;">
                                    <h4 style="margin: 0; color: #166534; font-size: 14px; font-weight: 700;">Permintaan Data Selesai</h4>
                                    <p style="font-size: 12px; color: #15803d; margin: 0; line-height: 1.4;">Terima kasih telah mengisi kuesioner. Seluruh proses permintaan data Anda telah selesai. Silakan unduh berkas data Anda melalui tombol di bawah ini:</p>
                                    
                                    <?php if (isset($searchedTicket['file_data']) && $searchedTicket['file_data'] !== null && $searchedTicket['file_data'] !== ""): ?>
                                        <a href="<?php echo htmlspecialchars(BASE_PATH . "/" . ltrim($searchedTicket['file_data'], '/'), ENT_QUOTES, 'UTF-8'); ?>" download class="btn" style="align-self: flex-start; display: inline-flex; align-items: center; gap: 6px; padding: 8px 18px; font-size: 13px; font-weight: 700; background: #22c55e; color: #fff; text-decoration: none; border-radius: 6px; border: none; box-shadow: 0 2px 4px rgba(34,197,94,0.3);">
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" style="width:15px;height:15px;"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" x2="12" y1="15" y2="3"/></svg>
                                            Unduh Berkas Data Anda
                                        </a>
                                    <?php else: ?>
                                        <span style="color: #666; font-size: 12px; font-style: italic;">Berkas data belum diunggah oleh petugas.</span>
                                    <?php endif; ?>
                                </div>
                                <?php endif; ?>
                            <?php endif; ?>

                            <!-- Detail Permintaan -->
                            <div style="border-top: 1px solid #f1f5f9; padding-top: 15px;">
                                <h4 style="margin: 0 0 10px 0; font-size: 13px; font-weight: 700; color: #334155;">Detail Permintaan</h4>
                                <div style="display: flex; flex-direction: column; gap: 8px; font-size: 12px; line-height: 1.4;">
                                    <div style="display: flex;"><span style="width: 150px; color: #64748b;">Kebutuhan Data</span><span style="margin: 0 8px;">:</span><strong style="color: #1e293b;"><?php echo nl2br(htmlspecialchars($searchedTicket['kebutuhan_data'], ENT_QUOTES, 'UTF-8')); ?></strong></div>
                                    <div style="display: flex;"><span style="width: 150px; color: #64748b;">Nama Instansi</span><span style="margin: 0 8px;">:</span><strong style="color: #1e293b;"><?php echo htmlspecialchars($searchedTicket['instansi'], ENT_QUOTES, 'UTF-8'); ?></strong></div>
                                    <div style="display: flex;"><span style="width: 150px; color: #64748b;">Tanggal Permintaan</span><span style="margin: 0 8px;">:</span><strong style="color: #1e293b;"><?php echo htmlspecialchars(date("d F Y", strtotime($searchedTicket['tanggal_permintaan_data'])), ENT_QUOTES, 'UTF-8'); ?></strong></div>
                                    <div style="display: flex;"><span style="width: 150px; color: #64748b;">Lampiran Surat</span><span style="margin: 0 8px;">:</span><strong>
                                        <?php if ($searchedTicket['surat_permohonan'] !== ""): ?>
                                            <a href="<?php echo htmlspecialchars(BASE_PATH . "/" . ltrim($searchedTicket['surat_permohonan'], '/'), ENT_QUOTES, 'UTF-8'); ?>" target="_blank" style="color: #0284c7; text-decoration: none; display:inline-flex;align-items:center;gap:5px;"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:13px;height:13px;"><path d="M14.5 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7.5L14.5 2z"/><polyline points="14 2 14 8 20 8"/></svg>surat_permohonan.pdf</a>
                                        <?php else: ?>
                                            -
                                        <?php endif; ?>
                                    </strong></div>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

        <div style="display: flex; flex-direction: column; gap: 12px; margin: 2px 0;">
        <div style="display: flex; align-items: flex-start; gap: 12px; padding: 14px 16px; margin: 0; border: 1px solid #bfdbfe; border-radius: 8px; background: #eff6ff;">
            <div style="display: flex; flex: 0 0 34px; height: 34px; align-items: center; justify-content: center; border-radius: 8px; background: #dbeafe; color: #1d4ed8;">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" style="width: 18px; height: 18px;"><rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 8h18M7 12h4m-4 4h8"/></svg>
            </div>
            <div>
                <strong style="display: block; margin-bottom: 4px; color: #1e3a8a; font-size: 13px;">Penyerahan Data melalui Website</strong>
                <span style="color: #475569; font-size: 12px; line-height: 1.5;">Berkas data dapat diunduh melalui halaman cek status setelah proses permintaan selesai.</span>
            </div>
        </div>
        <?php if ($contactPersonNumber !== ''): ?>
            <div style="display: flex; align-items: center; gap: 12px; padding: 12px 16px; margin: 0; border: 1px solid #bfdbfe; border-radius: 8px; background: #eff6ff;">
                <div style="display: flex; flex-shrink: 0; align-items: center; justify-content: center; width: 38px; height: 38px; border-radius: 50%; background: #dbeafe; color: #1d4ed8;">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width: 19px; height: 19px;"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.8 19.8 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.12 4.2 2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.12.9.33 1.78.63 2.63a2 2 0 0 1-.45 2.11L8 9.75a16 16 0 0 0 6 6l1.29-1.29a2 2 0 0 1 2.11-.45c.85.3 1.73.51 2.63.63A2 2 0 0 1 22 16.92Z"/></svg>
                </div>
                <div>
                    <strong style="display: block; color: #1e3a8a; font-size: 13px;">Butuh bantuan terkait permintaan data?</strong>
                    <span style="color: #475569; font-size: 12px;">Hubungi contact person kami: </span>
                    <a href="https://wa.me/<?php echo htmlspecialchars((string) $contactPersonWhatsapp, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener noreferrer" style="color: #1d4ed8; font-size: 13px; font-weight: 700; text-decoration: none;"><?php echo htmlspecialchars($contactPersonNumber, ENT_QUOTES, 'UTF-8'); ?></a>
                </div>
            </div>
        <?php endif; ?>
        </div>

        <!-- DOKUMEN & UNDUHAN — di bawah form/tab content -->
        <aside class="card" style="padding: 22px; border-radius: 12px; border: 1px solid #e2e8f0; background: #fff; margin-top: 0;">
            <div style="display: flex; align-items: center; gap: 12px; border-bottom: 1px solid #f1f5f9; padding-bottom: 15px; margin-bottom: 18px;">
                <div style="width: 36px; height: 36px; border-radius: 8px; background-color: #0056b3; display: flex; align-items: center; justify-content: center; color: white; flex-shrink: 0;">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:18px;height:18px;"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" x2="12" y1="15" y2="3"/></svg>
                </div>
                <div>
                    <h3 style="margin: 0; font-size: 15px; font-weight: 700; color: #0f172a;">Dokumen &amp; Unduhan</h3>
                    <p style="margin: 2px 0 0 0; font-size: 12px; color: #64748b;">Unduh dokumen berikut sebagai referensi pengajuan.</p>
                </div>
            </div>

            <div style="display: flex; flex-direction: column; gap: 12px;">
                <?php if (count($documents) === 0): ?>
                    <div style="text-align: center; color: #94a3b8; font-size: 13px; font-style: italic; padding: 24px 0;">Belum ada dokumen referensi tersedia.</div>
                <?php else: ?>
                    <?php foreach ($documents as $doc): ?>
                        <?php
                        $fileUrl = BASE_PATH . "/" . ltrim($doc['file_path'], '/');
                        $isImage = in_array(strtolower($doc['tipe_file']), ['png', 'jpg', 'jpeg'], true);
                        $badgeBg = match(strtoupper($doc['tipe_file'])) {
                            'PDF' => '#ef4444',
                            'XLS', 'XLSX', 'CSV' => '#10b981',
                            'DOC', 'DOCX' => '#2563eb',
                            default => '#64748b'
                        };
                        ?>
                        <div style="display: flex; align-items: center; justify-content: space-between; padding: 12px 14px; border: 1px solid #f1f5f9; border-radius: 8px; background-color: #fafafa; gap: 12px; flex-wrap: wrap;">
                            <div style="display: flex; align-items: center; gap: 12px; flex: 1; min-width: 0;">
                                <div style="font-weight: 700; background: <?php echo $badgeBg; ?>; color: white; padding: 4px 6px; border-radius: 5px; font-size: 10px; min-width: 36px; text-align: center; flex-shrink: 0;">
                                    <?php echo htmlspecialchars($doc['tipe_file']); ?>
                                </div>
                                <div style="min-width: 0; flex: 1;">
                                    <div style="font-weight: 600; font-size: 13px; color: #1e293b; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;" title="<?php echo htmlspecialchars($doc['nama_dokumen']); ?>"><?php echo htmlspecialchars($doc['nama_dokumen']); ?></div>
                                    <?php if (!empty($doc['deskripsi'])): ?>
                                        <div style="font-size: 11px; color: #64748b; margin-top: 1px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;"><?php echo htmlspecialchars($doc['deskripsi']); ?></div>
                                    <?php endif; ?>
                                    <div style="font-size: 10px; font-weight: 600; color: #94a3b8; margin-top: 2px;"><?php echo htmlspecialchars($doc['ukuran_file']); ?></div>
                                </div>
                            </div>
                            <?php if ($isImage): ?>
                                <a href="<?php echo htmlspecialchars($fileUrl, ENT_QUOTES, 'UTF-8'); ?>" class="image-popup-trigger" data-title="<?php echo htmlspecialchars($doc['nama_dokumen'], ENT_QUOTES, 'UTF-8'); ?>" style="flex-shrink: 0; font-size: 12px; font-weight: 600; text-decoration: none; border: 1px solid #0056b3; color: #0056b3; padding: 5px 12px; border-radius: 6px; display: inline-flex; align-items: center; gap: 5px; background: #fff; white-space: nowrap;">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:13px;height:13px;"><path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>
                                    Lihat
                                </a>
                            <?php else: ?>
                                <a href="<?php echo htmlspecialchars($fileUrl, ENT_QUOTES, 'UTF-8'); ?>" download style="flex-shrink: 0; font-size: 12px; font-weight: 600; text-decoration: none; border: 1px solid #0056b3; color: #0056b3; padding: 5px 12px; border-radius: 6px; display: inline-flex; align-items: center; gap: 5px; background: #fff; white-space: nowrap;">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:13px;height:13px;"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" x2="12" y1="15" y2="3"/></svg>
                                    Unduh
                                </a>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </aside>
    </div>
</div>
<?php endif; ?>

<!-- MODAL POPUP PREVIEW GAMBAR -->
<div id="image-popup-modal" class="modal" aria-hidden="true" style="display: none; align-items: center; justify-content: center; z-index: 10000; position: fixed; top: 0; left: 0; right: 0; bottom: 0;">
    <div class="modal-backdrop" onclick="closeImagePopupModal()" style="position: absolute; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.5);"></div>
    <div class="modal-dialog" style="max-width: 90%; max-height: 90%; border-radius: 8px; overflow: hidden; padding: 20px; background: white; z-index: 10001; position: relative; text-align: center; box-shadow: 0 4px 20px rgba(0,0,0,0.15);">
        <button type="button" onclick="closeImagePopupModal()" style="position: absolute; right: 15px; top: 15px; background: rgba(0,0,0,0.5); color: white; border: none; border-radius: 50%; width: 30px; height: 30px; font-size: 18px; cursor: pointer; display: flex; align-items: center; justify-content: center; font-weight: bold; z-index: 10002;">&times;</button>
        <img id="image-popup-src" src="" alt="Preview Dokumen" style="max-width: 100%; max-height: 70vh; object-fit: contain; border-radius: 4px;">
        <h4 id="image-popup-title" style="margin: 15px 0 0 0; font-size: 14px; font-weight: 700; color: #0f172a;"></h4>
    </div>
</div>

<!-- html2pdf & Tab Switching Scripts -->
<script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
<script>
function switchTab(tabName) {
    const formTab = document.getElementById("tab-content-form");
    const checkTab = document.getElementById("tab-content-cek-tiket");
    const formBtn = document.getElementById("tab-btn-form");
    const checkBtn = document.getElementById("tab-btn-cek-tiket");
    
    if (tabName === "form") {
        if (formTab) formTab.style.display = "block";
        if (checkTab) checkTab.style.display = "none";
        if (formBtn) {
            formBtn.style.color = "#0056b3";
            formBtn.style.borderBottom = "3px solid #0056b3";
        }
        if (checkBtn) {
            checkBtn.style.color = "#64748b";
            checkBtn.style.borderBottom = "3px solid transparent";
        }
        // Update URL query parameter silently
        const url = new URL(window.location);
        url.searchParams.delete("tab");
        window.history.replaceState({}, "", url);
    } else {
        if (formTab) formTab.style.display = "none";
        if (checkTab) checkTab.style.display = "block";
        if (formBtn) {
            formBtn.style.color = "#64748b";
            formBtn.style.borderBottom = "3px solid transparent";
        }
        if (checkBtn) {
            checkBtn.style.color = "#0056b3";
            checkBtn.style.borderBottom = "3px solid #0056b3";
        }
        // Update URL query parameter silently
        const url = new URL(window.location);
        url.searchParams.set("tab", "cek-tiket");
        window.history.replaceState({}, "", url);
    }
}

document.addEventListener("DOMContentLoaded", function() {
    const zeroRateToggle = document.getElementById("tarif-nol-rupiah-toggle");
    const zeroRateDocuments = document.getElementById("tarif-nol-rupiah-documents");
    const proposalUpload = document.getElementById("proposal-upload");
    const proposalRequiredLabel = document.getElementById("proposal-required-label");
    const zeroRateLetter = document.getElementById("surat-tarif-nol-upload");
    const zeroRateStatement = document.getElementById("surat-pernyataan-nol-upload");
    const updateZeroRateFields = function() {
        const isZeroRate = Boolean(zeroRateToggle && zeroRateToggle.checked);
        if (zeroRateDocuments) zeroRateDocuments.style.display = isZeroRate ? "block" : "none";
        if (proposalUpload) proposalUpload.required = isZeroRate;
        if (proposalRequiredLabel) proposalRequiredLabel.textContent = isZeroRate ? "(wajib untuk tarif nol rupiah)" : "(opsional)";
        if (zeroRateLetter) zeroRateLetter.required = isZeroRate;
        if (zeroRateStatement) zeroRateStatement.required = isZeroRate;
    };
    if (zeroRateToggle) {
        zeroRateToggle.addEventListener("change", updateZeroRateFields);
        updateZeroRateFields();
    }

    // Image Popups
    const triggers = document.querySelectorAll(".image-popup-trigger");
    triggers.forEach(t => {
        t.addEventListener("click", function(e) {
            e.preventDefault();
            const url = this.getAttribute("href");
            const title = this.dataset.title || "Preview Dokumen";
            document.getElementById("image-popup-src").src = url;
            document.getElementById("image-popup-title").innerText = title;
            document.getElementById("image-popup-modal").style.display = "flex";
        });
    });

});

function closeImagePopupModal() {
    document.getElementById("image-popup-modal").style.display = "none";
}
</script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>

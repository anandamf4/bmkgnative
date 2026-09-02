<?php
$pageTitle = "Permintaan Data - Website Informasi BMKG";
require_once __DIR__ . '/../../config/koneksi.php';
require_once __DIR__ . '/../../includes/csrf.php';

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

    // Pastikan kolom baru dan modifikasi kolom lama
    $koneksi->query("ALTER TABLE permintaan_data MODIFY COLUMN kegiatan_pemanfaatan VARCHAR(120) NOT NULL DEFAULT ''");
    $koneksi->query("ALTER TABLE permintaan_data MODIFY COLUMN surat_permohonan VARCHAR(255) NOT NULL DEFAULT ''");

    $cols = [
        'instansi' => "VARCHAR(255) NOT NULL DEFAULT ''",
        'jabatan' => "VARCHAR(150) NOT NULL DEFAULT ''",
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
        'proposal' => "VARCHAR(255) NULL DEFAULT NULL"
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
            $datePart = date("dmy", strtotime($row['tanggal_permintaan_data']));
            $seq = str_pad($id, 4, "0", STR_PAD_LEFT);
            $ticket = "BMKG-JMB-{$datePart}-{$seq}";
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

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    // Verifikasi CSRF token sebelum memproses action apapun
    if (!verify_csrf_token()) {
        $_SESSION["flash_message"] = "Terjadi kesalahan, silakan coba lagi.";
        $_SESSION["flash_type"] = "error";
        header("Location: " . BASE_PATH . "/permintaan-data");
        exit;
    }

    $action = (string) ($_POST["action"] ?? "create");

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
        $caraPengambilan = cleanText((string) ($_POST["cara_pengambilan"] ?? ""));
        $tanggalPermintaan = date("Y-m-d");

        $allowedCara = ["mengambil langsung", "Pos", "Kurir", "Faximile", "Email"];

        $errors = [];
        if ($nama === "") $errors[] = "Nama wajib diisi.";
        if ($instansi === "") $errors[] = "Nama Instansi/Perusahaan wajib diisi.";
        if ($jabatan === "") $errors[] = "Jabatan wajib diisi.";
        if ($alamat === "") $errors[] = "Alamat wajib diisi.";
        if ($noHpWa === "") $errors[] = "No. Handphone wajib diisi.";
        if ($email === "" || !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = "Email wajib diisi dengan format valid.";
        if ($kebutuhanData === "") $errors[] = "Rincian Informasi/jasa yang diperlukan wajib diisi.";
        if ($periodeWaktu === "") $errors[] = "Periode/tanggal/jam wajib diisi.";
        if ($lokasiWilayah === "") $errors[] = "Lokasi/Wilayah wajib diisi.";
        if (!in_array($caraPengambilan, $allowedCara, true)) $errors[] = "Cara Pengambilan Informasi wajib dipilih.";

        $suratPath = "";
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

        if (count($errors) > 0) {
            $_SESSION["flash_message"] = implode(" ", $errors);
            $_SESSION["flash_type"] = "error";
            header("Location: " . BASE_PATH . "/permintaan-data");
            exit;
        } else {
            // Generate ticket
            $todayPattern = "BMKG-JMB-" . date("dmy") . "-%";
            $stmtSeq = $koneksi->prepare("SELECT COUNT(*) AS total FROM permintaan_data WHERE nomor_tiket LIKE ?");
            $seqCount = 0;
            if ($stmtSeq) {
                $stmtSeq->bind_param("s", $todayPattern);
                $stmtSeq->execute();
                $resSeq = $stmtSeq->get_result();
                $rowSeq = $resSeq ? $resSeq->fetch_assoc() : null;
                $seqCount = $rowSeq ? (int) $rowSeq['total'] : 0;
                if ($resSeq) $resSeq->free();
                $stmtSeq->close();
            }
            $nextSeq = str_pad($seqCount + 1, 4, "0", STR_PAD_LEFT);
            $nomorTiket = "BMKG-JMB-" . date("dmy") . "-" . $nextSeq;

            $stmt = $koneksi->prepare("INSERT INTO permintaan_data (nama_lengkap, email, no_hp_wa, kebutuhan_data, surat_permohonan, proposal, status, instansi, jabatan, alamat, periode_waktu, lokasi_wilayah, cara_pengambilan, nomor_tiket, status_permintaan, tanggal_permintaan_data) VALUES (?, ?, ?, ?, ?, ?, 'belum selesai', ?, ?, ?, ?, ?, ?, ?, 'Diterima', ?)");
            if ($stmt) {
                $stmt->bind_param("ssssssssssssss", $nama, $email, $noHpWa, $kebutuhanData, $suratPath, $proposalPath, $instansi, $jabatan, $alamat, $periodeWaktu, $lokasiWilayah, $caraPengambilan, $nomorTiket, $tanggalPermintaan);
                $ok = $stmt->execute();
                $stmt->close();
                if ($ok) {
                    $_SESSION["success_ticket"] = $nomorTiket;
                    header("Location: " . BASE_PATH . "/permintaan-data?success=1");
                    exit;
                } else {
                    $_SESSION["flash_message"] = "Gagal menyimpan permintaan data.";
                    $_SESSION["flash_type"] = "error";
                }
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
            $stmt = $koneksi->prepare("UPDATE permintaan_data SET bukti_kuesioner = ?, status_permintaan = 'Terima data & Selesai', status = 'selesai' WHERE nomor_tiket = ?");
            if ($stmt) {
                $stmt->bind_param("ss", $filePath, $tiketNo);
                $ok = $stmt->execute();
                $stmt->close();
                $_SESSION["flash_message"] = $ok ? "Bukti kuesioner berhasil diunggah. Status Anda kini telah selesai dan berkas data siap diunduh." : "Gagal menyimpan bukti kuesioner.";
                $_SESSION["flash_type"] = $ok ? "success" : "error";
            }
        }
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

// Ambil kuesioner link
$ikmLink = "";
$stmtGet = $koneksi->prepare("SELECT link_url FROM ikm_link WHERE id = 1 LIMIT 1");
if ($stmtGet) {
    $stmtGet->execute();
    $res = $stmtGet->get_result();
    $row = ($res instanceof mysqli_result) ? $res->fetch_assoc() : null;
    if ($res instanceof mysqli_result) {
        $res->free();
    }
    $stmtGet->close();
    if (is_array($row)) {
        $ikmLink = (string) ($row["link_url"] ?? "");
    }
}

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
                <p style="margin: 3px 0 0 0; color: #15803d; font-size: 13px;">Terima kasih, permintaan data Anda telah kami terima dan sedang diproses. Gunakan e-ticket di bawah ini untuk memantau status permintaan.</p>
            </div>
        </div>

        <div style="display: grid; grid-template-columns: 1.5fr 1fr; gap: 25px; margin-bottom: 25px;">
            <!-- E-Ticket Card (Printable Area) -->
            <div id="ticket-print-area" style="border: 2px dashed #86efac; border-radius: 12px; background: #f0fdf4; padding: 25px; position: relative; overflow: hidden; display: flex; flex-direction: column; justify-content: space-between; min-height: 200px;">
                <!-- Decorative Ticket Notches -->
                <div style="position: absolute; left: -10px; top: 50%; transform: translateY(-50%); width: 20px; height: 20px; border-radius: 50%; background: #fff; border-right: 1px solid #86efac;"></div>
                <div style="position: absolute; right: -10px; top: 50%; transform: translateY(-50%); width: 20px; height: 20px; border-radius: 50%; background: #fff; border-left: 1px solid #86efac;"></div>
                
                <div>
                    <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 15px;">
                        <svg viewBox="0 0 24 24" fill="none" stroke="#166534" stroke-width="2" style="width:22px;height:22px;"><path d="M2 9a3 3 0 0 1 0 6v2a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-2a3 3 0 0 1 0-6V7a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2Z"/><path d="M13 5v2"/><path d="M13 17v2"/><path d="M13 11v2"/></svg>
                        <span style="font-size: 12px; font-weight: bold; color: #166534; letter-spacing: 1px;">E-TICKET PERMINTAAN DATA</span>
                    </div>
                    <h2 style="font-size: 28px; font-weight: 800; color: #14532d; margin: 0 0 10px 0; letter-spacing: 0.5px;"><?php echo htmlspecialchars($successTicket['nomor_tiket']); ?></h2>
                    <p style="margin: 0; color: #166534; font-size: 13px;">Gunakan e-ticket ini untuk mengecek status permintaan data Anda.</p>
                </div>

                <div style="display: flex; gap: 40px; border-top: 1px dashed #bbf7d0; padding-top: 15px; margin-top: 20px;">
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
                    <p style="margin: 0; color: #475569; font-size: 12px; line-height: 1.5;">Permintaan data Anda akan kami proses sesuai dengan ketentuan yang berlaku. Anda akan menerima notifikasi melalui email setelah terdapat pembaruan status permintaan.</p>
                </div>
                <div style="border: 1px solid #e2e8f0; border-radius: 8px; padding: 15px; background: #f8fafc;">
                    <h4 style="margin: 0 0 8px 0; color: #0f172a; font-size: 14px; font-weight: 700; display: flex; align-items: center; gap: 8px;">
                        <svg viewBox="0 0 24 24" fill="none" stroke="#0284c7" stroke-width="2" style="width:15px;height:15px;"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.35-4.35"/></svg> Cara mengecek status
                    </h4>
                    <p style="margin: 0; color: #475569; font-size: 12px; line-height: 1.5;">Gunakan e-ticket di samping pada menu <strong>"Cek E-Tiket Permintaan"</strong> untuk melihat status terbaru permintaan data Anda.</p>
                </div>
            </div>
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
    <div class="pd-layout-single">
        <!-- Tabs Header Buttons -->
        <div style="display: flex; border-bottom: 2px solid #e2e8f0; margin-bottom: 20px; gap: 5px;">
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
                <form method="post" enctype="multipart/form-data" class="card request-form" action="<?php echo BASE_PATH; ?>/permintaan-data">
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
                                <span>Jabatan <strong class="required-mark">*</strong></span>
                                <input type="text" name="jabatan" placeholder="Masukkan jabatan" required>
                            </label>
                            <label class="form-field">
                                <span>No. Handphone <strong class="required-mark">*</strong></span>
                                <input type="text" name="no_hp_wa" placeholder="Masukkan nomor handphone" required>
                            </label>
                            <label class="form-field">
                                <span>Email <strong class="required-mark">*</strong></span>
                                <input type="text" name="email" placeholder="Masukkan email" required>
                            </label>
                            <label class="form-field full">
                                <span>Alamat <strong class="required-mark">*</strong></span>
                                <textarea name="alamat" rows="3" placeholder="Masukkan alamat lengkap pemohon" required></textarea>
                            </label>
                        </div>
                    </div>

                    <div class="request-block" style="margin-top: 25px;">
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
                                <span>Cara Pengambilan Informasi <strong class="required-mark">*</strong></span>
                                <select name="cara_pengambilan" required>
                                    <option value="" selected disabled>Pilih cara pengambilan...</option>
                                    <option value="mengambil langsung">Mengambil Langsung</option>
                                    <option value="Pos">Pos</option>
                                    <option value="Kurir">Kurir</option>
                                    <option value="Faximile">Faximile</option>
                                    <option value="Email">Email</option>
                                </select>
                            </label>
                            <label class="form-field">
                                <span>Upload Surat Permohonan (PDF) <strong class="required-mark">*</strong></span>
                                <input type="file" name="surat_permohonan" accept="application/pdf" required>
                            </label>
                            <label class="form-field">
                                <span>Upload Proposal <small style="color: #666; font-weight: normal;">(opsional)</small></span>
                                <input type="file" name="proposal" accept="application/pdf,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document,image/*">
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
                <div class="card" style="padding: 20px; border-radius: 8px; margin-bottom: 25px;">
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
                <div class="card" style="padding: 20px; border-radius: 8px; min-height: 250px;">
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
                            <div style="background-color: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 15px; margin-bottom: 25px;">
                                <div style="font-size: 11px; font-weight: 600; color: #0284c7; letter-spacing: 0.5px; text-transform: uppercase;">E-Ticket</div>
                                <h3 style="margin: 2px 0 10px 0; font-size: 20px; font-weight: 800; color: #0f172a;"><?php echo htmlspecialchars($searchedTicket['nomor_tiket'], ENT_QUOTES, 'UTF-8'); ?></h3>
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
                            $allSteps = ["Diterima", "Verifikasi", "Diproses", "Konfirmasi Pembayaran PNBP", "Pengisian Kuesioner", "Terima data & Selesai"];
                            $currentStatus = (string) $searchedTicket['status_permintaan'];
                            if ($currentStatus === "Proses") {
                                $currentStatus = "Diproses";
                            }
                            $currentIndex = array_search($currentStatus, $allSteps, true);
                            if ($currentIndex === false) {
                                $currentIndex = 0; // fallback
                            }
                            ?>
                            <div style="margin-bottom: 35px; border: 1px solid #e2e8f0; padding: 25px 20px; border-radius: 10px; background-color: #f8fafc; overflow-x: auto;">
                                <h4 style="margin: 0 0 25px 0; font-size: 13px; font-weight: 700; color: #334155; text-transform: uppercase; letter-spacing: 0.5px;">Status Permintaan</h4>
                                
                                <div style="display: flex; align-items: flex-start; justify-content: space-between; position: relative; padding: 0 10px; min-width: 650px;">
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
                                <div style="background-color: #fefbeb; border: 1px solid #fef08a; border-radius: 8px; padding: 20px; margin-bottom: 25px;">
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
                                <div style="background-color: #eff6ff; border: 1px solid #dbeafe; border-radius: 8px; padding: 20px; margin-bottom: 25px;">
                                    <h4 style="margin: 0 0 15px 0; color: #1e40af; font-size: 14px; font-weight: 700;">Isi Survei Kepuasan Masyarakat</h4>
                                    <p style="font-size: 12px; color: #1e40af; margin: 0 0 15px 0; line-height: 1.4;">Sebelum mengambil data Anda, silakan mengisi Survei Kepuasan Masyarakat di bawah ini terlebih dahulu dan unggah bukti pengisiannya.</p>
                                    
                                    <!-- Survei Box (Gambar 4 Style) -->
                                    <div style="border: 1px solid #cbd5e1; border-radius: 8px; background: #fff; padding: 15px 20px; margin-bottom: 20px; display: flex; align-items: center; justify-content: space-between; gap: 15px; box-shadow: 0 2px 4px rgba(0,0,0,0.02);">
                                        <div style="flex: 1;">
                                            <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 8px;">
                                                <img src="<?php echo BASE_PATH; ?>/assets/Logo_BMKG_(2010).png" alt="Logo BMKG" style="height: 20px; object-fit: contain;">
                                                <span style="font-size: 10px; font-weight: bold; color: #64748b;">BADAN METEOROLOGI, KLIMATOLOGI DAN GEOFISIKA</span>
                                            </div>
                                            <h3 style="margin: 0 0 5px 0; font-size: 16px; font-weight: 800; color: #0f172a;">Survei Kepuasan Masyarakat</h3>
                                            <p style="margin: 0 0 12px 0; font-size: 11px; color: #64748b;">Silakan isi survei untuk membantu kami meningkatkan kualitas layanan.</p>
                                            <?php if ($ikmLink !== ""): ?>
                                                <a href="<?php echo htmlspecialchars($ikmLink, ENT_QUOTES, "UTF-8"); ?>" target="_blank" rel="noopener noreferrer" style="display: inline-block; background-color: #3b82f6; color: white; padding: 6px 16px; border-radius: 9999px; text-decoration: none; font-size: 11px; font-weight: bold; box-shadow: 0 2px 4px rgba(59,130,246,0.3);">Mulai Survei</a>
                                            <?php else: ?>
                                                <span style="display: inline-block; background-color: #cbd5e1; color: #64748b; padding: 6px 16px; border-radius: 9999px; font-size: 11px; font-weight: bold; cursor: not-allowed;">Mulai Survei</span>
                                            <?php endif; ?>
                                        </div>
                                        <div style="color: #3b82f6; flex-shrink:0;">
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" style="width:36px;height:36px;"><path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/></svg>
                                        </div>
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
                            <?php elseif ($currentStatus === "Terima data & Selesai"): ?>
                                <!-- Terima data & Selesai (Menampilkan link download berkas data) -->
                                <div style="background-color: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 8px; padding: 20px; margin-bottom: 25px; display: flex; flex-direction: column; gap: 12px;">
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

        <!-- DOKUMEN & UNDUHAN — di bawah form/tab content -->
        <aside class="card" style="padding: 22px; border-radius: 12px; border: 1px solid #e2e8f0; background: #fff; margin-top: 8px;">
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

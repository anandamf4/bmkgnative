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

$pageTitle = "Kelola Pegawai - Dashboard BMKG";
require_once __DIR__ . '/../../config/koneksi.php';
require_once __DIR__ . '/../../includes/csrf.php';

$uploadDirFs = __DIR__ . "/../../public/assets/uploads/pegawai";
$uploadDirWeb = "assets/uploads/pegawai";
$allowedExt = ["jpg", "jpeg", "png", "webp"];
$maxBytes = 20 * 1024 * 1024;

// Options for forms
$allowedDivisi = ["Kasmet", "TU", "Forecast", "Observasi", "Teknisi", "PPNPN"];
$allowedStatus = ["Pegawai Aktif", "Pensiun", "Alumni"];
$allowedJabatan = ["none", "katim", "kasubbag", "koordinator"];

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

function ensurePegawaiTable(mysqli $koneksi): void
{
    $koneksi->query(
        "CREATE TABLE IF NOT EXISTS pegawai (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            foto VARCHAR(255) NOT NULL,
            nama VARCHAR(150) NOT NULL,
            divisi ENUM('Kasmet','TU','Forecast','Observasi','Teknisi','PPNPN') NOT NULL,
            jabatan ENUM('none','katim','kasubbag','koordinator') NOT NULL DEFAULT 'none',
            status ENUM('Pegawai Aktif','Pensiun','Alumni') NOT NULL DEFAULT 'Pegawai Aktif',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    // Jalankan ALTER TABLE jika kolom sudah ada tetapi ENUM-nya lama
    $koneksi->query("ALTER TABLE pegawai MODIFY COLUMN divisi ENUM('Kasmet','TU','Forecast','Observasi','Teknisi','PPNPN') NOT NULL");
    $koneksi->query("ALTER TABLE pegawai MODIFY COLUMN jabatan ENUM('none','katim','kasubbag','koordinator') NOT NULL DEFAULT 'none'");
}

function fetchPegawai(mysqli $koneksi): array
{
    $rows = [];
    $result = $koneksi->query("SELECT * FROM pegawai ORDER BY id DESC");
    if ($result instanceof mysqli_result) {
        while ($row = $result->fetch_assoc()) {
            $rows[] = $row;
        }
        $result->free();
    }
    return $rows;
}

function findPegawaiById(mysqli $koneksi, int $id): ?array
{
    $stmt = $koneksi->prepare("SELECT * FROM pegawai WHERE id = ? LIMIT 1");
    if (!$stmt) return null;
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = ($result instanceof mysqli_result) ? $result->fetch_assoc() : null;
    if ($result instanceof mysqli_result) $result->free();
    $stmt->close();
    return is_array($row) ? $row : null;
}

function uploadFoto(array $file, array $allowedExt, int $maxBytes, string $uploadDirFs, string $uploadDirWeb): array
{
    if (($file["error"] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return ["ok" => false, "error" => "Upload foto gagal. Kode error: " . (int) ($file["error"] ?? 0)];
    }
    if (($file["size"] ?? 0) > $maxBytes) {
        return ["ok" => false, "error" => "Ukuran foto terlalu besar. Maksimal 20MB."];
    }
    $tmpPath = (string) ($file["tmp_name"] ?? "");
    $originalName = (string) ($file["name"] ?? "");
    $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
    if (!in_array($ext, $allowedExt, true)) {
        return ["ok" => false, "error" => "Format foto tidak didukung. Gunakan JPG, PNG, atau WebP."];
    }
    if (@getimagesize($tmpPath) === false) {
        return ["ok" => false, "error" => "File yang diupload bukan gambar yang valid."];
    }
    $fileName = "pegawai-" . date("YmdHis") . "-" . bin2hex(random_bytes(4)) . "." . $ext;
    $targetFs = $uploadDirFs . "/" . $fileName;
    if (!@move_uploaded_file($tmpPath, $targetFs)) {
        return ["ok" => false, "error" => "Gagal menyimpan foto. Pastikan folder upload memiliki izin tulis."];
    }
    return ["ok" => true, "path" => $uploadDirWeb . "/" . $fileName];
}

function roleLabel(string $jabatan): string
{
    return match ($jabatan) {
        "katim" => "Katim",
        "kasubbag" => "Kasubbag",
        "koordinator" => "Koordinator",
        default => "",
    };
}

ensurePegawaiTable($koneksi);

// Handle actions (create/edit/delete)
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!verify_csrf_token()) {
        $_SESSION["flash_message"] = "Terjadi kesalahan, silakan coba lagi.";
        $_SESSION["flash_type"] = "error";
        header("Location: " . BASE_PATH . "/dashboard/daftar-pegawai");
        exit;
    }

    $action = (string) ($_POST["action"] ?? "create");
    $id = (int) ($_POST["id"] ?? 0);

    // Proteksi Hapus: Hanya untuk role admin
    if ($action === "delete") {
        if ($_SESSION['role'] !== 'admin') {
            $_SESSION["flash_message"] = "Akses ditolak: Hanya role admin yang diizinkan menghapus data pegawai.";
            $_SESSION["flash_type"] = "error";
            header("Location: " . BASE_PATH . "/dashboard/daftar-pegawai");
            exit;
        }

        $existing = findPegawaiById($koneksi, $id);
        if (!$existing) {
            $_SESSION["flash_message"] = "Data pegawai tidak ditemukan.";
            $_SESSION["flash_type"] = "error";
            header("Location: " . BASE_PATH . "/dashboard/daftar-pegawai");
            exit;
        }

        $stmtDel = $koneksi->prepare("DELETE FROM pegawai WHERE id = ?");
        if ($stmtDel) {
            $stmtDel->bind_param("i", $id);
            $ok = $stmtDel->execute();
            $stmtDel->close();
            if ($ok) {
                $photoFs = __DIR__ . "/../../public/" . ltrim((string) ($existing["foto"] ?? ""), "/");
                if (is_file($photoFs)) @unlink($photoFs);
                $_SESSION["flash_message"] = "Data pegawai berhasil dihapus.";
                $_SESSION["flash_type"] = "success";
            } else {
                $_SESSION["flash_message"] = "Gagal menghapus data pegawai.";
                $_SESSION["flash_type"] = "error";
            }
        }
        header("Location: " . BASE_PATH . "/dashboard/daftar-pegawai");
        exit;
    }

    // Aksi Create / Edit
    $nama = cleanText((string) ($_POST["nama"] ?? ""));
    $divisi = cleanText((string) ($_POST["divisi"] ?? ""));
    $jabatan = cleanText((string) ($_POST["jabatan"] ?? "none"));

    $existing = $action === "edit" ? findPegawaiById($koneksi, $id) : null;
    if ($action === "edit" && !$existing) {
        $_SESSION["flash_message"] = "Data pegawai yang akan diedit tidak ditemukan.";
        $_SESSION["flash_type"] = "error";
        header("Location: " . BASE_PATH . "/dashboard/daftar-pegawai");
        exit;
    }

    $status = $existing ? (string) ($existing["status"] ?? "Pegawai Aktif") : "Pegawai Aktif";

    $errors = [];
    if ($nama === "") $errors[] = "Nama wajib diisi.";
    if (!in_array($divisi, $allowedDivisi, true)) $errors[] = "Divisi tidak valid.";
    if (!in_array($status, $allowedStatus, true)) $errors[] = "Status tidak valid.";
    if (!in_array($jabatan, $allowedJabatan, true)) $errors[] = "Opsi jabatan tidak valid.";

    // Normalize jabatan by divisi rules
    if ($divisi === "TU" && $jabatan !== "kasubbag") $jabatan = "none";
    if (in_array($divisi, ["Forecast", "Observasi"], true) && $jabatan !== "katim") $jabatan = "none";
    if ($divisi === "PPNPN" && $jabatan !== "koordinator") $jabatan = "none";
    if (in_array($divisi, ["Kasmet", "Teknisi"], true)) $jabatan = "none";

    // Kasmet must be unique
    if ($divisi === "Kasmet") {
        $stmtKas = $koneksi->prepare("SELECT id FROM pegawai WHERE divisi='Kasmet' AND id <> ? LIMIT 1");
        if ($stmtKas) {
            $otherId = $id;
            $stmtKas->bind_param("i", $otherId);
            $stmtKas->execute();
            $res = $stmtKas->get_result();
            $hasOther = ($res instanceof mysqli_result) ? (bool) $res->fetch_assoc() : false;
            if ($res instanceof mysqli_result) $res->free();
            $stmtKas->close();
            if ($hasOther) $errors[] = "Pegawai untuk divisi Kasmet hanya boleh 1.";
        }
    }

    $foto = $existing ? (string) ($existing["foto"] ?? "") : "";
    $hasNewFoto = isset($_FILES["foto"]) && is_array($_FILES["foto"]) && (($_FILES["foto"]["error"] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE);
    if ($action === "create" && !$hasNewFoto) $errors[] = "Foto wajib diupload.";
    if ($hasNewFoto) {
        $up = uploadFoto($_FILES["foto"], $allowedExt, $maxBytes, $uploadDirFs, $uploadDirWeb);
        if (!($up["ok"] ?? false)) {
            $errors[] = (string) ($up["error"] ?? "Upload gagal.");
        } else {
            $foto = (string) $up["path"];
        }
    }

    if (count($errors) > 0) {
        $_SESSION["flash_message"] = implode(" ", $errors);
        $_SESSION["flash_type"] = "error";
        header("Location: " . BASE_PATH . "/dashboard/daftar-pegawai");
        exit;
    }

    // Enforce leader uniqueness by demoting existing leader when saving new one
    if ($jabatan === "katim" && in_array($divisi, ["Forecast", "Observasi"], true)) {
        $stmtDemote = $koneksi->prepare("UPDATE pegawai SET jabatan='none' WHERE divisi=? AND jabatan='katim' AND id<>?");
        if ($stmtDemote) {
            $stmtDemote->bind_param("si", $divisi, $id);
            $stmtDemote->execute();
            $stmtDemote->close();
        }
    }
    if ($jabatan === "kasubbag" && $divisi === "TU") {
        $stmtDemote = $koneksi->prepare("UPDATE pegawai SET jabatan='none' WHERE divisi='TU' AND jabatan='kasubbag' AND id<>?");
        if ($stmtDemote) {
            $stmtDemote->bind_param("i", $id);
            $stmtDemote->execute();
            $stmtDemote->close();
        }
    }
    if ($jabatan === "koordinator" && $divisi === "PPNPN") {
        $stmtDemote = $koneksi->prepare("UPDATE pegawai SET jabatan='none' WHERE divisi='PPNPN' AND jabatan='koordinator' AND id<>?");
        if ($stmtDemote) {
            $stmtDemote->bind_param("i", $id);
            $stmtDemote->execute();
            $stmtDemote->close();
        }
    }

    if ($action === "edit" && $existing) {
        $stmtUpd = $koneksi->prepare("UPDATE pegawai SET foto=?, nama=?, divisi=?, jabatan=?, status=? WHERE id=?");
        if ($stmtUpd) {
            $stmtUpd->bind_param("sssssi", $foto, $nama, $divisi, $jabatan, $status, $id);
            $ok = $stmtUpd->execute();
            $stmtUpd->close();
            if ($ok) {
                if ($hasNewFoto) {
                    $oldFs = __DIR__ . "/../../public/" . ltrim((string) ($existing["foto"] ?? ""), "/");
                    if (is_file($oldFs) && (string) ($existing["foto"] ?? "") !== $foto) @unlink($oldFs);
                }
                $_SESSION["flash_message"] = "Data pegawai berhasil diperbarui.";
                $_SESSION["flash_type"] = "success";
            } else {
                $_SESSION["flash_message"] = "Gagal memperbarui data pegawai.";
                $_SESSION["flash_type"] = "error";
            }
        }
        header("Location: " . BASE_PATH . "/dashboard/daftar-pegawai");
        exit;
    }

    $stmtIns = $koneksi->prepare("INSERT INTO pegawai (foto, nama, divisi, jabatan, status) VALUES (?, ?, ?, ?, ?)");
    if ($stmtIns) {
        $stmtIns->bind_param("sssss", $foto, $nama, $divisi, $jabatan, $status);
        $ok = $stmtIns->execute();
        $stmtIns->close();
        $_SESSION["flash_message"] = $ok ? "Data pegawai berhasil ditambahkan." : "Gagal menyimpan data pegawai.";
        $_SESSION["flash_type"] = $ok ? "success" : "error";
    }
    header("Location: " . BASE_PATH . "/dashboard/daftar-pegawai");
    exit;
}

$rows = fetchPegawai($koneksi);

// Group by divisi and sort (Kasmet first; leaders first in each group)
$divisiOrder = ["Kasmet", "TU", "Forecast", "Observasi", "Teknisi", "PPNPN"];
$grouped = ["Kasmet" => [], "TU" => [], "Forecast" => [], "Observasi" => [], "Teknisi" => [], "PPNPN" => []];
foreach ($rows as $r) {
    $d = (string) ($r["divisi"] ?? "");
    if (isset($grouped[$d])) $grouped[$d][] = $r;
}
foreach ($grouped as $d => &$list) {
    usort($list, function ($a, $b) use ($d) {
        $ja = (string) ($a["jabatan"] ?? "none");
        $jb = (string) ($b["jabatan"] ?? "none");
        $pa = 1;
        $pb = 1;
        if ($d === "TU") {
            $pa = $ja === "kasubbag" ? 0 : 1;
            $pb = $jb === "kasubbag" ? 0 : 1;
        } elseif (in_array($d, ["Forecast", "Observasi"], true)) {
            $pa = $ja === "katim" ? 0 : 1;
            $pb = $jb === "katim" ? 0 : 1;
        } elseif ($d === "PPNPN") {
            $pa = $ja === "koordinator" ? 0 : 1;
            $pb = $jb === "koordinator" ? 0 : 1;
        }
        if ($pa !== $pb) return $pa <=> $pb;
        return ((int) ($b["id"] ?? 0)) <=> ((int) ($a["id"] ?? 0));
    });
}
unset($list);

// Rules for add form options
$hasKasmet = count($grouped["Kasmet"]) > 0;
$hasKatimForecast = false;
$hasKatimObservasi = false;
$hasKasubbagTU = false;
$hasKoordinatorPPNPN = false;
foreach ($grouped["Forecast"] as $p) if (($p["jabatan"] ?? "") === "katim") $hasKatimForecast = true;
foreach ($grouped["Observasi"] as $p) if (($p["jabatan"] ?? "") === "katim") $hasKatimObservasi = true;
foreach ($grouped["TU"] as $p) if (($p["jabatan"] ?? "") === "kasubbag") $hasKasubbagTU = true;
foreach ($grouped["PPNPN"] as $p) if (($p["jabatan"] ?? "") === "koordinator") $hasKoordinatorPPNPN = true;

include __DIR__ . '/../../includes/header.php';
?>

<style>
/* Centering Grid */
.pegawai-grid-custom {
    display: flex;
    flex-wrap: wrap;
    justify-content: center;
    gap: 24px;
    margin-top: 16px;
    margin-bottom: 24px;
    width: 100%;
}

/* Custom Card Layout */
.pegawai-card-custom {
    width: 200px;
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    padding: 24px 16px;
    display: flex;
    flex-direction: column;
    align-items: center;
    position: relative;
    transition: transform 0.2s ease, box-shadow 0.2s ease;
    box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05), 0 2px 4px -1px rgba(0, 0, 0, 0.03);
    border-bottom: 3px solid #e2e8f0;
}
.pegawai-card-custom:hover {
    transform: translateY(-4px);
    box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.08), 0 4px 6px -2px rgba(0, 0, 0, 0.04);
}

/* Kasmet Card is larger */
.pegawai-card-custom.kasmet-card {
    width: 240px;
    padding: 32px 20px;
    border-bottom: 3px solid #2563eb;
}
.pegawai-card-custom.kasmet-card .pegawai-photo-custom {
    width: 120px;
    height: 120px;
}

/* Custom Photo Layout */
.pegawai-photo-custom {
    width: 95px;
    height: 95px;
    border-radius: 50%;
    overflow: hidden;
    margin-bottom: 14px;
    border: 3px solid #f1f5f9;
    box-shadow: 0 1px 3px rgba(0,0,0,0.1);
}
.pegawai-photo-custom img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
}

/* Custom Role Badge */
.pegawai-role-badge-custom {
    position: absolute;
    top: 10px;
    left: 10px;
    background-color: #2563eb;
    color: #ffffff;
    font-size: 0.68rem;
    font-weight: 700;
    padding: 3px 8px;
    border-radius: 6px;
    text-transform: uppercase;
    box-shadow: 0 1px 2px rgba(0,0,0,0.15);
    z-index: 10;
}

/* Custom Heading & Divider line */
.pegawai-card-custom h4 {
    margin: 8px 0 4px;
    font-size: 0.95rem;
    font-weight: 700;
    color: #0f172a;
    text-align: center;
}
.pegawai-card-custom.kasmet-card h4 {
    font-size: 1.1rem;
}
.pegawai-divider-line {
    width: 32px;
    height: 3px;
    background-color: #2563eb;
    border-radius: 2px;
    margin-top: 6px;
}

/* Trigger Button style to cover the card cleanly */
.pegawai-card-main-custom {
    display: flex;
    flex-direction: column;
    align-items: center;
    width: 100%;
    border: 0;
    background: transparent;
    cursor: pointer;
    padding: 0;
}

/* Header bar like in image */
.pegawai-section-header-custom {
    background-color: #f8fafc;
    border-radius: 8px;
    padding: 10px 16px;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 10px;
    margin-bottom: 20px;
    border: 1px solid #e2e8f0;
}
.pegawai-section-header-custom h3 {
    margin: 0;
    color: #1e293b;
    font-size: 1.05rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    border-bottom: none !important;
    padding-bottom: 0 !important;
}
.pegawai-section-header-custom h3::after {
    display: none !important;
}
.pegawai-header-icon-custom {
    background-color: #2563eb;
    color: #ffffff;
    border-radius: 50%;
    width: 24px;
    height: 24px;
    display: flex;
    align-items: center;
    justify-content: center;
}
.form-actions-centered-custom {
    grid-column: 1 / -1 !important;
    display: flex !important;
    justify-content: center !important;
    gap: 12px !important;
    margin-top: 24px !important;
    width: 100% !important;
}
</style>

<section class="container" style="padding-top: 10px; padding-bottom: 24px;">
    <a href="<?php echo BASE_PATH; ?>/dashboard" style="display: inline-block; margin-bottom: 20px; text-decoration: none; color: #0056b3; font-weight: 600;">&larr; Kembali ke Dashboard</a>

    <section class="card pegawai-actions">
        <div>
            <h3>Kelola Data Pegawai</h3>
            <p>Dikelompokkan berdasarkan divisi. Klik card untuk melihat detail.</p>
        </div>
        <button type="button" class="btn btn-primary" data-modal-open="#modal-pegawai-create">Tambah Data</button>
    </section>

    <?php if ($message): ?>
        <section class="card" style="margin-top: 20px;">
            <div class="alert alert-<?php echo htmlspecialchars($messageType, ENT_QUOTES, "UTF-8"); ?>">
                <?php echo htmlspecialchars($message, ENT_QUOTES, "UTF-8"); ?>
            </div>
        </section>
    <?php endif; ?>

    <?php foreach ($divisiOrder as $divisiName): ?>
        <section class="pegawai-section" style="margin-top: 30px;">
            <div class="pegawai-section-header-custom">
                <div class="pegawai-header-icon-custom">
                    <svg viewBox="0 0 24 24" width="14" height="14" fill="currentColor">
                        <path d="M16 11c1.66 0 2.99-1.34 2.99-3S17.66 5 16 5s-3 1.34-3 3 1.34 3 3 3zm-8 0c1.66 0 2.99-1.34 2.99-3S9.66 5 8 5 5 6.34 5 8s1.34 3 3 3zm0 2c-2.33 0-7 1.17-7 3.5V19h14v-2.5c0-2.33-4.67-3.5-7-3.5zm8 0c-.29 0-.62.02-.97.05 1.16.84 1.97 1.97 1.97 3.45V19h6v-2.5c0-2.33-4.67-3.5-7-3.5z"/>
                    </svg>
                </div>
                <h3><?php echo htmlspecialchars(strtoupper($divisiName), ENT_QUOTES, "UTF-8"); ?></h3>
            </div>

            <div class="pegawai-grid-custom">
                <?php if (count($grouped[$divisiName]) === 0): ?>
                    <div class="card" style="width: 100%; text-align: center; padding: 24px;">
                        <p>Belum ada data untuk divisi <strong><?php echo htmlspecialchars($divisiName, ENT_QUOTES, "UTF-8"); ?></strong>.</p>
                    </div>
                <?php else: ?>
                    <?php foreach ($grouped[$divisiName] as $p): ?>
                        <?php
                            $pid = (int) ($p["id"] ?? 0);
                            $jab = (string) ($p["jabatan"] ?? "none");
                            $jabLbl = roleLabel($jab);
                            $foto = (string) ($p["foto"] ?? "");
                            if ($foto !== "" && strpos($foto, 'http') === false) {
                                $foto = BASE_PATH . "/" . ltrim($foto, '/');
                            }
                        ?>
                        <div class="pegawai-card-custom<?php echo $divisiName === 'Kasmet' ? ' kasmet-card' : ''; ?>">
                            <?php if ($jabLbl !== ""): ?>
                                <span class="pegawai-role-badge-custom"><?php echo htmlspecialchars($jabLbl, ENT_QUOTES, "UTF-8"); ?></span>
                            <?php endif; ?>

                            <button type="button" class="pegawai-card-main-custom" data-modal-open="#modal-pegawai-detail-<?php echo $pid; ?>">
                                <div class="pegawai-photo-custom">
                                    <img src="<?php echo htmlspecialchars($foto, ENT_QUOTES, "UTF-8"); ?>" alt="<?php echo htmlspecialchars((string) $p["nama"], ENT_QUOTES, "UTF-8"); ?>">
                                </div>
                                <h4><?php echo htmlspecialchars((string) $p["nama"], ENT_QUOTES, "UTF-8"); ?></h4>
                                <div class="pegawai-divider-line"></div>
                            </button>

                            <div class="pegawai-card-actions" style="margin-top: 16px; width: 100%; justify-content: center; gap: 12px; padding: 0;">
                                <button type="button" class="icon-btn" data-modal-open="#modal-pegawai-edit-<?php echo $pid; ?>" aria-label="Edit">
                                    <svg viewBox="0 0 24 24" aria-hidden="true" width="16" height="16" fill="currentColor"><path d="M3 17.25V21h3.75L17.81 9.94l-3.75-3.75L3 17.25zm2.92 2.83H5v-.92l9.06-9.06.92.92L5.92 20.08zM20.71 7.04a1.003 1.003 0 0 0 0-1.42L18.37 3.29a1.003 1.003 0 0 0-1.42 0l-1.83 1.83 3.75 3.75 1.84-1.83z"/></svg>
                                </button>
                                
                                <!-- Hapus khusus Admin -->
                                <?php if ($_SESSION['role'] === 'admin'): ?>
                                    <form method="post" onsubmit="return confirm('Yakin ingin menghapus data pegawai ini?');" style="display:inline;">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?php echo $pid; ?>">
                                        <button type="submit" class="icon-btn danger" aria-label="Hapus">
                                            <svg viewBox="0 0 24 24" aria-hidden="true" width="16" height="16" fill="currentColor"><path d="M6 7h12l-1 14H7L6 7zm3-3h6l1 2H8l1-2z"/></svg>
                                        </button>
                                        <?php echo csrf_field(); ?>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- Modal Detail -->
                        <div class="modal" id="modal-pegawai-detail-<?php echo $pid; ?>" aria-hidden="true">
                            <div class="modal-backdrop" data-modal-close></div>
                            <div class="modal-dialog" role="dialog" aria-modal="true" aria-label="Detail Pegawai">
                                <div class="modal-header">
                                    <h3>Detail Pegawai</h3>
                                    <button type="button" class="modal-close" data-modal-close aria-label="Tutup">&times;</button>
                                </div>
                                <div class="modal-body">
                                    <div class="pegawai-detail">
                                        <img src="<?php echo htmlspecialchars($foto, ENT_QUOTES, "UTF-8"); ?>" alt="<?php echo htmlspecialchars((string) $p["nama"], ENT_QUOTES, "UTF-8"); ?>">
                                        <div>
                                            <h4><?php echo htmlspecialchars((string) $p["nama"], ENT_QUOTES, "UTF-8"); ?></h4>
                                            <p><strong>Divisi:</strong> <?php echo htmlspecialchars((string) $p["divisi"], ENT_QUOTES, "UTF-8"); ?></p>
                                            <?php if ($jabLbl !== ""): ?>
                                                <p><strong>Jabatan:</strong> <?php echo htmlspecialchars($jabLbl, ENT_QUOTES, "UTF-8"); ?></p>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Modal Edit -->
                        <div class="modal" id="modal-pegawai-edit-<?php echo $pid; ?>" aria-hidden="true">
                            <div class="modal-backdrop" data-modal-close></div>
                            <div class="modal-dialog" role="dialog" aria-modal="true" aria-label="Edit Pegawai">
                                <div class="modal-header">
                                    <h3>Edit Data Pegawai</h3>
                                    <button type="button" class="modal-close" data-modal-close aria-label="Tutup">&times;</button>
                                </div>
                                <form method="post" enctype="multipart/form-data" class="modal-body form-grid" action="<?php echo BASE_PATH; ?>/dashboard/daftar-pegawai">
                                    <input type="hidden" name="action" value="edit">
                                    <input type="hidden" name="id" value="<?php echo $pid; ?>">
                                    <label class="form-field">
                                        <span>Upload Foto (opsional)</span>
                                        <input type="file" name="foto" accept="image/png,image/jpeg,image/webp">
                                    </label>
                                    <label class="form-field">
                                        <span>Nama</span>
                                        <input type="text" name="nama" value="<?php echo htmlspecialchars((string) $p["nama"], ENT_QUOTES, "UTF-8"); ?>" required>
                                    </label>
                                    <label class="form-field">
                                        <span>Divisi</span>
                                        <select name="divisi" class="pegawai-divisi-edit" data-id="<?php echo $pid; ?>" data-initial-jabatan="<?php echo htmlspecialchars($jab, ENT_QUOTES, 'UTF-8'); ?>" required>
                                            <?php foreach ($allowedDivisi as $opt): ?>
                                                <option value="<?php echo htmlspecialchars($opt, ENT_QUOTES, "UTF-8"); ?>" <?php echo $opt === (string) $p["divisi"] ? "selected" : ""; ?>>
                                                    <?php echo htmlspecialchars($opt, ENT_QUOTES, "UTF-8"); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </label>
                                    <label class="form-field" id="leader-field-edit-<?php echo $pid; ?>" style="display: none;">
                                        <span id="leader-label-edit-<?php echo $pid; ?>">Opsi Jabatan</span>
                                        <select name="jabatan" id="jabatan-edit-<?php echo $pid; ?>">
                                            <!-- Dipopulasikan secara dinamis menggunakan JS -->
                                        </select>
                                    </label>
                                    <div class="form-field full" style="display: flex !important; justify-content: center !important; gap: 12px !important; margin-top: 24px !important; width: 100% !important;">
                                        <button type="button" class="btn" data-modal-close>Batal</button>
                                        <button type="submit" class="btn btn-primary">Update</button>
                                    </div>
                                    <?php echo csrf_field(); ?>
                                </form>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </section>
    <?php endforeach; ?>
</section>

<!-- Modal Create -->
<div class="modal" id="modal-pegawai-create" aria-hidden="true">
    <div class="modal-backdrop" data-modal-close></div>
    <div class="modal-dialog" role="dialog" aria-modal="true" aria-label="Tambah Data Pegawai">
        <div class="modal-header">
            <h3>Tambah Data Pegawai</h3>
            <button type="button" class="modal-close" data-modal-close aria-label="Tutup">&times;</button>
        </div>
        <form method="post" enctype="multipart/form-data" class="modal-body form-grid" id="pegawai-create-form" action="<?php echo BASE_PATH; ?>/dashboard/daftar-pegawai">
            <input type="hidden" name="action" value="create">
            <label class="form-field full">
                <span>Upload Foto *</span>
                <input type="file" name="foto" accept="image/png,image/jpeg,image/webp" required>
            </label>
            <label class="form-field">
                <span>Nama *</span>
                <input type="text" name="nama" required>
            </label>
            <label class="form-field">
                <span>Divisi *</span>
                <select name="divisi" id="pegawai-divisi-create" required>
                    <option value="" selected disabled>Pilih Divisi</option>
                    <?php if (!$hasKasmet): ?>
                        <option value="Kasmet">Kasmet</option>
                    <?php endif; ?>
                    <option value="TU">TU</option>
                    <option value="Forecast">Forecast</option>
                    <option value="Observasi">Observasi</option>
                    <option value="Teknisi">Teknisi</option>
                    <option value="PPNPN">PPNPN</option>
                </select>
                <?php if ($hasKasmet): ?>
                    <small class="help-text">Divisi Kasmet sudah terisi (maksimal 1).</small>
                <?php endif; ?>
            </label>
            <div
                class="form-field full leader-field"
                id="pegawai-leader-field"
                style="display: none;">
                <span id="pegawai-leader-label">Opsi</span>
                <select name="jabatan" id="pegawai-jabatan-create">
                    <option value="none" selected>Tidak Ada</option>
                </select>
            </div>

            <div class="form-field full" style="display: flex !important; justify-content: center !important; gap: 12px !important; margin-top: 24px !important; width: 100% !important;">
                <button type="button" class="btn" data-modal-close>Batal</button>
                <button type="submit" class="btn btn-primary">Simpan</button>
            </div>
            <?php echo csrf_field(); ?>
        </form>
    </div>
</div>

<script>
document.addEventListener("DOMContentLoaded", function () {
    const hasKatimForecast = <?php echo $hasKatimForecast ? "true" : "false"; ?>;
    const hasKatimObservasi = <?php echo $hasKatimObservasi ? "true" : "false"; ?>;
    const hasKasubbagTU = <?php echo $hasKasubbagTU ? "true" : "false"; ?>;
    const hasKoordinatorPPNPN = <?php echo $hasKoordinatorPPNPN ? "true" : "false"; ?>;

    function updateLeaderField(divSelect, leaderField, leaderLabel, leaderSelect, currentJabatan = "none") {
        const val = divSelect.value;
        leaderSelect.innerHTML = '';

        if (val === "Forecast" || val === "Observasi") {
            const hasKatim = val === "Forecast" ? hasKatimForecast : hasKatimObservasi;
            leaderLabel.textContent = "Jadikan Ketua Tim (Katim) *";
            
            let optionsHtml = `<option value="none" ${currentJabatan === 'none' ? 'selected' : ''}>Tidak Ada</option>`;
            if (currentJabatan === "katim") {
                optionsHtml += `<option value="katim" selected>Ya, Jadikan Ketua Tim (Katim)</option>`;
            } else {
                if (!hasKatim) {
                    optionsHtml += `<option value="katim">Ya, Jadikan Ketua Tim</option>`;
                } else {
                    optionsHtml += `<option value="katim">Ya, Pindahkan Ketua Tim ke Pegawai Ini</option>`;
                }
            }
            leaderSelect.innerHTML = optionsHtml;
            leaderField.style.display = "block";
        } else if (val === "TU") {
            leaderLabel.textContent = "Jadikan Kepala Sub Bagian (Kasubbag) *";
            
            let optionsHtml = `<option value="none" ${currentJabatan === 'none' ? 'selected' : ''}>Tidak Ada</option>`;
            if (currentJabatan === "kasubbag") {
                optionsHtml += `<option value="kasubbag" selected>Ya, Jadikan Kasubbag</option>`;
            } else {
                if (!hasKasubbagTU) {
                    optionsHtml += `<option value="kasubbag">Ya, Jadikan Kasubbag</option>`;
                } else {
                    optionsHtml += `<option value="kasubbag">Ya, Pindahkan Kasubbag ke Pegawai Ini</option>`;
                }
            }
            leaderSelect.innerHTML = optionsHtml;
            leaderField.style.display = "block";
        } else if (val === "PPNPN") {
            leaderLabel.textContent = "Koordinator PPNPN *";
            
            let optionsHtml = `<option value="none" ${currentJabatan === 'none' ? 'selected' : ''}>Tidak Ada</option>`;
            if (currentJabatan === "koordinator") {
                optionsHtml += `<option value="koordinator" selected>Ya, Jadikan Koordinator PPNPN</option>`;
            } else {
                if (!hasKoordinatorPPNPN) {
                    optionsHtml += `<option value="koordinator">Ya, Jadikan Koordinator PPNPN</option>`;
                } else {
                    optionsHtml += `<option value="koordinator">Ya, Pindahkan Koordinator PPNPN ke Pegawai Ini</option>`;
                }
            }
            leaderSelect.innerHTML = optionsHtml;
            leaderField.style.display = "block";
        } else {
            leaderSelect.innerHTML = `<option value="none" selected>Tidak Ada</option>`;
            leaderField.style.display = "none";
        }
    }

    // Bind create form
    const createDivSelect = document.getElementById("pegawai-divisi-create");
    const createLeaderField = document.getElementById("pegawai-leader-field");
    const createLeaderLabel = document.getElementById("pegawai-leader-label");
    const createLeaderSelect = document.getElementById("pegawai-jabatan-create");
    
    if (createDivSelect && createLeaderField && createLeaderLabel && createLeaderSelect) {
        createDivSelect.addEventListener("change", function () {
            updateLeaderField(createDivSelect, createLeaderField, createLeaderLabel, createLeaderSelect);
        });
        // Initial state
        updateLeaderField(createDivSelect, createLeaderField, createLeaderLabel, createLeaderSelect);
    }

    // Bind all edit forms
    document.querySelectorAll(".pegawai-divisi-edit").forEach(function (divSelect) {
        const id = divSelect.getAttribute("data-id");
        const leaderField = document.getElementById("leader-field-edit-" + id);
        const leaderLabel = document.getElementById("leader-label-edit-" + id);
        const leaderSelect = document.getElementById("jabatan-edit-" + id);
        const initialJabatan = divSelect.getAttribute("data-initial-jabatan") || "none";

        if (leaderField && leaderLabel && leaderSelect) {
            divSelect.addEventListener("change", function () {
                updateLeaderField(divSelect, leaderField, leaderLabel, leaderSelect);
            });
            // Initial state with current jabatan
            updateLeaderField(divSelect, leaderField, leaderLabel, leaderSelect, initialJabatan);
        }
    });
});
</script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>

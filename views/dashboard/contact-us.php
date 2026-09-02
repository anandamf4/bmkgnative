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

$pageTitle = "Kelola Contact Us - Dashboard BMKG";
require_once __DIR__ . '/../../config/koneksi.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/contact-helper.php';

ensureContactUsTable($koneksi);
$typeDefs = getContactTypeDefinitions();

$message = null;
$messageType = "info";
if (isset($_SESSION["flash_message"], $_SESSION["flash_type"])) {
    $message = (string) $_SESSION["flash_message"];
    $messageType = (string) $_SESSION["flash_type"];
    unset($_SESSION["flash_message"], $_SESSION["flash_type"]);
}

// Handlers POST
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!verify_csrf_token()) {
        $_SESSION["flash_message"] = "Terjadi kesalahan, silakan coba lagi.";
        $_SESSION["flash_type"] = "error";
        header("Location: " . BASE_PATH . "/dashboard/contact-us");
        exit;
    }

    $action = (string) ($_POST["action"] ?? "");

    if ($action === "add_type") {
        $tipe = (string) ($_POST["tipe"] ?? "");
        if (!isset($typeDefs[$tipe])) {
            $_SESSION["flash_message"] = "Jenis kontak tidak valid.";
            $_SESSION["flash_type"] = "error";
        } else {
            $stmt = $koneksi->prepare("INSERT IGNORE INTO contact_us (tipe, label_kustom, nilai) VALUES (?, '', '')");
            if ($stmt) {
                $stmt->bind_param("s", $tipe);
                $ok = $stmt->execute();
                $stmt->close();
                $_SESSION["flash_message"] = $ok ? getContactDisplayLabel($tipe) . " berhasil ditambahkan." : "Gagal menambahkan kontak.";
                $_SESSION["flash_type"] = $ok ? "success" : "error";
            }
        }
        header("Location: " . BASE_PATH . "/dashboard/contact-us");
        exit;
    }

    if ($action === "delete") {
        // Proteksi Hapus: Hanya untuk role admin
        if ($_SESSION['role'] !== 'admin') {
            $_SESSION["flash_message"] = "Akses ditolak: Hanya role admin yang diizinkan menghapus kontak.";
            $_SESSION["flash_type"] = "error";
            header("Location: " . BASE_PATH . "/dashboard/contact-us");
            exit;
        }

        $id = (int) ($_POST["id"] ?? 0);
        $stmt = $koneksi->prepare("DELETE FROM contact_us WHERE id = ?");
        if ($stmt) {
            $stmt->bind_param("i", $id);
            $ok = $stmt->execute();
            $stmt->close();
            $_SESSION["flash_message"] = $ok ? "Kontak berhasil dihapus." : "Gagal menghapus kontak.";
            $_SESSION["flash_type"] = $ok ? "success" : "error";
        }
        header("Location: " . BASE_PATH . "/dashboard/contact-us");
        exit;
    }

    if ($action === "save") {
        $id = (int) ($_POST["id"] ?? 0);
        $nilai = trim((string) ($_POST["nilai"] ?? ""));
        $labelKustom = trim((string) ($_POST["label_kustom"] ?? ""));

        $stmtGet = $koneksi->prepare("SELECT tipe FROM contact_us WHERE id = ? LIMIT 1");
        $tipe = "";
        if ($stmtGet) {
            $stmtGet->bind_param("i", $id);
            $stmtGet->execute();
            $res = $stmtGet->get_result();
            $row = ($res instanceof mysqli_result) ? $res->fetch_assoc() : null;
            if ($res instanceof mysqli_result) {
                $res->free();
            }
            $stmtGet->close();
            $tipe = (string) ($row["tipe"] ?? "");
        }

        $errors = [];
        if (!validateContactValue($tipe, $nilai, $labelKustom, $errors)) {
            $_SESSION["flash_message"] = implode(" ", $errors);
            $_SESSION["flash_type"] = "error";
        } else {
            $stmt = $koneksi->prepare("UPDATE contact_us SET nilai=?, label_kustom=? WHERE id=?");
            if ($stmt) {
                $stmt->bind_param("ssi", $nilai, $labelKustom, $id);
                $ok = $stmt->execute();
                $stmt->close();
                $_SESSION["flash_message"] = $ok ? "Kontak berhasil disimpan." : "Gagal menyimpan kontak.";
                $_SESSION["flash_type"] = $ok ? "success" : "error";
            }
        }
        header("Location: " . BASE_PATH . "/dashboard/contact-us");
        exit;
    }
}

$contacts = fetchAllContacts($koneksi);
$usedTypes = [];
foreach ($contacts as $c) {
    $usedTypes[(string) ($c["tipe"] ?? "")] = true;
}
$availableTypes = array_filter(
    $typeDefs,
    static fn(string $key): bool => !isset($usedTypes[$key]),
    ARRAY_FILTER_USE_KEY
);

include __DIR__ . '/../../includes/header.php';
?>

<section class="container" style="padding-top: 10px; padding-bottom: 24px;">
    <a href="<?php echo BASE_PATH; ?>/dashboard" style="display: inline-block; margin-bottom: 20px; text-decoration: none; color: #0056b3; font-weight: 600;">&larr; Kembali ke Dashboard</a>

    <section class="card berita-admin-card" id="contact-us-manage">
        <div class="berita-admin-top">
            <h3>Kelola Kontak Hubungi Kami</h3>
            <?php if (count($availableTypes) > 0): ?>
                <button type="button" class="btn btn-primary" data-modal-open="#modal-add-contact">+ Tambah Kontak</button>
            <?php else: ?>
                <button type="button" class="btn" disabled>Semua jenis kontak sudah ditambahkan</button>
            <?php endif; ?>
        </div>

        <?php if ($message): ?>
            <div class="alert alert-<?php echo htmlspecialchars($messageType, ENT_QUOTES, "UTF-8"); ?>" style="margin-top: 15px;">
                <?php echo htmlspecialchars($message, ENT_QUOTES, "UTF-8"); ?>
            </div>
        <?php endif; ?>

        <?php if (count($contacts) === 0): ?>
            <div class="cu-empty-state" style="margin-top: 20px; text-align: center; padding: 30px;">
                <p>Belum ada kontak aktif. Silakan tambah kontak.</p>
            </div>
        <?php else: ?>
            <div class="cu-contact-grid" style="margin-top: 20px; display: grid; grid-template-columns: repeat(auto-fill, minmax(320px, 1fr)); gap: 20px;">
                <?php foreach ($contacts as $contact): ?>
                    <?php
                    $id = (int) ($contact["id"] ?? 0);
                    $tipe = (string) ($contact["tipe"] ?? "");
                    $def = $typeDefs[$tipe] ?? null;
                    if (!is_array($def)) {
                        continue;
                    }
                    $label = getContactDisplayLabel($tipe, (string) ($contact["label_kustom"] ?? ""));
                    $nilai = (string) ($contact["nilai"] ?? "");
                    $href = buildContactLink($tipe, $nilai);
                    ?>
                    <article class="cu-contact-box cu-contact-<?php echo htmlspecialchars($tipe, ENT_QUOTES, "UTF-8"); ?>" style="border: 1px solid #ddd; border-radius: 6px; padding: 15px;">
                        <div class="cu-contact-box-head" style="display: flex; align-items: center; margin-bottom: 15px;">
                            <span class="cu-contact-icon" style="background:<?php echo htmlspecialchars((string) ($def["fab_color"] ?? "#64748b"), ENT_QUOTES, "UTF-8"); ?>; display: inline-flex; align-items: center; justify-content: center; width: 40px; height: 40px; border-radius: 50%; color: white;">
                                <?php include __DIR__ . "/../../includes/contact-icon-snippet.php"; ?>
                            </span>
                            <div style="margin-left: 12px;">
                                <h4 style="margin: 0; font-size: 1rem;"><?php echo htmlspecialchars($label, ENT_QUOTES, "UTF-8"); ?></h4>
                                <?php if ($href !== ""): ?>
                                    <a href="<?php echo htmlspecialchars($href, ENT_QUOTES, "UTF-8"); ?>" target="_blank" rel="noopener noreferrer" class="cu-contact-preview" style="font-size: 0.85rem; color: #2563eb;">Pratinjau tautan</a>
                                <?php else: ?>
                                    <span class="cu-contact-preview muted" style="font-size: 0.85rem; color: #999;">Belum diisi</span>
                                <?php endif; ?>
                            </div>
                        </div>

                        <form method="post" class="cu-contact-form" action="<?php echo BASE_PATH; ?>/dashboard/contact-us">
                            <input type="hidden" name="action" value="save">
                            <input type="hidden" name="id" value="<?php echo $id; ?>">

                            <?php if (!empty($def["has_custom_label"])): ?>
                                <label class="form-field full" style="display: block; margin-bottom: 10px;">
                                    <span>Nama Kontak *</span>
                                    <input type="text" name="label_kustom" value="<?php echo htmlspecialchars((string) ($contact["label_kustom"] ?? ""), ENT_QUOTES, "UTF-8"); ?>" placeholder="Contoh: Website BMKG" required style="width: 100%; padding: 8px; margin-top: 5px; border: 1px solid #ccc; border-radius: 4px;">
                                </label>
                            <?php else: ?>
                                <input type="hidden" name="label_kustom" value="">
                            <?php endif; ?>

                            <label class="form-field full" style="display: block; margin-bottom: 10px;">
                                <span><?php echo htmlspecialchars((string) ($def["input_label"] ?? "Nilai"), ENT_QUOTES, "UTF-8"); ?> *</span>
                                <input
                                    type="<?php echo ($def["field"] ?? "") === "email" ? "email" : "text"; ?>"
                                    name="nilai"
                                    value="<?php echo htmlspecialchars($nilai, ENT_QUOTES, "UTF-8"); ?>"
                                    placeholder="<?php echo htmlspecialchars((string) ($def["placeholder"] ?? ""), ENT_QUOTES, "UTF-8"); ?>"
                                    required
                                    style="width: 100%; padding: 8px; margin-top: 5px; border: 1px solid #ccc; border-radius: 4px;">
                            </label>

                            <div class="cu-contact-actions" style="margin-top: 15px; display: flex; justify-content: space-between;">
                                <button type="submit" class="btn btn-primary" style="padding: 6px 12px;">Simpan</button>
                            </div>
                            <?php echo csrf_field(); ?>
                        </form>
                        
                        <!-- Hapus khusus Admin -->
                        <?php if ($_SESSION['role'] === 'admin'): ?>
                            <form method="post" class="cu-contact-delete" onsubmit="return confirm('Hapus kontak <?php echo htmlspecialchars($label, ENT_QUOTES, "UTF-8"); ?>?');" style="margin-top: 10px;" action="<?php echo BASE_PATH; ?>/dashboard/contact-us">
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?php echo $id; ?>">
                                <button type="submit" class="btn btn-danger-outline" style="width: 100%; padding: 6px; border: 1px solid #ef4444; color: #ef4444; background: transparent; border-radius: 4px; cursor: pointer;">Hapus Kontak</button>
                                <?php echo csrf_field(); ?>
                            </form>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</section>

<?php if (count($availableTypes) > 0): ?>
<div class="modal" id="modal-add-contact" aria-hidden="true">
    <div class="modal-backdrop" data-modal-close></div>
    <div class="modal-dialog" role="dialog" aria-modal="true" aria-label="Tambah Contact">
        <div class="modal-header">
            <h3>Tambah Jenis Kontak Baru</h3>
            <button type="button" class="modal-close" data-modal-close aria-label="Tutup">&times;</button>
        </div>
        <div class="modal-body">
            <p class="cu-modal-desc">Pilih jenis kontak yang ingin ditambahkan. Setiap jenis hanya dapat ditambahkan satu kali.</p>
            <div class="cu-type-grid" style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 15px; margin-top: 15px;">
                <?php foreach ($availableTypes as $typeKey => $def): ?>
                    <form method="post" class="cu-type-item" action="<?php echo BASE_PATH; ?>/dashboard/contact-us">
                        <input type="hidden" name="action" value="add_type">
                        <input type="hidden" name="tipe" value="<?php echo htmlspecialchars($typeKey, ENT_QUOTES, "UTF-8"); ?>">
                        <button type="submit" class="cu-type-btn" style="width: 100%; display: flex; align-items: center; gap: 10px; padding: 10px; background: white; border: 1px solid #ddd; border-radius: 6px; cursor: pointer;">
                            <span class="cu-type-icon" style="background:<?php echo htmlspecialchars((string) ($def["fab_color"] ?? "#64748b"), ENT_QUOTES, "UTF-8"); ?>; display: inline-flex; align-items: center; justify-content: center; width: 30px; height: 30px; border-radius: 50%; color: white;">
                                <?php
                                $tipe = $typeKey;
                                include __DIR__ . "/../../includes/contact-icon-snippet.php";
                                ?>
                            </span>
                            <span style="font-weight: 500;"><?php echo htmlspecialchars((string) ($def["label"] ?? $typeKey), ENT_QUOTES, "UTF-8"); ?></span>
                        </button>
                        <?php echo csrf_field(); ?>
                    </form>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<?php include __DIR__ . '/../../includes/footer.php'; ?>

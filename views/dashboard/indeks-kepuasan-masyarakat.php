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

$pageTitle = "Kelola IKM - Dashboard BMKG";
require_once __DIR__ . '/../../config/koneksi.php';
require_once __DIR__ . '/../../includes/csrf.php';

function cleanText(string $value): string
{
    $value = trim($value);
    $value = preg_replace("/\\s+/", " ", $value);
    return is_string($value) ? $value : "";
}

function ensureIkmLinkTable(mysqli $koneksi): void
{
    $koneksi->query(
        "CREATE TABLE IF NOT EXISTS ikm_link (
            id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
            judul VARCHAR(120) NOT NULL DEFAULT 'Survei Kepuasan Masyarakat',
            link_url VARCHAR(500) NOT NULL,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
}

ensureIkmLinkTable($koneksi);

$message = null;
$messageType = "info";
if (isset($_SESSION["flash_message"], $_SESSION["flash_type"])) {
    $message = (string) $_SESSION["flash_message"];
    $messageType = (string) $_SESSION["flash_type"];
    unset($_SESSION["flash_message"], $_SESSION["flash_type"]);
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!verify_csrf_token()) {
        $_SESSION["flash_message"] = "Terjadi kesalahan, silakan coba lagi.";
        $_SESSION["flash_type"] = "error";
        header("Location: " . BASE_PATH . "/dashboard/indeks-kepuasan-masyarakat");
        exit;
    }

    $linkUrl = cleanText((string) ($_POST["link_url"] ?? ""));

    if ($linkUrl === "" || !filter_var($linkUrl, FILTER_VALIDATE_URL)) {
        $_SESSION["flash_message"] = "Link survei wajib diisi dengan URL yang valid.";
        $_SESSION["flash_type"] = "error";
        header("Location: " . BASE_PATH . "/dashboard/indeks-kepuasan-masyarakat");
        exit;
    }

    $stmt = $koneksi->prepare(
        "INSERT INTO ikm_link (id, judul, link_url) VALUES (1, 'Survei Kepuasan Masyarakat', ?)
         ON DUPLICATE KEY UPDATE link_url = VALUES(link_url)"
    );
    if ($stmt) {
        $stmt->bind_param("s", $linkUrl);
        $ok = $stmt->execute();
        $stmt->close();
        $_SESSION["flash_message"] = $ok ? "Link survei berhasil diperbarui." : "Gagal memperbarui link survei.";
        $_SESSION["flash_type"] = $ok ? "success" : "error";
    }
    header("Location: " . BASE_PATH . "/dashboard/indeks-kepuasan-masyarakat");
    exit;
}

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

include __DIR__ . '/../../includes/header.php';
?>

<section class="container" style="padding-top: 10px; padding-bottom: 24px;">
    <a href="<?php echo BASE_PATH; ?>/dashboard" style="display: inline-block; margin-bottom: 20px; text-decoration: none; color: #0056b3; font-weight: 600;">&larr; Kembali ke Dashboard</a>

    <section class="card ikm-link-card">
        <h3>Pengaturan Link Survei IKM</h3>
        <p>Isi link survei di bawah ini. Data di database akan selalu diperbarui pada satu baris (tidak menambah data baru).</p>

        <?php if ($message): ?>
            <div class="alert alert-<?php echo htmlspecialchars($messageType, ENT_QUOTES, "UTF-8"); ?>" style="margin: 15px 0;">
                <?php echo htmlspecialchars($message, ENT_QUOTES, "UTF-8"); ?>
            </div>
        <?php endif; ?>

        <form method="post" class="ikm-link-form" action="<?php echo BASE_PATH; ?>/dashboard/indeks-kepuasan-masyarakat" 
            style="margin-top: 18px; display: flex; align-items: flex-end; gap: 12px; flex-wrap: wrap;">
            
            <label class="form-field" style="display: flex; flex-direction: column; gap: 8px; margin-bottom: 0; flex: 1; min-width: 280px;">
                <span style="font-size: 13.5px; font-weight: 600; color: #374151;">Link Survei <strong class="required-mark" style="color: #ef4444;">*</strong></span>
                <input
                    type="url"
                    name="link_url"
                    placeholder="https://contoh-link-survei.com"
                    value="<?php echo htmlspecialchars($ikmLink, ENT_QUOTES, "UTF-8"); ?>"
                    required
                    style="padding: 10px 14px; border: 1px solid #d1d5db; border-radius: 8px; font-size: 14px; outline: none; width: 100%; box-sizing: border-box;">
            </label>
            
            <button type="submit" class="btn btn-primary" style="height: 42px; padding: 0 24px; font-weight: 600; font-size: 13.5px; border-radius: 8px; display: inline-flex; align-items: center; justify-content: center;">SIMPAN LINK</button>
            <?php echo csrf_field(); ?>
        </form>
    </section>

    <!-- Preview Showcase -->
    <h3 style="margin-top: 32px; margin-bottom: 14px; font-size: 16px; font-weight: 700; color: #1e293b;">Pratinjau Tampilan Publik</h3>
    <section class="ikm-wrapper" style="border: 1px dashed #cbd5e1; border-radius: 12px; padding: 28px 20px; background: #f8fafc;">
        <article class="ikm-showcase" style="margin: 0 auto; max-width: 760px;">
            <div class="ikm-brand-line">
                <img src="<?php echo BASE_PATH; ?>/assets/Logo_BMKG_(2010).png" alt="Logo BMKG">
                <span>BADAN METEOROLOGI, KLIMATOLOGI DAN GEOFISIKA</span>
            </div>
            <div class="ikm-content">
                <div class="ikm-copy">
                    <h3>Survei Kepuasan Masyarakat</h3>
                    <p>Silakan isi survei untuk membantu kami meningkatkan kualitas layanan.</p>
                    <?php if ($ikmLink !== ""): ?>
                        <a class="ikm-start-btn" href="<?php echo htmlspecialchars($ikmLink, ENT_QUOTES, "UTF-8"); ?>" target="_blank" rel="noopener noreferrer">Mulai Survei</a>
                    <?php else: ?>
                        <span class="ikm-start-btn disabled" title="Silakan isi link survei terlebih dahulu">Mulai Survei</span>
                    <?php endif; ?>
                </div>
                <div class="ikm-illustration" aria-hidden="true">
                    <div class="clip-board" style="display:flex;align-items:center;justify-content:center;color:#2563eb;">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:48px;height:48px;"><rect width="8" height="4" x="8" y="2" rx="1" ry="1"/><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/><path d="M12 11h4"/><path d="M12 16h4"/><path d="M8 11h.01"/><path d="M8 16h.01"/></svg>
                    </div>
                </div>
            </div>
        </article>
    </section>
</section>

<?php include __DIR__ . '/../../includes/footer.php'; ?>

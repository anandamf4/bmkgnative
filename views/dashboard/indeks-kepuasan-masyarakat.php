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
require_once __DIR__ . '/../../includes/ikm.php';

function cleanText(string $value): string
{
    $value = trim($value);
    $value = preg_replace("/\\s+/", " ", $value);
    return is_string($value) ? $value : "";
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

    $titles = $_POST["judul"] ?? [];
    $urls = $_POST["link_url"] ?? [];
    $links = [];

    if (!is_array($titles) || !is_array($urls) || count($titles) !== count($urls)) {
        $_SESSION["flash_message"] = "Data survei tidak valid. Silakan coba kembali.";
        $_SESSION["flash_type"] = "error";
        header("Location: " . BASE_PATH . "/dashboard/indeks-kepuasan-masyarakat");
        exit;
    }

    $primaryTitle = cleanText((string) ($titles[0] ?? ""));
    $primaryUrl = cleanText((string) ($urls[0] ?? ""));
    if ($primaryTitle === "" || $primaryUrl === "") {
        $_SESSION["flash_message"] = "Link survei utama wajib diisi dengan judul dan URL yang valid.";
        $_SESSION["flash_type"] = "error";
        header("Location: " . BASE_PATH . "/dashboard/indeks-kepuasan-masyarakat");
        exit;
    }

    foreach ($titles as $index => $submittedTitle) {
        $submittedUrl = $urls[$index] ?? "";
        if (!is_string($submittedTitle) || !is_string($submittedUrl)) {
            $_SESSION["flash_message"] = "Data survei tidak valid. Silakan coba kembali.";
            $_SESSION["flash_type"] = "error";
            header("Location: " . BASE_PATH . "/dashboard/indeks-kepuasan-masyarakat");
            exit;
        }

        $title = cleanText($submittedTitle);
        $url = cleanText($submittedUrl);
        if ($title === "" && $url === "") {
            continue;
        }

        if ($index === 0 && ($title === "" || $url === "")) {
            $_SESSION["flash_message"] = "Link survei utama wajib diisi dengan judul dan URL yang valid.";
            $_SESSION["flash_type"] = "error";
            header("Location: " . BASE_PATH . "/dashboard/indeks-kepuasan-masyarakat");
            exit;
        }

        $urlParts = parse_url($url);
        $titleLength = preg_match_all('/./us', $title);
        if (
            $title === ""
            || !is_int($titleLength)
            || $titleLength > 120
            || !filter_var($url, FILTER_VALIDATE_URL)
            || !is_array($urlParts)
            || !in_array(strtolower((string) ($urlParts["scheme"] ?? "")), ["http", "https"], true)
        ) {
            $_SESSION["flash_message"] = "Setiap survei harus memiliki judul (maksimal 120 karakter) dan URL HTTP/HTTPS yang valid.";
            $_SESSION["flash_type"] = "error";
            header("Location: " . BASE_PATH . "/dashboard/indeks-kepuasan-masyarakat");
            exit;
        }

        $links[] = ["judul" => $title, "link_url" => $url];
    }

    if ($links === []) {
        $_SESSION["flash_message"] = "Minimal ada 1 link survei utama yang harus diisi.";
        $_SESSION["flash_type"] = "error";
        header("Location: " . BASE_PATH . "/dashboard/indeks-kepuasan-masyarakat");
        exit;
    }

    $ok = $koneksi->begin_transaction();
    if ($ok) {
        $ok = $koneksi->query("DELETE FROM ikm_link");
    }

    if ($ok) {
        $stmt = $koneksi->prepare("INSERT INTO ikm_link (judul, link_url) VALUES (?, ?)");
        if ($stmt) {
            foreach ($links as $link) {
                $stmt->bind_param("ss", $link["judul"], $link["link_url"]);
                if (!$stmt->execute()) {
                    $ok = false;
                    break;
                }
            }
            $stmt->close();
        } else {
            $ok = false;
        }
    }

    if ($ok) {
        $ok = $koneksi->commit();
    } else {
        $koneksi->rollback();
    }

    $_SESSION["flash_message"] = $ok
        ? "Berhasil menyimpan " . count($links) . " survei."
        : "Gagal menyimpan daftar survei. Silakan coba kembali.";
    $_SESSION["flash_type"] = $ok ? "success" : "error";
    header("Location: " . BASE_PATH . "/dashboard/indeks-kepuasan-masyarakat");
    exit;
}

$ikmLinks = getIkmLinks($koneksi);
$primaryIkmLink = $ikmLinks[0] ?? ["judul" => "", "link_url" => ""];
$additionalIkmLinks = array_slice($ikmLinks, 1);

include __DIR__ . '/../../includes/header.php';
?>

<section class="container" style="padding-top: 10px; padding-bottom: 24px;">
    <a href="<?php echo BASE_PATH; ?>/dashboard" style="display: inline-block; margin-bottom: 20px; text-decoration: none; color: #0056b3; font-weight: 600;">&larr; Kembali ke Dashboard</a>

    <section class="card ikm-link-card">
        <h3>Pengaturan Link Survei IKM</h3>
        <p>Link survei paling atas adalah link utama dan tidak bisa dihapus. Link survei ke-2 dan seterusnya hanya tambahan dan bisa dihapus.</p>

        <?php if ($message): ?>
            <div class="alert alert-<?php echo htmlspecialchars($messageType, ENT_QUOTES, "UTF-8"); ?>" style="margin: 15px 0;">
                <?php echo htmlspecialchars($message, ENT_QUOTES, "UTF-8"); ?>
            </div>
        <?php endif; ?>

        <form method="post" class="ikm-link-form" action="<?php echo BASE_PATH; ?>/dashboard/indeks-kepuasan-masyarakat">
            <div class="ikm-link-list" id="ikm-link-list">
                <div class="ikm-link-row ikm-link-primary-row">
                    <label class="form-field">
                        <span>Judul Survei Utama <strong class="required-mark">*</strong></span>
                        <input type="text" name="judul[]" maxlength="120" placeholder="Contoh: Survei Kepuasan Masyarakat" value="<?php echo htmlspecialchars((string) $primaryIkmLink["judul"], ENT_QUOTES, "UTF-8"); ?>">
                    </label>
                    <label class="form-field">
                        <span>Link Survei Utama <strong class="required-mark">*</strong></span>
                        <input type="url" name="link_url[]" maxlength="500" placeholder="https://contoh-link-survei.com" value="<?php echo htmlspecialchars((string) $primaryIkmLink["link_url"], ENT_QUOTES, "UTF-8"); ?>">
                    </label>
                    <button type="button" class="ikm-remove-link" aria-label="Hapus survei" disabled style="opacity: 0.45; cursor: not-allowed;">Tidak Bisa Dihapus</button>
                </div>

                <?php foreach ($additionalIkmLinks as $link): ?>
                    <div class="ikm-link-row">
                        <label class="form-field">
                            <span>Judul Survei Tambahan</span>
                            <input type="text" name="judul[]" maxlength="120" placeholder="Contoh: Survei Lainnya" value="<?php echo htmlspecialchars((string) $link["judul"], ENT_QUOTES, "UTF-8"); ?>">
                        </label>
                        <label class="form-field">
                            <span>Link Survei Tambahan</span>
                            <input type="url" name="link_url[]" maxlength="500" placeholder="https://contoh-link-survei.com" value="<?php echo htmlspecialchars((string) $link["link_url"], ENT_QUOTES, "UTF-8"); ?>">
                        </label>
                        <button type="button" class="ikm-remove-link" aria-label="Hapus survei">Hapus</button>
                    </div>
                <?php endforeach; ?>
            </div>
            <div class="ikm-form-actions">
                <button type="button" class="btn btn-secondary" id="ikm-add-link">+ Tambah Survei</button>
                <button type="submit" class="btn btn-primary">Simpan Survei</button>
            </div>
            <?php echo csrf_field(); ?>
        </form>
    </section>

    <h3 style="margin-top: 32px; margin-bottom: 14px; font-size: 16px; font-weight: 700; color: #1e293b;">Pratinjau Tampilan Publik</h3>
    <section class="ikm-wrapper ikm-admin-preview">
        <div class="ikm-header">
            <h2>Survei Kepuasan Masyarakat</h2>
            <p>Silakan isi survei untuk membantu kami meningkatkan kualitas layanan.</p>
        </div>
        <div class="ikm-survey-list">
            <?php foreach ($ikmLinks as $link): ?>
                <article class="ikm-showcase">
                    <div class="ikm-brand-line">
                        <img src="<?php echo BASE_PATH; ?>/assets/Logo_BMKG_(2010).png" alt="Logo BMKG">
                        <span>BADAN METEOROLOGI, KLIMATOLOGI DAN GEOFISIKA</span>
                    </div>
                    <div class="ikm-content">
                        <div class="ikm-copy">
                            <h3><?php echo htmlspecialchars((string) $link["judul"], ENT_QUOTES, "UTF-8"); ?></h3>
                            <p>Silakan isi survei untuk membantu kami meningkatkan kualitas layanan.</p>
                            <a class="ikm-start-btn" href="<?php echo htmlspecialchars((string) $link["link_url"], ENT_QUOTES, "UTF-8"); ?>" target="_blank" rel="noopener noreferrer">Mulai Survei</a>
                        </div>
                        <div class="ikm-illustration" aria-hidden="true">
                            <div class="clip-board" style="display:flex;align-items:center;justify-content:center;color:#2563eb;">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:48px;height:48px;"><rect width="8" height="4" x="8" y="2" rx="1" ry="1"/><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/><path d="M12 11h4"/><path d="M12 16h4"/><path d="M8 11h.01"/><path d="M8 16h.01"/></svg>
                            </div>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
            <?php if (!$ikmLinks): ?>
                <p class="ikm-empty-state">Belum ada survei yang ditambahkan.</p>
            <?php endif; ?>
        </div>
    </section>
</section>

<template id="ikm-link-template">
    <div class="ikm-link-row">
        <label class="form-field">
            <span>Judul Survei Tambahan</span>
            <input type="text" name="judul[]" maxlength="120" placeholder="Contoh: Survei Tambahan">
        </label>
        <label class="form-field">
            <span>Link Survei Tambahan</span>
            <input type="url" name="link_url[]" maxlength="500" placeholder="https://contoh-link-survei.com">
        </label>
        <button type="button" class="ikm-remove-link" aria-label="Hapus survei">Hapus</button>
    </div>
</template>
<script>
    (() => {
        const list = document.getElementById("ikm-link-list");
        const template = document.getElementById("ikm-link-template");
        const addButton = document.getElementById("ikm-add-link");

        addButton.addEventListener("click", () => {
            const row = template.content.cloneNode(true);
            list.appendChild(row);
        });

        list.addEventListener("click", (event) => {
            const button = event.target.closest(".ikm-remove-link");
            if (button && !button.disabled) {
                const row = button.closest(".ikm-link-row");
                if (row && !row.classList.contains("ikm-link-primary-row")) {
                    row.remove();
                }
            }
        });
    })();
</script>
<?php include __DIR__ . '/../../includes/footer.php'; ?>

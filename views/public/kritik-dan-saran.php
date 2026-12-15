<?php
$pageTitle = "Kritik dan Saran - Website Informasi BMKG";
require_once __DIR__ . '/../../config/koneksi.php';
require_once __DIR__ . '/../../includes/csrf.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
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

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    // Input ditolak dengan status 4xx (bukan redirect ke halaman 200) agar jelas bagi klien dan scanner
    $csrfValid = verify_csrf_token();
    if (!$csrfValid) {
        http_response_code(403);
        $message = "Terjadi kesalahan, silakan coba lagi.";
        $messageType = "error";
    }

    $action = (string) ($_POST["action"] ?? "create");

    if ($csrfValid && $action === "create") {
        $nama = cleanText((string) ($_POST["nama_lengkap"] ?? ""));
        $email = cleanText((string) ($_POST["email"] ?? ""));
        $jenisKelamin = cleanText((string) ($_POST["jenis_kelamin"] ?? ""));
        $noHpWa = cleanText((string) ($_POST["no_hp_wa"] ?? ""));
        $isiMasukan = cleanMultiline((string) ($_POST["isi_masukan"] ?? ""));
        $tanggal = date("Y-m-d");

        $errors = [];
        if ($nama === "") {
            $errors[] = "Nama Lengkap wajib diisi.";
        } elseif (
            preg_match('/^[\p{L}][\p{L}\s.,\'\-]{0,149}$/u', $nama) !== 1
            || strpos($nama, '..') !== false
        ) {
            $errors[] = "Nama Lengkap hanya boleh berisi huruf, spasi, dan tanda baca nama yang valid.";
        }
        if ($email === "" || !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = "Email wajib valid.";
        if (!in_array($jenisKelamin, ["Laki-laki", "Perempuan"], true)) $errors[] = "Jenis Kelamin wajib dipilih.";
        if (strlen($email) > 150) $errors[] = "Email terlalu panjang.";
        if (preg_match('/^\+?[0-9][0-9 \-]{7,19}$/D', $noHpWa) !== 1) $errors[] = "No. Handphone / Whatsapp tidak valid.";
        if (strlen($isiMasukan) < 10 || strlen($isiMasukan) > 5000 || preg_match('/\S\s+\S/', $isiMasukan) !== 1) {
            $errors[] = "Saran / Kritik / Masukan minimal 2 kata (10 sampai 5000 karakter).";
        }

        if (count($errors) > 0) {
            http_response_code(400);
            $message = implode(" ", $errors);
            $messageType = "error";
        } else {
            $stmt = $koneksi->prepare("INSERT INTO kritik_dan_saran (nama_lengkap, email, jenis_kelamin, no_hp_wa, tanggal, isi_masukan) VALUES (?, ?, ?, ?, ?, ?)");
            if ($stmt) {
                $stmt->bind_param("ssssss", $nama, $email, $jenisKelamin, $noHpWa, $tanggal, $isiMasukan);
                $ok = $stmt->execute();
                $stmt->close();
                $_SESSION["flash_message"] = $ok ? "Kritik/Saran berhasil dikirim. Terima kasih atas masukan Anda." : "Gagal mengirim data.";
                $_SESSION["flash_type"] = $ok ? "success" : "error";
            }
            header("Location: " . BASE_PATH . "/kritik-dan-saran");
            exit;
        }
    }
}

include __DIR__ . '/../../includes/header.php';
?>

<section class="request-header">
    <h2>Form Kritik dan Saran</h2>
    <p>Silakan isi form di bawah ini untuk memberikan kritik, saran, atau masukan.</p>
</section>

<?php if ($message): ?>
    <section class="card">
        <div class="alert alert-<?php echo htmlspecialchars($messageType, ENT_QUOTES, "UTF-8"); ?>">
            <?php echo htmlspecialchars($message, ENT_QUOTES, "UTF-8"); ?>
        </div>
    </section>
<?php endif; ?>

<form method="post" class="card request-form" action="<?php echo BASE_PATH; ?>/kritik-dan-saran">
    <input type="hidden" name="action" value="create">

    <div class="request-block">
        <h3>Data Pengirim</h3>
        <div class="request-grid">
            <label class="form-field">
                <span>Nama Lengkap <strong class="required-mark">*</strong></span>
                <input type="text" name="nama_lengkap" required>
            </label>
            <label class="form-field">
                <span>Email <strong class="required-mark">*</strong></span>
                <input type="text" name="email" required>
            </label>
            <div class="form-field">
                <span>Jenis Kelamin <strong class="required-mark">*</strong></span>
                <div class="gender-options">
                    <label><input type="radio" name="jenis_kelamin" value="Laki-laki" required> Laki - Laki</label>
                    <label><input type="radio" name="jenis_kelamin" value="Perempuan" required> Perempuan</label>
                </div>
            </div>
            <label class="form-field">
                <span>No. Handphone / Whatsapp <strong class="required-mark">*</strong></span>
                <input type="text" name="no_hp_wa" required>
            </label>
            <label class="form-field full">
                <span>Tanggal</span>
                <input type="date" value="<?php echo htmlspecialchars(date("Y-m-d"), ENT_QUOTES, "UTF-8"); ?>" readonly disabled>
            </label>
            <label class="form-field full">
                <span>Saran / Kritik / Masukan <strong class="required-mark">*</strong></span>
                <textarea name="isi_masukan" rows="4" required></textarea>
            </label>
        </div>
    </div>

    <div class="request-submit">
        <div class="request-note">Pastikan semua field bertanda * sudah diisi dengan benar.</div>
        <button type="submit" class="btn btn-primary">KIRIM MASUKAN</button>
    </div>
    <?php echo csrf_field(); ?>
</form>

<?php include __DIR__ . '/../../includes/footer.php'; ?>

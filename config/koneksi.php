<?php
date_default_timezone_set('Asia/Jakarta');

/**
 * Konfigurasi BMKG_DB_* mengesampingkan default Laragon lokal.
 * Selain APP_ENV=local, seluruh variabel koneksi wajib disediakan.
 */

$appEnvironment = strtolower((string) (getenv("APP_ENV") ?: "local"));
$hostEnvironment = getenv("BMKG_DB_HOST");
$userEnvironment = getenv("BMKG_DB_USER");
$passwordEnvironment = getenv("BMKG_DB_PASSWORD");
$nameEnvironment = getenv("BMKG_DB_NAME");

if (
    $appEnvironment !== "local"
    && (
        $hostEnvironment === false || $hostEnvironment === ""
        || $userEnvironment === false || $userEnvironment === ""
        || $passwordEnvironment === false || $passwordEnvironment === ""
        || $nameEnvironment === false || $nameEnvironment === ""
    )
) {
    error_log("Database configuration is incomplete for the configured environment.");
    http_response_code(500);
    exit("Database configuration unavailable.");
}

$dbHost = $hostEnvironment ?: "localhost";
$dbUser = $userEnvironment ?: "root";
$dbPass = $passwordEnvironment === false ? "" : $passwordEnvironment;
$dbName = $nameEnvironment ?: "bmkgnative";

try {
    $koneksi = new mysqli($dbHost, $dbUser, $dbPass, $dbName);
    $koneksi->set_charset("utf8mb4");
} catch (mysqli_sql_exception $e) {
    error_log("Database connection failed: " . $e->getMessage());
    http_response_code(500);
    exit("Database connection unavailable.");
}

// ============================================================
// Helper Log Aktivitas Sistem & Auto-Logger
// ============================================================
if (!function_exists('logActivity')) {
    function logActivity(mysqli $koneksi, string $aktivitas, string $modul = '', string $keterangan = ''): bool
    {
        if (session_status() === PHP_SESSION_NONE) {
            @session_start();
        }
        if (!isset($_SESSION['user_id'])) {
            return false;
        }

        $GLOBALS['activity_logged'] = true;

        // Pastikan tabel activity_log ada
        $koneksi->query(
            "CREATE TABLE IF NOT EXISTS activity_log (
                id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                user_id    INT UNSIGNED NOT NULL DEFAULT 0,
                username   VARCHAR(50)  NOT NULL DEFAULT '',
                nama       VARCHAR(100) NOT NULL DEFAULT '',
                role       VARCHAR(30)  NOT NULL DEFAULT '',
                aktivitas  VARCHAR(255) NOT NULL DEFAULT '',
                modul      VARCHAR(100) NOT NULL DEFAULT '',
                keterangan TEXT         NOT NULL,
                created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_al_created (created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $userId   = (int) ($_SESSION['user_id'] ?? 0);
        $username = (string) ($_SESSION['username'] ?? 'user');
        $nama     = (string) ($_SESSION['nama'] ?? 'Pengguna');
        $role     = (string) ($_SESSION['role'] ?? 'tu');

        $aktivitas  = trim($aktivitas);
        $modul      = trim($modul);
        $keterangan = trim($keterangan);

        $stmt = $koneksi->prepare(
            "INSERT INTO activity_log (user_id, username, nama, role, aktivitas, modul, keterangan, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, NOW())"
        );
        if ($stmt) {
            $stmt->bind_param("issssss", $userId, $username, $nama, $role, $aktivitas, $modul, $keterangan);
            $ok = $stmt->execute();
            $stmt->close();
            return $ok;
        }
        return false;
    }
}

// Auto-log fallback untuk semua POST request di dashboard yang belum dicatat secara manual
register_shutdown_function(function() use ($koneksi) {
    if (
        !isset($GLOBALS['activity_logged']) &&
        isset($_SERVER['REQUEST_METHOD']) &&
        $_SERVER['REQUEST_METHOD'] === 'POST' &&
        session_status() === PHP_SESSION_ACTIVE &&
        isset($_SESSION['user_id'])
    ) {
        $uri = $_SERVER['REQUEST_URI'] ?? '';
        if (strpos($uri, '/dashboard') !== false) {
            $pathParts = explode('/', parse_url($uri, PHP_URL_PATH));
            $lastPart  = end($pathParts);
            $modulName = ucwords(str_replace('-', ' ', $lastPart));
            if ($modulName === '' || $modulName === 'Dashboard') {
                $modulName = 'Dashboard';
            }

            // Whitelist validasi action (Defense Layer 1)
            $allowedActions = [
                'create', 'update', 'delete', 'bulk_delete', 'bulk_archive',
                'submit', 'login', 'logout', 'upload', 'save_link',
                'mark_read', 'toggle', 'update_status', 'upload_doc', 'delete_doc',
                'submit_request', 'check_ticket', 'upload_bukti_pembayaran', 'upload_bukti_kuesioner'
            ];
            $rawAction = (string) ($_POST['action'] ?? 'submit');
            $action    = in_array($rawAction, $allowedActions, true)
                ? $rawAction
                : preg_replace('/[^a-zA-Z0-9_-]/', '', $rawAction);
            if ($action === '') {
                $action = 'submit';
            }

            $aktivitas  = "Memproses " . ucfirst($action) . " data";
            $keterangan = "Pengguna melakukan aksi '" . $action . "' pada menu " . $modulName;
            logActivity($koneksi, $aktivitas, $modulName, $keterangan);
        }
    }
});

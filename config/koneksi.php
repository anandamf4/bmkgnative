<?php
date_default_timezone_set('Asia/Jakarta');

/**
 * Koneksi database MySQL untuk project bmkgnative.
 * Sesuaikan username/password jika konfigurasi MySQL berbeda.
 */

$dbHost = "localhost";
$dbUser = "root";
$dbPass = "";
$dbName = "bmkgnative";

$koneksi = new mysqli($dbHost, $dbUser, $dbPass, $dbName);

if ($koneksi->connect_error) {
    die("Koneksi database gagal: " . $koneksi->connect_error);
}

$koneksi->set_charset("utf8mb4");

// Inisialisasi tabel users secara otomatis untuk otentikasi login
$koneksi->query(
    "CREATE TABLE IF NOT EXISTS users (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        username VARCHAR(50) NOT NULL UNIQUE,
        password VARCHAR(255) NOT NULL,
        nama VARCHAR(100) NOT NULL,
        role ENUM('admin', 'tu', 'publikasi', 'forecaster') NOT NULL DEFAULT 'tu',
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
);

// Pastikan baris lama yang menggunakan role selain enum baru diubah terlebih dahulu agar ALTER TABLE tidak error
try {
    @$koneksi->query("UPDATE users SET role = 'tu' WHERE role NOT IN ('admin', 'tu', 'publikasi', 'forecaster')");
} catch (Throwable $e) {}

// Pastikan enum role di database memiliki semua pilihan terbaru
$koneksi->query("ALTER TABLE users MODIFY COLUMN role ENUM('admin', 'tu', 'publikasi', 'forecaster') NOT NULL DEFAULT 'tu'");

// Seed user default jika tabel masih kosong atau belum lengkap
$userCheck = $koneksi->query("SELECT COUNT(*) AS total FROM users");
$userRow = $userCheck ? $userCheck->fetch_assoc() : null;
$totalUsers = $userRow ? (int) $userRow['total'] : 0;

$pubCheck = $koneksi->query("SELECT COUNT(*) AS total FROM users WHERE role = 'publikasi'");
$pubRow = $pubCheck ? $pubCheck->fetch_assoc() : null;
$hasPublikasi = $pubRow && (int)$pubRow['total'] > 0;

if ($totalUsers < 4 || !$hasPublikasi) {
    // Jika data kosong atau belum lengkap, bersihkan dan seed ulang agar konsisten
    $koneksi->query("TRUNCATE TABLE users");

    $adminPass = password_hash('admin123', PASSWORD_DEFAULT);
    $tuPass = password_hash('tu123', PASSWORD_DEFAULT);
    $publikasiPass = password_hash('publikasi123', PASSWORD_DEFAULT);
    $forecasterPass = password_hash('forecaster123', PASSWORD_DEFAULT);

    $stmt = $koneksi->prepare("INSERT INTO users (username, password, nama, role) VALUES (?, ?, ?, ?)");
    if ($stmt) {
        // 1. Admin
        $roleAdmin = 'admin';
        $namaAdmin = 'Administrator';
        $userAdmin = 'admin';
        $stmt->bind_param("ssss", $userAdmin, $adminPass, $namaAdmin, $roleAdmin);
        $stmt->execute();

        // 2. Tata Usaha (TU)
        $roleTu = 'tu';
        $namaTu = 'Tata Usaha';
        $userTu = 'tu';
        $stmt->bind_param("ssss", $userTu, $tuPass, $namaTu, $roleTu);
        $stmt->execute();

        // 3. Publikasi
        $rolePublikasi = 'publikasi';
        $namaPublikasi = 'Staf Publikasi';
        $userPublikasi = 'publikasi';
        $stmt->bind_param("ssss", $userPublikasi, $publikasiPass, $namaPublikasi, $rolePublikasi);
        $stmt->execute();

        // 4. Forecaster
        $roleForecaster = 'forecaster';
        $namaForecaster = 'Staf Forecaster';
        $userForecaster = 'forecaster';
        $stmt->bind_param("ssss", $userForecaster, $forecasterPass, $namaForecaster, $roleForecaster);
        $stmt->execute();

        $stmt->close();
    }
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

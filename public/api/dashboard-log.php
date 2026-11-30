<?php
/**
 * API Endpoint: Dashboard Activity Log
 * Route: /api/dashboard-log
 *
 * Keamanan:
 * 1. Cek session login — tolak jika tidak login
 * 2. Cek role === 'admin' — tolak jika bukan admin (403)
 * 3. Parameter page di-cast ke int dan divalidasi
 * 4. Semua query menggunakan prepared statement
 * 5. Return JSON dengan htmlspecialchars pada output teks
 */

require_once __DIR__ . '/../../includes/runtime-errors.php';
require_once __DIR__ . '/../../includes/request-validation.php';
require_once __DIR__ . '/../../includes/session.php';

require_once __DIR__ . '/../../config/koneksi.php';

header('Content-Type: application/json; charset=utf-8');

// 1. Cek autentikasi
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

// 2. Cek role admin (server-side)
if (($_SESSION['role'] ?? '') !== 'admin') {
    http_response_code(403);
    echo json_encode(['error' => 'Forbidden: Admin only']);
    exit;
}

// 3. Pastikan tabel activity_log ada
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

// 4. Ambil & validasi parameter paginasi
$perPage    = 10;
$page = queryPositiveIntParam('page');
if ($page === null) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid page parameter']);
    exit;
}

// 5. Hitung total
$countResult = $koneksi->query("SELECT COUNT(*) AS total FROM activity_log");
$totalRows   = 0;
if ($countResult instanceof mysqli_result) {
    $cr = $countResult->fetch_assoc();
    $totalRows = (int) ($cr['total'] ?? 0);
    $countResult->free();
}

$totalPages = max(1, (int) ceil($totalRows / $perPage));
$page       = min($page, $totalPages);
$offset     = ($page - 1) * $perPage;

// 6. Ambil baris log
$stmt = $koneksi->prepare(
    "SELECT id, user_id, username, nama, role, aktivitas, modul, keterangan, created_at
     FROM activity_log
     ORDER BY created_at DESC
     LIMIT ? OFFSET ?"
);

$rows = [];
if ($stmt) {
    $stmt->bind_param('ii', $perPage, $offset);
    $stmt->execute();
    $res = $stmt->get_result();
    $stmt->close();

    if ($res instanceof mysqli_result) {
        while ($row = $res->fetch_assoc()) {
            // Escape semua teks sebelum dikirim — defense-in-depth
            // (frontend juga harus escape saat inject ke DOM via innerHTML/textContent)
            $rows[] = [
                'id'         => (int) $row['id'],
                'username'   => htmlspecialchars((string) ($row['username']   ?? ''), ENT_QUOTES, 'UTF-8'),
                'nama'       => htmlspecialchars((string) ($row['nama']       ?? ''), ENT_QUOTES, 'UTF-8'),
                'role'       => htmlspecialchars((string) ($row['role']       ?? ''), ENT_QUOTES, 'UTF-8'),
                'aktivitas'  => htmlspecialchars((string) ($row['aktivitas']  ?? ''), ENT_QUOTES, 'UTF-8'),
                'modul'      => htmlspecialchars((string) ($row['modul']      ?? ''), ENT_QUOTES, 'UTF-8'),
                'keterangan' => htmlspecialchars((string) ($row['keterangan'] ?? ''), ENT_QUOTES, 'UTF-8'),
                'waktu'      => htmlspecialchars((string) ($row['created_at'] ?? ''), ENT_QUOTES, 'UTF-8'),
            ];
        }
        $res->free();
    }
}

echo json_encode([
    'rows'       => $rows,
    'total'      => $totalRows,
    'page'       => $page,
    'totalPages' => $totalPages,
    'perPage'    => $perPage,
], JSON_UNESCAPED_UNICODE);
exit;

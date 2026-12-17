<?php

function generatePermintaanTicketNumber(string $date): string
{
    $timestamp = strtotime($date);
    if ($timestamp === false) {
        throw new InvalidArgumentException('Tanggal tiket tidak valid.');
    }

    $alphabet = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ';
    $suffix = '';
    for ($i = 0; $i < 12; $i++) {
        $suffix .= $alphabet[random_int(0, strlen($alphabet) - 1)];
    }

    return 'BMKG-JMB-' . date('dmy', $timestamp) . '-' . $suffix;
}

function normalizePermintaanTicketNumber(string $ticketNumber): ?string
{
    $ticketNumber = strtoupper(trim($ticketNumber));
    if (preg_match('/\ABMKG-JMB-[0-9]{6}-[A-Z0-9]{4,20}\z/', $ticketNumber) !== 1) {
        return null;
    }

    return $ticketNumber;
}

function ensurePermintaanTicketAttemptTable(mysqli $koneksi): void
{
    $created = $koneksi->query(
        "CREATE TABLE IF NOT EXISTS permintaan_data_ticket_attempts (
            ip_hash CHAR(64) NOT NULL PRIMARY KEY,
            window_started_at DATETIME NOT NULL,
            attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0,
            KEY idx_ticket_attempt_window (window_started_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    if (!$created) {
        throw new RuntimeException('Gagal menyiapkan pembatasan percobaan tiket: ' . $koneksi->error);
    }
}

function consumePermintaanTicketAttempt(mysqli $koneksi): int
{
    ensurePermintaanTicketAttemptTable($koneksi);

    $remoteAddress = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    if (filter_var($remoteAddress, FILTER_VALIDATE_IP) === false) {
        throw new RuntimeException('Alamat IP klien tidak tersedia untuk pembatasan percobaan tiket.');
    }
    $addressHash = hash('sha256', $remoteAddress);

    $stmt = $koneksi->prepare(
        "INSERT INTO permintaan_data_ticket_attempts (ip_hash, window_started_at, attempts)
         VALUES (?, NOW(), 1)
         ON DUPLICATE KEY UPDATE
            attempts = IF(window_started_at <= DATE_SUB(NOW(), INTERVAL 15 MINUTE), 1, attempts + 1),
            window_started_at = IF(window_started_at <= DATE_SUB(NOW(), INTERVAL 15 MINUTE), NOW(), window_started_at)"
    );
    if (!$stmt) {
        throw new RuntimeException('Gagal menyiapkan pencatatan percobaan tiket: ' . $koneksi->error);
    }
    $stmt->bind_param('s', $addressHash);
    if (!$stmt->execute()) {
        $error = $stmt->error;
        $stmt->close();
        throw new RuntimeException('Gagal mencatat percobaan tiket: ' . $error);
    }
    $stmt->close();

    if (!$koneksi->query("DELETE FROM permintaan_data_ticket_attempts WHERE window_started_at < DATE_SUB(NOW(), INTERVAL 1 DAY)")) {
        throw new RuntimeException('Gagal membersihkan catatan percobaan tiket: ' . $koneksi->error);
    }

    $stmt = $koneksi->prepare(
        "SELECT attempts, GREATEST(0, TIMESTAMPDIFF(SECOND, NOW(), DATE_ADD(window_started_at, INTERVAL 15 MINUTE))) AS retry_after
         FROM permintaan_data_ticket_attempts
         WHERE ip_hash = ? LIMIT 1"
    );
    if (!$stmt) {
        throw new RuntimeException('Gagal menyiapkan pemeriksaan batas percobaan tiket: ' . $koneksi->error);
    }
    $stmt->bind_param('s', $addressHash);
    if (!$stmt->execute()) {
        $error = $stmt->error;
        $stmt->close();
        throw new RuntimeException('Gagal memeriksa batas percobaan tiket: ' . $error);
    }
    $result = $stmt->get_result();
    $attempt = ($result instanceof mysqli_result) ? $result->fetch_assoc() : null;
    if ($result instanceof mysqli_result) {
        $result->free();
    }
    $stmt->close();

    if (!is_array($attempt)) {
        throw new RuntimeException('Catatan percobaan tiket tidak ditemukan setelah dicatat.');
    }

    return (int) ($attempt['attempts'] ?? 0) > 10
        ? max(1, (int) ($attempt['retry_after'] ?? 0))
        : 0;
}

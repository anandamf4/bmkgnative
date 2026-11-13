<?php

function ensureIkmLinkTable(mysqli $koneksi): void
{
    $koneksi->query(
        "CREATE TABLE IF NOT EXISTS ikm_link (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            judul VARCHAR(120) NOT NULL DEFAULT 'Survei Kepuasan Masyarakat',
            link_url VARCHAR(500) NOT NULL,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $columns = $koneksi->query("SHOW COLUMNS FROM ikm_link LIKE 'id'");
    if (!$columns instanceof mysqli_result) {
        throw new RuntimeException("Kolom tabel link survei tidak dapat diperiksa.");
    }

    $idColumn = $columns->fetch_assoc();
    $columns->free();
    if (!is_array($idColumn)) {
        throw new RuntimeException("Kolom ID tabel link survei tidak ditemukan.");
    }

    if (stripos((string) ($idColumn["Extra"] ?? ""), "auto_increment") === false) {
        $koneksi->query("ALTER TABLE ikm_link MODIFY id INT UNSIGNED NOT NULL AUTO_INCREMENT");
    }
}

function getIkmLinks(mysqli $koneksi): array
{
    $result = $koneksi->query("SELECT id, judul, link_url FROM ikm_link ORDER BY id ASC");
    if (!$result instanceof mysqli_result) {
        throw new RuntimeException("Data link survei tidak dapat dibaca.");
    }

    $links = [];
    while ($row = $result->fetch_assoc()) {
        $links[] = $row;
    }
    $result->free();

    return $links;
}

function getPrimaryIkmLink(mysqli $koneksi): ?array
{
    $links = getIkmLinks($koneksi);
    return $links[0] ?? null;
}

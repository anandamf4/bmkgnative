<?php

function getContactTypeDefinitions(): array
{
    return [
        "instagram" => [
            "label" => "Instagram",
            "field" => "url",
            "input_label" => "Tautan Instagram",
            "placeholder" => "https://instagram.com/akun",
            "fab_color" => "#e1306c",
        ],
        "whatsapp" => [
            "label" => "WhatsApp",
            "field" => "url",
            "input_label" => "Tautan WhatsApp",
            "placeholder" => "https://wa.me/628xxxxxxxxxx",
            "fab_color" => "#25d366",
        ],
        "telepon" => [
            "label" => "Telepon",
            "field" => "number",
            "input_label" => "Nomor Telepon",
            "placeholder" => "Contoh: 0741-xxxxxxx",
            "fab_color" => "#2563eb",
        ],
        "email" => [
            "label" => "Email",
            "field" => "email",
            "input_label" => "Alamat Email",
            "placeholder" => "contoh@bmkg.go.id",
            "fab_color" => "#ef4444",
        ],
        "fax" => [
            "label" => "Fax",
            "field" => "number",
            "input_label" => "Nomor Fax",
            "placeholder" => "Contoh: 0741-xxxxxxx",
            "fab_color" => "#7c3aed",
        ],
        "lainnya" => [
            "label" => "Lainnya",
            "field" => "url",
            "input_label" => "Tautan / Informasi",
            "placeholder" => "https://...",
            "fab_color" => "#64748b",
            "has_custom_label" => true,
        ],
    ];
}

function ensureContactUsTable(mysqli $koneksi): void
{
    $koneksi->query(
        "CREATE TABLE IF NOT EXISTS contact_us (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            tipe VARCHAR(30) NOT NULL,
            label_kustom VARCHAR(120) NOT NULL DEFAULT '',
            nilai VARCHAR(500) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_contact_tipe (tipe)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
}

function fetchAllContacts(mysqli $koneksi): array
{
    $items = [];
    $res = $koneksi->query("SELECT * FROM contact_us ORDER BY FIELD(tipe, 'instagram','whatsapp','telepon','email','fax','lainnya'), id ASC");
    if ($res instanceof mysqli_result) {
        while ($row = $res->fetch_assoc()) {
            $items[] = $row;
        }
        $res->free();
    }
    return $items;
}

function getContactDisplayLabel(string $tipe, string $labelKustom = ""): string
{
    $defs = getContactTypeDefinitions();
    if ($tipe === "lainnya" && trim($labelKustom) !== "") {
        return trim($labelKustom);
    }
    return (string) ($defs[$tipe]["label"] ?? ucfirst($tipe));
}

function buildContactLink(string $tipe, string $nilai): string
{
    $nilai = trim($nilai);
    if ($nilai === "") {
        return "";
    }

    switch ($tipe) {
        case "whatsapp":
            if (preg_match("/^https?:\\/\\//i", $nilai)) {
                return $nilai;
            }
            $digits = preg_replace("/\\D+/", "", $nilai);
            if ($digits === "") {
                return "";
            }
            if (str_starts_with($digits, "0")) {
                $digits = "62" . substr($digits, 1);
            }
            return "https://wa.me/" . $digits;

        case "telepon":
        case "fax":
            $digits = preg_replace("/[^0-9+]/", "", $nilai);
            return $digits !== "" ? "tel:" . $digits : "";

        case "email":
            if (filter_var($nilai, FILTER_VALIDATE_EMAIL)) {
                return "mailto:" . $nilai;
            }
            if (preg_match("/^https?:\\/\\//i", $nilai)) {
                return $nilai;
            }
            return "";

        case "instagram":
        case "lainnya":
            if (preg_match("/^https?:\\/\\//i", $nilai)) {
                return $nilai;
            }
            if ($tipe === "instagram") {
                $handle = ltrim($nilai, "@");
                return "https://instagram.com/" . rawurlencode($handle);
            }
            return "";

        default:
            return preg_match("/^https?:\\/\\//i", $nilai) ? $nilai : "";
    }
}

function getActiveFabContacts(mysqli $koneksi): array
{
    $defs = getContactTypeDefinitions();
    $out = [];
    foreach (fetchAllContacts($koneksi) as $row) {
        $tipe = (string) ($row["tipe"] ?? "");
        $nilai = (string) ($row["nilai"] ?? "");
        $href = buildContactLink($tipe, $nilai);
        if ($href === "" || !isset($defs[$tipe])) {
            continue;
        }
        $out[] = [
            "tipe" => $tipe,
            "label" => getContactDisplayLabel($tipe, (string) ($row["label_kustom"] ?? "")),
            "href" => $href,
            "color" => (string) ($defs[$tipe]["fab_color"] ?? "#64748b"),
            "external" => in_array($tipe, ["whatsapp", "instagram", "lainnya", "email"], true) && str_starts_with($href, "http"),
        ];
    }
    return $out;
}

function validateContactValue(string $tipe, string $nilai, string $labelKustom, array &$errors): bool
{
    $defs = getContactTypeDefinitions();
    if (!isset($defs[$tipe])) {
        $errors[] = "Jenis kontak tidak valid.";
        return false;
    }

    $nilai = trim($nilai);
    if ($nilai === "") {
        $errors[] = "Nilai kontak wajib diisi.";
        return false;
    }

    $field = (string) ($defs[$tipe]["field"] ?? "url");
    if ($field === "number") {
        if (!preg_match("/^[0-9+\\-\\s().]{6,30}$/", $nilai)) {
            $errors[] = "Nomor tidak valid.";
            return false;
        }
    } elseif ($field === "email") {
        if (!filter_var($nilai, FILTER_VALIDATE_EMAIL)) {
            $errors[] = "Email tidak valid.";
            return false;
        }
    } else {
        if (preg_match("/^https?:\\/\\//i", $nilai)) {
            return true;
        }
        if ($tipe === "instagram" && ltrim($nilai, "@") !== "") {
            return true;
        }
        if ($tipe === "whatsapp" && preg_match("/^[0-9+\\-\\s().]{6,20}$/", $nilai)) {
            return true;
        }
        if ($tipe === "whatsapp" || $tipe === "instagram" || $tipe === "lainnya") {
            $errors[] = "Tautan atau nilai kontak tidak valid.";
            return false;
        }
    }

    if ($tipe === "lainnya" && trim($labelKustom) === "") {
        $errors[] = "Nama kontak lainnya wajib diisi.";
        return false;
    }

    return true;
}

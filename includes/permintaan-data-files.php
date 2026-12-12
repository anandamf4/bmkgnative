<?php

function permintaanDataUploadTypes(string $kind): array
{
    $pdf = ["application/pdf"];
    $images = [
        "jpg" => ["image/jpeg"],
        "jpeg" => ["image/jpeg"],
        "png" => ["image/png"],
        "webp" => ["image/webp"],
    ];

    switch ($kind) {
        case "ktp":
            return ["pdf" => $pdf] + $images;
        case "pdf":
            return ["pdf" => $pdf];
        case "evidence":
            return ["pdf" => $pdf, "jpg" => ["image/jpeg"], "jpeg" => ["image/jpeg"], "png" => ["image/png"]];
        case "proposal":
            return [
                "pdf" => $pdf,
                "doc" => ["application/msword"],
                "docx" => ["application/zip", "application/x-zip"],
                "jpg" => ["image/jpeg"],
                "jpeg" => ["image/jpeg"],
                "png" => ["image/png"],
            ];
        case "data":
            return [
                "pdf" => $pdf,
                "jpg" => ["image/jpeg"],
                "jpeg" => ["image/jpeg"],
                "png" => ["image/png"],
                "xls" => ["application/vnd.ms-excel", "application/x-ole-storage"],
                "xlsx" => ["application/zip", "application/x-zip"],
                "doc" => ["application/msword"],
                "docx" => ["application/zip", "application/x-zip"],
                "zip" => ["application/zip", "application/x-zip", "application/x-zip-compressed"],
                "rar" => ["application/vnd.rar", "application/x-rar-compressed"],
                "csv" => ["text/plain", "text/csv", "application/vnd.ms-excel"],
                "txt" => ["text/plain"],
            ];
        case "instruction":
            return ["jpg" => ["image/jpeg"], "jpeg" => ["image/jpeg"], "png" => ["image/png"]];
        case "reference":
            return ["pdf" => $pdf] + $images;
        default:
            return [];
    }
}

function detectPermintaanMimeType(string $filePath, string $extension = ''): ?string
{
    if (function_exists('finfo_open') && defined('FILEINFO_MIME_TYPE')) {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo !== false) {
            $mime = finfo_file($finfo, $filePath);
            if (is_string($mime) && $mime !== '') {
                return $mime;
            }
        }
    }

    if (function_exists('mime_content_type')) {
        $mime = mime_content_type($filePath);
        if (is_string($mime) && $mime !== '') {
            return $mime;
        }
    }

    $header = @file_get_contents($filePath, false, null, 0, 16);
    if (!is_string($header) || $header === '') {
        return null;
    }

    if (str_starts_with($header, '%PDF-')) {
        return 'application/pdf';
    }
    if (str_starts_with($header, "\xFF\xD8\xFF")) {
        return 'image/jpeg';
    }
    if (str_starts_with($header, "\x89PNG\r\n\x1a\n")) {
        return 'image/png';
    }
    if (strlen($header) >= 12 && substr($header, 0, 4) === 'RIFF' && substr($header, 8, 4) === 'WEBP') {
        return 'image/webp';
    }
    if (str_starts_with($header, "PK\x03\x04") || str_starts_with($header, "PK\x05\x06")) {
        return 'application/zip';
    }
    if (str_starts_with($header, "Rar!\x1a\x07")) {
        return 'application/x-rar-compressed';
    }
    if (str_starts_with($header, "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1")) {
        return $extension === 'xls' ? 'application/vnd.ms-excel' : 'application/msword';
    }
    if ($extension === 'txt' || $extension === 'csv') {
        $sample = @file_get_contents($filePath, false, null, 0, 4096);
        if (is_string($sample) && strpos($sample, "\x00") === false) {
            return 'text/plain';
        }
    }

    return null;
}

function validatePermintaanUploadContent(string $temporaryPath, string $originalName, array $types): ?array
{
    $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
    if (!isset($types[$extension]) || !is_file($temporaryPath) || !is_readable($temporaryPath)) {
        return null;
    }

    $mime = detectPermintaanMimeType($temporaryPath, $extension);
    if (!is_string($mime) || !in_array($mime, $types[$extension], true)) {
        return null;
    }

    if (in_array($extension, ["docx", "xlsx"], true)) {
        $contents = file_get_contents($temporaryPath);
        $requiredEntry = $extension === "docx" ? "word/document.xml" : "xl/workbook.xml";
        if (!is_string($contents) || strpos($contents, $requiredEntry) === false) {
            return null;
        }
    }

    return ["extension" => $extension, "mime" => $mime];
}

function storePermintaanPrivateUpload(
    array $upload,
    string $prefix,
    int $maxBytes,
    string $kind,
    array &$errors,
    string $requiredMessage,
    bool $required = true
): string {
    $errorCode = (int) ($upload["error"] ?? UPLOAD_ERR_NO_FILE);
    if ($errorCode === UPLOAD_ERR_NO_FILE && !$required) {
        return "";
    }
    if ($errorCode !== UPLOAD_ERR_OK) {
        $errors[] = $errorCode === UPLOAD_ERR_NO_FILE
            ? $requiredMessage
            : "Upload berkas gagal. Silakan coba kembali.";
        return "";
    }

    $temporaryPath = (string) ($upload["tmp_name"] ?? "");
    $size = is_file($temporaryPath) ? filesize($temporaryPath) : false;
    if ($size === false || $size < 1 || $size > $maxBytes) {
        $errors[] = "Ukuran berkas tidak valid atau melebihi batas yang diizinkan.";
        return "";
    }
    if (!is_uploaded_file($temporaryPath)) {
        $errors[] = "Berkas unggahan tidak valid.";
        return "";
    }

    $type = validatePermintaanUploadContent(
        $temporaryPath,
        (string) ($upload["name"] ?? ""),
        permintaanDataUploadTypes($kind)
    );
    if ($type === null) {
        $errors[] = "Isi berkas tidak sesuai dengan format yang diizinkan.";
        return "";
    }

    $directory = __DIR__ . "/../storage/permintaan-data";
    if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
        $errors[] = "Penyimpanan privat berkas tidak dapat disiapkan.";
        return "";
    }
    if (DIRECTORY_SEPARATOR !== "\\" && !chmod($directory, 0700)) {
        $errors[] = "Hak akses penyimpanan privat tidak dapat diamankan.";
        return "";
    }

    $fileName = $prefix . "-" . date("YmdHis") . "-" . bin2hex(random_bytes(16)) . "." . $type["extension"];
    if (!move_uploaded_file($temporaryPath, $directory . DIRECTORY_SEPARATOR . $fileName)) {
        $errors[] = "Gagal menyimpan berkas secara privat.";
        return "";
    }

    return "private/permintaan-data/" . $fileName;
}

function resolvePermintaanStoredFilePath(string $storedPath, string $field): ?string
{
    $fieldTypes = [
        "file_ktp" => ["ktp", ["ktp"], ["pdf", "jpg", "jpeg", "png", "webp"]],
        "surat_permohonan" => ["request", ["permintaan-data"], ["pdf"]],
        "proposal" => ["request", ["proposal"], ["pdf", "doc", "docx", "jpg", "jpeg", "png"]],
        "surat_tarif_nol_rupiah" => ["request", ["surat-tarif-nol-rupiah"], ["pdf"]],
        "surat_pernyataan_nol_rupiah" => ["request", ["surat-pernyataan-nol-rupiah"], ["pdf"]],
        "bukti_pembayaran" => ["evidence", ["pembayaran"], ["pdf", "jpg", "jpeg", "png"]],
        "bukti_kuesioner" => ["evidence", ["kuesioner"], ["pdf", "jpg", "jpeg", "png"]],
        "file_instruksi" => ["instruction", ["instruksi"], ["jpg", "jpeg", "png"]],
        "file_data" => ["data", ["data"], ["pdf", "jpg", "jpeg", "png", "xls", "xlsx", "doc", "docx", "zip", "rar", "csv", "txt"]],
        "file_hasil_penelitian" => ["research", ["hasil-penelitian"], ["pdf"]],
    ];
    if (!isset($fieldTypes[$field])) {
        return null;
    }

    [$directoryKind, $prefixes, $extensions] = $fieldTypes[$field];
    $fileName = basename(str_replace("\\", "/", trim($storedPath)));
    $extension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
    if (!in_array($extension, $extensions, true)) {
        return null;
    }

    if ($field === "file_ktp" && str_starts_with($storedPath, "private/permintaan-data/")) {
        if ($storedPath !== "private/permintaan-data/" . $fileName
            || preg_match('/\Aktp-\d{14}-[a-f0-9]{8,32}\.(pdf|jpg|jpeg|png|webp)\z/i', $fileName) !== 1) {
            return null;
        }
        $directory = __DIR__ . "/../storage/permintaan-data";
    } elseif ($field === "file_ktp") {
        if ($storedPath !== $fileName || preg_match('/\Aktp-\d{14}-[a-f0-9]{8}\.(pdf|jpg|jpeg|png|webp)\z/i', $fileName) !== 1) {
            return null;
        }
        $directory = __DIR__ . "/../storage/permintaan-data-ktp";
    } else {
        if (preg_match('/\A[a-z0-9-]+-\d{14}-[a-f0-9]{8,32}\.[a-z0-9]+\z/i', $fileName) !== 1) {
            return null;
        }
        $isPrivate = str_starts_with($storedPath, "private/permintaan-data/");
        $expectedLegacyDirectories = [
            "request" => "assets/uploads/permintaan-data/",
            "evidence" => "assets/uploads/" . ($field === "bukti_pembayaran" ? "bukti-pembayaran/" : "bukti-kuesioner/"),
            "instruction" => "assets/uploads/instruksi/",
            "data" => "assets/uploads/file-data/",
            "research" => "assets/uploads/hasil-penelitian/",
        ];
        if ($isPrivate) {
            if ($storedPath !== "private/permintaan-data/" . $fileName) {
                return null;
            }
            $prefix = pathinfo($fileName, PATHINFO_FILENAME);
            $prefix = preg_replace('/-\d{14}-[a-f0-9]{8,32}\z/i', "", (string) $prefix);
            if (!is_string($prefix) || !in_array($prefix, $prefixes, true)) {
                return null;
            }
            $directory = __DIR__ . "/../storage/permintaan-data";
        } else {
            $legacyDirectory = $expectedLegacyDirectories[$directoryKind] ?? "";
            if ($legacyDirectory === "" || $storedPath !== $legacyDirectory . $fileName) {
                return null;
            }
            $expectedPrefix = pathinfo($fileName, PATHINFO_FILENAME);
            $expectedPrefix = preg_replace('/-\d{14}-[a-f0-9]{8,32}\z/i', "", (string) $expectedPrefix);
            if (!is_string($expectedPrefix) || !in_array($expectedPrefix, $prefixes, true)) {
                return null;
            }
            $directory = __DIR__ . "/../public/" . str_replace("/", DIRECTORY_SEPARATOR, rtrim($legacyDirectory, "/"));
        }
    }

    $fileCandidate = $directory . DIRECTORY_SEPARATOR . $fileName;
    if (is_link($fileCandidate)) {
        return null;
    }
    $base = realpath($directory);
    $candidate = realpath($fileCandidate);
    if ($base === false || $candidate === false || !is_file($candidate) || !is_readable($candidate)) {
        return null;
    }
    if (strtolower(dirname($candidate)) !== strtolower($base)) {
        return null;
    }

    return $candidate;
}

function deletePermintaanStoredFile(string $storedPath, string $field): bool
{
    if ($storedPath === "") {
        return true;
    }
    $filePath = resolvePermintaanStoredFilePath($storedPath, $field);
    return $filePath !== null && unlink($filePath);
}

function deletePermintaanRequestFiles(array $request): bool
{
    $fields = [
        "file_ktp",
        "surat_permohonan",
        "proposal",
        "surat_tarif_nol_rupiah",
        "surat_pernyataan_nol_rupiah",
        "bukti_pembayaran",
        "bukti_kuesioner",
        "file_instruksi",
        "file_data",
        "file_hasil_penelitian",
    ];
    $removed = true;
    foreach ($fields as $field) {
        $storedPath = trim((string) ($request[$field] ?? ""));
        if ($storedPath !== "" && !deletePermintaanStoredFile($storedPath, $field)) {
            $removed = false;
        }
    }

    return $removed;
}

function resolvePermintaanReferenceDocumentPath(string $storedPath): ?string
{
    $prefix = "assets/uploads/dokumen-permintaan/";
    $fileName = basename(str_replace("\\", "/", $storedPath));
    $extension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
    if ($storedPath !== $prefix . $fileName
        || $fileName === ""
        || !isset(permintaanDataUploadTypes("data")[$extension])) {
        return null;
    }

    $directory = __DIR__ . "/../public/assets/uploads/dokumen-permintaan";
    $candidatePath = $directory . DIRECTORY_SEPARATOR . $fileName;
    if (is_link($candidatePath)) {
        return null;
    }
    $base = realpath($directory);
    $candidate = realpath($candidatePath);
    if ($base === false || $candidate === false || !is_file($candidate)) {
        return null;
    }
    if (strtolower(dirname($candidate)) !== strtolower($base)) {
        return null;
    }

    return $candidate;
}

function deletePermintaanReferenceDocument(string $storedPath): bool
{
    if ($storedPath === "") {
        return true;
    }
    $filePath = resolvePermintaanReferenceDocumentPath($storedPath);
    return $filePath !== null && unlink($filePath);
}

function permintaanDataFileUrl(int $requestId, string $field, bool $inline = false): string
{
    $url = BASE_PATH . "/permintaan-data/file?id=" . $requestId . "&field=" . rawurlencode($field);
    return $inline ? $url . "&inline=1" : $url;
}

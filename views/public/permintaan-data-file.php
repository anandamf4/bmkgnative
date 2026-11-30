<?php
require_once __DIR__ . '/../../includes/session.php';
require_once __DIR__ . '/../../config/koneksi.php';
require_once __DIR__ . '/../../includes/permintaan-data-ticket-security.php';
require_once __DIR__ . '/../../includes/permintaan-data-files.php';

$requestId = filter_var($_GET["id"] ?? null, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
$field = (string) ($_GET["field"] ?? "");
$allowedFields = [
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
if ($requestId === false || !in_array($field, $allowedFields, true)) {
    http_response_code(400);
    exit("Permintaan berkas tidak valid.");
}

$role = (string) ($_SESSION["role"] ?? "");
$isStaff = isset($_SESSION["user_id"]) && in_array($role, ["admin", "tu"], true);
$sessionTickets = [
    normalizePermintaanTicketNumber((string) ($_SESSION["searched_ticket_no"] ?? "")),
    normalizePermintaanTicketNumber((string) ($_SESSION["success_ticket"] ?? "")),
];
$validSessionTickets = array_filter($sessionTickets, static fn($ticket) => $ticket !== null);
$publicFields = [
    "surat_permohonan",
    "proposal",
    "bukti_pembayaran",
    "bukti_kuesioner",
    "file_instruksi",
    "file_data",
    "file_hasil_penelitian",
];
if (!$isStaff && (!$validSessionTickets || !in_array($field, $publicFields, true))) {
    http_response_code(403);
    exit("Akses berkas ditolak.");
}

$stmt = $koneksi->prepare(
    "SELECT id, nomor_tiket, `$field` AS stored_path
     FROM permintaan_data WHERE id = ? LIMIT 1"
);
if (!$stmt) {
    http_response_code(500);
    exit("Gagal menyiapkan akses berkas.");
}
$stmt->bind_param("i", $requestId);
if (!$stmt->execute()) {
    $stmt->close();
    http_response_code(500);
    exit("Gagal memeriksa akses berkas.");
}
$result = $stmt->get_result();
$request = $result instanceof mysqli_result ? $result->fetch_assoc() : null;
if ($result instanceof mysqli_result) {
    $result->free();
}
$stmt->close();

if (!is_array($request)) {
    http_response_code(404);
    exit("Berkas tidak ditemukan.");
}

$ticketMatchesSession = in_array(
    normalizePermintaanTicketNumber((string) ($request["nomor_tiket"] ?? "")),
    $validSessionTickets,
    true
);
if (!$isStaff && (!$ticketMatchesSession || !in_array($field, $publicFields, true))) {
    http_response_code(403);
    exit("Akses berkas ditolak.");
}

$filePath = resolvePermintaanStoredFilePath((string) ($request["stored_path"] ?? ""), $field);
if ($filePath === null) {
    http_response_code(404);
    exit("Berkas tidak ditemukan.");
}
$finfo = finfo_open(FILEINFO_MIME_TYPE);
if ($finfo === false) {
    http_response_code(500);
    exit("Tipe berkas tidak dapat diperiksa.");
}
$mime = finfo_file($finfo, $filePath);
finfo_close($finfo);
$types = permintaanDataUploadTypes(match ($field) {
    "file_ktp" => "ktp",
    "surat_permohonan", "surat_tarif_nol_rupiah", "surat_pernyataan_nol_rupiah", "file_hasil_penelitian" => "pdf",
    "proposal" => "proposal",
    "bukti_pembayaran", "bukti_kuesioner" => "evidence",
    "file_instruksi" => "instruction",
    "file_data" => "data",
});
$extension = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
if (!is_string($mime) || !in_array($mime, $types[$extension] ?? [], true)) {
    http_response_code(404);
    exit("Berkas tidak dapat disajikan karena formatnya tidak valid.");
}

$inline = isset($_GET["inline"]) && $_GET["inline"] === "1" && in_array($mime, ["application/pdf", "image/jpeg", "image/png"], true);
$disposition = $inline ? "inline" : "attachment";
$downloadName = "permintaan-" . (int) $request["id"] . "." . $extension;
header("Content-Type: " . $mime);
header("Content-Disposition: " . $disposition . '; filename="' . $downloadName . '"');
header("Content-Length: " . filesize($filePath));
header("X-Content-Type-Options: nosniff");
header("Cache-Control: private, no-store, max-age=0");
header("Pragma: no-cache");
readfile($filePath);
exit;

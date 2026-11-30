<?php
$pageTitle = "Detail Buletin - Website Informasi BMKG";
require_once __DIR__ . '/../../config/koneksi.php';

require_once __DIR__ . '/../../includes/request-validation.php';

$id = queryPositiveIntParam('id', 0);
if ($id === null) {
    http_response_code(400);
    exit('ID tidak valid.');
}
$item = null;
if ($id > 0) {
    $stmt = $koneksi->prepare("SELECT id, judul, penulis, bulan, tahun, tanggal_upload, file_pdf, status FROM buletin WHERE id = ? LIMIT 1");
    if ($stmt) {
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $res = $stmt->get_result();
        $row = ($res instanceof mysqli_result) ? $res->fetch_assoc() : null;
        if ($res instanceof mysqli_result) $res->free();
        $stmt->close();
        if (is_array($row)) {
            $statusVal = strtolower((string) ($row["status"] ?? ""));
            if ($statusVal === "publish") {
                $item = $row;
            }
        }
    }
}

include __DIR__ . '/../../includes/header.php';
?>

<section class="card buletin-detail-card" style="max-width: 1000px; margin: 30px auto; padding: 30px; border-radius: 12px; box-shadow: 0 4px 15px rgba(0,0,0,0.05); background: #ffffff;">
    <?php if (!is_array($item)): ?>
        <div style="text-align: center; padding: 40px 20px;">
            <div style="font-size: 48px; margin-bottom: 15px;">📄</div>
            <h2 style="font-size: 24px; font-weight: 700; color: #1e293b; margin-bottom: 10px;">Buletin Tidak Ditemukan</h2>
            <p style="color: #64748b; font-size: 15px; margin-bottom: 25px;">Data buletin belum tersedia, belum dipublikasikan, atau sudah dihapus.</p>
            <a class="btn" href="<?php echo BASE_PATH; ?>/buletin" style="display: inline-block; padding: 10px 24px; background: #2563eb; color: #fff; text-decoration: none; border-radius: 8px; font-weight: 600;">Kembali ke Daftar Buletin</a>
        </div>
    <?php else: ?>
        <?php
        $storedPdfPath = str_replace("\\", "/", trim((string) ($item["file_pdf"] ?? "")));
        $basePath = trim((string) BASE_PATH, "/");
        if ($basePath !== "" && strpos($storedPdfPath, $basePath . "/") === 0) {
            $storedPdfPath = substr($storedPdfPath, strlen($basePath) + 1);
        }
        $storedPdfPath = ltrim($storedPdfPath, "/");
        $pdfFile = preg_match(
            '~^assets/uploads/buletin-file/buletin-file-[0-9]{14}-[a-f0-9]{8}\.pdf$~i',
            $storedPdfPath
        ) === 1
            ? BASE_PATH . "/" . $storedPdfPath
            : "";
        $bulan = trim((string) ($item["bulan"] ?? ""));
        $tahun = trim((string) ($item["tahun"] ?? ""));
        $periodeStr = trim($bulan . " " . $tahun);
        ?>
        <h1 style="font-size: 24px; font-weight: 700; color: #1e293b; margin-bottom: 12px; line-height: 1.4;"><?php echo htmlspecialchars((string) ($item["judul"] ?? ""), ENT_QUOTES, "UTF-8"); ?></h1>
        <div class="berita-meta" style="color: #64748b; font-size: 14px; margin-bottom: 24px; border-bottom: 1px solid #e2e8f0; padding-bottom: 14px; display: flex; align-items: center; gap: 15px; flex-wrap: wrap;">
            <?php if ($periodeStr !== ""): ?>
                <span style="background: #e0e7ff; color: #3730a3; font-size: 13px; font-weight: 600; padding: 4px 12px; border-radius: 20px; display: inline-flex; align-items: center; gap: 5px;">
                    📅 Periode Buletin: <?php echo htmlspecialchars($periodeStr, ENT_QUOTES, "UTF-8"); ?>
                </span>
            <?php endif; ?>
            <span>✍️ Oleh: <strong><?php echo htmlspecialchars((string) ($item["penulis"] ?? "BMKG"), ENT_QUOTES, "UTF-8"); ?></strong></span>
        </div>
        <div class="pdf-preview-wrap" style="position: relative; width: 100%; height: 750px; background: #f8fafc; border: 1px solid #cbd5e1; border-radius: 8px; overflow: hidden; margin-bottom: 25px;">
            <?php if (!empty($pdfFile)): ?>
                <iframe src="<?php echo htmlspecialchars($pdfFile, ENT_QUOTES, "UTF-8"); ?>" title="Preview PDF Buletin" style="width: 100%; height: 100%; border: none;"></iframe>
            <?php else: ?>
                <div style="display: flex; align-items: center; justify-content: center; height: 100%; color: #64748b;">
                    File PDF tidak tersedia.
                </div>
            <?php endif; ?>
        </div>
        <div style="display: flex; justify-content: space-between; align-items: center;">
            <a class="btn" href="<?php echo BASE_PATH; ?>/buletin" style="display: inline-block; padding: 10px 20px; background: #64748b; color: #fff; text-decoration: none; border-radius: 8px; font-weight: 600;">&larr; Kembali ke Daftar Buletin</a>
            <?php if (!empty($pdfFile)): ?>
                <a class="btn" href="<?php echo htmlspecialchars($pdfFile, ENT_QUOTES, "UTF-8"); ?>" download target="_blank" style="display: inline-block; padding: 10px 20px; background: #2563eb; color: #fff; text-decoration: none; border-radius: 8px; font-weight: 600;">Download PDF</a>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</section>

<?php include __DIR__ . '/../../includes/footer.php'; ?>



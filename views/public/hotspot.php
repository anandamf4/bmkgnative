<?php
$pageTitle = "Hotspot - Website Informasi BMKG";
require_once __DIR__ . '/../../config/koneksi.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function normalizeTingkatKepercayaan(string $value): string
{
    $value = strtoupper(trim($value));
    $value = preg_replace("/\\s+/", " ", $value);
    if (str_contains($value, "RENDAH") || $value === "LOW") {
        return "RENDAH";
    }
    if (str_contains($value, "TINGGI") || $value === "HIGH") {
        return "TINGGI";
    }
    if (str_contains($value, "SEDANG") || $value === "MEDIUM" || $value === "MED") {
        return "SEDANG";
    }
    return $value !== "" ? $value : "SEDANG";
}

function tingkatKepercayaanColor(string $tingkat): string
{
    $tingkat = normalizeTingkatKepercayaan($tingkat);
    if ($tingkat === "RENDAH") {
        return "#22c55e";
    }
    if ($tingkat === "TINGGI") {
        return "#ef4444";
    }
    return "#eab308";
}

function ensureHotspotTables(mysqli $koneksi): void
{
    $koneksi->query(
        "CREATE TABLE IF NOT EXISTS hotspot_dataset (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            judul VARCHAR(220) NOT NULL,
            file VARCHAR(255) NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $res = $koneksi->query("SHOW COLUMNS FROM hotspot_dataset LIKE 'tanggal'");
    if ($res instanceof mysqli_result && $res->num_rows === 0) {
        $koneksi->query("ALTER TABLE hotspot_dataset ADD COLUMN tanggal DATE NULL AFTER file");
    }
    if ($res instanceof mysqli_result) $res->free();

    $res = $koneksi->query("SHOW COLUMNS FROM hotspot_dataset LIKE 'jam'");
    if ($res instanceof mysqli_result && $res->num_rows === 0) {
        $koneksi->query("ALTER TABLE hotspot_dataset ADD COLUMN jam VARCHAR(20) NOT NULL DEFAULT 'pagi' AFTER tanggal");
    }
    if ($res instanceof mysqli_result) $res->free();

    $res = $koneksi->query("SHOW COLUMNS FROM hotspot_dataset LIKE 'status'");
    if ($res instanceof mysqli_result && $res->num_rows === 0) {
        $koneksi->query("ALTER TABLE hotspot_dataset ADD COLUMN status VARCHAR(20) NOT NULL DEFAULT 'draft' AFTER jam");
    }
    if ($res instanceof mysqli_result) $res->free();

    $koneksi->query(
        "CREATE TABLE IF NOT EXISTS hotspot_point (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            dataset_id INT UNSIGNED NOT NULL,
            point_no INT UNSIGNED NOT NULL DEFAULT 0,
            bujur DECIMAL(10,6) NOT NULL,
            lintang DECIMAL(10,6) NOT NULL,
            tingkat_kepercayaan VARCHAR(50) NOT NULL,
            kabupaten_kota VARCHAR(120) NOT NULL DEFAULT '',
            kecamatan VARCHAR(120) NOT NULL DEFAULT '',
            satelit VARCHAR(50) NOT NULL DEFAULT '',
            tanggal VARCHAR(50) NOT NULL DEFAULT '',
            waktu VARCHAR(50) NOT NULL DEFAULT '',
            keterangan TEXT NULL,
            KEY idx_hotspot_point_dataset (dataset_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
}

function fetchHotspotPoints(mysqli $koneksi, int $datasetId): array
{
    $points = [];
    $stmt = $koneksi->prepare(
        "SELECT point_no, bujur, lintang, tingkat_kepercayaan, kabupaten_kota, kecamatan, satelit, tanggal, waktu, keterangan
         FROM hotspot_point WHERE dataset_id = ? ORDER BY point_no ASC, id ASC"
    );
    if (!$stmt) {
        return $points;
    }
    $stmt->bind_param("i", $datasetId);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($res instanceof mysqli_result) {
        $rowIdx = 0;
        while ($row = $res->fetch_assoc()) {
            $points[] = $row;
        }
        $res->free();
    }
    $stmt->close();
    return $points;
}

function pointsToMapJson(array $points): array
{
    $out = [];
    foreach ($points as $p) {
        $tingkat = normalizeTingkatKepercayaan((string) ($p["tingkat_kepercayaan"] ?? "SEDANG"));
        $out[] = [
            "bujur" => (float) ($p["bujur"] ?? 0),
            "lintang" => (float) ($p["lintang"] ?? 0),
            "tingkat" => $tingkat,
            "color" => tingkatKepercayaanColor($tingkat),
            "kabupaten" => (string) ($p["kabupaten_kota"] ?? ""),
            "kecamatan" => (string) ($p["kecamatan"] ?? ""),
            "keterangan" => (string) ($p["keterangan"] ?? ""),
        ];
    }
    return $out;
}

function getIndonesianDate(): string
{
    $months = [
        1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
        'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'
    ];
    $day = date('d');
    $month = $months[(int)date('m')];
    $year = date('Y');
    return "$day $month $year";
}

function formatTanggalIndo(?string $dateStr): string
{
    if (empty($dateStr)) return '-';
    $timestamp = strtotime($dateStr);
    if (!$timestamp) return $dateStr;
    $months = [
        1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
        'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'
    ];
    $day = date('d', $timestamp);
    $month = $months[(int)date('m', $timestamp)];
    $year = date('Y', $timestamp);
    return "$day $month $year";
}

ensureHotspotTables($koneksi);

$items = [];
$resItems = $koneksi->query("SELECT * FROM hotspot_dataset WHERE status = 'publish' ORDER BY id DESC LIMIT 1");
if ($resItems instanceof mysqli_result) {
    while ($row = $resItems->fetch_assoc()) {
        $items[] = $row;
    }
    $resItems->free();
}

$activeDataset = count($items) > 0 ? $items[0] : null;
$activeDatasetId = is_array($activeDataset) ? (int) ($activeDataset["id"] ?? 0) : 0;
$activeJudul = is_array($activeDataset) ? (string) ($activeDataset["judul"] ?? "") : "";
$mapPoints = $activeDatasetId > 0 ? pointsToMapJson(fetchHotspotPoints($koneksi, $activeDatasetId)) : [];

include __DIR__ . '/../../includes/header.php';
?>

<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">

<section class="hsp-page">
    <div class="hsp-page-head">
        <div class="hsp-page-icon" aria-hidden="true">
            <svg viewBox="0 0 64 64" fill="none">
                <circle cx="32" cy="32" r="22" stroke="#ef4444" stroke-width="2.2" opacity="0.35"/>
                <circle cx="32" cy="32" r="8" fill="#ef4444" opacity="0.85"/>
                <path d="M32 10v6M32 48v6M10 32h6M48 32h6" stroke="#1f3f67" stroke-width="2" stroke-linecap="round"/>
            </svg>
        </div>
        <div class="hsp-page-title-wrap">
            <span class="hsp-page-line"></span>
            <h2 class="hsp-page-title">Hotspot</h2>
            <span class="hsp-page-line"></span>
        </div>
        <p class="hsp-page-subtitle">Peta sebaran titik hotspot</p>
    </div>

    <div class="container">
        <div class="hsp-grid">
            <!-- Left Column: Map -->
            <div class="hsp-card" style="display: flex; flex-direction: column; padding: 24px;">
                <!-- Header Pin & Title (Judul dipaling atas dan center) -->
                <div style="display: flex; flex-direction: column; align-items: center; justify-content: center; margin-bottom: 20px;">
                    <div style="background-color: #eff6ff; width: 48px; height: 48px; border-radius: 50%; display: flex; align-items: center; justify-content: center; margin-bottom: 10px; border: 1px solid #bfdbfe; box-shadow: 0 2px 8px rgba(59, 130, 246, 0.15);">
                        <svg viewBox="0 0 24 24" fill="#2563eb" style="width: 26px; height: 26px;">
                            <path d="M12 2C8.13 2 5 5.13 5 9c0 5.25 7 13 7 13s7-7.75 7-13c0-3.87-3.13-7-7-7zm0 9.5c-1.38 0-2.5-1.12-2.5-2.5s1.12-2.5 2.5-2.5 2.5 1.12 2.5 2.5-1.12 2.5-2.5 2.5z"/>
                        </svg>
                    </div>
                    <h3 style="margin: 0; text-align: center; color: #1f3f67; font-size: 1.4rem; font-weight: 800; letter-spacing: -0.01em; text-transform: none;">Peta Sebaran Titik Hotspot</h3>
                </div>

                <!-- Info Card: Tanggal & Waktu (WIB) (seperti di gambar 3) -->
                <?php if ($activeDataset): ?>
                    <?php
                    $activeTanggal = (string) ($activeDataset["tanggal"] ?? "");
                    $activeJam = (string) ($activeDataset["jam"] ?? "pagi");
                    $waktuLabel = ($activeJam === 'pagi') ? '00:00 - 23:00' : '00:00 - 16:00';
                    ?>
                    <div class="hsp-info-grid" style="display: grid; grid-template-columns: 1fr auto 1fr; align-items: center; background-color: #f0f7ff; border: 1px solid #bfdbfe; border-radius: 10px; padding: 14px 20px; margin-bottom: 24px;">
                        <!-- Left Block: Tanggal -->
                        <div style="display: flex; align-items: center; gap: 14px; justify-content: center;">
                            <div style="background-color: #dbeafe; width: 44px; height: 44px; border-radius: 8px; display: flex; align-items: center; justify-content: center; flex-shrink: 0;">
                                <svg viewBox="0 0 24 24" fill="#2563eb" style="width: 24px; height: 24px;">
                                    <path d="M19 4h-1V2h-2v2H8V2H6v2H5c-1.11 0-1.99.9-1.99 2L3 20c0 1.1.89 2 2 2h14c1.1 0 2-.9 2-2V6c0-1.1-.9-2-2-2zm0 16H5V9h14v11zM7 11h2v2H7zm4 0h2v2h-2zm4 0h2v2h-2zm-8 4h2v2H7zm4 0h2v2h-2zm4 0h2v2h-2z"/>
                                </svg>
                            </div>
                            <div style="display: flex; flex-direction: column; text-align: left;">
                                <span style="font-size: 0.78rem; color: #64748b; font-weight: 600; text-transform: uppercase; letter-spacing: 0.05em;">Tanggal</span>
                                <span style="font-size: 1rem; color: #1e293b; font-weight: 800; white-space: nowrap;"><?php echo formatTanggalIndo($activeTanggal); ?></span>
                            </div>
                        </div>

                        <!-- Divider Line -->
                        <div style="width: 1px; height: 40px; background-color: #bfdbfe;"></div>

                        <!-- Right Block: Waktu -->
                        <div style="display: flex; align-items: center; gap: 14px; justify-content: center;">
                            <div style="background-color: #dbeafe; width: 44px; height: 44px; border-radius: 8px; display: flex; align-items: center; justify-content: center; flex-shrink: 0;">
                                <svg viewBox="0 0 24 24" fill="#2563eb" style="width: 24px; height: 24px;">
                                    <path d="M11.99 2C6.47 2 2 6.48 2 12s4.47 10 9.99 10C17.52 22 22 17.52 22 12S17.52 2 11.99 2zM12 20c-4.42 0-8-3.58-8-8s3.58-8 8-8 8 3.58 8 8-3.58 8-8 8zm.5-13H11v6l5.25 3.15.75-1.23-4.5-2.67z"/>
                                </svg>
                            </div>
                            <div style="display: flex; flex-direction: column; text-align: left;">
                                <span style="font-size: 0.78rem; color: #64748b; font-weight: 600; text-transform: uppercase; letter-spacing: 0.05em;">Waktu (WIB)</span>
                                <span style="font-size: 1rem; color: #1e293b; font-weight: 800; white-space: nowrap;"><?php echo $waktuLabel; ?></span>
                            </div>
                        </div>
                    </div>
                <?php else: ?>
                    <div style="background-color: #fef2f2; border: 1px solid #fecaca; border-radius: 10px; padding: 14px 20px; margin-bottom: 24px; text-align: center; color: #dc2626; font-weight: 600;">
                        Belum ada data hotspot yang dipublikasikan.
                    </div>
                <?php endif; ?>

                <div id="hotspot-map" class="hsp-map" aria-label="Peta Hotspot" style="flex-grow: 1; min-height: 450px; height: 100%;"></div>

                <div class="hsp-legend">
                    <span class="hsp-legend-item"><span class="hsp-dot" style="background:#22c55e"></span> Rendah</span>
                    <span class="hsp-legend-item"><span class="hsp-dot" style="background:#eab308"></span> Sedang</span>
                    <span class="hsp-legend-item"><span class="hsp-dot" style="background:#ef4444"></span> Tinggi</span>
                </div>
            </div>

            <!-- Bottom Panel: FFMC Image -->
            <div class="hsp-card" style="display: flex; flex-direction: column; padding: 24px;">
                <div style="display: flex; flex-direction: column; align-items: center; justify-content: center; margin-bottom: 20px;">
                    <div style="background-color: #fef2f2; width: 48px; height: 48px; border-radius: 50%; display: flex; align-items: center; justify-content: center; margin-bottom: 10px; border: 1px solid #fecaca; box-shadow: 0 2px 8px rgba(239, 68, 68, 0.15);">
                        <svg viewBox="0 0 24 24" fill="#ef4444" style="width: 26px; height: 26px;">
                            <path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm1 15h-2v-2h2v2zm0-4h-2V7h2v6z"/>
                        </svg>
                    </div>
                    <h3 style="margin: 0; text-align: center; color: #1f3f67; font-size: 1.4rem; font-weight: 800; letter-spacing: -0.01em; text-transform: none;">Tingkat Kemudahan Terbakar</h3>
                </div>
                <p class="hsp-active-label" style="text-align: center; margin-top: -10px; margin-bottom: 4px;">Berlaku untuk: <strong><?php echo getIndonesianDate(); ?></strong></p>

                <div class="hsp-image-container">
                    <img src="https://web-meteo.bmkg.go.id//media/data/bmkg/fdrs/06_jambi_ffmc_00.png" alt="Fine Fuel Moisture Code (FFMC)">
                </div>
            </div>
        </div>
    </div>
</section>

<script>
window.HOTSPOT_MAP = {
    points: <?php echo json_encode($mapPoints, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>,
    center: [-1.61, 103.61],
    zoom: 8
};
</script>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
<script src="<?php echo BASE_PATH; ?>/assets/js/hotspot.js?v=<?php echo (int) @filemtime(__DIR__ . '/../../public/assets/js/hotspot.js'); ?>"></script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>

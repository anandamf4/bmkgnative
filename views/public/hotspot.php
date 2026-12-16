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

$isValidDate = static function (string $date): bool {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        return false;
    }
    $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    return $parsed instanceof DateTimeImmutable && $parsed->format('Y-m-d') === $date;
};

$latestAvailableDate = date('Y-m-d');
$latestJam = 'pagi';
$latestDateResult = $koneksi->query(
    "SELECT tanggal, jam
     FROM hotspot_dataset
     WHERE status IN ('publish', 'arsip') AND tanggal IS NOT NULL
     ORDER BY (status = 'publish') DESC, updated_at DESC, id DESC
     LIMIT 1"
);
if ($latestDateResult instanceof mysqli_result) {
    $latestDateRow = $latestDateResult->fetch_assoc();
    $latestDateValue = (string) ($latestDateRow['tanggal'] ?? '');
    if ($isValidDate($latestDateValue)) {
        $latestJam = (string) ($latestDateRow['jam'] ?? 'pagi');
        if (!in_array($latestJam, ['pagi', 'sore'], true)) {
            $latestJam = 'pagi';
        }
        if ($latestJam === 'pagi') {
            $latestDateValue = (new DateTimeImmutable($latestDateValue))->modify('-1 day')->format('Y-m-d');
        }
        $latestAvailableDate = $latestDateValue;
    }
    $latestDateResult->free();
}

if (isset($_GET['jam']) && !in_array($_GET['jam'], ['pagi', 'sore'], true)) {
    http_response_code(400);
    exit('Parameter tidak valid.');
}
$startInput = $_GET['tanggal_mulai'] ?? $latestAvailableDate;
$endInput = $_GET['tanggal_selesai'] ?? $latestAvailableDate;
$jamInput = $_GET['jam'] ?? $latestJam;
$jam = is_string($jamInput) && in_array($jamInput, ['pagi', 'sore'], true) ? $jamInput : $latestJam;
$startDate = is_string($startInput) ? trim($startInput) : '';
$endDate = is_string($endInput) ? trim($endInput) : '';
$formStartDate = $isValidDate($startDate) ? $startDate : $latestAvailableDate;
$formEndDate = $isValidDate($endDate) ? $endDate : $latestAvailableDate;
$filterError = '';
$mapPoints = [];
$selectedDatasetIds = [];

if (!$isValidDate($startDate) || !$isValidDate($endDate)) {
    $filterError = 'Silakan pilih tanggal yang valid.';
    if (isset($_GET['tanggal_mulai']) || isset($_GET['tanggal_selesai'])) {
        http_response_code(400);
    }
} elseif ($startDate > $endDate) {
    $filterError = 'Tanggal awal tidak boleh melewati tanggal akhir.';
    http_response_code(400);
} else {
    $queryStartDate = $jam === 'pagi'
        ? (new DateTimeImmutable($startDate))->modify('+1 day')->format('Y-m-d')
        : $startDate;
    $queryEndDate = $jam === 'pagi'
        ? (new DateTimeImmutable($endDate))->modify('+1 day')->format('Y-m-d')
        : $endDate;
    $stmtPoints = $koneksi->prepare(
        "SELECT d.id AS dataset_id, d.tanggal AS tanggal_dataset, d.jam AS jam_dataset,
                p.bujur, p.lintang, p.tingkat_kepercayaan, p.kabupaten_kota,
                p.kecamatan, p.keterangan
         FROM hotspot_dataset d
         INNER JOIN hotspot_point p ON p.dataset_id = d.id
         WHERE d.status IN ('publish', 'arsip')
           AND d.tanggal BETWEEN ? AND ?
           AND d.jam = ?
         ORDER BY d.tanggal ASC, d.jam ASC, d.id ASC, p.point_no ASC, p.id ASC"
    );
    if ($stmtPoints) {
        $stmtPoints->bind_param('sss', $queryStartDate, $queryEndDate, $jam);
        $stmtPoints->execute();
        $pointsResult = $stmtPoints->get_result();
        if ($pointsResult instanceof mysqli_result) {
            while ($point = $pointsResult->fetch_assoc()) {
                $datasetId = (int) ($point['dataset_id'] ?? 0);
                $selectedDatasetIds[$datasetId] = true;
                $tingkat = normalizeTingkatKepercayaan((string) ($point['tingkat_kepercayaan'] ?? 'SEDANG'));
                $jamDataset = (string) ($point['jam_dataset'] ?? '');
                $tanggalDataset = (string) ($point['tanggal_dataset'] ?? '');
                if ($jamDataset === 'pagi' && $isValidDate($tanggalDataset)) {
                    $tanggalDataset = (new DateTimeImmutable($tanggalDataset))->modify('-1 day')->format('Y-m-d');
                }
                $mapPoints[] = [
                    'bujur' => (float) ($point['bujur'] ?? 0),
                    'lintang' => (float) ($point['lintang'] ?? 0),
                    'tingkat' => $tingkat,
                    'color' => tingkatKepercayaanColor($tingkat),
                    'kabupaten' => (string) ($point['kabupaten_kota'] ?? ''),
                    'kecamatan' => (string) ($point['kecamatan'] ?? ''),
                    'keterangan' => (string) ($point['keterangan'] ?? ''),
                    'tanggal' => formatTanggalIndo($tanggalDataset),
                    'waktu' => $jamDataset === 'pagi' ? '00:00 - 23:59 WIB' : '00:00 - 16:00 WIB',
                ];
            }
            $pointsResult->free();
        }
        $stmtPoints->close();
    }
}

$hasMapData = count($mapPoints) > 0;
$selectedDatasetCount = count($selectedDatasetIds);

include __DIR__ . '/../../includes/header.php';
?>

<link rel="stylesheet" href="<?php echo BASE_PATH; ?>/assets/lib/leaflet/leaflet.css">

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
        <form class="hsp-date-filter" method="get" action="<?php echo BASE_PATH; ?>/hotspot">
            <div class="hsp-date-filter-head">
                <h3>Pilih Periode Tanggal</h3>
            </div>
            <div class="hsp-date-filter-fields">
                <label>
                    <span>Dari Tanggal:</span>
                    <input type="date" name="tanggal_mulai" value="<?php echo htmlspecialchars($formStartDate, ENT_QUOTES, 'UTF-8'); ?>" max="<?php echo htmlspecialchars($formEndDate, ENT_QUOTES, 'UTF-8'); ?>" required>
                </label>
                <label>
                    <span>Sampai Tanggal:</span>
                    <input type="date" name="tanggal_selesai" value="<?php echo htmlspecialchars($formEndDate, ENT_QUOTES, 'UTF-8'); ?>" min="<?php echo htmlspecialchars($formStartDate, ENT_QUOTES, 'UTF-8'); ?>" required>
                </label>
                <label>
                    <span>Rentang Waktu Data:</span>
                    <select name="jam">
                        <option value="sore" <?php echo $jam === 'sore' ? 'selected' : ''; ?>>00:00 - 16:00 WIB</option>
                        <option value="pagi" <?php echo $jam === 'pagi' ? 'selected' : ''; ?>>00:00 - 23:59 WIB</option>
                    </select>
                </label>
                <button type="submit">Filter Data</button>
            </div>
        </form>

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

                <?php if ($hasMapData): ?>
                    <div class="hsp-result-summary">
                        <strong><?php echo number_format(count($mapPoints), 0, ',', '.'); ?> titik hotspot</strong>
                        dari <?php echo number_format($selectedDatasetCount, 0, ',', '.'); ?> dataset
                        <span>
                            <?php echo htmlspecialchars(formatTanggalIndo($startDate), ENT_QUOTES, 'UTF-8'); ?> – <?php echo htmlspecialchars(formatTanggalIndo($endDate), ENT_QUOTES, 'UTF-8'); ?>
                            · <?php echo $jam === 'pagi' ? '00:00 - 23:59 WIB' : '00:00 - 16:00 WIB'; ?>
                        </span>
                    </div>
                    <div id="hotspot-map" class="hsp-map" aria-label="Peta Hotspot" style="flex-grow: 1; min-height: 450px; height: 100%;"></div>
                    <div class="hsp-legend">
                        <span class="hsp-legend-item"><span class="hsp-dot" style="background:#22c55e"></span> Rendah</span>
                        <span class="hsp-legend-item"><span class="hsp-dot" style="background:#eab308"></span> Sedang</span>
                        <span class="hsp-legend-item"><span class="hsp-dot" style="background:#ef4444"></span> Tinggi</span>
                    </div>
                <?php else: ?>
                    <div class="hsp-empty-state" role="status">
                        <?php if ($filterError !== ''): ?>
                            <?php echo htmlspecialchars($filterError, ENT_QUOTES, 'UTF-8'); ?>
                        <?php else: ?>
                            Data tidak tersedia pada rentang tanggal yang dipilih.
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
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
                    <img src="https://dataweb.bmkg.go.id/cuaca/spartan/06_jambi_ffmc_00.png" alt="Fine Fuel Moisture Code (FFMC)">
                </div>
            </div>
        </div>
    </div>
</section>

<script>
window.HOTSPOT_MAP = {
    points: <?php echo json_encode($mapPoints, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>,
    center: [-1.61, 103.61],
    zoom: 8
};
</script>
<script src="<?php echo BASE_PATH; ?>/assets/lib/leaflet/leaflet.js"></script>
<script src="<?php echo BASE_PATH; ?>/assets/js/hotspot.js?v=<?php echo (int) @filemtime(__DIR__ . '/../../public/assets/js/hotspot.js'); ?>"></script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>

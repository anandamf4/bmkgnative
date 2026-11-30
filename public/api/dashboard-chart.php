<?php
/**
 * API Endpoint: Dashboard Chart Data
 * Route: /api/dashboard-chart
 *
 * Keamanan:
 * 1. Cek session login — tolak jika tidak login
 * 2. Whitelist filter 'range' sebelum dipakai di query
 * 3. Semua query menggunakan prepared statement
 * 4. Return JSON
 */

require_once __DIR__ . '/../../includes/runtime-errors.php';
require_once __DIR__ . '/../../includes/request-validation.php';
require_once __DIR__ . '/../../includes/session.php';

require_once __DIR__ . '/../../config/koneksi.php';

// 1. Cek autentikasi & role
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

$role = $_SESSION['role'] ?? 'tu';
$canViewBeritaChart   = in_array($role, ['admin', 'publikasi'], true);
$canViewKegiatanChart = in_array($role, ['admin', 'publikasi'], true);

if (!$canViewBeritaChart && !$canViewKegiatanChart) {
    http_response_code(403);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => 'Forbidden: Role ini tidak memiliki akses ke data grafik.']);
    exit;
}

// 2. Whitelist & validasi parameter range
$allowedRanges = ['today', '7days', '1month', '3months', '1year'];
$range = queryStringParam('range', '7days', 16);
if ($range === null) {
    http_response_code(400);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => 'Invalid range parameter']);
    exit;
}
if (!in_array($range, $allowedRanges, true)) {
    http_response_code(400);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => 'Invalid range parameter']);
    exit;
}

// 3. Hitung tanggal mulai dan format label berdasarkan range
$today = new DateTimeImmutable('today', new DateTimeZone('Asia/Jakarta'));

switch ($range) {
    case 'today':
        $startDate    = $today->format('Y-m-d');
        $groupFormat  = '%H:00'; // per jam
        $labelFormat  = 'H:00';
        $intervalType = 'hour';
        break;
    case '7days':
        $startDate    = $today->sub(new DateInterval('P6D'))->format('Y-m-d');
        $groupFormat  = '%Y-%m-%d';
        $labelFormat  = 'd/m';
        $intervalType = 'day';
        break;
    case '1month':
        $startDate    = $today->sub(new DateInterval('P29D'))->format('Y-m-d');
        $groupFormat  = '%Y-%m-%d';
        $labelFormat  = 'd/m';
        $intervalType = 'day';
        break;
    case '3months':
        $startDate    = $today->sub(new DateInterval('P89D'))->format('Y-m-d');
        $groupFormat  = '%Y-%V'; // per minggu
        $labelFormat  = 'W';
        $intervalType = 'week';
        break;
    case '1year':
        $startDate    = $today->sub(new DateInterval('P364D'))->format('Y-m-d');
        $groupFormat  = '%Y-%m';
        $labelFormat  = 'm/Y';
        $intervalType = 'month';
        break;
    default:
        $startDate   = $today->sub(new DateInterval('P6D'))->format('Y-m-d');
        $groupFormat = '%Y-%m-%d';
        $intervalType = 'day';
}

$endDate = $today->format('Y-m-d');

/**
 * Ambil data chart dari suatu tabel dengan kolom tanggal.
 */
function fetchChartData(
    mysqli $db,
    string $source,
    string $startDate,
    string $endDate,
    string $intervalType
): array {
    $sources = [
        'berita' => ['table' => 'berita', 'date_column' => 'tanggal_upload'],
        'kegiatan' => ['table' => 'kegiatan_terkini', 'date_column' => 'tanggal_upload'],
    ];
    $formats = [
        'hour' => '%H:00',
        'day' => '%Y-%m-%d',
        'week' => '%Y-%V',
        'month' => '%Y-%m',
    ];

    if (!isset($sources[$source], $formats[$intervalType])) {
        return [];
    }

    $table = $sources[$source]['table'];
    $dateCol = $sources[$source]['date_column'];
    $groupFormat = $formats[$intervalType];
    if ($intervalType === 'hour') {
        $selectExpr = "DATE_FORMAT(`$dateCol`, '$groupFormat') AS period";
        $whereExpr  = "DATE(`$dateCol`) = ?";
        $params     = [$startDate]; // startDate = hari ini
        $types      = 's';
    } else {
        $selectExpr = "DATE_FORMAT(`$dateCol`, '$groupFormat') AS period";
        $whereExpr  = "DATE(`$dateCol`) BETWEEN ? AND ?";
        $params     = [$startDate, $endDate];
        $types      = 'ss';
    }

    $sql  = "SELECT $selectExpr, COUNT(*) AS total
             FROM `$table`
             WHERE $whereExpr
             GROUP BY period
             ORDER BY period ASC";

    $stmt = $db->prepare($sql);
    if (!$stmt) {
        return [];
    }

    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $res = $stmt->get_result();
    $stmt->close();

    $data = [];
    if ($res instanceof mysqli_result) {
        while ($row = $res->fetch_assoc()) {
            $data[(string) $row['period']] = (int) $row['total'];
        }
        $res->free();
    }
    return $data;
}

/**
 * Buat array label periode yang lengkap (termasuk yang 0).
 */
function buildLabels(string $startDate, string $endDate, string $intervalType): array
{
    $labels = [];
    $start  = new DateTime($startDate, new DateTimeZone('Asia/Jakarta'));
    $end    = new DateTime($endDate,   new DateTimeZone('Asia/Jakarta'));

    switch ($intervalType) {
        case 'hour':
            for ($h = 0; $h <= 23; $h++) {
                $labels[] = sprintf('%02d:00', $h);
            }
            break;
        case 'day':
            $cur = clone $start;
            while ($cur <= $end) {
                $labels[] = $cur->format('Y-m-d');
                $cur->modify('+1 day');
            }
            break;
        case 'week':
            $cur = clone $start;
            while ($cur <= $end) {
                $labels[] = $cur->format('Y-W');
                $cur->modify('+1 week');
            }
            break;
        case 'month':
            $cur = clone $start;
            $cur->setDate((int) $cur->format('Y'), (int) $cur->format('n'), 1);
            while ($cur <= $end) {
                $labels[] = $cur->format('Y-m');
                $cur->modify('+1 month');
            }
            break;
    }
    return $labels;
}

/**
 * Format label untuk tampilan (lebih pendek).
 */
function formatLabel(string $period, string $intervalType): string
{
    switch ($intervalType) {
        case 'hour':
            return $period; // sudah "HH:00"
        case 'day':
            $dt = DateTime::createFromFormat('Y-m-d', $period);
            return $dt ? $dt->format('d/m') : $period;
        case 'week':
            return 'Mg ' . substr($period, 5);
        case 'month':
            $dt = DateTime::createFromFormat('Y-m', $period);
            return $dt ? $dt->format('m/Y') : $period;
    }
    return $period;
}

// Ambil data dari DB (hanya jika role berhak melihat grafik tersebut)
$beritaRaw   = $canViewBeritaChart   ? fetchChartData($koneksi, 'berita', $startDate, $endDate, $intervalType) : [];
$kegiatanRaw = $canViewKegiatanChart ? fetchChartData($koneksi, 'kegiatan', $startDate, $endDate, $intervalType) : [];

// Bangun label lengkap
$allPeriods   = buildLabels($startDate, $endDate, $intervalType);

$labels         = [];
$beritaValues   = [];
$kegiatanValues = [];

foreach ($allPeriods as $period) {
    $labels[]         = formatLabel($period, $intervalType);
    $beritaValues[]   = $beritaRaw[$period]   ?? 0;
    $kegiatanValues[] = $kegiatanRaw[$period] ?? 0;
}

header('Content-Type: application/json; charset=utf-8');
echo json_encode([
    'labels'   => $labels,
    'berita'   => $beritaValues,
    'kegiatan' => $kegiatanValues,
], JSON_UNESCAPED_UNICODE);
exit;

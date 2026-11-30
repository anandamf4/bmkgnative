<?php

require_once __DIR__ . '/../../includes/runtime-errors.php';

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');

date_default_timezone_set('Asia/Jakarta');

/*
|--------------------------------------------------------------------------
| BMKG GEMPABUMI TERBARU
| Sumber: https://data.bmkg.go.id/gempabumi/
|--------------------------------------------------------------------------
*/

$BMKG_URL = 'https://api.bmkg.go.id/gempabumi-terkini';
$SHAKMAP_BASE = 'https://static.bmkg.go.id/';
$BMKG_API_KEY = trim(getenv('BMKG_API_KEY') ?: ($_SERVER['BMKG_API_KEY'] ?? ''));

$CACHE_DIR = __DIR__ . '/../cache/gempa/';
$CACHE_FILE = $CACHE_DIR . 'autogempa-api-v2.json';
$CACHE_EXPIRED = 300;

if (!is_dir($CACHE_DIR)) {
    mkdir($CACHE_DIR, 0777, true);
}

function responseJson(
    bool $status,
    string $message,
    array|null $data = null,
    int $httpCode = 200
): void {
    http_response_code($httpCode);

    echo json_encode([
        'status'    => $status,
        'message'   => $message,
        'timestamp' => date('Y-m-d H:i:s'),
        'data'      => $data
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

    exit;
}

function getCache(string $cacheFile, int $expired): array|false
{
    if (!file_exists($cacheFile)) {
        return false;
    }

    if (time() - filemtime($cacheFile) > $expired) {
        return false;
    }

    $content = file_get_contents($cacheFile);
    if (!$content) {
        return false;
    }

    $json = json_decode($content, true);
    return is_array($json) ? $json : false;
}

function saveCache(string $cacheFile, array $data): void
{
    file_put_contents(
        $cacheFile,
        json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
    );
}

function requestBMKG(string $url, string $apiKey): array
{
    $curl = curl_init();

    curl_setopt_array($curl, [
        CURLOPT_URL            => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 30,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_HTTPHEADER     => [
            'Accept: application/json',
            'X-API-KEY: ' . $apiKey
        ]
    ]);

    $response = curl_exec($curl);
    $httpCode = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
    $error    = curl_error($curl);

    curl_close($curl);

    return [
        'response'  => $response,
        'http_code' => $httpCode,
        'error'     => $error
    ];
}

function normalizeGempa(array $raw, string $shakemapBase): array|null
{
    $gempa = $raw['info'] ?? null;

    if (!is_array($gempa)) {
        return null;
    }

    $shakemapFile = trim((string) ($gempa['shakemap'] ?? ''));

    return [
        'tanggal'       => (string) ($gempa['date'] ?? ''),
        'jam'           => (string) ($gempa['time'] ?? ''),
        'datetime'      => (string) ($raw['sent'] ?? ''),
        'coordinates'   => (string) ($gempa['point']['coordinates'] ?? ''),
        'lintang'       => (string) ($gempa['latitude'] ?? ''),
        'bujur'         => (string) ($gempa['longitude'] ?? ''),
        'magnitude'     => (string) ($gempa['magnitude'] ?? ''),
        'kedalaman'     => (string) ($gempa['depth'] ?? ''),
        'wilayah'       => (string) ($gempa['area'] ?? ''),
        'potensi'       => (string) ($gempa['potential'] ?? ''),
        'dirasakan'     => (string) ($gempa['felt'] ?? ''),
        'shakemap_file' => $shakemapFile,
        'shakemap_url'  => $shakemapFile !== ''
            ? $shakemapBase . $shakemapFile
            : null,
        'sumber'        => 'BMKG (Badan Meteorologi, Klimatologi, dan Geofisika)'
    ];
}

$cached = getCache($CACHE_FILE, $CACHE_EXPIRED);

if ($cached !== false) {
    responseJson(true, 'Berhasil mengambil data dari cache.', [
        'source' => 'CACHE',
        'gempa'  => $cached
    ]);
}

if ($BMKG_API_KEY === '') {
    responseJson(false, 'API key BMKG belum dikonfigurasi.', null, 500);
}

$request = requestBMKG($BMKG_URL, $BMKG_API_KEY);

if ($request['error'] !== '') {
    responseJson(false, 'Gagal koneksi ke server BMKG.', [
        'source' => 'BMKG'
    ], 500);
}

if ($request['http_code'] !== 200 || !$request['response']) {
    responseJson(false, 'Server BMKG merespons error.', [
        'http_code' => $request['http_code']
    ], 502);
}

$raw = json_decode($request['response'], true);

if (!is_array($raw)) {
    responseJson(false, 'Format data BMKG tidak valid.', null, 502);
}

$gempa = normalizeGempa($raw, $SHAKMAP_BASE);

if ($gempa === null) {
    responseJson(false, 'Data gempabumi tidak ditemukan.', null, 404);
}

saveCache($CACHE_FILE, $gempa);

responseJson(true, 'Berhasil mengambil data gempabumi terbaru.', [
    'source' => 'BMKG',
    'gempa'  => $gempa
]);

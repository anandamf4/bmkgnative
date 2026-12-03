<?php

require_once __DIR__ . '/../../includes/runtime-errors.php';
require_once __DIR__ . '/../../includes/request-validation.php';

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');

date_default_timezone_set('Asia/Jakarta');

$allowedFiles = [
    'pm25_jm3.xml',
    'pm25_jm4.xml'
];

$file = queryStringParam('file', 'pm25_jm3.xml', 32);
if ($file === null) {
    responseJson(false, 'Parameter file tidak valid.', null, 400);
}
if (!in_array($file, $allowedFiles, true)) {
    responseJson(false, 'Parameter file tidak valid.', null, 400);
}

$BMKG_PM25_SOURCE_FILE = preg_replace('/\.xml$/', '.json', $file);
$BMKG_PM25_URL = 'https://api.bmkg.go.id/pm25/' . $BMKG_PM25_SOURCE_FILE;
$PM25_API_KEY = trim(getenv('BMKG_PM25_API_KEY') ?: ($_SERVER['BMKG_PM25_API_KEY'] ?? ''));

$CACHE_DIR = __DIR__ . '/../cache/pm25/';
$CACHE_FILE = $CACHE_DIR . str_replace(['.', '/'], ['_', '_'], $file) . '.json';
$CACHE_EXPIRED = 600;

if (!is_dir($CACHE_DIR)) {
    mkdir($CACHE_DIR, 0777, true);
}

function responseJson(bool $status, string $message, array|null $data = null, int $httpCode = 200): void
{
    http_response_code($httpCode);
    echo json_encode([
        'status'    => $status,
        'message'   => $message,
        'timestamp' => date('Y-m-d H:i:s'),
        'data'      => $data
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    exit;
}

function getCache(string $cacheFile, int $expired, bool $allowExpired = false): array|false
{
    if (!file_exists($cacheFile)) {
        return false;
    }

    $age = time() - filemtime($cacheFile);
    if (!$allowExpired && $age > $expired) {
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
        json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE),
        LOCK_EX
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
    $httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
    $error    = curl_error($curl);

    curl_close($curl);

    return [
        'response'  => $response,
        'http_code' => $httpCode,
        'error'     => $error
    ];
}

$cached = getCache($CACHE_FILE, $CACHE_EXPIRED);
if ($cached !== false) {
    responseJson(true, 'Berhasil mengambil data kualitas udara dari cache.', [
        'source' => 'CACHE',
        'pm25'   => $cached
    ]);
}

$staleCache = getCache($CACHE_FILE, $CACHE_EXPIRED, true);
if ($PM25_API_KEY === '' && $staleCache !== false) {
    responseJson(true, 'API key BMKG tidak tersedia. Menggunakan data cache terakhir.', [
        'source' => 'CACHE_STALE',
        'pm25'   => $staleCache
    ]);
}

if ($PM25_API_KEY === '') {
    responseJson(
        false,
        'API key BMKG untuk kualitas udara belum dikonfigurasi. Set environment variable BMKG_PM25_API_KEY.',
        null,
        500
    );
}

$request = requestBMKG($BMKG_PM25_URL, $PM25_API_KEY);
if ($request['error'] !== '') {
    if ($staleCache !== false) {
        responseJson(true, 'Gagal koneksi ke server BMKG. Menggunakan data cache terakhir.', [
            'source' => 'CACHE_STALE',
            'pm25'   => $staleCache
        ]);
    }

    responseJson(false, 'Gagal koneksi ke server BMKG.', [
        'source' => 'BMKG'
    ], 500);
}

if ($request['http_code'] !== 200 || !$request['response']) {
    if ($staleCache !== false) {
        responseJson(true, 'Server BMKG merespons error. Menggunakan data cache terakhir.', [
            'source' => 'CACHE_STALE',
            'pm25'   => $staleCache,
            'http_code' => $request['http_code']
        ]);
    }

    responseJson(false, 'Server BMKG merespons error.', [
        'http_code' => $request['http_code']
    ], 502);
}

$raw = json_decode($request['response'], true);
if (!is_array($raw)) {
    if ($staleCache !== false) {
        responseJson(true, 'Format data BMKG tidak valid. Menggunakan data cache terakhir.', [
            'source' => 'CACHE_STALE',
            'pm25'   => $staleCache
        ]);
    }

    responseJson(false, 'Format data BMKG tidak valid.', null, 502);
}

saveCache($CACHE_FILE, $raw);
responseJson(true, 'Berhasil mengambil data kualitas udara.', [
    'source' => 'BMKG',
    'pm25'   => $raw
]);

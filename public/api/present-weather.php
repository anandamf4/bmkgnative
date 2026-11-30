<?php

require_once __DIR__ . '/../../includes/runtime-errors.php';
require_once __DIR__ . '/../../includes/request-validation.php';

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');

date_default_timezone_set('Asia/Jakarta');

$adm4 = queryStringParam('adm4', '', 24);

if ($adm4 === null || !isJambiAdministrativeCode($adm4, 4)) {
    http_response_code(400);
    echo json_encode([
        'status' => false,
        'message' => 'Parameter adm4 diperlukan.',
        'data' => null,
        'timestamp' => date('Y-m-d H:i:s')
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    exit;
}

/*
|--------------------------------------------------------------------------
| PENTING — KEAMANAN API KEY
| Jangan hardcode API key langsung di kode. Selalu set melalui environment
| variable BMKG_API_KEY di server (misal lewat file .env, konfigurasi
| Apache/Nginx, atau panel hosting Anda).
|--------------------------------------------------------------------------
*/

$BMKG_API_KEY = trim(getenv('BMKG_API_KEY') ?: ($_SERVER['BMKG_API_KEY'] ?? ''));

/*
|--------------------------------------------------------------------------
| ENDPOINT RESMI BMKG
| https://api.bmkg.go.id/present-weather?adm4={adm4}
|--------------------------------------------------------------------------
*/

$BMKG_PW_URL = 'https://api.bmkg.go.id/present-weather?adm4=' . rawurlencode($adm4);

/*
|--------------------------------------------------------------------------
| CACHE GABUNGAN — SATU FILE UNTUK SEMUA ADM4
|
| Struktur file present-weather-cache.json:
| {
|     "15.71.01.1001": { "data": {...}, "cached_at": 1784438173 },
|     "16.11.03.2002": { "data": {...}, "cached_at": 1784438200 },
|     ...
| }
|
| Setiap adm4 disimpan sebagai key terpisah di dalam SATU file,
| bukan file per-adm4 seperti sebelumnya.
|--------------------------------------------------------------------------
*/

$CACHE_DIR  = __DIR__ . '/../cache/present-weather/';
$CACHE_FILE = $CACHE_DIR . 'present-weather-cache.json';
$CACHE_EXPIRED = 60; // 1 menit — data present weather berubah cepat

if (!is_dir($CACHE_DIR)) {
    mkdir($CACHE_DIR, 0777, true);
}

function responseJson(bool $ok, string $message, $data = null, int $code = 200): void
{
    http_response_code($code);
    echo json_encode([
        'status'    => $ok,
        'data'      => $data,
        'message'   => $message,
        'timestamp' => date('Y-m-d H:i:s')
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    exit;
}

/*
|--------------------------------------------------------------------------
| BACA SELURUH ISI FILE CACHE GABUNGAN
| Mengembalikan array kosong jika file belum ada / rusak.
|--------------------------------------------------------------------------
*/

function loadCacheFile(string $file): array
{
    if (!file_exists($file)) {
        return [];
    }

    $contents = file_get_contents($file);
    if (!$contents) {
        return [];
    }

    $json = json_decode($contents, true);
    return is_array($json) ? $json : [];
}

/*
|--------------------------------------------------------------------------
| SIMPAN SELURUH ISI FILE CACHE GABUNGAN
| Menggunakan LOCK_EX supaya aman dari race condition saat banyak
| request bersamaan menulis ke file yang sama.
|--------------------------------------------------------------------------
*/

function saveCacheFile(string $file, array $allCache): void
{
    file_put_contents(
        $file,
        json_encode($allCache, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE),
        LOCK_EX
    );
}

// Baca seluruh cache gabungan
$allCache = loadCacheFile($CACHE_FILE);
$staleEntry = $allCache[$adm4] ?? null;

// Cek apakah adm4 yang diminta sudah ada di cache dan belum expired
if (isset($allCache[$adm4])) {

    $entry     = $allCache[$adm4];
    $cachedAt  = $entry['cached_at'] ?? 0;
    $isExpired = (time() - $cachedAt) > $CACHE_EXPIRED;

    if (!$isExpired && isset($entry['data'])) {
        responseJson(true, 'Berhasil mengambil data present weather dari cache.', [
            'source'          => 'CACHE',
            'present_weather' => $entry['data']
        ]);
    }

}

if ($BMKG_API_KEY === '' && is_array($staleEntry) && isset($staleEntry['data'])) {
    responseJson(true, 'API key BMKG tidak tersedia. Menggunakan data cache terakhir.', [
        'source'          => 'CACHE_STALE',
        'present_weather' => $staleEntry['data']
    ]);
}

if ($BMKG_API_KEY === '') {
    http_response_code(500);
    echo json_encode([
        'status' => false,
        'message' => 'API key BMKG belum dikonfigurasi. Set environment variable BMKG_API_KEY.',
        'data' => null,
        'timestamp' => date('Y-m-d H:i:s')
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    exit;
}

/*
|--------------------------------------------------------------------------
| CACHE TIDAK ADA / EXPIRED -> FETCH LANGSUNG KE BMKG
|--------------------------------------------------------------------------
*/

$curl = curl_init();
curl_setopt_array($curl, [
    CURLOPT_URL            => $BMKG_PW_URL,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT        => 30,
    CURLOPT_CONNECTTIMEOUT => 10,
    CURLOPT_FOLLOWLOCATION => false,
    CURLOPT_SSL_VERIFYPEER => true,
    CURLOPT_SSL_VERIFYHOST => 2,
    CURLOPT_HTTPHEADER     => [
        'Accept: application/json',
        'X-API-KEY: ' . $BMKG_API_KEY
    ]
]);

$response = curl_exec($curl);
$httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
$error    = curl_error($curl);
curl_close($curl);

if ($error !== '') {
    if (is_array($staleEntry) && isset($staleEntry['data'])) {
        responseJson(true, 'Gagal koneksi ke server BMKG. Menggunakan data cache terakhir.', [
            'source'          => 'CACHE_STALE',
            'present_weather' => $staleEntry['data']
        ]);
    }

    responseJson(false, 'Gagal koneksi ke server BMKG.', null, 502);
}

if ($httpCode !== 200 || !$response) {
    if (is_array($staleEntry) && isset($staleEntry['data'])) {
        responseJson(true, 'Server BMKG merespons error. Menggunakan data cache terakhir.', [
            'source'          => 'CACHE_STALE',
            'present_weather' => $staleEntry['data'],
            'http_code'       => $httpCode
        ]);
    }

    responseJson(false, 'Server BMKG merespons error.', [
        'http_code' => $httpCode
    ], 502);
}

$raw = json_decode($response, true);
if (!is_array($raw)) {
    if (is_array($staleEntry) && isset($staleEntry['data'])) {
        responseJson(true, 'Format respons BMKG tidak valid. Menggunakan data cache terakhir.', [
            'source'          => 'CACHE_STALE',
            'present_weather' => $staleEntry['data']
        ]);
    }

    responseJson(false, 'Format respons BMKG tidak valid.', null, 502);
}

/*
|--------------------------------------------------------------------------
| SIMPAN HASIL BARU KE CACHE GABUNGAN
| Update key adm4 ini saja, key adm4 lain di file tetap dipertahankan.
|--------------------------------------------------------------------------
*/

$allCache[$adm4] = [
    'data'      => $raw,
    'cached_at' => time()
];

saveCacheFile($CACHE_FILE, $allCache);

responseJson(true, 'Berhasil mengambil data present weather.', [
    'source'          => 'BMKG',
    'present_weather' => $raw
]);
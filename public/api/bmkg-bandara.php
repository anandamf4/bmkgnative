<?php

require_once __DIR__ . '/../../includes/runtime-errors.php';
require_once __DIR__ . '/../../includes/request-validation.php';

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');

date_default_timezone_set('Asia/Jakarta');

/*
|==========================================================================
| BMKG CUACA BANDARA API
| METAR/SPECI, TAF, dan prakiraan cuaca per bandara (ICAO)
|==========================================================================
*/

/*
|--------------------------------------------------------------------------
| KONFIGURASI
|--------------------------------------------------------------------------
*/

$DEFAULT_ICAO = 'WIJJ'; // Sultan Thaha - Jambi

$icao = queryStringParam('icao', $DEFAULT_ICAO, 8);
if ($icao === null) {
    responseJsonBandara(false, 'Kode ICAO tidak valid.', null, 400);
}
$icao = strtoupper(trim($icao));

/*
|--------------------------------------------------------------------------
| VALIDASI FORMAT ICAO (4 huruf)
|--------------------------------------------------------------------------
*/

if (!preg_match('/^[A-Z]{4}$/', $icao)) {

    responseJsonBandara(
        false,
        'Kode ICAO tidak valid. Gunakan 4 huruf, contoh: WIJJ.',
        null,
        400
    );

}

/*
|--------------------------------------------------------------------------
| CACHE
| Data METAR/TAF berubah cepat -> cache singkat, 15 menit
|--------------------------------------------------------------------------
*/

$CACHE_DIR     = __DIR__ . '/../cache/bandara/';
$CACHE_FILE    = $CACHE_DIR . 'bandara-' . strtolower($icao) . '.json';
$CACHE_EXPIRED = 300; // 5 menit

if (!is_dir($CACHE_DIR)) {
    mkdir($CACHE_DIR, 0777, true);
}

/*
|--------------------------------------------------------------------------
| RESPONSE JSON
|--------------------------------------------------------------------------
*/

function responseJsonBandara(
    bool $status,
    string $message,
    array|null $data = null,
    int $httpCode = 200
): void {

    http_response_code($httpCode);

    echo json_encode([

        'status' => $status,

        'message' => $message,

        'timestamp' => date('Y-m-d H:i:s'),

        'data' => $data

    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    exit;
}

/*
|--------------------------------------------------------------------------
| CACHE GET
|--------------------------------------------------------------------------
*/

function getCacheBandara(
    string $cacheFile,
    int $expired
): array|false {

    if (!file_exists($cacheFile)) {
        return false;
    }

    if ((time() - filemtime($cacheFile)) > $expired) {
        return false;
    }

    $content = file_get_contents($cacheFile);

    if (!$content) {
        return false;
    }

    $json = json_decode($content, true);

    return $json ?: false;
}

/*
|--------------------------------------------------------------------------
| CACHE SAVE
|--------------------------------------------------------------------------
*/

function saveCacheBandara(
    string $cacheFile,
    array $data
): void {

    file_put_contents(

        $cacheFile,

        json_encode(
            $data,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        )

    );
}

/*
|--------------------------------------------------------------------------
| CURL REQUEST
|--------------------------------------------------------------------------
*/

function requestBandaraBMKG(
    string $url,
    string $apiKey
): array {

    $curl = curl_init();

    curl_setopt_array($curl, [

        CURLOPT_URL => $url,

        CURLOPT_RETURNTRANSFER => true,

        CURLOPT_TIMEOUT => 30,

        CURLOPT_CONNECTTIMEOUT => 10,

        CURLOPT_FOLLOWLOCATION => false,

        CURLOPT_SSL_VERIFYPEER => true,

        CURLOPT_SSL_VERIFYHOST => 2,

        CURLOPT_HTTPHEADER => [
            'Accept: application/json',
            'X-API-KEY: ' . $apiKey
        ]

    ]);

    $response = curl_exec($curl);

    $httpCode = curl_getinfo(
        $curl,
        CURLINFO_HTTP_CODE
    );

    $error = curl_error($curl);

    curl_close($curl);

    return [

        'response' => $response,

        'http_code' => $httpCode,

        'error' => $error

    ];
}

/*
|--------------------------------------------------------------------------
| CEK CACHE
|--------------------------------------------------------------------------
*/

$cachedData = getCacheBandara($CACHE_FILE, $CACHE_EXPIRED);

if ($cachedData !== false) {

    responseJsonBandara(

        true,

        'Berhasil mengambil data dari cache.',

        [

            'source' => 'CACHE',

            'cache_expired' => $CACHE_EXPIRED,

            'icao' => $icao,

            'result' => $cachedData

        ]

    );

}

/*
|--------------------------------------------------------------------------
| API KEY
| Mengikuti pola bmkg-pm25.php: dari environment variable
|--------------------------------------------------------------------------
*/

$BMKG_BANDARA_URL = 'https://api.bmkg.go.id/cuaca-bandara?icao=' . urlencode($icao);

$BANDARA_API_KEY = trim(getenv('BMKG_API_KEY') ?: ($_SERVER['BMKG_API_KEY'] ?? ''));

if ($BANDARA_API_KEY === '') {

    responseJsonBandara(

        false,

        'API key BMKG untuk cuaca bandara belum dikonfigurasi. Set environment variable BMKG_API_KEY.',

        null,

        500

    );

}

/*
|--------------------------------------------------------------------------
| REQUEST KE BMKG
|--------------------------------------------------------------------------
*/

$request = requestBandaraBMKG($BMKG_BANDARA_URL, $BANDARA_API_KEY);

/*
|--------------------------------------------------------------------------
| HANDLE CURL ERROR
|--------------------------------------------------------------------------
*/

if (!empty($request['error'])) {

    responseJsonBandara(

        false,

        'Gagal koneksi ke server BMKG.',

        [
            'source' => 'BMKG'
        ],

        500

    );

}

/*
|--------------------------------------------------------------------------
| HANDLE HTTP ERROR
|--------------------------------------------------------------------------
*/

if ($request['http_code'] !== 200) {

    responseJsonBandara(

        false,

        'Server BMKG merespons error.',

        [
            'http_code' => $request['http_code']
        ],

        500

    );

}

/*
|--------------------------------------------------------------------------
| PARSE JSON
|--------------------------------------------------------------------------
*/

$data = json_decode(
    $request['response'],
    true
);

if (!$data) {

    responseJsonBandara(

        false,

        'Gagal membaca response JSON BMKG.',

        null,

        500

    );

}

/*
|--------------------------------------------------------------------------
| SIMPAN CACHE
|--------------------------------------------------------------------------
*/

saveCacheBandara(
    $CACHE_FILE,
    $data
);

/*
|--------------------------------------------------------------------------
| SUCCESS RESPONSE
|--------------------------------------------------------------------------
*/

responseJsonBandara(

    true,

    'Berhasil mengambil data cuaca bandara.',

    [

        'source' => 'BMKG',

        'cache_expired' => $CACHE_EXPIRED,

        'icao' => $icao,

        'result' => $data

    ]

);
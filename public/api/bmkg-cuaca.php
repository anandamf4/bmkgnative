<?php

require_once __DIR__ . '/../../includes/runtime-errors.php';
require_once __DIR__ . '/../../includes/request-validation.php';

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');

date_default_timezone_set('Asia/Jakarta');

/*
|--------------------------------------------------------------------------
| KONFIGURASI
|--------------------------------------------------------------------------
*/

$BMKG_BASE_URL =
    'https://cuaca.bmkg.go.id/api/df/v1/forecast/adm';

$KODE_PROVINSI = '15'; // JAMBI

/*
|--------------------------------------------------------------------------
| CACHE
|--------------------------------------------------------------------------
*/

$CACHE_DIR =
    __DIR__ . '/../cache/cuaca/';

$CACHE_EXPIRED = 1800;

/*
|--------------------------------------------------------------------------
| BUAT FOLDER CACHE
|--------------------------------------------------------------------------
*/

if (!is_dir($CACHE_DIR)) {

    mkdir($CACHE_DIR, 0777, true);

}

/*
|--------------------------------------------------------------------------
| RESPONSE JSON
|--------------------------------------------------------------------------
*/

function responseJson(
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

    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

    exit;
}

/*
|--------------------------------------------------------------------------
| CACHE GET
|--------------------------------------------------------------------------
*/

function getCache(
    string $cacheFile,
    int $expired
): array|false {

    if (!file_exists($cacheFile)) {

        return false;

    }

    $age = time() - filemtime($cacheFile);

    if ($age > $expired) {

        return false;

    }

    $content = file_get_contents($cacheFile);

    if (!$content) {

        return false;

    }

    $json = json_decode($content, true);

    if (!$json) {

        return false;

    }

    return $json;
}

/*
|--------------------------------------------------------------------------
| CACHE SAVE
|--------------------------------------------------------------------------
*/

function saveCache(
    string $cacheFile,
    array $data
): void {

    file_put_contents(

        $cacheFile,

        json_encode(
            $data,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
        )

    );
}

/*
|--------------------------------------------------------------------------
| CURL REQUEST
|--------------------------------------------------------------------------
*/

function requestBMKG(
    string $url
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

        // Set common browser headers to avoid remote blocking (Cloudflare, WAF)
        CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/116.0.0.0 Safari/537.36',
        CURLOPT_REFERER => 'https://cuaca.bmkg.go.id/',
        CURLOPT_ENCODING => '',

        CURLOPT_HTTPHEADER => [
            'Accept: application/json'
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
| PARAMETER
|--------------------------------------------------------------------------
*/

$level = queryStringParam('level', 'kabupaten', 16);
$adm2 = queryStringParam('adm2', '', 16);
$adm3 = queryStringParam('adm3', '', 20);
$adm4 = queryStringParam('adm4', '', 24);
if ($level === null || $adm2 === null || $adm3 === null || $adm4 === null) {
    responseJson(false, 'Parameter wilayah tidak valid.', null, 400);
}

/*
|--------------------------------------------------------------------------
| VALIDASI LEVEL
|--------------------------------------------------------------------------
*/

$allowedLevels = [
    'kabupaten',
    'kecamatan',
    'desa'
];

if (!in_array($level, $allowedLevels, true)) {

    responseJson(
        false,
        'Level tidak valid.',
        null,
        400
    );

}

/*
|--------------------------------------------------------------------------
| QUERY API
|--------------------------------------------------------------------------
*/

$query = [
    'adm1' => $KODE_PROVINSI
];

/*
|--------------------------------------------------------------------------
| CACHE NAME
|--------------------------------------------------------------------------
*/

$cacheName = '';

switch ($level) {

    case 'kabupaten':

        $cacheName = 'kabupaten.json';

        break;

    case 'kecamatan':

        if (!isJambiAdministrativeCode($adm2, 2)) {

            responseJson(
                false,
                'Parameter adm2 wajib diisi.',
                null,
                400
            );

        }

        $query['adm2'] = $adm2;

        $cacheName =
            'kecamatan-' . $adm2 . '.json';

        break;

    case 'desa':

        if (!isJambiAdministrativeCode($adm2, 2)
            || !isJambiAdministrativeCode($adm3, 3)
            || strpos($adm3, $adm2 . '.') !== 0) {

            responseJson(
                false,
                'Parameter adm2 dan adm3 wajib diisi.',
                null,
                400
            );

        }

        $query['adm2'] = $adm2;

        $query['adm3'] = $adm3;

        if ($adm4 !== '') {
            if (!isJambiAdministrativeCode($adm4, 4)
                || strpos($adm4, $adm3 . '.') !== 0) {
                responseJson(false, 'Parameter adm4 tidak valid.', null, 400);
            }

            $query['adm4'] = $adm4;

            $cacheName =
                'desa-' . $adm4 . '.json';

        } else {

            $cacheName =
                'desa-' . $adm3 . '.json';

        }

        break;
}

/*
|--------------------------------------------------------------------------
| CACHE PATH
|--------------------------------------------------------------------------
*/

$cacheFile =
    $CACHE_DIR . $cacheName;

/*
|--------------------------------------------------------------------------
| CEK CACHE
|--------------------------------------------------------------------------
*/

$cachedData = getCache(
    $cacheFile,
    $CACHE_EXPIRED
);

if ($cachedData !== false) {

    responseJson(

        true,

        'Berhasil mengambil data dari cache.',

        [

            'source' => 'CACHE',

            'cache_file' => $cacheName,

            'cache_expired' => $CACHE_EXPIRED,

            'level' => $level,

            'result' => $cachedData

        ]

    );
}

/*
|--------------------------------------------------------------------------
| FINAL URL
|--------------------------------------------------------------------------
*/

$finalUrl =
    $BMKG_BASE_URL .
    '?' .
    http_build_query($query);

/*
|--------------------------------------------------------------------------
| REQUEST BMKG
|--------------------------------------------------------------------------
*/

$request = requestBMKG($finalUrl);

/*
|--------------------------------------------------------------------------
| HANDLE CURL ERROR
|--------------------------------------------------------------------------
*/

if (!empty($request['error'])) {

    responseJson(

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

    responseJson(

        false,

        'BMKG mengembalikan response error.',

        [
            'http_code' => $request['http_code'],
            'source' => 'BMKG'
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

    responseJson(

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

saveCache(
    $cacheFile,
    $data
);

/*
|--------------------------------------------------------------------------
| SUCCESS RESPONSE
|--------------------------------------------------------------------------
*/

responseJson(

    true,

    'Berhasil mengambil data prakiraan cuaca.',

    [

        'source' => 'BMKG',

        'cache_saved' => $cacheName,

        'cache_expired' => $CACHE_EXPIRED,

        'level' => $level,

        'result' => $data

    ]

);
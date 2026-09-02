<?php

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

        CURLOPT_FOLLOWLOCATION => true,

        CURLOPT_SSL_VERIFYPEER => false,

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

$level = $_GET['level'] ?? 'kabupaten';

$adm2 = $_GET['adm2'] ?? null;

$adm3 = $_GET['adm3'] ?? null;

$adm4 = $_GET['adm4'] ?? null;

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

if (!in_array($level, $allowedLevels)) {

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

        if (!$adm2) {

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

        if (!$adm2 || !$adm3) {

            responseJson(
                false,
                'Parameter adm2 dan adm3 wajib diisi.',
                null,
                400
            );

        }

        $query['adm2'] = $adm2;

        $query['adm3'] = $adm3;

        if ($adm4) {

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
            'curl_error' => $request['error']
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
            'request_url' => $finalUrl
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

        'request_url' => $finalUrl,

        'result' => $data

    ]

);
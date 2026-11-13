<?php

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');

date_default_timezone_set('Asia/Jakarta');

/*
|==========================================================================
| BMKG NOWCAST API
| Peringatan Dini Cuaca — Jambi
| Sumber: RSS Feed + CAP XML BMKG
|==========================================================================
*/

/*
|--------------------------------------------------------------------------
| KONFIGURASI
|--------------------------------------------------------------------------
*/

$KODE_WILAYAH  = 'CJI';
$NAMA_WILAYAH  = 'Jambi';

$NOWCAST_URL   = 'https://api.bmkg.go.id/nowcasting/' . $KODE_WILAYAH;
$IMG_BASE_URL  = 'https://api-apps.bmkg.go.id/api/warningcuaca/image?path=';
$BMKG_API_KEY  = trim(getenv('BMKG_API_KEY') ?: ($_SERVER['BMKG_API_KEY'] ?? ''));

/*
|--------------------------------------------------------------------------
| CACHE
|--------------------------------------------------------------------------
*/

$CACHE_DIR          = __DIR__ . '/../cache/nowcast/';
$CACHE_FILE         = $CACHE_DIR . 'nowcast-' . strtolower($KODE_WILAYAH) . '-api-v3.json';
$CACHE_HEADERS_FILE = $CACHE_DIR . 'nowcast-' . strtolower($KODE_WILAYAH) . '.headers.json';
$CACHE_LOCK_FILE    = $CACHE_DIR . 'nowcast-' . strtolower($KODE_WILAYAH) . '.lock';
$CACHE_EXPIRED        = 300;    // 5 menit
$IMAGE_CACHE_EXPIRED = 3600;   // cache gambar 1 jam
$IMAGE_CLEANUP_AGE   = 86400; // hapus cache lama 1 hari

/*
|--------------------------------------------------------------------------
| BUAT FOLDER CACHE
|--------------------------------------------------------------------------
*/

if (!is_dir($CACHE_DIR)) {
    mkdir($CACHE_DIR, 0777, true);
}

cleanupOldImageCache($CACHE_DIR, $IMAGE_CLEANUP_AGE);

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
        'status'    => $status,
        'message'   => $message,
        'timestamp' => date('Y-m-d H:i:s'),
        'data'      => $data
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

    exit;
}

/*
|--------------------------------------------------------------------------
| CACHE GET
|--------------------------------------------------------------------------
*/

function getCache(string $cacheFile, int $expired): array|false
{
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

    return is_array($json) ? $json : false;
}

/*
|--------------------------------------------------------------------------
| CACHE SAVE
|--------------------------------------------------------------------------
*/

function saveCache(string $cacheFile, array $data): void
{
    file_put_contents(
        $cacheFile,
        json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE),
        LOCK_EX
    );
}

/*
|--------------------------------------------------------------------------
| CACHE HEADERS (ETag & Last-Modified)
|--------------------------------------------------------------------------
*/

function getCacheHeaders(string $headersFile): array|false
{
    if (!file_exists($headersFile)) {
        return false;
    }

    $content = file_get_contents($headersFile);
    $json    = json_decode($content, true);

    return $json ?: false;
}

function saveCacheHeaders(string $headersFile, string $etag = '', string $lastModified = ''): void
{
    file_put_contents($headersFile, json_encode([
        'etag'          => $etag,
        'last_modified' => $lastModified,
        'saved_at'      => date('Y-m-d H:i:s')
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX);
}

function cleanupOldImageCache(string $cacheDir, int $maxAge): void
{
    $patterns = [
        $cacheDir . '*_cached.*',
        $cacheDir . '*.notfound',
        $cacheDir . '*.lock',
    ];

    foreach ($patterns as $pattern) {
        foreach (glob($pattern) ?: [] as $file) {
            if (!is_file($file)) {
                continue;
            }

            if ((time() - filemtime($file)) > $maxAge) {
                @unlink($file);
            }
        }
    }
}

function getImageCacheFile(string $cacheDir, string $kodePeringatan, string $slot, string $ext = 'jpg'): string
{
    return $cacheDir . $kodePeringatan . '_' . $slot . '_cached.' . $ext;
}

function buildImageSources(string $kodePeringatan, string $kodeWilayah, string $imgBaseUrl): array
{
    $tanggalStr = substr($kodePeringatan, strlen($kodeWilayah), 8);
    $yyyy       = substr($tanggalStr, 0, 4);
    $mm         = substr($tanggalStr, 4, 2);
    $dd         = substr($tanggalStr, 6, 2);

    return [
        'image0' => $imgBaseUrl . rawurlencode("{$kodeWilayah}-{$yyyy}-{$mm}-{$dd}-{$kodePeringatan}_image0.jpg"),
        'image1' => $imgBaseUrl . rawurlencode("{$kodeWilayah}-{$yyyy}-{$mm}-{$dd}-{$kodePeringatan}_image1.jpg"),
    ];
}

function isValidImageCache(string $cacheFile): bool
{
    if (!file_exists($cacheFile)) {
        return false;
    }

    if (filesize($cacheFile) < 5000) {
        return false;
    }

    $header = @file_get_contents($cacheFile, false, null, 0, 3);

    return $header === "\xFF\xD8\xFF";
}

function resolveImageSlot(
    string $kodePeringatan,
    string $slot,
    string $imgUrl,
    string $cacheDir,
    int $imageCacheExpired,
    array &$imagesToDownload
): ?string {
    $cacheFile = getImageCacheFile($cacheDir, $kodePeringatan, $slot, 'jpg');

    if (
        isValidImageCache($cacheFile) &&
        (time() - filemtime($cacheFile)) < $imageCacheExpired
    ) {
        return str_replace(__DIR__ . '/../', '', $cacheFile);
    }

    if (file_exists($cacheFile) && !isValidImageCache($cacheFile)) {
        @unlink($cacheFile);
    }

    $probe = checkImageExists($imgUrl);

    if ($probe['http_code'] === 404) {
        return null;
    }

    $imagesToDownload[] = [
        'url'        => $imgUrl,
        'cache_file' => $cacheFile,
    ];

    return $imgUrl;
}

function rehydrateCachedImages(
    array &$peringatan,
    string $cacheDir,
    string $kodeWilayah,
    string $imgBaseUrl,
    int $imageCacheExpired
): array {
    $imagesToDownload = [];

    foreach ($peringatan as &$item) {
        if (empty($item['kode'])) {
            continue;
        }

        $imgSources = buildImageSources($item['kode'], $kodeWilayah, $imgBaseUrl);
        $images     = $item['images'] ?? ['image0' => null, 'image1' => null];

        foreach ($imgSources as $slot => $imgUrl) {
            $resolved = resolveImageSlot(
                $item['kode'],
                $slot,
                $imgUrl,
                $cacheDir,
                $imageCacheExpired,
                $imagesToDownload
            );

            if ($resolved !== null) {
                $images[$slot] = $resolved;
            }
        }

        $item['images'] = $images;
    }
    unset($item);

    return $imagesToDownload;
}

function checkImageExists(string $url): array
{
    $error = '';

    for ($attempt = 0; $attempt < 3; $attempt++) {

        $ch = curl_init();

        curl_setopt_array($ch, [
            CURLOPT_URL            => $url,
            CURLOPT_NOBODY         => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false,
            CURLOPT_USERAGENT      => 'Mozilla/5.0 (compatible; BMKG-Client/1.0)',
        ]);

        curl_exec($ch);

        $httpCode    = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $contentType = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        $error       = curl_error($ch);

        curl_close($ch);

        if ($httpCode === 200 || $httpCode === 404) {
            return [
                'exists'       => ($httpCode === 200),
                'http_code'    => $httpCode,
                'content_type' => $contentType,
                'error'        => $error,
            ];
        }

        if ($attempt < 2) {
            usleep(400000);
        }
    }

    return [
        'exists'       => false,
        'http_code'    => 0,
        'content_type' => '',
        'error'        => $error ?: 'probe failed',
    ];
}

function downloadImagesToCache(array $imagesToDownload): void
{
    if (empty($imagesToDownload)) {
        return;
    }

    $multiHandle = curl_multi_init();
    $handles = [];

    foreach ($imagesToDownload as $key => $item) {
        $cacheFile = $item['cache_file'];
        $lockFile   = $cacheFile . '.lock';

        $lockHandle = @fopen($lockFile, 'c');
        if (!$lockHandle || !flock($lockHandle, LOCK_EX | LOCK_NB)) {
            if ($lockHandle) {
                fclose($lockHandle);
            }
            continue;
        }

        $item['_lockHandle'] = $lockHandle;

        if (file_exists($cacheFile) && (time() - filemtime($cacheFile)) < 3600) {
            flock($lockHandle, LOCK_UN);
            fclose($lockHandle);
            continue;
        }

        $ch = curl_init();

        curl_setopt_array($ch, [
            CURLOPT_URL            => $item['url'],
            CURLOPT_RETURNTRANSFER  => true,
            CURLOPT_TIMEOUT         => 20,
            CURLOPT_CONNECTTIMEOUT  => 6,
            CURLOPT_FOLLOWLOCATION  => true,
            CURLOPT_SSL_VERIFYPEER  => false,
            CURLOPT_SSL_VERIFYHOST  => false,
            CURLOPT_USERAGENT       => 'Mozilla/5.0 (compatible; BMKG-Client/1.0)',
        ]);

        curl_multi_add_handle($multiHandle, $ch);
        $handles[$key] = ['ch' => $ch, 'item' => $item];
    }

    if (empty($handles)) {
        curl_multi_close($multiHandle);
        return;
    }

    $running = null;
    do {
        $status = curl_multi_exec($multiHandle, $running);
        if ($running) {
            curl_multi_select($multiHandle, 0.5);
        }
    } while ($running > 0 && $status === CURLM_OK);

    foreach ($handles as $entry) {
        $ch   = $entry['ch'];
        $item = $entry['item'];

        $cacheFile   = $item['cache_file'];
        $lockHandle  = $item['_lockHandle'];
        $body        = curl_multi_getcontent($ch);
        $httpCode    = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $contentType = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);

        if (
            $httpCode === 200 &&
            $body &&
            strlen($body) > 5000 &&
            substr($body, 0, 3) === "\xFF\xD8\xFF" &&
            stripos($contentType, 'image/') !== false
        ) {
            @file_put_contents($cacheFile, $body, LOCK_EX);
        } elseif (file_exists($cacheFile) && !isValidImageCache($cacheFile)) {
            @unlink($cacheFile);
        }

        curl_multi_remove_handle($multiHandle, $ch);
        curl_close($ch);

        flock($lockHandle, LOCK_UN);
        fclose($lockHandle);
        @unlink($cacheFile . '.lock');
    }

    curl_multi_close($multiHandle);
}

/*
|--------------------------------------------------------------------------
| CURL SINGLE REQUEST
|--------------------------------------------------------------------------
*/

function requestURL(string $url, string $etag = '', string $lastModified = ''): array
{
    $responseHeaders = [];

    $httpHeaders = ['Accept: application/xml, text/xml, */*'];

    if (!empty($etag)) {
        $httpHeaders[] = "If-None-Match: {$etag}";
    }

    if (!empty($lastModified)) {
        $httpHeaders[] = "If-Modified-Since: {$lastModified}";
    }

    $curl = curl_init();

    curl_setopt_array($curl, [
        CURLOPT_URL            => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_HTTPHEADER     => $httpHeaders,
        CURLOPT_USERAGENT      => 'Mozilla/5.0 (compatible; BMKG-Client/1.0)',
        CURLOPT_HEADERFUNCTION => function ($curl, $header) use (&$responseHeaders) {
            $len    = strlen($header);
            $parts  = explode(':', $header, 2);
            if (count($parts) < 2) return $len;
            $name   = strtolower(trim($parts[0]));
            $value  = trim($parts[1]);
            if (in_array($name, ['etag', 'last-modified'])) {
                $responseHeaders[$name] = $value;
            }
            return $len;
        }
    ]);

    $response = curl_exec($curl);
    $httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
    $error    = curl_error($curl);

    curl_close($curl);

    return [
        'response'      => $response,
        'http_code'     => $httpCode,
        'error'         => $error,
        'etag'          => $responseHeaders['etag']          ?? '',
        'last_modified' => $responseHeaders['last-modified'] ?? ''
    ];
}

/*
|--------------------------------------------------------------------------
| CURL MULTI — Fetch beberapa URL secara paralel
| Menggantikan loop serial satu-per-satu fetch CAP XML
|--------------------------------------------------------------------------
*/

function requestMultipleURLs(array $urls): array
{
    $multiHandle = curl_multi_init();
    $handles     = [];

    foreach ($urls as $key => $url) {

        $ch = curl_init();

        curl_setopt_array($ch, [
            CURLOPT_URL            => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_HTTPHEADER     => ['Accept: application/xml, text/xml, */*'],
            CURLOPT_USERAGENT      => 'Mozilla/5.0 (compatible; BMKG-Client/1.0)'
        ]);

        curl_multi_add_handle($multiHandle, $ch);
        $handles[$key] = $ch;

    }

    /*
    |----------------------------------------------------------------------
    | Jalankan semua request secara bersamaan
    |----------------------------------------------------------------------
    */

    $running = null;

    do {
        $status = curl_multi_exec($multiHandle, $running);
        if ($running) {
            curl_multi_select($multiHandle, 0.5);
        }
    } while ($running > 0 && $status === CURLM_OK);

    /*
    |----------------------------------------------------------------------
    | Kumpulkan hasil
    |----------------------------------------------------------------------
    */

    $results = [];

    foreach ($handles as $key => $ch) {

        $results[$key] = [
            'response'  => curl_multi_getcontent($ch),
            'http_code' => curl_getinfo($ch, CURLINFO_HTTP_CODE),
            'error'     => curl_error($ch)
        ];

        curl_multi_remove_handle($multiHandle, $ch);
        curl_close($ch);

    }

    curl_multi_close($multiHandle);

    return $results;
}

/*
|==========================================================================
| API NOWCASTING BARU BMKG
| Menggunakan endpoint /nowcasting/{id_wilayah} dengan X-API-KEY.
|==========================================================================
*/

function requestNowcastingApi(string $url, string $apiKey): array
{
    $curl = curl_init();

    curl_setopt_array($curl, [
        CURLOPT_URL            => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 30,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_HTTPHEADER     => [
            'Accept: application/json',
            'X-API-KEY: ' . $apiKey,
        ],
    ]);

    $response = curl_exec($curl);
    $httpCode = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
    $contentType = (string) curl_getinfo($curl, CURLINFO_CONTENT_TYPE);
    $error    = curl_error($curl);
    curl_close($curl);

    return [
        'response'     => $response,
        'http_code'    => $httpCode,
        'error'        => $error,
        'content_type' => $contentType,
    ];
}

function normalizeNowcastImage(?string $imageUrl, string $kode): ?string
{
    $imageUrl = trim((string) $imageUrl);
    if ($imageUrl === '') {
        return null;
    }

    $filename = basename((string) parse_url($imageUrl, PHP_URL_PATH));
    if (preg_match('/^([A-Z]{3})(\d{8}\d+_image[01]\.jpg)$/i', $filename, $matches)) {
        $wilayah = strtoupper($matches[1]);
        $file    = $matches[2];
        $tanggal = substr($file, 0, 8);
        $path    = $wilayah . '-' . substr($tanggal, 0, 4) . '-' . substr($tanggal, 4, 2)
            . '-' . substr($tanggal, 6, 2) . '-' . $wilayah . $file;

        return 'https://api-apps.bmkg.go.id/api/warningcuaca/image?path=' . rawurlencode($path);
    }

    return $imageUrl;
}

function normalizeNowcastItem(array $item): array
{
    $kode = trim((string) ($item['ID_Kode'] ?? $item['kode'] ?? ''));

    return [
        'kode'        => $kode,
        'tanggal'     => substr($kode, 3, 8),
        'nomor'       => (int) substr($kode, 11),
        'pubDate'     => (string) ($item['date_update'] ?? ''),
        'headline'    => (string) ($item['headline'] ?? 'Peringatan Dini Cuaca'),
        'event'       => 'Hujan Sedang hingga Lebat',
        'urgency'     => 'Immediate',
        'severity'    => 'Moderate',
        'certainty'   => 'Observed',
        'effective'   => formatWaktuWIB((string) ($item['date_start'] ?? '-')),
        'expires'     => formatWaktuWIB((string) ($item['expired'] ?? '-')),
        'senderName'  => 'BMKG',
        'description' => (string) ($item['description'] ?? ''),
        'areaDesc'    => 'Provinsi Jambi',
        'images'      => [
            'image0' => normalizeNowcastImage($item['infografis'] ?? null, $kode),
            'image1' => normalizeNowcastImage($item['text'] ?? null, $kode),
        ],
        'source'      => 'BMKG_NOWCASTING_API',
    ];
}

$cachedData = getCache($CACHE_FILE, $CACHE_EXPIRED);

if ($cachedData !== false) {
    responseJson(true, 'Berhasil mengambil data nowcasting dari cache.', [
        'source'     => 'CACHE',
        'wilayah'    => $NAMA_WILAYAH,
        'peringatan' => $cachedData,
    ]);
}

if ($BMKG_API_KEY === '') {
    responseJson(false, 'API key BMKG belum dikonfigurasi.', null, 500);
}

$nowcastRequest = requestNowcastingApi($NOWCAST_URL, $BMKG_API_KEY);
$nowcastJson = json_decode((string) $nowcastRequest['response'], true);
$providerMessage = '';

if (is_array($nowcastJson)) {
    $providerMessage = (string) (
        $nowcastJson['message']
        ?? $nowcastJson['detail']
        ?? $nowcastJson['error']
        ?? ''
    );
}

if (
    $nowcastRequest['http_code'] === 404 &&
    stripos($providerMessage, 'Tidak ada peringatan dini cuaca aktif') !== false
) {
    saveCache($CACHE_FILE, []);
    responseJson(true, $providerMessage, [
        'source'     => 'BMKG_NOWCASTING_API',
        'wilayah'    => $NAMA_WILAYAH,
        'peringatan' => [],
    ]);
}

if ($nowcastRequest['error'] !== '' || $nowcastRequest['http_code'] !== 200) {
    if ($providerMessage === '') {
        $providerMessage = trim(strip_tags((string) $nowcastRequest['response']));
    }

    responseJson(false, 'Gagal mengambil data nowcasting BMKG.', [
        'http_code'       => $nowcastRequest['http_code'],
        'error'           => $nowcastRequest['error'],
        'content_type'    => $nowcastRequest['content_type'],
        'provider_message' => substr($providerMessage, 0, 300),
    ], 502);
}

if (!is_array($nowcastJson)) {
    responseJson(false, 'Respons nowcasting BMKG tidak valid.', null, 502);
}

$nowcastItems = array_is_list($nowcastJson) ? $nowcastJson : [$nowcastJson];
$peringatan   = [];
foreach ($nowcastItems as $nowcastItem) {
    if (is_array($nowcastItem) && !empty($nowcastItem['ID_Kode'])) {
        $peringatan[] = normalizeNowcastItem($nowcastItem);
    }
}

saveCache($CACHE_FILE, $peringatan);

responseJson(true, 'Berhasil mengambil data nowcasting BMKG.', [
    'source'     => 'BMKG_NOWCASTING_API',
    'wilayah'    => $NAMA_WILAYAH,
    'peringatan' => $peringatan,
]);

/*
|--------------------------------------------------------------------------
| KODE LAMA RSS/CAP — dipertahankan sebagai referensi historis
|--------------------------------------------------------------------------
*/

$cachedData    = getCache($CACHE_FILE, $CACHE_EXPIRED);
$cachedHeaders = getCacheHeaders($CACHE_HEADERS_FILE);

if ($cachedData !== false) {

    $imagesToDownload = rehydrateCachedImages(
        $cachedData,
        $CACHE_DIR,
        $KODE_WILAYAH,
        $IMG_BASE_URL,
        $IMAGE_CACHE_EXPIRED
    );

    saveCache($CACHE_FILE, $cachedData);

    if (!empty($imagesToDownload)) {
        register_shutdown_function('downloadImagesToCache', $imagesToDownload);
    }

    responseJson(true, 'Berhasil mengambil data dari cache.', [
        'source'        => 'CACHE',
        'cache_expired' => $CACHE_EXPIRED,
        'wilayah'       => $NAMA_WILAYAH,
        'peringatan'    => $cachedData
    ]);

}

/*
|--------------------------------------------------------------------------
| RACE CONDITION PROTECTION — File Lock
| Jika ada proses lain yang sedang fetch, tunggu sebentar lalu
| return cache lama (dengan toleransi waktu lebih longgar)
|--------------------------------------------------------------------------
*/

$lockHandle = fopen($CACHE_LOCK_FILE, 'w');
$lockAcquired = flock($lockHandle, LOCK_EX | LOCK_NB);

if (!$lockAcquired) {

    /*
    |----------------------------------------------------------------------
    | Proses lain sedang update — tunggu maksimal 3 detik
    |----------------------------------------------------------------------
    */

    $waited = 0;

    while ($waited < 3) {
        usleep(500000); // 0.5 detik
        $waited += 0.5;
        $freshCache = getCache($CACHE_FILE, $CACHE_EXPIRED + 60);
        if ($freshCache !== false) {
            fclose($lockHandle);
            responseJson(true, 'Data dari cache (proses lain sedang update).', [
                'source'     => 'CACHE',
                'wilayah'    => $NAMA_WILAYAH,
                'peringatan' => $freshCache
            ]);
        }
    }

    fclose($lockHandle);

    responseJson(false, 'Timeout menunggu proses update data.', null, 503);

}

/*
|==========================================================================
| STEP 1 — FETCH RSS FEED
|==========================================================================
*/

$etag         = $cachedHeaders['etag']          ?? '';
$lastModified = $cachedHeaders['last_modified'] ?? '';

$rssRequest = requestURL($RSS_URL, $etag, $lastModified);

if (!empty($rssRequest['error'])) {
    flock($lockHandle, LOCK_UN);
    fclose($lockHandle);
    responseJson(false, 'Gagal koneksi ke RSS BMKG: ' . $rssRequest['error'], null, 500);
}

/*
|--------------------------------------------------------------------------
| HTTP 304 Not Modified — Data tidak berubah
|--------------------------------------------------------------------------
*/

if ($rssRequest['http_code'] === 304) {

    if (file_exists($CACHE_FILE)) {
        touch($CACHE_FILE);
    }

    $cachedFor304 = $cachedData ?? getCache($CACHE_FILE, $CACHE_EXPIRED + 3600) ?: [];

    $imagesToDownload = rehydrateCachedImages(
        $cachedFor304,
        $CACHE_DIR,
        $KODE_WILAYAH,
        $IMG_BASE_URL,
        $IMAGE_CACHE_EXPIRED
    );

    saveCache($CACHE_FILE, $cachedFor304);

    if (!empty($imagesToDownload)) {
        register_shutdown_function('downloadImagesToCache', $imagesToDownload);
    }

    flock($lockHandle, LOCK_UN);
    fclose($lockHandle);

    responseJson(true, 'Data tidak berubah dari BMKG (HTTP 304).', [
        'source'     => 'CACHE',
        'wilayah'    => $NAMA_WILAYAH,
        'peringatan' => $cachedFor304
    ]);

}

if ($rssRequest['http_code'] !== 200) {
    flock($lockHandle, LOCK_UN);
    fclose($lockHandle);
    responseJson(false, 'RSS BMKG mengembalikan HTTP ' . $rssRequest['http_code'], null, 500);
}

/*
|--------------------------------------------------------------------------
| PARSE RSS XML
|--------------------------------------------------------------------------
*/

libxml_use_internal_errors(true);

$rssXml = simplexml_load_string($rssRequest['response']);

if ($rssXml === false) {
    flock($lockHandle, LOCK_UN);
    fclose($lockHandle);
    responseJson(false, 'Gagal membaca RSS XML BMKG.', null, 500);
}

/*
|==========================================================================
| STEP 2 — FILTER ITEM JAMBI
|==========================================================================
*/

$itemsJambi = [];

foreach ($rssXml->channel->item as $item) {

    $title    = (string) ($item->title       ?? '');
    $link     = (string) ($item->link        ?? '');
    $pubDate  = (string) ($item->pubDate     ?? '');
    $summary  = (string) ($item->description ?? '');

    if (strpos($link, $KODE_WILAYAH) === false) {
        continue;
    }

    $itemsJambi[] = [
        'title'   => trim($title),
        'link'    => trim($link),
        'pubDate' => trim($pubDate),
        'summary' => trim($summary)
    ];

}

/*
|--------------------------------------------------------------------------
| Tidak ada peringatan → cache kosong & return
|--------------------------------------------------------------------------
*/

if (empty($itemsJambi)) {

    saveCache($CACHE_FILE, []);

    flock($lockHandle, LOCK_UN);
    fclose($lockHandle);

    responseJson(true, 'Tidak ada peringatan dini cuaca aktif untuk wilayah Jambi.', [
        'source'     => 'BMKG',
        'wilayah'    => $NAMA_WILAYAH,
        'peringatan' => []
    ]);

}

/*
|==========================================================================
| STEP 3 — SIAPKAN DATA DASAR & URL GAMBAR
|==========================================================================
*/

$itemsParsed      = [];
$capUrls          = [];
$imagesToDownload = [];

foreach ($itemsJambi as $item) {

    $capFilename    = basename($item['link']);
    $kodePeringatan = str_replace('_alert.xml', '', $capFilename);

    $tanggalStr = substr($kodePeringatan, strlen($KODE_WILAYAH), 8);
    $nomorStr   = substr($kodePeringatan, strlen($KODE_WILAYAH) + 8);

    $yyyy = substr($tanggalStr, 0, 4);
    $mm   = substr($tanggalStr, 4, 2);
    $dd   = substr($tanggalStr, 6, 2);

    $imgSources = buildImageSources($kodePeringatan, $KODE_WILAYAH, $IMG_BASE_URL);
    $imageUrls  = [];

    foreach ($imgSources as $slot => $imgUrl) {
        $imageUrls[$slot] = resolveImageSlot(
            $kodePeringatan,
            $slot,
            $imgUrl,
            $CACHE_DIR,
            $IMAGE_CACHE_EXPIRED,
            $imagesToDownload
        );
    }

    $capUrl = $CAP_BASE_URL . $capFilename;

    $itemsParsed[] = [
        'kode'         => $kodePeringatan,
        'tanggal'      => "{$yyyy}-{$mm}-{$dd}",
        'nomor'        => (int) $nomorStr,
        'pubDate'      => $item['pubDate'],
        'headline'     => $item['title'],
        'description'  => $item['summary'],
        'images'       => [
            'image0' => $imageUrls['image0'] ?? null,
            'image1' => $imageUrls['image1'] ?? null,
        ],
        'cap_url'      => $capUrl,
        'cap_filename' => $capFilename
    ];

    $capUrls[] = $capUrl;
}

/*
|==========================================================================
| STEP 4 — FETCH SEMUA CAP XML SECARA PARALEL
|==========================================================================
*/

$capResponses = requestMultipleURLs($capUrls);

/*
|==========================================================================
| STEP 5 — PARSE TIAP CAP XML
|==========================================================================
*/

$peringatan = [];

foreach ($itemsParsed as $index => $item) {

    $capResult = $capResponses[$index] ?? null;

    if (
        !$capResult ||
        !empty($capResult['error']) ||
        $capResult['http_code'] !== 200 ||
        !$capResult['response']
    ) {

        /*
        |------------------------------------------------------------------
        | Gagal fetch CAP → pakai data dari RSS saja
        |------------------------------------------------------------------
        */

        $peringatan[] = [
            'kode'        => $item['kode'],
            'tanggal'     => $item['tanggal'],
            'nomor'       => $item['nomor'],
            'pubDate'     => $item['pubDate'],
            'headline'    => $item['headline'],
            'event'       => '-',
            'urgency'     => '-',
            'severity'    => '-',
            'certainty'   => '-',
            'effective'   => '-',
            'expires'     => '-',
            'senderName'  => 'BMKG',
            'description' => $item['description'],
            'areaDesc'    => '-',
            'images'      => [
                'image0' => $item['images']['image0'] ?? null,
                'image1' => $item['images']['image1'] ?? null,
            ],
            'cap_url'     => $item['cap_url'],
            'source'      => 'RSS_ONLY'
        ];

        continue;

    }

    /*
    |----------------------------------------------------------------------
    | Parse CAP XML
    |----------------------------------------------------------------------
    */

    libxml_use_internal_errors(true);

    $capXml = simplexml_load_string($capResult['response']);

    if ($capXml === false) {

        $peringatan[] = array_merge($item, [
            'event'      => '-',
            'urgency'    => '-',
            'severity'   => '-',
            'certainty'  => '-',
            'effective'  => '-',
            'expires'    => '-',
            'senderName' => 'BMKG',
            'areaDesc'   => '-',
            'source'     => 'RSS_ONLY'
        ]);

        continue;

    }

    $namespaces = $capXml->getNamespaces(true);
    $capNs      = $namespaces[''] ?? 'urn:oasis:names:tc:emergency:cap:1.2';
    $info       = $capXml->children($capNs)->info;

    if (!$info) {

        $peringatan[] = array_merge($item, [
            'event'      => '-',
            'urgency'    => '-',
            'severity'   => '-',
            'certainty'  => '-',
            'effective'  => '-',
            'expires'    => '-',
            'senderName' => 'BMKG',
            'areaDesc'   => '-',
            'source'     => 'RSS_ONLY'
        ]);

        continue;

    }

    $peringatan[] = [
        'kode'        => $item['kode'],
        'tanggal'     => $item['tanggal'],
        'nomor'       => $item['nomor'],
        'pubDate'     => $item['pubDate'],
        'headline'    => trim((string) ($info->headline   ?? $item['headline'])),
        'event'       => trim((string) ($info->event      ?? '-')),
        'urgency'     => trim((string) ($info->urgency    ?? '-')),
        'severity'    => trim((string) ($info->severity   ?? '-')),
        'certainty'   => trim((string) ($info->certainty  ?? '-')),
        'effective'   => formatWaktuWIB((string) ($info->effective ?? '-')),
        'expires'     => formatWaktuWIB((string) ($info->expires   ?? '-')),
        'senderName'  => trim((string) ($info->senderName ?? 'BMKG')),
        'description' => trim((string) ($info->description ?? $item['description'])),
        'areaDesc'    => trim((string) ($info->area->areaDesc ?? '-')),
        'images'      => [
            'image0' => $item['images']['image0'] ?? null,
            'image1' => $item['images']['image1'] ?? null,
        ],
        'cap_url'     => $item['cap_url'],
        'source'      => 'CAP'
    ];

}

/*
|--------------------------------------------------------------------------
| URUTKAN: tanggal terbaru dulu, lalu nomor terbesar
| Memperbaiki bug: nomor 3 kemarin tidak boleh mengalahkan nomor 1 hari ini
|--------------------------------------------------------------------------
*/

usort($peringatan, function ($a, $b) {
    $tanggalCmp = strcmp($b['tanggal'], $a['tanggal']);
    if ($tanggalCmp !== 0) return $tanggalCmp;
    return $b['nomor'] <=> $a['nomor'];
});

/*
|==========================================================================
| STEP 6 — SIMPAN CACHE & LEPAS LOCK
|==========================================================================
*/

saveCache($CACHE_FILE, $peringatan);

if (!empty($rssRequest['etag']) || !empty($rssRequest['last_modified'])) {
    saveCacheHeaders($CACHE_HEADERS_FILE, $rssRequest['etag'], $rssRequest['last_modified']);
}

flock($lockHandle, LOCK_UN);
fclose($lockHandle);

/*
|--------------------------------------------------------------------------
| REGISTER BACKGROUND DOWNLOAD GAMBAR
| Berjalan SETELAH exit() — frontend sudah terima response duluan
|--------------------------------------------------------------------------
*/

if (!empty($imagesToDownload)) {
    register_shutdown_function('downloadImagesToCache', $imagesToDownload);
}

/*
|==========================================================================
| RETURN RESPONSE
|==========================================================================
*/

responseJson(true, 'Berhasil mengambil data peringatan dini cuaca.', [
    'source'     => 'BMKG',
    'wilayah'    => $NAMA_WILAYAH,
    'kode'       => $KODE_WILAYAH,
    'total'      => count($peringatan),
    'peringatan' => $peringatan
]);

/*
|==========================================================================
| HELPER — FORMAT WAKTU WIB
|==========================================================================
*/

function formatWaktuWIB(string $datetime): string
{
    if (!$datetime || $datetime === '-') {
        return '-';
    }

    try {
        $dt = new DateTime($datetime);
        $dt->setTimezone(new DateTimeZone('Asia/Jakarta'));
        return $dt->format('d F Y \p\k\l. H:i \W\I\B');
    } catch (Exception $e) {
        return $datetime;
    }
}
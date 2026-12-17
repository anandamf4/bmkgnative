<?php

ini_set('display_errors', '0');
ini_set('log_errors', '1');

if (!headers_sent()) {
    header_remove('X-Powered-By');
    header('X-Frame-Options: SAMEORIGIN');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    // shortcut: 'unsafe-inline' dipertahankan karena banyak script/onclick inline; ganti ke nonce setelah dipindah ke file .js
    header("Content-Security-Policy: default-src 'self'; "
        . "script-src 'self' 'unsafe-inline' https://unpkg.com https://cdn.jsdelivr.net; "
        . "style-src 'self' 'unsafe-inline' https://unpkg.com https://fonts.googleapis.com; "
        . "font-src 'self' https://fonts.gstatic.com; "
        . "img-src 'self' data: blob: https://*.bmkg.go.id https://*.tile.openstreetmap.org https://unpkg.com https://images.unsplash.com; "
        . "connect-src 'self'; "
        . "frame-src 'self' blob: https://www.youtube.com https://maps.google.com https://www.google.com; "
        . "frame-ancestors 'self'; form-action 'self'; base-uri 'self'");
    if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
        header('Strict-Transport-Security: max-age=31536000');
    }
}

if (!function_exists('assetVersion')) {
    function assetVersion(string $filePath): string
    {
        $mtime = @filemtime($filePath);
        return $mtime === false ? '1' : dechex((int) $mtime);
    }
}

$requestPath = (string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
$isFileDelivery = in_array($requestPath, [
    '/exports/pdf/permintaan-data',
    '/permintaan-data/file',
], true);
if (!$isFileDelivery) {
    ob_start();
}

if (!function_exists('logApplicationFailure')) {
    function logApplicationFailure(Throwable $exception): void
    {
        error_log(
            'Application failure: '
            . get_class($exception)
            . ' in '
            . basename($exception->getFile())
            . ':'
            . $exception->getLine()
        );
    }
}

set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $severity)) {
        return false;
    }

    if ($severity === E_DEPRECATED || $severity === E_USER_DEPRECATED) {
        error_log(sprintf('PHP Deprecated: %s in %s:%d', $message, basename($file), $line));
        return true;
    }

    throw new ErrorException($message, 0, $severity, $file, $line);
});

set_exception_handler(static function (Throwable $exception): void {
    logApplicationFailure($exception);

    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    if (!headers_sent()) {
        http_response_code(500);
        $requestPath = (string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
        $accept = (string) ($_SERVER['HTTP_ACCEPT'] ?? '');
        $expectsJson = strpos($requestPath, '/api/') !== false
            || strpos($accept, 'application/json') !== false;
        header($expectsJson
            ? 'Content-Type: application/json; charset=utf-8'
            : 'Content-Type: text/plain; charset=utf-8');
    }

    $requestPath = (string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
    $accept = (string) ($_SERVER['HTTP_ACCEPT'] ?? '');
    $expectsJson = strpos($requestPath, '/api/') !== false
        || strpos($accept, 'application/json') !== false;

    echo $expectsJson
        ? '{"error":"Internal Server Error"}'
        : 'Internal Server Error';
});

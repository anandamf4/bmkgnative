<?php

ini_set('display_errors', '0');
ini_set('log_errors', '1');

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

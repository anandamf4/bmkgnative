<?php

if (!function_exists('destroy_current_session')) {
    function destroy_current_session(): void
    {
        $_SESSION = [];

        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            $cookieOptions = [
                'expires' => time() - 42000,
                'path' => $params['path'],
                'secure' => $params['secure'],
                'httponly' => $params['httponly'],
                'samesite' => $params['samesite'] ?? 'Lax',
            ];
            if ($params['domain'] !== '') {
                $cookieOptions['domain'] = $params['domain'];
            }
            setcookie(session_name(), '', $cookieOptions);
        }

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
    }
}

if (!function_exists('start_secure_session')) {
    function start_secure_session(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            $httpsEnabled = (
                isset($_SERVER['HTTPS'])
                && $_SERVER['HTTPS'] !== ''
                && strtolower((string) $_SERVER['HTTPS']) !== 'off'
            ) || (string) ($_SERVER['SERVER_PORT'] ?? '') === '443';

            ini_set('session.use_strict_mode', '1');
            ini_set('session.use_only_cookies', '1');
            ini_set('session.use_trans_sid', '0');
            ini_set('session.cookie_lifetime', '0');
            ini_set('session.gc_maxlifetime', '3600');

            session_set_cookie_params([
                'lifetime' => 0,
                'path' => '/',
                'secure' => $httpsEnabled,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);

            if (!session_start()) {
                throw new RuntimeException('Unable to start secure session.');
            }
        }

        if (isset($_SESSION['user_id'])) {
            $now = time();
            $lastActivity = $_SESSION['last_activity'] ?? null;
            if (!is_int($lastActivity) || $now - $lastActivity >= 3600) {
                destroy_current_session();
                if (!session_start()) {
                    throw new RuntimeException('Unable to restart expired session.');
                }
            }
            if (isset($_SESSION['user_id'])) {
                $_SESSION['last_activity'] = $now;
            }
        }
    }
}

start_secure_session();

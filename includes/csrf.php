<?php
/**
 * CSRF Protection Helper
 * ============================================================
 * Berisi 3 fungsi helper untuk perlindungan CSRF (Cross-Site
 * Request Forgery) di seluruh form POST project ini.
 *
 * Cara pakai:
 *   1. require_once path ke file ini di setiap view/handler
 *      yang membutuhkan CSRF (atau di includes/header.php).
 *   2. Di dalam <form method="post">: echo csrf_field();
 *   3. Di handler POST: if (!verify_csrf_token()) { ... }
 *
 * File ini TIDAK me-include/require file lain dan tidak
 * langsung meng-exit/die — semua keputusan ada di pemanggil.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ============================================================
// 1. generate_csrf_token()
// ============================================================
/**
 * Menghasilkan token CSRF baru dan menyimpannya di session.
 * Jika token sudah ada di session (misal dari load halaman
 * sebelumnya dalam session yang sama), token yang ada
 * dipertahankan — TIDAK di-regenerate tiap request.
 * Ini memastikan multi-tab atau reload halaman tidak
 * membatalkan token form yang sedang terbuka di tab lain.
 *
 * @return string Token CSRF 64-karakter hex.
 */
if (!function_exists('generate_csrf_token')) {
    function generate_csrf_token(): string
    {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }
}

// ============================================================
// 2. csrf_field()
// ============================================================
/**
 * Mengembalikan string HTML berupa hidden input CSRF.
 * Panggil generate_csrf_token() secara internal untuk
 * memastikan token selalu ada di session.
 *
 * Contoh output:
 *   <input type="hidden" name="csrf_token" value="a3f...">
 *
 * @return string HTML hidden input field CSRF.
 */
if (!function_exists('csrf_field')) {
    function csrf_field(): string
    {
        $token = generate_csrf_token();
        return '<input type="hidden" name="csrf_token" value="'
            . htmlspecialchars($token, ENT_QUOTES, 'UTF-8')
            . '">';
    }
}

// ============================================================
// 3. verify_csrf_token()
// ============================================================
/**
 * Memverifikasi apakah nilai $_POST['csrf_token'] cocok
 * dengan token yang tersimpan di session menggunakan
 * hash_equals() — fungsi ini timing-safe (mencegah
 * timing-attack pada perbandingan string).
 *
 * Fungsi ini TIDAK memanggil die()/exit() langsung.
 * Pemanggil bertanggung jawab atas tindak lanjut jika
 * verifikasi gagal (misal: redirect, flash error, dsb).
 *
 * @return bool true  jika token valid dan cocok,
 *              false jika token tidak ada atau tidak cocok.
 */
if (!function_exists('verify_csrf_token')) {
    function verify_csrf_token(): bool
    {
        // Token di session harus ada dan berupa string non-kosong
        if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
            return false;
        }

        // Token dari POST harus ada dan berupa string non-kosong
        $submitted = (string) ($_POST['csrf_token'] ?? '');
        if ($submitted === '') {
            return false;
        }

        // Perbandingan timing-safe menggunakan hash_equals()
        return hash_equals($_SESSION['csrf_token'], $submitted);
    }
}

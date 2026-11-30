<?php
require_once __DIR__ . '/../../includes/session.php';
require_once __DIR__ . '/../../includes/csrf.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit('Method Not Allowed');
}

if (!verify_csrf_token()) {
    http_response_code(403);
    exit('Forbidden');
}

destroy_current_session();

header("Location: " . BASE_PATH . "/auth/login");
exit;
